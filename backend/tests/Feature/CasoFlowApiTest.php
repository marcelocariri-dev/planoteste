<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\ChamaFerramentasMcp;
use Tests\TestCase;

class CasoFlowApiTest extends TestCase
{
    use RefreshDatabase;
    use ChamaFerramentasMcp;

    private int $planoId;
    private int $casoFlowId;

    protected function setUp(): void
    {
        parent::setUp();
        $r = $this->importarVersao();
        $this->planoId = $r['plano_id'];
        $this->registrarCasosDoCaso();
        $this->casoFlowId = (int) \DB::table('casos_flow')->where('numero', 104916)->value('id');
    }

    public function test_lista_casos_do_flow_enriquecidos(): void
    {
        $lista = $this->getJson("/api/planos/{$this->planoId}/casos-flow")->assertOk()->assertJsonCount(2, 'data')->json('data');
        $c = collect($lista)->firstWhere('numero', 104916);
        $this->assertSame('Aguardando Teste', $c['status_flow']);
        $this->assertSame(3, $c['status_flow_id']);
        $this->assertSame('pendente', $c['status_qa']);
        $this->assertSame('sincronizado', $c['status_sincronizacao']);
        $this->assertFalse($c['pendente_no_flow']);
        $this->assertSame('https://softflow.hostsoftcom.cloud/casos/104916', $c['url']);
        $this->assertSame(['CA-01', 'CA-02'], array_column($c['criterios_aceite'], 'codigo'));
        $this->assertSame('DANFE sem o CST correto', $c['analise']);
        $this->assertSame(3, $c['casos_teste']);
        $this->assertSame('pendente', $c['veredito']['valor']);
        $this->getJson('/api/planos/9999/casos-flow')->assertNotFound();
    }

    public function test_registrar_casos_e_idempotente_e_valida_criterios(): void
    {
        $this->assertDatabaseCount('casos_teste', 3);
        $r = $this->registrarCasosDoCaso();
        $this->assertSame(0, $r['casos_criados']);
        $this->assertSame(3, $r['casos_ignorados']);
        $this->assertDatabaseCount('casos_teste', 3);
        $this->assertSame(2, count($r['caso_flow']['criterios_aceite']));
        $this->assertStringContainsString('analise de commit', \Illuminate\Support\Str::ascii(implode(' ', $r['avisos'])));

        [$msg, $erro] = $this->ferramenta('registrar_casos_flow', ['caso' => 104916, 'criterios_aceite' => ['x'],
            'casos' => [['titulo' => 'A', 'passos' => '1', 'resultado_esperado' => 'ok', 'criterios' => ['CA-77']]]]);
        $this->assertTrue($erro);
        $this->assertStringContainsString('CA-77', $msg);

        [$msg, $erro] = $this->ferramenta('registrar_casos_flow', ['caso' => 999999, 'criterios_aceite' => ['x'],
            'casos' => [['titulo' => 'A', 'passos' => '1', 'resultado_esperado' => 'ok']]]);
        $this->assertTrue($erro);
        $this->assertStringContainsString('#999999', $msg);

        $linha = \DB::table('casos_teste')->where('numero', 'CT-01')->first();
        $this->assertSame('flow', $linha->origem);
        $this->assertSame('flow:3.07.02:104916:CT-01', $linha->referencia);
        $this->assertSame($this->casoFlowId, (int) $linha->caso_flow_id);
        $this->assertSame('caso_de_uso', $linha->tecnica);
    }

    public function test_avalia_criterios_do_caso(): void
    {
        $r = $this->putJson("/api/casos-flow/{$this->casoFlowId}/criterios", ['avaliacoes' => [['codigo' => 'ca-1', 'atendido' => true, 'evidencia' => 'ok']]])
            ->assertOk()->json('data');
        $this->assertSame('atendido', $r['criterios_aceite'][0]['status']);
        $this->assertSame('Painel web', $r['criterios_aceite'][0]['avaliado_por']);
        $this->assertSame(1, $r['criterios_resumo']['atendidos']);
        $this->putJson("/api/casos-flow/{$this->casoFlowId}/criterios", ['avaliacoes' => [['codigo' => 'CA-09', 'atendido' => true]]])->assertStatus(422);

        [$r, $erro] = $this->ferramenta('avaliar_criterios_caso_flow', ['caso' => 104916, 'avaliacoes' => [['codigo' => 'CA-02', 'atendido' => false, 'evidencia' => 'log com erro']]]);
        $this->assertFalse($erro);
        $this->assertSame('nao_atendido', $r['criterios_aceite'][1]['status']);
        $this->assertSame('Claude (MCP)', $r['criterios_aceite'][1]['avaliado_por']);
    }

