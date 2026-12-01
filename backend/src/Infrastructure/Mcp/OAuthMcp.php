<?php

namespace Src\Infrastructure\Mcp;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;
use Src\Domain\IntegracaoMcp\Entities\ConexaoMcp;
use Src\Domain\IntegracaoMcp\Repositories\ConexaoMcpRepositoryInterface;

/**
 * Login OAuth 2.1 (authorization code + PKCE S256) em servidores MCP protegidos.
 * Descobre os endpoints pelos metadados padrão (RFC 9728 / RFC 8414), registra o cliente quando o servidor
 * oferece registro dinâmico (RFC 7591) e renova o access token com o refresh token.
 */
final class OAuthMcp
{
    private const TTL_ESTADO = 600;

    public function __construct(private readonly ConexaoMcpRepositoryInterface $conexoes)
    {
    }

    /** @return array{issuer: string, authorization_endpoint: string, token_endpoint: string, registration_endpoint: ?string, scopes: string[]} */
    public function descobrir(string $urlMcp): array
    {
        $p = parse_url($urlMcp);
        $base = "{$p['scheme']}://{$p['host']}" . (isset($p['port']) ? ":{$p['port']}" : '');
        $caminho = rtrim($p['path'] ?? '', '/');

        $recurso = null;
        foreach (array_unique(["{$base}/.well-known/oauth-protected-resource{$caminho}", "{$base}/.well-known/oauth-protected-resource"]) as $u) {
            $r = $this->get($u);
            if ($r) {
                $recurso = $r;
                break;
            }
        }

        $emissor = rtrim((string) (($recurso['authorization_servers'][0] ?? null) ?: $base), '/');
        $meta = $this->get("{$emissor}/.well-known/oauth-authorization-server")
            ?? $this->get("{$emissor}/.well-known/openid-configuration")
            ?? throw new RuntimeException("Não encontrei os metadados OAuth em {$emissor}. O servidor pode usar apenas token fixo.");

        if (empty($meta['authorization_endpoint']) || empty($meta['token_endpoint'])) {
            throw new RuntimeException('Metadados OAuth incompletos (faltam authorization_endpoint/token_endpoint).');
        }

        return [
            'issuer' => $meta['issuer'] ?? $emissor,
            'authorization_endpoint' => $meta['authorization_endpoint'],
            'token_endpoint' => $meta['token_endpoint'],
            'registration_endpoint' => $meta['registration_endpoint'] ?? null,
            'scopes' => array_values((array) ($recurso['scopes_supported'] ?? $meta['scopes_supported'] ?? [])),
            'recurso' => $recurso['resource'] ?? $urlMcp,
        ];
    }

    /** Monta a URL de login. $clientId vazio => tenta registro dinâmico. */
    public function iniciar(ConexaoMcp $conexao, string $redirectUri, ?string $clientId, ?string $escopo): string
    {
        $meta = $this->descobrir($conexao->url());

        $clientId = trim((string) $clientId) ?: ($conexao->oauth()['client_id'] ?? '');
        if ($clientId === '') {
            $clientId = $this->registrar($meta, $redirectUri)
                ?? throw new RuntimeException('O servidor não oferece registro automático de cliente. Informe o Client ID cadastrado no Brainiac para este sistema.');
        }

        $escopo = trim((string) $escopo) ?: implode(' ', $meta['scopes']);
        $verificador = rtrim(strtr(base64_encode(random_bytes(48)), '+/', '-_'), '=');
        $desafio = rtrim(strtr(base64_encode(hash('sha256', $verificador, true)), '+/', '-_'), '=');
        $estado = Str::random(40);

        Cache::put("mcp_oauth:{$estado}", [
            'conexao_id' => $conexao->id(), 'verificador' => $verificador, 'redirect_uri' => $redirectUri,
            'client_id' => $clientId, 'meta' => $meta, 'escopo' => $escopo,
        ], self::TTL_ESTADO);

        $conexao->definirOauth(array_merge($conexao->oauth() ?? [], ['client_id' => $clientId, 'scope' => $escopo]));
        $this->conexoes->salvar($conexao);

        return $meta['authorization_endpoint'] . (str_contains($meta['authorization_endpoint'], '?') ? '&' : '?') . http_build_query(array_filter([
            'response_type' => 'code',
            'client_id' => $clientId,
            'redirect_uri' => $redirectUri,
            'code_challenge' => $desafio,
            'code_challenge_method' => 'S256',
            'state' => $estado,
            'scope' => $escopo,
            'resource' => $meta['recurso'],
        ]));
    }

