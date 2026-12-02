<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CorrecaoApiTest extends TestCase
{
    use RefreshDatabase;

    private int $rpcId = 0;

    private function payload(array $extra = []): array
    {
        return $extra + [
            'ticket' => '#103073',
            'titulo' => 'Total do PDV errado',
            'analise' => "## Causa\nArredondamento",
            'parecer' => 'Bug confirmado para correção',
            'etapa' => 'report',
            'rastreabilidade' => ['ambiente' => 'HML', 'empresa' => '', 'repositorio' => 'pdv'],
            'criterios_aceite' => ['Total soma itens', ['codigo' => 'CA-02', 'descricao' => 'Sem erro no log']],
            'casos' => [
                ['numero' => 'CT-01', 'titulo' => 'Venda simples', 'passos' => "1. Vender", 'resultado_esperado' => 'Total correto', 'prioridade' => 'alta', 'criterios' => ['CA-01', 'ca-2']],
                ['titulo' => 'Regressão desconto', 'passos' => '1. Aplicar desconto', 'resultado_esperado' => 'Desconto aplicado'],
            ],
        ];
    }

    private function mcp(string $tool, array $args): array
    {
        $r = $this->postJson('/api/mcp', ['jsonrpc' => '2.0', 'id' => ++$this->rpcId, 'method' => 'tools/call',
            'params' => ['name' => $tool, 'arguments' => (object) $args]])->assertOk()->json('result');

        return [$r['structuredContent'] ?? $r['content'][0]['text'], $r['isError']];
    }

    public function test_registra_via_rest_e_e_idempotente(): void
    {
        $r = $this->postJson('/api/planos/correcao', $this->payload())->assertCreated()
            ->assertJsonPath('data.casos_criados', 2)
            ->assertJsonPath('data.plano.tipo', 'correcao')
            ->assertJsonPath('data.plano.nome', 'Correção #103073 - Total do PDV errado')
            ->assertJsonPath('data.plano.origem_externa', 'softflow')
            ->assertJsonPath('data.plano.etapa', 'report')
            ->assertJsonPath('data.plano.rastreabilidade', ['ambiente' => 'HML', 'repositorio' => 'pdv'])
            ->assertJsonPath('data.plano.veredito.valor', 'pendente')
            ->assertJsonPath('data.plano.criterios_aceite.1.codigo', 'CA-02');
        $id = $r->json('data.plano.id');
        $this->assertSame("http://localhost:5180/planos/{$id}", $r->json('data.url'));
        $this->assertStringContainsString('Critérios cobertos: CA-01, CA-02', $r->json('data.plano.casos.0.pre_condicoes'));
        $this->assertSame('correcao', $r->json('data.plano.casos.0.origem'));
        $this->assertSame('correcao:#103073:CT-01', $r->json('data.plano.casos.0.referencia'));

        $this->putJson("/api/planos/{$id}/criterios", ['avaliacoes' => [['codigo' => 'CA-01', 'atendido' => true, 'evidencia' => 'relatorio.html']]])
            ->assertOk()->assertJsonPath('data.criterios_aceite.0.status', 'atendido');

        // segunda chamada (etapa correcao, mesmo ticket em minúsculas/maiúsculas): sem duplicar nada
        $r2 = $this->postJson('/api/planos/correcao', $this->payload(['etapa' => 'correcao', 'parecer' => 'Aprovado no escopo testado']))
            ->assertOk()
            ->assertJsonPath('data.casos_criados', 0)->assertJsonPath('data.casos_ignorados', 2)
            ->assertJsonPath('data.plano.id', $id)
            ->assertJsonPath('data.plano.etapa', 'correcao');
        $this->assertCount(2, $r2->json('data.plano.criterios_aceite'));
        $this->assertCount(2, $r2->json('data.plano.casos'));
        $this->assertSame('atendido', $r2->json('data.plano.criterios_aceite.0.status'));
        $this->assertSame('relatorio.html', $r2->json('data.plano.criterios_aceite.0.evidencia'));
        $this->assertSame(1, \DB::table('planos_teste')->count());

        $this->getJson("/api/planos/{$id}")->assertOk()->assertJsonPath('data.tipo', 'correcao')->assertJsonPath('data.veredito.resumo.atendidos', 1);
        $this->getJson('/api/planos?tipo=correcao')->assertJsonCount(1, 'data');
        $this->getJson('/api/planos?tipo=geral')->assertJsonCount(0, 'data');
    }

    public function test_validacoes_rest(): void
    {
        $this->postJson('/api/planos/correcao', ['ticket' => 'X'])->assertStatus(422);
        $this->postJson('/api/planos/correcao', $this->payload(['casos' => [['titulo' => 'a', 'passos' => 'b', 'resultado_esperado' => 'c', 'criterios' => ['CA-99']]]]))
            ->assertStatus(422)->assertJsonFragment(['message' => 'Caso "a" referencia o critério "CA-99", que não existe. Códigos disponíveis: CA-01, CA-02.']);
        $this->assertSame(0, \DB::table('planos_teste')->count());
    }

    public function test_veredito_aprovado_reprovado_pendente_e_erros(): void
    {
        $r = $this->postJson('/api/planos/correcao', $this->payload())->assertCreated();
        $id = $r->json('data.plano.id');
        $casos = array_column($r->json('data.plano.casos'), 'id');

        $this->putJson("/api/planos/{$id}/criterios", ['avaliacoes' => [['codigo' => 'CA-01', 'atendido' => true], ['codigo' => 'CA-02', 'atendido' => true]]])
            ->assertJsonPath('data.veredito.valor', 'pendente'); // casos não executados

        foreach ($casos as $c) {
            $this->postJson("/api/casos/{$c}/execucoes", ['resultado' => 'passou'])->assertCreated();
        }
        $this->getJson("/api/planos/{$id}")->assertJsonPath('data.veredito.valor', 'aprovada')->assertJsonPath('data.veredito.rotulo', 'Aprovado no escopo testado');

        $this->postJson("/api/casos/{$casos[0]}/execucoes", ['resultado' => 'falhou', 'observacao' => 'erro'])->assertCreated();
        $this->getJson("/api/planos/{$id}")->assertJsonPath('data.veredito.valor', 'reprovada');
        $this->postJson("/api/casos/{$casos[0]}/execucoes", ['resultado' => 'passou'])->assertCreated();

        $this->putJson("/api/planos/{$id}/criterios", ['avaliacoes' => [['codigo' => 'CA-02', 'atendido' => false, 'evidencia' => 'log com erro']]])
            ->assertJsonPath('data.veredito.valor', 'reprovada')->assertJsonPath('data.veredito.resumo.nao_atendidos', 1);

        $this->putJson("/api/planos/{$id}/criterios", ['avaliacoes' => [['codigo' => 'CA-77', 'atendido' => true]]])->assertStatus(422);

        $geral = $this->postJson('/api/planos', ['nome' => 'Geral'])->json('data.id');
        $this->putJson("/api/planos/{$geral}/criterios", ['avaliacoes' => [['codigo' => 'CA-01', 'atendido' => true]]])->assertStatus(422);
        $this->getJson("/api/planos/{$geral}")->assertJsonPath('data.veredito', null)->assertJsonPath('data.tipo', 'geral');
    }

    public function test_mcp_registrar_avaliar_obter_e_prompts(): void
    {
        $nomes = array_column($this->postJson('/api/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'])->json('result.tools'), 'name');
        foreach (['registrar_validacao_correcao', 'avaliar_criterios_correcao', 'obter_correcao'] as $n) {
            $this->assertContains($n, $nomes);
        }

        [$res, $erro] = $this->mcp('registrar_validacao_correcao', $this->payload());
        $this->assertFalse($erro);
        $id = $res['plano']['id'];
        $this->assertSame(2, $res['casos_criados']);

        [$res2] = $this->mcp('registrar_validacao_correcao', $this->payload());
        $this->assertSame(0, $res2['casos_criados']);
        $this->assertSame($id, $res2['plano']['id']);

        [$av, $erro] = $this->mcp('avaliar_criterios_correcao', ['plano_id' => $id, 'avaliacoes' => [['codigo' => 'CA-01', 'atendido' => false, 'evidencia' => 'x']]]);
        $this->assertFalse($erro);
        $this->assertSame('reprovada', $av['veredito']['valor']);
        $this->assertSame('Claude (MCP)', $av['criterios_aceite'][0]['avaliado_por']);

        [$obt] = $this->mcp('obter_correcao', ['ticket' => '#103073']);
        $this->assertSame($id, $obt['id']);
        $this->assertCount(2, $obt['casos']);
        [, $erro] = $this->mcp('obter_correcao', ['ticket' => 'NAO-EXISTE']);
        $this->assertTrue($erro);

        $geral = $this->postJson('/api/planos', ['nome' => 'Geral'])->json('data.id');
        [$msg, $erro] = $this->mcp('avaliar_criterios_correcao', ['plano_id' => $geral, 'avaliacoes' => [['codigo' => 'CA-01', 'atendido' => true]]]);
        $this->assertTrue($erro);
        $this->assertStringContainsString('não é de validação de correção', $msg);

        $p = $this->postJson('/api/mcp', ['jsonrpc' => '2.0', 'id' => 2, 'method' => 'prompts/get', 'params' => ['name' => 'validar_correcao', 'arguments' => ['ticket' => '#555']]])
            ->json('result.messages.0.content.text');
        $this->assertStringContainsString('#555', $p);
        $this->assertStringContainsString('registrar_validacao_correcao', $p);
        $a = $this->postJson('/api/mcp', ['jsonrpc' => '2.0', 'id' => 3, 'method' => 'prompts/get', 'params' => ['name' => 'analisar_report', 'arguments' => ['ticket' => '#555']]])
            ->json('result.messages.0.content.text');
        $this->assertStringContainsString('etapa=report', $a);
    }
}
