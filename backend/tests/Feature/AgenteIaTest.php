<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Src\Infrastructure\Persistence\Eloquent\Models\ProvedorIaModel;
use Tests\TestCase;

class AgenteIaTest extends TestCase
{
    use RefreshDatabase;

    private function conexao(string $url = 'https://brainiac.test/mcp', string $token = 'tok-brainiac'): int
    {
        return $this->postJson('/api/mcp/conexoes', ['nome' => 'Brainiac QA', 'url' => $url, 'token' => $token])->json('data.id');
    }

    private function provedor(string $tipo): int
    {
        return $this->postJson('/api/ia/provedores', ['nome' => 'IA', 'tipo' => $tipo, 'modelo' => 'm1', 'api_key' => 'sk-segredo'])
            ->assertCreated()->assertJsonMissingPath('data.api_key')->assertJsonPath('data.possui_chave', true)->json('data.id');
    }

    public function test_claude_usa_o_mcp_e_devolve_casos(): void
    {
        $cid = $this->conexao();
        $pid = $this->provedor('anthropic');
        $this->assertSame('sk-segredo', ProvedorIaModel::find($pid)->api_key);

        Http::fake(['api.anthropic.com/v1/messages' => Http::response(['content' => [
            ['type' => 'mcp_tool_use', 'server_name' => 'brainiac-qa', 'name' => 'brainiac_search'],
            ['type' => 'text', 'text' => "```json\n" . json_encode(['casos' => [['id' => 'K-1', 'titulo' => 'Doação CST 000', 'passos' => ['Emitir'], 'resultado_esperado' => 'Autorizada', 'prioridade' => 'alta']]]) . "\n```"],
        ]])]);

        $r = $this->postJson('/api/ia/consultar', ['provedor_id' => $pid, 'conexao_ids' => [$cid], 'prompt' => 'Busque casos de doação', 'extrair_casos' => true])
            ->assertOk()->assertJsonPath('data.ferramentas.0', 'brainiac-qa.brainiac_search')->assertJsonPath('data.casos.0.titulo', 'Doação CST 000');
        $this->assertSame(1, count($r->json('data.casos')));

        Http::assertSent(function (Request $q) {
            return $q->header('x-api-key')[0] === 'sk-segredo'
                && $q->header('anthropic-beta')[0] === 'mcp-client-2025-11-20'
                && $q['mcp_servers'][0]['url'] === 'https://brainiac.test/mcp'
                && $q['mcp_servers'][0]['authorization_token'] === 'tok-brainiac'
                && $q['tools'][0] === ['type' => 'mcp_toolset', 'mcp_server_name' => 'brainiac-qa']
                && str_contains($q['messages'][0]['content'], 'SOMENTE com JSON');
        });
    }

    public function test_openai_compativel_usa_tool_mcp(): void
    {
        $cid = $this->conexao();
        $pid = $this->provedor('openai');

        Http::fake(['api.openai.com/v1/responses' => Http::response(['output' => [
            ['type' => 'mcp_call', 'server_label' => 'brainiac-qa', 'name' => 'brainiac_read'],
            ['type' => 'message', 'content' => [['type' => 'output_text', 'text' => 'Resumo da NT']]],
        ]])]);

        $this->postJson('/api/ia/consultar', ['provedor_id' => $pid, 'conexao_ids' => [$cid], 'prompt' => 'Resuma'])
            ->assertOk()->assertJsonPath('data.texto', 'Resumo da NT')->assertJsonPath('data.casos', null);

        Http::assertSent(fn (Request $q) => $q['tools'][0]['type'] === 'mcp' && $q['tools'][0]['authorization'] === 'tok-brainiac' && $q['tools'][0]['require_approval'] === 'never');
    }

    public function test_servidor_local_http_nao_e_alcancavel_pela_ia(): void
    {
        $cid = $this->conexao('http://localhost:8000/api/mcp');
        $pid = $this->provedor('anthropic');
        Http::fake();

        $this->postJson('/api/ia/consultar', ['provedor_id' => $pid, 'conexao_ids' => [$cid], 'prompt' => 'x'])
            ->assertStatus(422)->assertJsonFragment(['message' => 'A IA só alcança servidores MCP públicos em HTTPS; "brainiac-qa" usa http://localhost:8000/api/mcp.']);
        Http::assertNothingSent();
    }

    public function test_erro_da_api_vira_mensagem(): void
    {
        $cid = $this->conexao();
        $pid = $this->provedor('anthropic');
        Http::fake(['api.anthropic.com/*' => Http::response(['error' => ['message' => 'invalid x-api-key']], 401)]);

        $this->postJson('/api/ia/consultar', ['provedor_id' => $pid, 'conexao_ids' => [$cid], 'prompt' => 'x'])
            ->assertStatus(422)->assertJsonFragment(['message' => 'A API da Anthropic recusou o pedido (HTTP 401): invalid x-api-key']);
    }
}