    public function test_mudar_status_cria_pendencia_no_flow_com_anotacao_pronta(): void
    {
        $this->putJson("/api/casos-flow/{$this->casoFlowId}/criterios", ['avaliacoes' => [['codigo' => 'CA-01', 'atendido' => true, 'evidencia' => 'ok'], ['codigo' => 'CA-02', 'atendido' => true]]])->assertOk();
        $casos = $this->getJson("/api/planos/{$this->planoId}")->json('data.casos');
        $this->postJson("/api/casos/{$casos[0]['id']}/execucoes", ['resultado' => 'passou', 'evidencia' => 'https://rel/1'])->assertCreated();

        $r = $this->putJson("/api/casos-flow/{$this->casoFlowId}/status", ['status_qa' => 'aprovado', 'comentario' => 'Tudo certo', 'por' => 'Maria'])
            ->assertOk()
            ->assertJsonPath('data.caso_flow.status_qa', 'aprovado')
            ->assertJsonPath('data.caso_flow.status_sincronizacao', 'pendente')
            ->assertJsonPath('data.caso_flow.status_qa_por', 'Maria')
            ->assertJsonPath('data.caso_flow.status_flow', 'Aguardando Teste') // o Flow só muda quando um humano aplicar
            ->assertJsonPath('data.sincronizacao.situacao', 'pendente')
            ->assertJsonPath('data.sincronizacao.status_flow_destino', 'Concluido')
            ->assertJsonPath('data.sincronizacao.status_flow_destino_id', 9)
            ->assertJsonPath('data.sincronizacao.tentativas', 0)
            ->assertJsonPath('data.reaproveitada', false)
            ->json('data');
        $a = $r['anotacao'];
        $this->assertStringContainsString('[QA - Plano de Teste] Caso #104916 – Release 3.07.02', $a);
        $this->assertStringContainsString('Resultado: APROVADO', $a);
        $this->assertStringContainsString('Status sugerido no Flow: Concluido', $a);
        $this->assertStringContainsString('Critérios: CA-01 atendido; CA-02 atendido', $a);
        $this->assertStringContainsString('Casos de teste: 1 executados (1 passou, 0 falhou, 0 bloqueado) de 3', $a);
        $this->assertStringContainsString('https://rel/1', $a);
        $this->assertStringContainsString('Comentário: Tudo certo', $a);
        $this->assertStringContainsString('Avaliado por: Maria', $a);
        $this->assertStringContainsString("/planos/{$this->planoId}", $a);
        $this->assertStringContainsString('aplique manualmente', $r['sincronizacao']['ultimo_erro']);

        // repetir a mesma alteração é idempotente
        $this->putJson("/api/casos-flow/{$this->casoFlowId}/status", ['status_qa' => 'aprovado', 'comentario' => 'Tudo certo', 'por' => 'Maria'])
            ->assertOk()->assertJsonPath('data.reaproveitada', true)->assertJsonPath('data.sincronizacao.id', $r['sincronizacao']['id']);
        $this->assertDatabaseCount('sincronizacoes_flow', 1);
        $this->assertSame('em_teste', \DB::table('releases')->value('status'));

        $lista = collect($this->getJson("/api/planos/{$this->planoId}/casos-flow")->json('data'))->firstWhere('numero', 104916);
        $this->assertTrue($lista['pendente_no_flow']);
        $this->assertSame([$r['sincronizacao']['id']], $lista['sincronizacoes_abertas']);
    }

