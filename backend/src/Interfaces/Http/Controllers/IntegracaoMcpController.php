<?php

namespace Src\Interfaces\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Src\Application\IntegracaoMcp\UseCases\GerenciarIntegracaoMcp;
use Src\Domain\IntegracaoMcp\Repositories\ConexaoMcpRepositoryInterface;
use Src\Domain\Shared\Exceptions\DomainException;
use Src\Infrastructure\Mcp\OAuthMcp;

class IntegracaoMcpController
{
    public function __construct(
        private readonly GerenciarIntegracaoMcp $mcp,
        private readonly OAuthMcp $oauth,
        private readonly ConexaoMcpRepositoryInterface $conexoes,
    ) {
    }

    /** Passo 1 do login OAuth: devolve a URL de autorização para abrir no navegador. */
    public function oauthIniciar(int $id, Request $request): JsonResponse
    {
        $d = $request->validate(['redirect_uri' => ['required', 'url'], 'client_id' => ['nullable', 'string', 'max:200'], 'escopo' => ['nullable', 'string', 'max:500']]);
        if (! str_ends_with(parse_url($d['redirect_uri'], PHP_URL_PATH) ?? '', '/api/mcp/oauth/callback')) {
            throw new DomainException('redirect_uri inválido.');
        }
        $conexao = $this->conexoes->buscarPorId($id) ?? throw new DomainException('Conexão não encontrada.');

        try {
            $url = $this->oauth->iniciar($conexao, $d['redirect_uri'], $d['client_id'] ?? null, $d['escopo'] ?? null);
        } catch (\RuntimeException $e) {
            throw new DomainException($e->getMessage());
        }

        return response()->json(['data' => ['url' => $url, 'redirect_uri' => $d['redirect_uri']]]);
    }

    /** Passo 2: o servidor OAuth redireciona o navegador para cá com ?code&state. */
    public function oauthCallback(Request $request)
    {
        $erro = $request->query('error') ? (string) ($request->query('error_description') ?: $request->query('error')) : null;
        $id = null;
        if (! $erro) {
            try {
                $id = $this->oauth->concluir((string) $request->query('state'), (string) $request->query('code'));
            } catch (\Throwable $e) {
                $erro = $e->getMessage();
            }
        }

        $ok = $erro === null;
        $mensagem = $ok ? 'Conectado! Você já pode fechar esta janela.' : 'Não foi possível conectar: ' . $erro;
        $payload = json_encode(['tipo' => 'mcp-oauth', 'ok' => $ok, 'mensagem' => $mensagem, 'conexao_id' => $id], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG);

        return response('<!doctype html><meta charset="utf-8"><title>Integração MCP</title>'
            . '<body style="font-family:system-ui;background:#0f0f17;color:#eee;display:grid;place-items:center;height:100vh;margin:0">'
            . '<p style="max-width:480px;text-align:center">' . e($mensagem) . '</p>'
            . "<script>try{window.opener&&window.opener.postMessage({$payload},location.origin)}catch(e){};"
            . ($ok ? 'setTimeout(()=>window.close(),1200)' : '') . '</script>', $ok ? 200 : 400, ['Content-Type' => 'text/html; charset=utf-8']);
    }

    public function oauthDesconectar(int $id): JsonResponse
    {
        $conexao = $this->conexoes->buscarPorId($id) ?? throw new DomainException('Conexão não encontrada.');
        $this->oauth->desconectar($conexao);

        return response()->json(['data' => $this->conexoes->buscarPorId($id)->toArray()]);
    }

    public function index(): JsonResponse
    {
        return response()->json(['data' => $this->mcp->listar()]);
    }

    public function store(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->mcp->salvar(null, $this->validar($request))], 201);
    }

    public function update(int $id, Request $request): JsonResponse
    {
        return response()->json(['data' => $this->mcp->salvar($id, $this->validar($request))]);
    }

    public function destroy(int $id)
    {
        $this->mcp->excluir($id);

        return response()->noContent();
    }

    public function testar(int $id): JsonResponse
    {
        return response()->json(['data' => $this->mcp->testar($id)]);
    }

    public function buscarCasos(int $id, Request $request): JsonResponse
    {
        $request->validate(['ferramenta' => ['nullable', 'string'], 'argumentos' => ['nullable', 'array']]);

        return response()->json(['data' => $this->mcp->buscarCasos(
            $id, $request->input('ferramenta'), $request->has('argumentos') ? (array) $request->input('argumentos') : null,
        )]);
    }

    public function importar(int $id, Request $request): JsonResponse
    {
        $request->validate([
            'casos' => ['required', 'array', 'min:1'],
            'casos.*.titulo' => ['required', 'string', 'max:200'],
            'casos.*.passos' => ['required', 'string'],
            'casos.*.resultado_esperado' => ['required', 'string'],
            'plano_id' => ['nullable', 'integer'],
            'novo_plano' => ['nullable', 'array'],
            'novo_plano.nome' => ['required_without:plano_id', 'string', 'max:150'],
        ]);

        return response()->json(['data' => $this->mcp->importar(
            $id, $request->input('casos'), $request->integer('plano_id') ?: null, $request->input('novo_plano'),
        )], 201);
    }

    private function validar(Request $request): array
    {
        $d = $request->validate([
            'nome' => ['required', 'string', 'max:100'],
            'url' => ['required', 'string', 'max:500'],
            'token' => ['nullable', 'string'],
            'cabecalhos' => ['nullable'],
            'ferramenta_casos' => ['nullable', 'string', 'max:150'],
            'argumentos_padrao' => ['nullable'],
            'ativo' => ['nullable', 'boolean'],
        ]);
        // token ausente no PUT = manter o atual
        if (! $request->exists('token')) {
            unset($d['token']);
        }
        if (! $request->exists('cabecalhos')) {
            unset($d['cabecalhos']);
        }

        return $d;
    }
}
