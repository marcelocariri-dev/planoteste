<?php

namespace Src\Infrastructure\IA;

use Illuminate\Support\Facades\Http;
use RuntimeException;
use Src\Infrastructure\Persistence\Eloquent\Models\ProvedorIaModel;

/**
 * Pede a uma IA (Claude ou compatível com a Responses API da OpenAI) que use servidores MCP remotos
 * para responder. A IA é quem conecta no MCP (precisa de URL pública HTTPS); o sistema só repassa o acesso.
 */
final class ClienteIaComMcp
{
    public const BETA_ANTHROPIC = 'mcp-client-2025-11-20';

    /**
     * @param  array<int, array{nome: string, url: string, token: ?string}>  $servidores
     * @return array{texto: string, ferramentas: string[]}
     */
    public function consultar(ProvedorIaModel $p, array $servidores, string $prompt): array
    {
        foreach ($servidores as $s) {
            if (! str_starts_with($s['url'], 'https://')) {
                throw new RuntimeException("A IA só alcança servidores MCP públicos em HTTPS; \"{$s['nome']}\" usa {$s['url']}.");
            }
        }

        return match ($p->tipo) {
            'anthropic' => $this->anthropic($p, $servidores, $prompt),
            'openai' => $this->openai($p, $servidores, $prompt),
            default => throw new RuntimeException("Tipo de provedor desconhecido: {$p->tipo}"),
        };
    }

    private function anthropic(ProvedorIaModel $p, array $servidores, string $prompt): array
    {
        $r = Http::withHeaders([
            'x-api-key' => $p->api_key, 'anthropic-version' => '2023-06-01', 'anthropic-beta' => self::BETA_ANTHROPIC,
        ])->asJson()->timeout(180)->post(rtrim($p->base_url ?: 'https://api.anthropic.com', '/') . '/v1/messages', [
            'model' => $p->modelo,
            'max_tokens' => 8000,
            'messages' => [['role' => 'user', 'content' => $prompt]],
            'mcp_servers' => array_map(fn ($s) => array_filter([
                'type' => 'url', 'url' => $s['url'], 'name' => $s['nome'], 'authorization_token' => $s['token'],
            ]), $servidores),
            'tools' => array_map(fn ($s) => ['type' => 'mcp_toolset', 'mcp_server_name' => $s['nome']], $servidores),
        ]);

        $json = $r->json();
        if ($r->failed() || ! is_array($json)) {
            throw new RuntimeException('A API da Anthropic recusou o pedido (HTTP ' . $r->status() . '): ' . ($json['error']['message'] ?? mb_substr($r->body(), 0, 300)));
        }

        $texto = [];
        $ferramentas = [];
        foreach ($json['content'] ?? [] as $bloco) {
            match ($bloco['type'] ?? '') {
                'text' => $texto[] = (string) $bloco['text'],
                'mcp_tool_use' => $ferramentas[] = ($bloco['server_name'] ?? '?') . '.' . ($bloco['name'] ?? '?'),
                default => null,
            };
        }

        return ['texto' => trim(implode("\n", $texto)), 'ferramentas' => $ferramentas];
    }

    private function openai(ProvedorIaModel $p, array $servidores, string $prompt): array
    {
        $r = Http::withToken($p->api_key)->asJson()->timeout(180)->post(rtrim($p->base_url ?: 'https://api.openai.com', '/') . '/v1/responses', [
            'model' => $p->modelo,
            'input' => $prompt,
            'tools' => array_map(fn ($s) => array_filter([
                'type' => 'mcp', 'server_label' => $s['nome'], 'server_url' => $s['url'], 'authorization' => $s['token'], 'require_approval' => 'never',
            ]), $servidores),
        ]);

        $json = $r->json();
        if ($r->failed() || ! is_array($json)) {
            throw new RuntimeException('A API recusou o pedido (HTTP ' . $r->status() . '): ' . ($json['error']['message'] ?? mb_substr($r->body(), 0, 300)));
        }

        $texto = [];
        $ferramentas = [];
        foreach ($json['output'] ?? [] as $item) {
            if (($item['type'] ?? '') === 'message') {
                foreach ($item['content'] ?? [] as $c) {
                    if (($c['type'] ?? '') === 'output_text') {
                        $texto[] = (string) $c['text'];
                    }
                }
            } elseif (($item['type'] ?? '') === 'mcp_call') {
                $ferramentas[] = ($item['server_label'] ?? '?') . '.' . ($item['name'] ?? '?');
            }
        }

        return ['texto' => trim(implode("\n", $texto) ?: (string) ($json['output_text'] ?? '')), 'ferramentas' => $ferramentas];
    }
}
