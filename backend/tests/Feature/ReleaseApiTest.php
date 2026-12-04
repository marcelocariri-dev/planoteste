<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\ChamaFerramentasMcp;
use Tests\TestCase;

class ReleaseApiTest extends TestCase
{
    use RefreshDatabase;
    use ChamaFerramentasMcp;

    private function payload(string $versao = '3.07.02'): array
    {
        return [
            'versao' => $versao,
            'flow_versao_id' => 4753,
            'data_prevista' => '2026-12-10',
            'casos' => [
                ['numero' => 104916, 'resumo' => 'Atualizando DANFE', 'status_flow' => 'Aguardando Teste', 'dev' => 'Vitorino', 'aberto_em' => '03/12/2026', 'tipo' => 'CASO'],
                ['numero' => 104981, 'resumo' => 'Abrir PDV: erro 401', 'status_flow' => 'Aguardando Teste'],
            ],
        ];
    }

    public function test_importacao_cria_release_hotfix_plano_e_casos_e_e_idempotente(): void
    {
        $r = $this->postJson('/api/releases/importar', $this->payload())->assertOk()
            ->assertJsonPath('data.release.tipo', 'hotfix')
            ->assertJsonPath('data.release.versao', '3.07.02')
            ->assertJsonPath('data.release.branch', 'hotfix/03.07.02')
            ->assertJsonPath('data.casos_criados', 2)
            ->assertJsonPath('data.casos_atualizados', 0)
            ->json('data');

        $segunda = $this->postJson('/api/releases/importar', $this->payload('03.07.02'))->assertOk()
            ->assertJsonPath('data.casos_criados', 0)->assertJsonPath('data.casos_atualizados', 2)->json('data');
        $this->assertSame($r['plano_id'], $segunda['plano_id']);
        $this->assertSame($r['release']['id'], $segunda['release']['id']);

        $this->assertDatabaseCount('releases', 1);
        $this->assertDatabaseCount('casos_flow', 2);
        $this->assertSame(1, \DB::table('planos_teste')->where('tipo', 'release')->count());

        $plano = $this->getJson("/api/planos/{$r['plano_id']}")->assertOk()
            ->assertJsonPath('data.tipo', 'release')
            ->assertJsonPath('data.nome', 'Hotfix 3.07.02')
            ->assertJsonPath('data.release_id', $r['release']['id'])
            ->assertJsonPath('data.meta_aprovacao', 100)
            ->assertJsonPath('data.meta_execucao', 100)
            ->assertJsonCount(5, 'data.criterios_entrada')
            ->assertJsonCount(7, 'data.criterios_saida')
            ->assertJsonCount(2, 'data.casos_flow')
            ->assertJsonPath('data.release.versao', '3.07.02')
            ->json('data');
        $this->assertStringContainsString('Ambiente indisponível', $plano['criterios_suspensao']);
    }

    public function test_release_normal_tem_meta_de_aprovacao_95_e_pseudo_versao_e_outro(): void
    {
        $this->postJson('/api/releases/importar', $this->payload('3.08.00'))->assertJsonPath('data.release.tipo', 'release');
        $this->postJson('/api/releases/importar', $this->payload('BUG'))->assertJsonPath('data.release.tipo', 'outro');

        $planoId = \DB::table('planos_teste')->where('versao', '3.08.00')->value('id');
        $this->getJson("/api/planos/{$planoId}")->assertJsonPath('data.meta_aprovacao', 95)->assertJsonPath('data.nome', 'Release 3.08.00');

        $this->getJson('/api/releases?tipo=outro')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.versao', 'BUG');
        $this->getJson('/api/releases')->assertJsonCount(2, 'data');
        $this->getJson('/api/releases?status=liberada')->assertJsonCount(0, 'data');
    }

    public function test_validacoes_da_importacao(): void
    {
        $this->postJson('/api/releases/importar', ['versao' => '3.07.02', 'casos' => []])->assertStatus(422);
        $this->postJson('/api/releases/importar', ['versao' => '3.07.02', 'casos' => [['numero' => 1, 'resumo' => 'x']]])->assertStatus(422);
        $repetido = $this->payload();
        $repetido['casos'][1]['numero'] = 104916;
        $this->postJson('/api/releases/importar', $repetido)->assertStatus(422)->assertJsonPath('message', 'Caso #104916 aparece repetido na lista.');
        $this->assertDatabaseCount('releases', 0);
    }

    public function test_importar_preserva_status_qa_e_criterios(): void
    {
        $r = $this->postJson('/api/releases/importar', $this->payload())->json('data');
        $this->registrarCasosDoCaso();
        $caso = \DB::table('casos_flow')->where('numero', 104916)->first();
        $this->putJson("/api/casos-flow/{$caso->id}/status", ['status_qa' => 'em_teste'])->assertOk();

        $nova = $this->payload();
        $nova['casos'][0]['status_flow'] = 'Retorno';
        $nova['casos'][0]['resumo'] = 'DANFE atualizado';
        $this->postJson('/api/releases/importar', $nova)->assertOk()->assertJsonPath('data.plano_id', $r['plano_id']);

        $atual = \DB::table('casos_flow')->where('numero', 104916)->first();
        $this->assertSame('Retorno', $atual->status_flow);
        $this->assertSame('DANFE atualizado', $atual->resumo);
        $this->assertSame('em_teste', $atual->status_qa);
        $this->assertCount(2, json_decode($atual->criterios_aceite, true));
    }

