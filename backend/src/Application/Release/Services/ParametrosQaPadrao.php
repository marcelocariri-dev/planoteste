<?php

namespace Src\Application\Release\Services;

use Src\Domain\PlanoTeste\ValueObjects\ParametrosQa;
use Src\Domain\Release\Entities\Release;
use Src\Domain\Release\Enums\TipoRelease;

/** Parâmetros de QA aplicados ao criar o plano de uma release/hotfix. */
final class ParametrosQaPadrao
{
    public function paraRelease(Release $release): ParametrosQa
    {
        $v = $release->versao();
        $hotfix = $release->tipo() === TipoRelease::HOTFIX;
        $metaExecucao = 100.0;
        $metaAprovacao = $hotfix ? 100.0 : 95.0; // hotfix: escopo pequeno, sem tolerância

        $entrada = [
            "Build da versão {$v} implantada no ambiente de homologação",
            'Casos do Flow em Aguardando Teste importados',
            'Análise de commit registrada para cada caso',
            'Massa de dados disponível',
            'Migrations da versão aplicadas na base de homologação',
        ];
        $saida = [
            '100% dos casos de teste de risco alto/crítico executados',
            "≥ {$this->num($metaExecucao)}% dos casos de teste executados",
            "≥ {$this->num($metaAprovacao)}% dos casos executados aprovados",
            '0 defeitos críticos e 0 altos abertos',
            'Todos os critérios de aceite avaliados',
            'Toda migration validada por caso do tipo migracao_dados',
            'Regressão das áreas afetadas executada',
        ];

        return new ParametrosQa(
            objetivo: ($hotfix ? 'Validar o hotfix ' : ($release->tipo() === TipoRelease::RELEASE ? 'Validar a release ' : 'Validar a versão ')) . "{$v} do {$release->produto()} antes da liberação.",
            abordagem: 'Teste baseado em risco: casos do Flow com critérios de aceite, análise de commit (migrations e regras críticas) e regressão das áreas afetadas.',
            ambiente: "Homologação {$v}",
            criteriosEntrada: array_map(fn ($d) => ['descricao' => $d, 'atendido' => null], $entrada),
            criteriosSaida: array_map(fn ($d) => ['descricao' => $d, 'atendido' => null], $saida),
            criteriosSuspensao: 'Ambiente indisponível, build quebrada ou defeito bloqueante em fluxo crítico (PDV/NF-e/Financeiro).',
            metaExecucao: $metaExecucao,
            metaAprovacao: $metaAprovacao,
            limiteDefeitosCriticos: 0,
            limiteDefeitosAltos: 0,
        );
    }

    private function num(float $n): string
    {
        return rtrim(rtrim(number_format($n, 2, '.', ''), '0'), '.');
    }
}