    /** Troca o code por tokens e grava na conexão. Devolve o id da conexão. */
    public function concluir(string $estado, string $codigo): int
    {
        $d = Cache::pull("mcp_oauth:{$estado}") ?? throw new RuntimeException('Login expirado ou inválido. Tente conectar novamente.');

        $conexao = $this->conexoes->buscarPorId($d['conexao_id']) ?? throw new RuntimeException('Conexão não encontrada.');
        $tokens = $this->tokens($d['meta']['token_endpoint'], [
            'grant_type' => 'authorization_code', 'code' => $codigo, 'redirect_uri' => $d['redirect_uri'],
            'client_id' => $d['client_id'], 'code_verifier' => $d['verificador'], 'resource' => $d['meta']['recurso'],
        ]);

        $this->guardar($conexao, $tokens, ['client_id' => $d['client_id'], 'scope' => $tokens['scope'] ?? $d['escopo'], 'token_endpoint' => $d['meta']['token_endpoint']]);

        return (int) $conexao->id();
    }

    /** Access token válido (renova com o refresh token se estiver perto de expirar). */
    public function tokenValido(ConexaoMcp $conexao): ?string
    {
        $o = $conexao->oauth();
        if (empty($o['access_token'])) {
            return null;
        }

        $expira = isset($o['expires_at']) ? strtotime($o['expires_at']) : null;
        if ($expira && $expira - 60 <= time()) {
            return $this->renovar($conexao) ?? null;
        }

        return $o['access_token'];
    }

    public function renovar(ConexaoMcp $conexao): ?string
    {
        $o = $conexao->oauth();
        if (empty($o['refresh_token']) || empty($o['token_endpoint']) || empty($o['client_id'])) {
            return null;
        }

        try {
            $tokens = $this->tokens($o['token_endpoint'], [
                'grant_type' => 'refresh_token', 'refresh_token' => $o['refresh_token'], 'client_id' => $o['client_id'],
            ]);
        } catch (RuntimeException) {
            return null; // refresh expirado/revogado: precisa entrar de novo
        }
        $this->guardar($conexao, $tokens);

        return $conexao->oauth()['access_token'];
    }

    public function desconectar(ConexaoMcp $conexao): void
    {
        $o = $conexao->oauth() ?? [];
        unset($o['access_token'], $o['refresh_token'], $o['expires_at']);
        $conexao->definirOauth($o ?: null);
        $this->conexoes->salvar($conexao);
    }

    private function guardar(ConexaoMcp $conexao, array $t, array $extra = []): void
    {
        $o = array_merge($conexao->oauth() ?? [], $extra, [
            'access_token' => $t['access_token'],
            'refresh_token' => $t['refresh_token'] ?? ($conexao->oauth()['refresh_token'] ?? null),
            'expires_at' => isset($t['expires_in']) ? date(DATE_ATOM, time() + (int) $t['expires_in']) : null,
        ]);
        $conexao->definirOauth($o);
        $this->conexoes->salvar($conexao);
    }

    private function tokens(string $endpoint, array $campos): array
    {
        $r = Http::asForm()->acceptJson()->timeout(30)->post($endpoint, $campos);
        $json = $r->json();
        if ($r->failed() || ! is_array($json) || empty($json['access_token'])) {
            $motivo = is_array($json) ? ($json['error_description'] ?? $json['error'] ?? '') : '';
            throw new RuntimeException("O servidor recusou o login (HTTP {$r->status()}) {$motivo}");
        }

        return $json;
    }

    private function registrar(array $meta, string $redirectUri): ?string
    {
        if (empty($meta['registration_endpoint'])) {
            return null;
        }
        $r = Http::acceptJson()->asJson()->timeout(20)->post($meta['registration_endpoint'], [
            'client_name' => 'Plano de Teste', 'redirect_uris' => [$redirectUri], 'grant_types' => ['authorization_code', 'refresh_token'],
            'response_types' => ['code'], 'token_endpoint_auth_method' => 'none',
        ]);

        return $r->successful() ? ($r->json('client_id') ?: null) : null;
    }

    private function get(string $url): ?array
    {
        try {
            $r = Http::acceptJson()->timeout(15)->get($url);
        } catch (\Throwable) {
            return null;
        }
        $json = $r->successful() ? $r->json() : null;

        return is_array($json) ? $json : null;
    }
}