    public function test_parametros_de_qa_e_decisao_go_no_go(): void
    {
        $r = $this->postJson('/api/releases/importar', $this->payload())->json('data');
        $id = $r['plano_id'];

        $this->putJson("/api/planos/{$id}/parametros-qa", [
            'objetivo' => 'Validar o hotfix', 'escopo' => "- DANFE\n- PDV", 'fora_escopo' => 'Relatórios', 'abordagem' => 'Baseada em risco',
            'ambiente' => 'HML 3.07.02 base X', 'meta_execucao' => 90, 'meta_aprovacao' => 98.5, 'limite_defeitos_altos' => 1,
            'criterios_entrada' => [['descricao' => 'Build implantada', 'atendido' => true], ['descricao' => 'Massa de dados', 'atendido' => null]],
            'data_inicio_testes' => '2026-12-04',
        ])->assertOk()
            ->assertJsonPath('data.objetivo', 'Validar o hotfix')
            ->assertJsonPath('data.meta_execucao', 90)
            ->assertJsonPath('data.meta_aprovacao', 98.5)
            ->assertJsonPath('data.limite_defeitos_altos', 1)
            ->assertJsonPath('data.ambiente', 'HML 3.07.02 base X')
            ->assertJsonPath('data.criterios_entrada.0.atendido', true)
            ->assertJsonCount(2, 'data.criterios_entrada')
            ->assertJsonCount(7, 'data.criterios_saida') // não enviados: preservados
            ->assertJsonPath('data.data_inicio_testes', '2026-12-04');

        $this->putJson("/api/planos/{$id}/parametros-qa", ['meta_execucao' => 101])->assertStatus(422);

        $this->postJson("/api/planos/{$id}/decisao", ['decisao' => 'no_go'])->assertStatus(422);
        $this->postJson("/api/planos/{$id}/decisao", ['decisao' => 'talvez'])->assertStatus(422);
        $this->postJson("/api/planos/{$id}/decisao", ['decisao' => 'go_com_ressalvas', 'justificativa' => 'Regressão parcial', 'por' => 'Maria'])->assertOk()
            ->assertJsonPath('data.decisao_go_no_go', 'go_com_ressalvas')
            ->assertJsonPath('data.decisao_por', 'Maria')
            ->assertJsonPath('data.decisao_justificativa', 'Regressão parcial');
        $this->assertSame('aprovada', \DB::table('releases')->value('status'));

        $this->postJson("/api/planos/{$id}/decisao", ['decisao' => 'no_go', 'justificativa' => 'Defeito crítico'])->assertOk();
        $this->assertSame('reprovada', \DB::table('releases')->value('status'));
    }

    public function test_obter_release_e_metricas(): void
    {
        $r = $this->postJson('/api/releases/importar', $this->payload())->json('data');
        $this->registrarCasosDoCaso();

        $casos = $this->getJson("/api/planos/{$r['plano_id']}")->json('data.casos');
        $this->assertCount(3, $casos);
        $this->assertSame('alto', $casos[0]['risco_nivel']);
        $this->assertTrue($casos[0]['evidencia_obrigatoria']); // risco alto => evidência
        $this->assertFalse($casos[1]['evidencia_obrigatoria']);
        $this->assertSame(['CA-01'], $casos[0]['criterios']);

        $execucao = fn (int $i, array $d) => $this->postJson("/api/casos/{$casos[$i]['id']}/execucoes", $d);
        $execucao(0, ['resultado' => 'passou', 'evidencia' => 'https://relatorio/1'])->assertCreated();
        $execucao(1, ['resultado' => 'passou'])->assertCreated();

        $d = $this->getJson("/api/releases/{$r['release']['id']}")->assertOk()->json('data');
        $this->assertSame('3.07.02', $d['release']['versao']);
        $this->assertSame(2, $d['plano']['resumo']['passou']);
        $this->assertCount(2, $d['casos_flow']);
        $caso = collect($d['casos_flow'])->firstWhere('numero', 104916);
        $this->assertSame('pendente', $caso['veredito']['valor']);
        $this->assertSame(3, $caso['casos_teste']);
        $this->assertSame(2, $caso['criterios_cobertos']);
        $this->assertTrue($caso['analises']['sem_commit']);

        $m = $d['metricas'];
        $this->assertEquals(66.7, $m['taxa_execucao']);
        $this->assertEquals(100.0, $m['taxa_aprovacao']);
        $this->assertEquals(['total' => 2, 'cobertos' => 2, 'percentual' => 100.0], $m['cobertura_criterios']);
        $this->assertEquals(100.0, $m['cobertura_risco']['percentual']);
        $this->assertSame(0, $m['defeitos_abertos']['total']);
        $this->assertContains($d['go_no_go']['sugestao'], ['no_go', 'go_com_ressalvas']);
        $this->assertCount(7, $d['go_no_go']['criterios_saida']);

        $this->getJson("/api/planos/{$r['plano_id']}/metricas")->assertOk()
            ->assertJsonPath('data.metricas.casos_teste.total', 3)->assertJsonStructure(['data' => ['go_no_go' => ['sugestao', 'motivos', 'criterios_saida']]]);

        $this->getJson('/api/releases')->assertJsonPath('data.0.metricas.casos_flow', 2)->assertJsonPath('data.0.plano_id', $r['plano_id']);
        $this->getJson('/api/releases/9999')->assertNotFound();
    }

