<?php

namespace Tests\Unit\Domain;

use PHPUnit\Framework\TestCase;
use Src\Domain\Execucao\Enums\ResultadoExecucao;
use Src\Domain\PlanoTeste\Entities\PlanoTeste;
use Src\Domain\PlanoTeste\Enums\EtapaCorrecao;
use Src\Domain\PlanoTeste\Enums\OrigemExterna;
use Src\Domain\PlanoTeste\Enums\VeredictoCorrecao;
use Src\Domain\Shared\Exceptions\DomainException;

class CorrecaoTest extends TestCase
{
    private function plano(): PlanoTeste
    {
        return PlanoTeste::criarCorrecao('Correção #1 - x', '#1', OrigemExterna::SOFTFLOW);
    }

    public function test_numera_e_mescla_criterios_preservando_avaliacao(): void
    {
        $p = $this->plano();
        $p->mesclarCriterios(['Total correto', 'Sem erro no log']);
        $this->assertSame(['CA-01', 'CA-02'], $p->codigosDosCriterios());

        $p->avaliarCriterio('ca-1', true, 'ok', 'Tester');
        $p->mesclarCriterios(['total correto', ['codigo' => 'CA-02', 'descricao' => 'Sem erro no log (ajustado)'], ['descricao' => 'Novo']]);

        $c = $p->criteriosAceite();
        $this->assertCount(3, $c);
        $this->assertSame('atendido', $c[0]['status']);
        $this->assertSame('ok', $c[0]['evidencia']);
        $this->assertSame('Tester', $c[0]['avaliado_por']);
        $this->assertSame('pendente', $c[1]['status']);
        $this->assertSame('Sem erro no log (ajustado)', $c[1]['descricao']);
        $this->assertSame('CA-03', $c[2]['codigo']);
        $this->assertSame(['criterios_total' => 3, 'atendidos' => 1, 'nao_atendidos' => 0, 'pendentes' => 2], $p->resumoCriterios());
    }

    public function test_codigo_inexistente_e_plano_geral(): void
    {
        $p = $this->plano();
        $p->mesclarCriterios(['A']);
        $this->expectException(DomainException::class);
        $p->avaliarCriterio('CA-09', true);
    }

    public function test_plano_geral_nao_tem_criterios(): void
    {
        $this->expectException(DomainException::class);
        PlanoTeste::criar('Geral')->mesclarCriterios(['A']);
    }

    public function test_etapa_nao_regride_e_rastreabilidade_so_preenchidos(): void
    {
        $p = $this->plano();
        $p->registrarAnalise(EtapaCorrecao::CORRECAO, 'Aprovado', ['ambiente' => 'HML', 'empresa' => '', 'invalido' => 'x']);
        $p->registrarAnalise(EtapaCorrecao::REPORT, null, ['empresa' => 'ACME']);
        $this->assertSame(EtapaCorrecao::CORRECAO, $p->etapa());
        $this->assertSame(['ambiente' => 'HML', 'empresa' => 'ACME'], $p->rastreabilidade());
    }

    public function test_veredito(): void
    {
        $ok = [['status' => 'atendido'], ['status' => 'atendido']];
        $P = ResultadoExecucao::PASSOU;

        $this->assertSame(VeredictoCorrecao::APROVADA, VeredictoCorrecao::calcular($ok, [$P, $P]));
        $this->assertSame(VeredictoCorrecao::REPROVADA, VeredictoCorrecao::calcular($ok, [$P, ResultadoExecucao::FALHOU]));
        $this->assertSame(VeredictoCorrecao::REPROVADA, VeredictoCorrecao::calcular([['status' => 'nao_atendido'], ['status' => 'pendente']], [null]));
        $this->assertSame(VeredictoCorrecao::PENDENTE, VeredictoCorrecao::calcular($ok, [$P, ResultadoExecucao::BLOQUEADO]));
        $this->assertSame(VeredictoCorrecao::PENDENTE, VeredictoCorrecao::calcular($ok, [$P, null]));
        $this->assertSame(VeredictoCorrecao::PENDENTE, VeredictoCorrecao::calcular([['status' => 'atendido'], ['status' => 'pendente']], [$P]));
        $this->assertSame(VeredictoCorrecao::PENDENTE, VeredictoCorrecao::calcular($ok, []));
        $this->assertSame('Aprovado no escopo testado', VeredictoCorrecao::APROVADA->rotulo());
    }
}
