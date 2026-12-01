<?php

namespace Src\Interfaces\Mcp;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Str;

/**
 * Transporte MCP "Streamable HTTP" (modo sem estado, respostas JSON).
 *   POST   /api/mcp  -> mensagem (ou lote) JSON-RPC
 *   GET    /api/mcp  -> 405 (o servidor não envia eventos por SSE)
 *   DELETE /api/mcp  -> encerra a sessão (nada a liberar)
 * O mesmo endpoint existe em /api/mcp/t/{token} (token na URL) para clientes que não permitem cabeçalhos, como o claude.ai.
 */
class McpController
{
    public function __construct(private readonly ServidorMcp $servidor)
    {
    }

    public function post(Request $request): JsonResponse|Response
    {
        if ($recusa = $this->recusar($request)) {
            return $recusa;
        }

        $corpo = json_decode($request->getContent(), true);
        if ($corpo === null) {
            return response()->json(['jsonrpc' => '2.0', 'id' => null, 'error' => ['code' => -32700, 'message' => 'JSON inválido.']], 400);
        }

        $lote = is_array($corpo) && array_is_list($corpo);
        $respostas = array_values(array_filter(array_map(fn ($m) => $this->servidor->processar($m), $lote ? $corpo : [$corpo])));

        if ($respostas === []) {
            return response()->noContent(202); // só notificações
        }

        $resposta = response()->json($lote ? $respostas : $respostas[0], 200, [], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        $inicializou = collect($lote ? $corpo : [$corpo])->contains(fn ($m) => ($m['method'] ?? null) === 'initialize');
        if ($inicializou) {
            $resposta->headers->set('Mcp-Session-Id', (string) Str::uuid());
        }

        return $resposta;
    }

    public function get(): Response
    {
        return response('', 405, ['Allow' => 'POST, DELETE']);
    }

    public function delete(Request $request): Response
    {
        return $this->recusar($request) ?? response()->noContent(200);
    }

    private function recusar(Request $request): ?JsonResponse
    {
        // evita que páginas de outros sites no navegador chamem o servidor (DNS rebinding)
        $origem = $request->headers->get('Origin');
        if ($origem && ! $this->origemPermitida($origem)) {
            return response()->json(['error' => 'Origem não permitida.'], 403);
        }

        $token = (string) config('services.mcp.token');
        // token no cabeçalho (Bearer) ou na própria URL (/api/mcp/t/{token}), para conectores que não enviam cabeçalhos
        $fornecido = (string) ($request->bearerToken() ?: $request->route('token'));
        if ($token !== '' && ! hash_equals($token, $fornecido)) {
            return response()->json(['jsonrpc' => '2.0', 'id' => null, 'error' => ['code' => -32001, 'message' => 'Token MCP inválido ou ausente.']], 401)
                ->header('WWW-Authenticate', 'Bearer');
        }

        return null;
    }

    private function origemPermitida(string $origem): bool
    {
        $host = parse_url($origem, PHP_URL_HOST);
        $permitidas = array_filter(array_map('trim', explode(',', (string) config('services.mcp.origens'))));

        return in_array($host, ['localhost', '127.0.0.1', '::1', '[::1]'], true) || in_array($origem, $permitidas, true);
    }
}
