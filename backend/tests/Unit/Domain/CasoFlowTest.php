<?php

namespace Tests\Unit\Domain;

use PHPUnit\Framework\TestCase;
use Src\Domain\Flow\Entities\CasoFlow;
use Src\Domain\Flow\Entities\SincronizacaoFlow;
use Src\Domain\Flow\Enums\SituacaoSincronizacao;
use Src\Domain\Flow\Enums\StatusQaCaso;
use Src\Domain\Flow\Services\MapeadorStatusFlow;
use Src\Domain\PlanoTeste\ValueObjects\CriteriosAceite;
use Src\Domain\Shared\Exceptions\DomainException;

class CasoFlowTest extends TestCase
{
    private function caso(): CasoFlow
    {
        return CasoFlow::criar(1, 1, ['numero' => 104981, 'resumo' => 'Abrir PDV: erro 401', 'status_flow' => 'Aguardando Teste']);
    }

    public function test_nasce_pendente_e_sincronizado(): void
    {
        $c = $this->caso();
        $this->assertSame(StatusQaCaso::PENDENTE, $c->statusQa());
        $this->assertSame('sincronizado', $c->statusSincronizacao());
    }

    public function test_alterar_status_qa_marca_pendente_no_flow_e_sincronizar_aplica_destino(): void
    {
        $c = $this->caso();
        $c->alterarStatusQa(StatusQaCaso::APROVADO, 'Maria');
        $this->assertSame('pendente', $c->statusSincronizacao());
        $this->assertSame('Maria', $c->statusQaPor());
        $this->assertNotNull($c->statusQaEm());

        $c->marcarSincronizado('Concluido', 9);
        $this->assertSame('sincronizado', $c->statusSincronizacao());
        $this->assertSame('Concluido', $c->statusFlow());
        $this->assertSame(9, $c->statusFlowId());
    }

    public function test_criterios_sao_mesclados_e_avaliados(): void
    {
        $c = $this->caso();
        $c->mesclarCriterios(['Abre o PDV', ['codigo' => 'ca-5', 'descricao' => 'Sem erro 401']]);
        $this->assertSame(['CA-01', 'CA-05'], $c->codigosDosCriterios());
        $c->avaliarCriterio('CA-01', true, 'ok', 'QA');
        $this->assertSame(1, $c->criterios()->resumo()['atendidos']);
        $this->expectException(DomainException::class);
        $c->avaliarCriterio('CA-09', true);
    }

    public function test_numero_e_resumo_obrigatorios(): void
    {
        $this->expectException(DomainException::class);
        CasoFlow::criar(1, null, ['numero' => 0, 'resumo' => 'x', 'status_flow' => 'Aberto']);
    }

    public function test_criterios_aceite_vo_e_imutavel(): void
    {
        $a = CriteriosAceite::vazio();
        $b = $a->mesclar(['Um']);
        $this->assertTrue($a->vazia());
        $this->assertFalse($b->vazia());
        $this->assertSame('CA-12', CriteriosAceite::normalizarCodigo('ca12'));
    }

    public function test_sincronizacao_ciclo_de_vida(): void
    {
        $s = SincronizacaoFlow::criar(1, 104981, StatusQaCaso::APROVADO, 'Concluido', 9, "texto", 'chave');
        $this->assertSame(SituacaoSincronizacao::PENDENTE, $s->situacao());
        $s->marcarErro('falhou');
        $this->assertSame(1, $s->tentativas());
        $s->marcarManual('humano');
        $this->assertSame(SituacaoSincronizacao::MANUAL, $s->situacao());
        $this->assertNull($s->ultimoErro());

        $this->expectException(DomainException::class);
        $s->descartar(); // já encerrada
    }

    public function test_mapa_de_status(): void
    {
        $m = new MapeadorStatusFlow(['aprovado' => 'Concluido', 'reprovado' => 'Retorno', 'bloqueado' => 'Requisito Incompleto', 'em_teste' => null],
            ['Retorno' => 4, 'Requisito Incompleto' => 8, 'Concluido' => 9]);
        $this->assertSame(['nome' => 'Concluido', 'id' => 9], $m->destino(StatusQaCaso::APROVADO));
        $this->assertSame(['nome' => 'Requisito Incompleto', 'id' => 8], $m->destino(StatusQaCaso::BLOQUEADO));
        $this->assertNull($m->destino(StatusQaCaso::EM_TESTE));
        $this->assertSame(9, $m->idPorNome('concluido'));
    }
}
