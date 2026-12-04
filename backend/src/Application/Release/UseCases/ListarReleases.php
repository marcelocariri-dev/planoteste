<?php

namespace Src\Application\Release\UseCases;

use Src\Application\Release\Services\AvaliadorGoNoGo;
use Src\Application\Release\Services\MetricasQualidadeRelease;
use Src\Domain\PlanoTeste\Repositories\PlanoTesteRepositoryInterface;
use Src\Domain\Release\Repositories\ReleaseRepositoryInterface;

/** Releases com plano, nº de casos do Flow e métricas resumidas. */
final class ListarReleases
{
    public function __construct(
        private readonly ReleaseRepositoryInterface $releases,
        private readonly PlanoTesteRepositoryInterface $planos,
        private readonly MetricasQualidadeRelease $metricas,
        private readonly AvaliadorGoNoGo $avaliador,
    ) {
    }

    public function executar(?string $tipo = null, ?string $status = null): array
    {
        return array_map(function ($release) {
            $plano = $this->planos->buscarPorRelease($release->id());
            $resumo = null;
            if ($plano !== null) {
                $m = $this->metricas->calcular($plano->id());
                $resumo = [
                    'casos_flow' => $m['casos_flow']['total'],
                    'casos_teste' => $m['casos_teste']['total'],
                    'taxa_execucao' => $m['taxa_execucao'],
                    'taxa_aprovacao' => $m['taxa_aprovacao'],
                    'cobertura_criterios' => $m['cobertura_criterios']['percentual'],
                    'defeitos_abertos' => $m['defeitos_abertos']['total'],
                    'casos_flow_por_status_qa' => $m['casos_flow']['por_status_qa'],
                    'go_no_go_sugerido' => $this->avaliador->avaliar($plano, $m)['sugestao'],
                    'decisao_go_no_go' => $plano->parametrosQa()->decisao?->value,
                ];
            }

            return $release->toArray() + ['plano_id' => $plano?->id(), 'metricas' => $resumo];
        }, $this->releases->listar($tipo, $status));
    }
}