    public function test_so_a_ultima_pendencia_vale_e_marcar_aplicado_atualiza_o_flow(): void
    {
        $primeira = $this->putJson("/api/casos-flow/{$this->casoFlowId}/status", ['status_qa' => 'aprovado'])->json('data.sincronizacao');
        $segunda = $this->putJson("/api/casos-flow/{$this->casoFlowId}/status", ['status_qa' => 'reprovado', 'comentario' => 'Defeito'])
            ->assertJsonPath('data.sincronizacao.status_flow_destino', 'Retorno')->assertJsonPath('data.sincronizacao.status_flow_destino_id', 4)->json('data.sincronizacao');

        $this->getJson('/api/flow/sincronizacoes?situacao=descartado')->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $primeira['id']);
        $this->getJson('/api/flow/sincronizacoes?situacao=pendente')->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $segunda['id'])
            ->assertJsonPath('data.0.url', 'https://softflow.hostsoftcom.cloud/casos/104916');
        $this->getJson("/api/flow/sincronizacoes?plano_id={$this->planoId}&situacao=abertas")->assertJsonCount(1, 'data');
        $this->getJson('/api/flow/sincronizacoes?situacao=xxx')->assertStatus(422);

        // processar com o writer manual: continua pendente, sem contar tentativa
        $p = $this->postJson('/api/flow/sincronizacoes/processar', [])->assertOk()->assertJsonPath('data.escrita_disponivel', false)->assertJsonPath('data.pendentes', 1)->json('data');
        $this->assertSame(0, $p['itens'][0]['tentativas']);

        $this->postJson("/api/flow/sincronizacoes/{$segunda['id']}/marcar", ['resultado' => 'manual', 'por' => 'Maria'])->assertOk()
            ->assertJsonPath('data.situacao', 'manual')->assertJsonPath('data.sincronizado_por', 'Maria')->assertJsonPath('data.ultimo_erro', null);
        $caso = \DB::table('casos_flow')->find($this->casoFlowId);
        $this->assertSame('Retorno', $caso->status_flow);
        $this->assertSame(4, (int) $caso->status_flow_id);
        $this->assertSame('sincronizado', $caso->status_sincronizacao);
        $this->assertSame('reprovado', $caso->status_qa);

        // já encerrada: não aceita outra marcação
        $this->postJson("/api/flow/sincronizacoes/{$segunda['id']}/marcar", ['resultado' => 'descartado'])->assertStatus(422);
        $this->postJson('/api/flow/sincronizacoes/9999/marcar', ['resultado' => 'manual'])->assertNotFound();
        $this->putJson("/api/casos-flow/{$this->casoFlowId}/status", ['status_qa' => 'pendente'])->assertStatus(422);
    }

    public function test_mapa_de_status_e_configuravel_e_em_teste_so_anota(): void
    {
        config(['flow.mapa_status_qa.bloqueado' => 'Suspenso']);
        $this->putJson("/api/casos-flow/{$this->casoFlowId}/status", ['status_qa' => 'bloqueado'])
            ->assertJsonPath('data.sincronizacao.status_flow_destino', 'Suspenso')->assertJsonPath('data.sincronizacao.status_flow_destino_id', 10);

        $r = $this->putJson("/api/casos-flow/{$this->casoFlowId}/status", ['status_qa' => 'em_teste'])->assertOk()->json('data');
        $this->assertNull($r['sincronizacao']['status_flow_destino']);
        $this->assertSame('anotar', $r['sincronizacao']['operacao']);
        $this->assertStringContainsString('sem alteração de status', $r['anotacao']);
    }

    public function test_descartar_a_unica_pendencia_encerra_a_pendencia_do_caso(): void
    {
        $s = $this->putJson("/api/casos-flow/{$this->casoFlowId}/status", ['status_qa' => 'aprovado'])->json('data.sincronizacao');
        $this->postJson("/api/flow/sincronizacoes/{$s['id']}/marcar", ['resultado' => 'erro', 'detalhe' => 'falha'])->assertOk()->assertJsonPath('data.tentativas', 1);
        $this->assertSame('erro', \DB::table('casos_flow')->find($this->casoFlowId)->status_sincronizacao);
        $this->postJson("/api/flow/sincronizacoes/{$s['id']}/marcar", ['resultado' => 'descartado'])->assertOk();
        $this->assertSame('sincronizado', \DB::table('casos_flow')->find($this->casoFlowId)->status_sincronizacao);
    }

    public function test_plano_concluido_nao_aceita_mudanca_de_status(): void
    {
        $this->postJson("/api/planos/{$this->planoId}/concluir")->assertOk();
        $this->putJson("/api/casos-flow/{$this->casoFlowId}/status", ['status_qa' => 'aprovado'])->assertStatus(422);
    }
}
