<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Src\Infrastructure\Persistence\Eloquent\Models\ConexaoMcpModel;
use Tests\TestCase;

class OAuthMcpTest extends TestCase
{
    use RefreshDatabase;

    private const MCP = 'https://brainiac.test/mcp';
    private const CALLBACK = 'http://localhost:5180/api/mcp/oauth/callback';

    private function fakeBrainiac(): void
    {
        Http::fake([
            'brainiac.test/.well-known/oauth-protected-resource*' => Http::response([
                'resource' => self::MCP, 'authorization_servers' => ['https://brainiac.test'], 'scopes_supported' => ['knowledge:read', 'knowledge:propose'],
            ]),
            'brainiac.test/.well-known/oauth-authorization-server' => Http::response([
                'issuer' => 'https://brainiac.test', 'authorization_endpoint' => 'https://brainiac.test/oauth/authorize',
                'token_endpoint' => 'https://brainiac.test/oauth/token', 'code_challenge_methods_supported' => ['S256'],
            ]),
            'brainiac.test/oauth/token' => fn (Request $r) => Http::response([
                'access_token' => 'at-' . ($r['grant_type'] === 'refresh_token' ? 'novo' : '1'), 'refresh_token' => 'rt-1', 'expires_in' => 3600, 'token_type' => 'Bearer', 'scope' => 'knowledge:read',
            ]),
            self::MCP => function (Request $r) {
                if (! str_starts_with($r->header('Authorization')[0] ?? '', 'Bearer at-')) {
                    return Http::response(['error' => 'unauthorized'], 401);
                }
                $b = json_decode($r->body(), true);

                return match ($b['method'] ?? '') {
                    'initialize' => Http::response(['jsonrpc' => '2.0', 'id' => $b['id'], 'result' => ['protocolVersion' => '2025-06-18', 'serverInfo' => ['name' => 'brainiac', 'version' => '1']]]),
                    'tools/list' => Http::response(['jsonrpc' => '2.0', 'id' => $b['id'], 'result' => ['tools' => [['name' => 'buscar', 'inputSchema' => ['type' => 'object']]]]]),
                    default => Http::response('', 202),
                };
            },
        ]);
    }

    public function test_sem_login_da_401_com_dica_de_oauth(): void
    {
        $this->fakeBrainiac();
        $id = $this->postJson('/api/mcp/conexoes', ['nome' => 'Brainiac', 'url' => self::MCP])->json('data.id');

        $this->postJson("/api/mcp/conexoes/{$id}/testar")->assertStatus(422)->assertJsonFragment(['message' => 'Falha ao conectar no servidor MCP: acesso negado (HTTP 401). O servidor exige autenticação: informe um token ou use "Entrar com login (OAuth)" na conexão.']);
    }

    public function test_fluxo_oauth_pkce_completo_e_uso_do_token(): void
    {
        $this->fakeBrainiac();
        $id = $this->postJson('/api/mcp/conexoes', ['nome' => 'Brainiac', 'url' => self::MCP])->json('data.id');

        $url = $this->postJson("/api/mcp/conexoes/{$id}/oauth/iniciar", ['redirect_uri' => self::CALLBACK, 'client_id' => 'plano-teste'])
            ->assertOk()->json('data.url');

        parse_str(parse_url($url, PHP_URL_QUERY), $q);
        $this->assertStringStartsWith('https://brainiac.test/oauth/authorize?', $url);
        $this->assertSame('S256', $q['code_challenge_method']);
        $this->assertSame('plano-teste', $q['client_id']);
        $this->assertSame(self::CALLBACK, $q['redirect_uri']);
        $this->assertSame('knowledge:read knowledge:propose', $q['scope']);
        $this->assertSame(self::MCP, $q['resource']);

        // o servidor OAuth devolve o navegador para o callback
        $this->get('/api/mcp/oauth/callback?code=abc&state=' . $q['state'])->assertOk()->assertSee('Conectado');
        Http::assertSent(fn (Request $r) => $r->url() === 'https://brainiac.test/oauth/token' && $r['code'] === 'abc' && strlen($r['code_verifier']) >= 43);

        $m = ConexaoMcpModel::find($id);
        $this->assertSame('at-1', $m->oauth['access_token']);
        $this->getJson('/api/mcp/conexoes')->assertJsonPath('data.0.oauth.conectado', true)->assertJsonMissingPath('data.0.oauth.access_token');

        $this->postJson("/api/mcp/conexoes/{$id}/testar")->assertOk()->assertJsonPath('data.ferramentas.0.nome', 'buscar');

        // state é de uso único
        $this->get('/api/mcp/oauth/callback?code=abc&state=' . $q['state'])->assertStatus(400);

        // token expirado -> renova com o refresh token
        $m->oauth = array_merge($m->oauth, ['expires_at' => date(DATE_ATOM, time() - 10)]);
        $m->save();
        $this->postJson("/api/mcp/conexoes/{$id}/testar")->assertOk();
        $this->assertSame('at-novo', ConexaoMcpModel::find($id)->oauth['access_token']);

        $this->deleteJson("/api/mcp/conexoes/{$id}/oauth")->assertOk()->assertJsonPath('data.oauth.conectado', false);
    }

    public function test_sem_client_id_e_sem_registro_dinamico_pede_client_id(): void
    {
        $this->fakeBrainiac();
        $id = $this->postJson('/api/mcp/conexoes', ['nome' => 'Brainiac', 'url' => self::MCP])->json('data.id');

        $this->postJson("/api/mcp/conexoes/{$id}/oauth/iniciar", ['redirect_uri' => self::CALLBACK])
            ->assertStatus(422)->assertJsonFragment(['message' => 'O servidor não oferece registro automático de cliente. Informe o Client ID cadastrado no Brainiac para este sistema.']);
    }
}
