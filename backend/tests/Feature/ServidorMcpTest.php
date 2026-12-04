<?php

namespace Tests\Feature;

use Database\Seeders\CategoriasDocumentoSeeder;
use Database\Seeders\PadraoBacklogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ServidorMcpTest extends TestCase
{
    use RefreshDatabase;

    private int $id = 0;

    private function rpc(string $metodo, array $params = [], array $headers = [])
    {
        return $this->postJson('/api/mcp', ['jsonrpc' => '2.0', 'id' => ++$this->id, 'method' => $metodo, 'params' => (object) $params], $headers);
    }

    /** Chama uma ferramenta e devolve [resultado estruturado|texto, isError]. */
    private function ferramenta(string $nome, array $args = []): array
    {
        $r = $this->rpc('tools/call', ['name' => $nome, 'arguments' => (object) $args])->assertOk()->json('result');

        return [$r['structuredContent'] ?? $r['content'][0]['text'], $r['isError']];
    }

    public function test_handshake_e_lista_de_ferramentas(): void
    {
        $this->rpc('initialize', ['protocolVersion' => '2025-06-18', 'capabilities' => [], 'clientInfo' => ['name' => 'claude', 'version' => '1']])
            ->assertOk()
            ->assertHeader('Mcp-Session-Id')
            ->assertJsonPath('result.protocolVersion', '2025-06-18')
            ->assertJsonPath('result.serverInfo.name', 'plano-teste');

        // versão desconhecida -> servidor propõe a mais nova que suporta
        $this->rpc('initialize', ['protocolVersion' => '1999-01-01'])->assertJsonPath('result.protocolVersion', '2025-06-18');

        $this->postJson('/api/mcp', ['jsonrpc' => '2.0', 'method' => 'notifications/initialized'])->assertStatus(202);

        $ferramentas = $this->rpc('tools/list')->assertOk()->json('result.tools');
        $nomes = array_column($ferramentas, 'name');
        foreach (['listar_planos', 'obter_plano', 'criar_plano', 'adicionar_casos', 'registrar_execucao', 'obter_regra',
            'criar_regra', 'gerar_plano_da_regra', 'buscar_documentos', 'ler_documento', 'salvar_backlog', 'resumo_qualidade'] as $esperado) {
            $this->assertContains($esperado, $nomes);
        }
        foreach ($ferramentas as $f) {
            $this->assertSame('object', $f['inputSchema']['type'], $f['name']);
            $this->assertFalse($f['annotations']['destructiveHint']);
        }
        $this->assertTrue(collect($ferramentas)->firstWhere('name', 'listar_planos')['annotations']['readOnlyHint']);

        $this->rpc('prompts/list')->assertJsonCount(7, 'result.prompts');
        $this->assertStringContainsString('regra_id=7', $this->rpc('prompts/get', ['name' => 'casos_da_regra', 'arguments' => ['regra_id' => '7']])
            ->json('result.messages.0.content.text'));

        $this->rpc('metodo/inexistente')->assertJsonPath('error.code', -32601);
        $this->rpc('tools/call', ['name' => 'nao_existe'])->assertJsonPath('error.code', -32602);
    }

    public function test_fluxo_qa_completo_pelo_claude(): void
    {
        $this->postJson('/api/modulos', ['nome' => 'PDV']);

        [$plano] = $this->ferramenta('criar_plano', ['nome' => 'Regressão PIX', 'versao' => '3.8']);
        $this->assertSame('rascunho', $plano['status']);

        [$r, $erro] = $this->ferramenta('adicionar_casos', ['plano_id' => $plano['id'], 'casos' => [
            ['titulo' => 'PIX aprovado', 'passos' => "1. Vender\n2. Pagar com PIX", 'resultado_esperado' => 'Venda concluída', 'prioridade' => 'critica', 'modulo' => 'pdv'],
            ['titulo' => 'PIX expirado', 'passos' => '1. Deixar o QR expirar', 'resultado_esperado' => 'Venda cancelada'],
        ]]);
        $this->assertFalse($erro);
        $this->assertSame(2, $r['criados']);

        // transação: um caso inválido não cria nenhum
        [$msg, $erro] = $this->ferramenta('adicionar_casos', ['plano_id' => $plano['id'], 'casos' => [
            ['titulo' => 'Ok', 'passos' => 'a', 'resultado_esperado' => 'b'],
            ['titulo' => 'Módulo errado', 'passos' => 'a', 'resultado_esperado' => 'b', 'modulo' => 'XYZ'],
        ]]);
        $this->assertTrue($erro);
        $this->assertStringContainsString('Módulo "XYZ" não encontrado. Disponíveis: PDV', $msg);

        $casoId = $r['casos'][0]['id'];
        [$msg, $erro] = $this->ferramenta('registrar_execucao', ['caso_id' => $casoId, 'resultado' => 'falhou']);
        $this->assertTrue($erro);
        $this->assertSame('Informe uma observação quando o resultado for "Falhou".', $msg);

        [$exec] = $this->ferramenta('registrar_execucao', ['caso_id' => $casoId, 'resultado' => 'falhou', 'observacao' => 'Timeout no PSP']);
        $this->assertSame('Claude (MCP)', $exec['executado_por']);

        [$caso] = $this->ferramenta('atualizar_caso', ['caso_id' => $casoId, 'prioridade' => 'alta']);
        $this->assertSame('PIX aprovado', $caso['titulo']);
        $this->assertSame('alta', $caso['prioridade']);
        $this->assertNotNull($caso['modulo_id']); // módulo mantido

        [$detalhe] = $this->ferramenta('obter_plano', ['plano_id' => $plano['id']]);
        $this->assertSame('em_execucao', $detalhe['status']);
        $this->assertSame(1, $detalhe['resumo']['falhou']);
        $this->assertCount(2, $detalhe['casos']);

        [$resumo] = $this->ferramenta('resumo_qualidade');
        $this->assertSame(2, $resumo['casos']['total']);
        $this->assertSame('Regressão PIX', $resumo['planos_com_falhas'][0]['nome']);

        [$lista] = $this->ferramenta('listar_planos', ['status' => 'em_execucao']);
        $this->assertCount(1, $lista['itens']);

        [$msg, $erro] = $this->ferramenta('obter_plano', ['plano_id' => 999]);
        $this->assertTrue($erro);
        $this->assertStringContainsString('não encontrado', $msg);

        [$msg, $erro] = $this->ferramenta('criar_plano', []);
        $this->assertTrue($erro);
        $this->assertStringStartsWith('Argumentos inválidos', $msg);
    }

    public function test_regra_cofre_e_backlog(): void
    {
        Storage::fake('local');
        $this->seed([CategoriasDocumentoSeeder::class, PadraoBacklogSeeder::class]);
        $this->postJson('/api/modulos', ['nome' => 'Fiscal']);

        [$regra] = $this->ferramenta('criar_regra', [
            'modulo' => 'FISCAL', 'titulo' => 'CC-e', 'tipo' => 'melhoria',
            'conteudo' => "::: caso [alta] Emitir CC-e\nPassos: emitir\nResultado esperado: evento 110110\n:::",
        ]);
        $this->assertSame(1, $regra['contagem_marcadores']['caso']);

        [$regra] = $this->ferramenta('atualizar_regra', ['regra_id' => $regra['id'], 'conteudo' => $regra['conteudo'] . "\n::: caso Segunda CC-e\nPassos: x\n:::"]);
        $this->assertSame(2, $regra['versao']);

        [$r] = $this->ferramenta('gerar_plano_da_regra', ['regra_id' => $regra['id']]);
        $this->assertSame(2, $r['criados']);

        $doc = $this->post('/api/cofre/documentos', [
            'arquivo' => UploadedFile::fake()->createWithContent('NT 2025.txt', 'Regra de validação 225: CFOP inválido'),
            'categoria_id' => 2, 'modulo_id' => 1,
        ], ['Accept' => 'application/json'])->json('data.id');

        [$docs] = $this->ferramenta('buscar_documentos', ['modulo' => 'fiscal', 'categoria' => 'norma']);
        $this->assertSame($doc, $docs['itens'][0]['id']);
        $this->assertTrue($docs['itens'][0]['pode_ler_texto']);
        $this->assertStringEndsWith("/api/cofre/documentos/{$doc}/download", $docs['itens'][0]['download']);

        [$texto] = $this->ferramenta('ler_documento', ['documento_id' => $doc]);
        $this->assertStringContainsString('CFOP inválido', $texto);

        [$backlog, $erro] = $this->ferramenta('salvar_backlog', [
            'titulo' => 'CC-e', 'orientacoes' => 'MVP', 'modulo' => 'FISCAL', 'regra_ids' => [$regra['id']],
            'epicos' => [['titulo' => 'Correções', 'historias' => [[
                'titulo' => 'Emitir CC-e', 'como_um' => 'faturista', 'quero' => 'corrigir a NF-e', 'para' => 'evitar cancelamento',
                'criterios_aceite' => ['Dado uma NF-e autorizada Quando emito a CC-e Então o evento é homologado'], 'prioridade' => 'Must', 'estimativa' => 3,
            ]]]],
        ]);
        $this->assertFalse($erro);
        $this->assertSame('gerado', $backlog['status']);
        $this->assertSame('Claude (MCP)', $backlog['modelo']);

        [$r] = $this->ferramenta('gerar_plano_do_backlog', ['backlog_id' => $backlog['id']]);
        $this->assertSame(1, $r['criados']);
        [$b] = $this->ferramenta('obter_backlog', ['backlog_id' => $backlog['id']]);
        $this->assertArrayNotHasKey('prompt', $b);
    }

    public function test_token_origem_lote_e_json_invalido(): void
    {
        config(['services.mcp.token' => 'segredo']);
        $this->rpc('ping')->assertStatus(401)->assertHeader('WWW-Authenticate', 'Bearer');
        $this->rpc('ping', [], ['Authorization' => 'Bearer errado'])->assertStatus(401);
        $this->rpc('ping', [], ['Authorization' => 'Bearer segredo'])->assertOk();

        // token na própria URL (conectores que não enviam cabeçalhos)
        $this->postJson('/api/mcp/t/segredo', ['jsonrpc' => '2.0', 'id' => 9, 'method' => 'ping'])->assertOk();
        $this->postJson('/api/mcp/t/errado', ['jsonrpc' => '2.0', 'id' => 9, 'method' => 'ping'])->assertStatus(401);

        config(['services.mcp.token' => '']);
        $this->rpc('ping', [], ['Origin' => 'https://site-malicioso.com'])->assertStatus(403);
        $this->rpc('ping', [], ['Origin' => 'http://localhost:5180'])->assertOk();

        $this->postJson('/api/mcp', [
            ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'ping'],
            ['jsonrpc' => '2.0', 'method' => 'notifications/initialized'],
            ['jsonrpc' => '2.0', 'id' => 2, 'method' => 'tools/list'],
        ])->assertOk()->assertJsonCount(2)->assertJsonPath('1.id', 2);

        $this->call('POST', '/api/mcp', [], [], [], ['CONTENT_TYPE' => 'application/json'], '{quebrado')
            ->assertStatus(400)->assertJsonPath('error.code', -32700);
        $this->get('/api/mcp')->assertStatus(405);
    }

    public function test_releases_flow_e_codigo_pelo_mcp(): void
    {
        $nomes = array_column($this->rpc('tools/list')->json('result.tools'), 'name');
        $novas = ['listar_releases', 'importar_casos_flow', 'obter_release', 'analisar_commit_local', 'registrar_analise_commit', 'registrar_casos_flow',
            'avaliar_criterios_caso_flow', 'alterar_status_caso_flow', 'listar_sincronizacoes_flow', 'marcar_sincronizacao_flow', 'listar_repositorios_codigo',
            'buscar_codigo', 'ler_arquivo_codigo', 'listar_arquivos_codigo', 'git_log_codigo', 'git_show_codigo', 'registrar_consulta_codigo', 'listar_consultas_codigo'];
        foreach ($novas as $n) {
            $this->assertContains($n, $nomes);
        }
        $this->assertCount(26 + 18, $nomes);
        $ferramentas = collect($this->rpc('tools/list')->json('result.tools'));
        foreach (['listar_releases', 'obter_release', 'analisar_commit_local', 'listar_sincronizacoes_flow', 'listar_repositorios_codigo', 'buscar_codigo',
            'ler_arquivo_codigo', 'listar_arquivos_codigo', 'git_log_codigo', 'git_show_codigo', 'listar_consultas_codigo'] as $leitura) {
            $this->assertTrue($ferramentas->firstWhere('name', $leitura)['annotations']['readOnlyHint'], $leitura);
        }
        foreach (['importar_casos_flow', 'registrar_casos_flow', 'alterar_status_caso_flow', 'marcar_sincronizacao_flow', 'registrar_consulta_codigo'] as $escrita) {
            $this->assertFalse($ferramentas->firstWhere('name', $escrita)['annotations']['readOnlyHint'], $escrita);
        }

        $prompts = array_column($this->rpc('prompts/list')->json('result.prompts'), 'name');
        $this->assertContains('planejar_release', $prompts);
        $this->assertContains('fechar_release', $prompts);
        $texto = $this->rpc('prompts/get', ['name' => 'planejar_release', 'arguments' => ['versao' => '3.07.02']])->json('result.messages.0.content.text');
        $this->assertStringContainsString('3.07.02', $texto);
        $this->assertStringContainsString('importar_casos_flow', $texto);
        $this->assertStringContainsString('softflow_buscar_casos', $texto);
        $this->assertStringContainsString('SOFTCOMSHOP', $texto);
        $this->assertStringContainsString('3.07.02', $this->rpc('prompts/get', ['name' => 'fechar_release', 'arguments' => ['versao' => '3.07.02']])->json('result.messages.0.content.text'));
        $this->assertStringContainsString('NÃO fala com o Flow', $this->rpc('initialize')->json('result.instructions'));

        // importação idempotente: 1 release, 1 plano, os mesmos casos
        $payload = ['versao' => '3.07.02', 'casos' => [['numero' => 104916, 'resumo' => 'DANFE', 'status_flow' => 'Aguardando Teste']]];
        [$a] = $this->ferramenta('importar_casos_flow', $payload);
        [$b] = $this->ferramenta('importar_casos_flow', $payload);
        $this->assertSame(1, $a['casos_criados']);
        $this->assertSame(0, $b['casos_criados']);
        $this->assertSame($a['plano_id'], $b['plano_id']);
        $this->assertDatabaseCount('releases', 1);
        $this->assertDatabaseCount('casos_flow', 1);

        [$lista] = $this->ferramenta('listar_releases', ['tipo' => 'hotfix']);
        $this->assertSame($a['plano_id'], $lista['itens'][0]['plano_id']);
        [$rel] = $this->ferramenta('obter_release', ['versao' => '03.07.02']);
        $this->assertSame('hotfix', $rel['release']['tipo']);
        [$msg, $erro] = $this->ferramenta('obter_release');
        $this->assertTrue($erro);
        [, $erro] = $this->ferramenta('obter_release', ['versao' => '9.99.99']);
        $this->assertTrue($erro);

        // validação de argumentos
        [$msg, $erro] = $this->ferramenta('importar_casos_flow', ['versao' => '3.07.02', 'casos' => [['numero' => 1]]]);
        $this->assertTrue($erro);
        $this->assertStringContainsString('Argumentos inválidos', $msg);
        [, $erro] = $this->ferramenta('alterar_status_caso_flow', ['caso' => 104916, 'status_qa' => 'pendente']);
        $this->assertTrue($erro);

        // status -> outbox -> marcar
        $this->ferramenta('registrar_casos_flow', ['caso' => 104916, 'criterios_aceite' => ['DANFE ok'],
            'casos' => [['titulo' => 'Emite', 'passos' => '1. a', 'resultado_esperado' => 'ok', 'criterios' => ['CA-01']]]]);
        [$s, $erro] = $this->ferramenta('alterar_status_caso_flow', ['caso' => 104916, 'status_qa' => 'reprovado', 'comentario' => 'Falhou no CST']);
        $this->assertFalse($erro);
        $this->assertSame('Retorno', $s['sincronizacao']['status_flow_destino']);
        $this->assertStringContainsString('Falhou no CST', $s['anotacao']);
        [$pend] = $this->ferramenta('listar_sincronizacoes_flow');
        $this->assertCount(1, $pend['itens']);
        $this->assertSame($s['sincronizacao']['id'], $pend['itens'][0]['id']);
        [$m, $erro] = $this->ferramenta('marcar_sincronizacao_flow', ['id' => $s['sincronizacao']['id'], 'resultado' => 'sincronizado']);
        $this->assertFalse($erro);
        $this->assertSame('sincronizado', $m['situacao']);
        $this->assertSame('ia', $m['sincronizado_por']);
        [$pend] = $this->ferramenta('listar_sincronizacoes_flow');
        $this->assertSame([], $pend['itens'] ?? []);
        $this->assertSame('Retorno', \DB::table('casos_flow')->where('numero', 104916)->value('status_flow'));

        // código: traversal vira isError
        [, $erro] = $this->ferramenta('ler_arquivo_codigo', ['repositorio' => 'softcomshop', 'caminho' => '../../etc/passwd']);
        $this->assertTrue($erro);
    }
}
