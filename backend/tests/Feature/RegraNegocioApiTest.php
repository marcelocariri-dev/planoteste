<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RegraNegocioApiTest extends TestCase
{
    use RefreshDatabase;

    private const CONTEUDO = "## Regra\n::: caso [alta] Caso A\nPassos: fazer A\nResultado esperado: ok A\n:::\n::: caso Caso B\nPassos: fazer B\n:::\n::: duvida\nE se falhar?\n:::";

    private function moduloId(): int
    {
        return $this->postJson('/api/modulos', ['nome' => 'Ponto de Venda', 'cor' => '#ff0000'])->assertCreated()
            ->assertJsonPath('data.tag', 'PONTO-DE-VENDA')->json('data.id');
    }

    private function criarRegra(int $moduloId): int
    {
        return $this->postJson('/api/regras', [
            'modulo_id' => $moduloId, 'titulo' => 'Desconto', 'tipo' => 'melhoria', 'conteudo' => self::CONTEUDO, 'autor' => 'PO',
        ])->assertCreated()
            ->assertJsonPath('data.status', 'rascunho')
            ->assertJsonPath('data.contagem_marcadores.caso', 2)
            ->assertJsonPath('data.contagem_marcadores.duvida', 1)
            ->json('data.id');
    }

    public function test_fluxo_completo_de_validacao_pm_po(): void
    {
        $id = $this->criarRegra($this->moduloId());

        $this->postJson("/api/regras/{$id}/fluxo/enviar")->assertOk()->assertJsonPath('data.status', 'em_validacao');
        $this->putJson("/api/regras/{$id}", ['modulo_id' => 1, 'titulo' => 'x', 'tipo' => 'melhoria', 'conteudo' => 'y'])
            ->assertUnprocessable();

        $this->postJson("/api/regras/{$id}/parecer", ['papel' => 'pm', 'decisao' => 'aprovado', 'responsavel' => 'Ana'])
            ->assertOk()->assertJsonPath('data.status', 'em_validacao');
        $this->postJson("/api/regras/{$id}/parecer", ['papel' => 'po', 'decisao' => 'reprovado', 'responsavel' => 'Bruno'])
            ->assertUnprocessable()->assertJsonPath('message', 'Descreva o motivo da reprovação no parecer.');
        $this->postJson("/api/regras/{$id}/parecer", ['papel' => 'po', 'decisao' => 'reprovado', 'responsavel' => 'Bruno', 'parecer' => 'Falta exceção'])
            ->assertOk()->assertJsonPath('data.status', 'reprovada');

        $this->putJson("/api/regras/{$id}", ['modulo_id' => 1, 'titulo' => 'Desconto', 'tipo' => 'melhoria', 'conteudo' => self::CONTEUDO . "\nnova linha"])
            ->assertOk()->assertJsonPath('data.status', 'rascunho')->assertJsonPath('data.versao', 2);

        $this->getJson("/api/regras/{$id}/versoes")->assertOk()->assertJsonCount(2, 'data')->assertJsonPath('data.0.versao', 2);

        $this->postJson("/api/regras/{$id}/fluxo/enviar")->assertOk();
        $this->postJson("/api/regras/{$id}/parecer", ['papel' => 'pm', 'decisao' => 'aprovado', 'responsavel' => 'Ana']);
        $this->postJson("/api/regras/{$id}/parecer", ['papel' => 'po', 'decisao' => 'aprovado', 'responsavel' => 'Bruno'])
            ->assertJsonPath('data.status', 'aprovada');
        $this->deleteJson("/api/regras/{$id}")->assertUnprocessable();
        $this->postJson("/api/regras/{$id}/fluxo/reabrir")->assertOk()->assertJsonPath('data.status', 'rascunho');
    }

    public function test_analisar_sem_salvar(): void
    {
        $this->postJson('/api/regras/analisar', ['conteudo' => self::CONTEUDO])
            ->assertOk()
            ->assertJsonCount(3, 'data.marcadores')
            ->assertJsonPath('data.casos_extraidos.1.resultado_esperado', 'Comportamento conforme descrito na regra de negócio.');
    }

    public function test_gera_plano_dos_casos_marcados_sem_duplicar(): void
    {
        $id = $this->criarRegra($this->moduloId());

        $planoId = $this->postJson("/api/regras/{$id}/gerar-plano")->assertCreated()
            ->assertJsonPath('data.criados', 2)->json('data.plano_id');

        $this->getJson("/api/planos/{$planoId}")->assertOk()
            ->assertJsonPath('data.nome', 'Regra: Desconto')
            ->assertJsonPath('data.projeto', 'Ponto de Venda')
            ->assertJsonPath('data.casos.0.origem', 'regra')
            ->assertJsonPath('data.casos.0.modulo_id', 1)
            ->assertJsonPath('data.casos.0.prioridade', 'alta');

        $this->postJson("/api/regras/{$id}/gerar-plano", ['plano_id' => $planoId])->assertCreated()
            ->assertJsonPath('data.criados', 0)->assertJsonPath('data.ignorados', 2);
    }

    public function test_modulo_com_regras_nao_pode_ser_excluido(): void
    {
        $moduloId = $this->moduloId();
        $this->criarRegra($moduloId);
        $this->getJson('/api/modulos')->assertJsonPath('data.0.total_regras', 1);
        $this->deleteJson("/api/modulos/{$moduloId}")->assertUnprocessable();
        $this->postJson('/api/modulos', ['nome' => 'ponto de venda'])->assertUnprocessable();
    }

    public function test_data_de_entrega(): void
    {
        $moduloId = $this->moduloId();
        $id = $this->postJson('/api/regras', [
            'modulo_id' => $moduloId, 'titulo' => 'Com prazo', 'tipo' => 'melhoria', 'conteudo' => 'texto', 'data_entrega' => '2020-01-10',
        ])->assertCreated()
            ->assertJsonPath('data.data_entrega', '2020-01-10')
            ->assertJsonPath('data.entrega_atrasada', true)
            ->json('data.id');

        $this->postJson("/api/regras/{$id}/fluxo/enviar")->assertOk();
        // em validação o texto fica bloqueado, mas a data de entrega pode mudar
        $this->putJson("/api/regras/{$id}/data-entrega", ['data_entrega' => '2099-12-31'])
            ->assertOk()->assertJsonPath('data.data_entrega', '2099-12-31')->assertJsonPath('data.entrega_atrasada', false);
        $this->putJson("/api/regras/{$id}/data-entrega", ['data_entrega' => '31/12/2099'])->assertUnprocessable();
        $this->getJson('/api/regras')->assertJsonPath('data.0.data_entrega', '2099-12-31');
        $this->putJson("/api/regras/{$id}/data-entrega", ['data_entrega' => null])->assertOk()->assertJsonPath('data.data_entrega', null);
    }

    public function test_numero_do_caso_no_plano_e_deduplicacao_pelo_numero(): void
    {
        $id = $this->postJson('/api/regras', [
            'modulo_id' => $this->moduloId(), 'titulo' => 'Numerada', 'tipo' => 'melhoria',
            'conteudo' => "::: caso #CT-01 [alta] Primeiro\nPassos: a\n::: criterio\nok\n:::\n:::\n::: caso #CT-02 Segundo\nPassos: b\n:::",
        ])->assertJsonPath('data.casos_extraidos.0.numero', 'CT-01')
            ->assertJsonPath('data.contagem_marcadores.criterio', 1)
            ->json('data.id');

        $planoId = $this->postJson("/api/regras/{$id}/gerar-plano")->assertCreated()->assertJsonPath('data.criados', 2)->json('data.plano_id');
        $this->getJson("/api/planos/{$planoId}")
            ->assertJsonPath('data.casos.0.titulo', 'CT-01 - Primeiro')
            ->assertJsonPath('data.casos.0.resultado_esperado', 'Critério de aceite: ok');

        // renomear o caso não duplica: a referência é o número
        $this->putJson("/api/regras/{$id}", ['modulo_id' => 1, 'titulo' => 'Numerada', 'tipo' => 'melhoria',
            'conteudo' => "::: caso #CT-01 Primeiro renomeado\nPassos: a\n:::\n::: caso #CT-02 Segundo\nPassos: b\n:::\n::: caso #CT-03 Terceiro\nPassos: c\n:::"]);
        $this->postJson("/api/regras/{$id}/gerar-plano", ['plano_id' => $planoId])
            ->assertJsonPath('data.criados', 1)->assertJsonPath('data.ignorados', 2);

        $this->putJson("/api/regras/{$id}", ['modulo_id' => 1, 'titulo' => 'Numerada', 'tipo' => 'melhoria',
            'conteudo' => "::: caso #CT-01 A\nPassos: a\n:::\n::: caso #CT-01 B\nPassos: b\n:::"]);
        $this->postJson("/api/regras/{$id}/gerar-plano")->assertUnprocessable()
            ->assertJsonPath('message', 'Há números de caso repetidos na regra: CT-01.');
    }
}