    public function test_no_go_por_defeito_critico_aberto_e_caso_reprovado(): void
    {
        $r = $this->postJson('/api/releases/importar', $this->payload())->json('data');
        $this->registrarCasosDoCaso();
        $casos = $this->getJson("/api/planos/{$r['plano_id']}")->json('data.casos');

        // falhou em caso de release exige severidade
        $this->postJson("/api/casos/{$casos[1]['id']}/execucoes", ['resultado' => 'falhou', 'observacao' => 'quebrou'])->assertStatus(422);
        $f = $this->postJson("/api/casos/{$casos[1]['id']}/execucoes", ['resultado' => 'falhou', 'observacao' => 'quebrou', 'severidade' => 'critica', 'defeito_ref' => '#105000'])
            ->assertCreated()->assertJsonPath('data.severidade', 'critica')->assertJsonPath('data.defeito_resolvido', false)->json('data');

        $m = $this->getJson("/api/planos/{$r['plano_id']}/metricas")->json('data');
        $this->assertSame(1, $m['metricas']['defeitos_abertos']['critica']);
        $this->assertSame('no_go', $m['go_no_go']['sugestao']);
        $this->assertStringContainsString('crítico', implode(' ', $m['go_no_go']['motivos']));
        $this->assertSame(1, $m['metricas']['densidade_defeitos']['defeitos']);

        // resolver o defeito tira da contagem de abertos
        $this->putJson("/api/execucoes/{$f['id']}/defeito-resolvido", ['resolvido' => true])->assertOk()->assertJsonPath('data.defeito_resolvido', true);
        $m = $this->getJson("/api/planos/{$r['plano_id']}/metricas")->json('data');
        $this->assertSame(0, $m['metricas']['defeitos_abertos']['critica']);
    }

    public function test_evidencia_obrigatoria_e_plano_geral_sem_exigencias(): void
    {
        $r = $this->postJson('/api/releases/importar', $this->payload())->json('data');
        $this->registrarCasosDoCaso();
        $caso = $this->getJson("/api/planos/{$r['plano_id']}")->json('data.casos.0');
        $this->postJson("/api/casos/{$caso['id']}/execucoes", ['resultado' => 'passou'])->assertStatus(422);
        $this->postJson("/api/casos/{$caso['id']}/execucoes", ['resultado' => 'passou', 'evidencia' => 'https://x'])->assertCreated();

        // plano geral: falhou continua sem exigir severidade (compatibilidade)
        $plano = $this->postJson('/api/planos', ['nome' => 'Geral'])->json('data');
        $c = $this->postJson("/api/planos/{$plano['id']}/casos", ['titulo' => 'T', 'passos' => '1. a', 'resultado_esperado' => 'ok', 'prioridade' => 'alta',
            'tipo_teste' => 'smoke', 'tecnica' => 'valor_limite', 'risco_probabilidade' => 3, 'risco_impacto' => 3, 'criterios' => ['ca1'], 'requisito_ref' => 'REQ-1', 'automatizado' => true])
            ->assertCreated()->assertJsonPath('data.tipo_teste', 'smoke')->assertJsonPath('data.risco_nivel', 'critico')->assertJsonPath('data.criterios.0', 'CA-01')
            ->assertJsonPath('data.automatizado', true)->json('data');
        $this->postJson("/api/casos/{$c['id']}/execucoes", ['resultado' => 'falhou', 'observacao' => 'x'])->assertCreated();
        $this->postJson("/api/planos/{$plano['id']}/casos", ['titulo' => 'T', 'passos' => '1', 'resultado_esperado' => 'ok', 'prioridade' => 'alta', 'tipo_teste' => 'inexistente'])->assertStatus(422);
        // atualizar sem campos de QA preserva os existentes
        $this->putJson("/api/casos/{$c['id']}", ['titulo' => 'T2', 'passos' => '1. a', 'resultado_esperado' => 'ok', 'prioridade' => 'alta'])
            ->assertOk()->assertJsonPath('data.tipo_teste', 'smoke')->assertJsonPath('data.risco_impacto', 3);
    }
}
