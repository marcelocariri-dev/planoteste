<?php

namespace Src\Application\Flow\UseCases;

use Src\Application\Release\Services\MetricasQualidadeRelease;
use Src\Domain\Flow\Repositories\CasoFlowRepositoryInterface;
use Src\Domain\Flow\Repositories\SincronizacaoFlowRepositoryInterface;

/** Casos do Flow de um plano de release, com veredito, cobertura, badges da análise e pendência de sincronização. */
final class ListarCasosFlow
{
    public function __construct(
        private readonly CasoFlowRepositoryInterface $casosFlow,
        private readonly SincronizacaoFlowRepositoryInterface $sincronizacoes,
        private readonly MetricasQualidadeRelease $metricas,
    ) {
    }

    /** @param array|null $metricas métricas já calculadas do plano (evita recalcular) */
    public function executar(int $planoId, ?array $metricas = null): array
    {
        $metricas ??= $this->metricas->calcular($planoId);
        $abertas = [];
        foreach ($this->sincronizacoes->listar('abertas', $planoId) as $s) {
            $abertas[$s->casoFlowId()][] = $s->id();
        }

        return array_map(function ($c) use ($metricas, $abertas) {
            $d = $metricas['por_caso_flow'][$c->id()] ?? [];

            return $c->toArray() + [
                'veredito' => $d['veredito'] ?? null,
                'casos_teste' => $d['casos_teste'] ?? 0,
                'criterios_cobertos' => $d['criterios_cobertos'] ?? 0,
                'criterios_sem_caso' => $d['criterios_sem_caso'] ?? [],
                'defeitos_abertos' => $d['defeitos_abertos'] ?? 0,
                'analises' => $d['analises'] ?? null,
                'pendente_no_flow' => isset($abertas[$c->id()]),
                'sincronizacoes_abertas' => $abertas[$c->id()] ?? [],
            ];
        }, $this->casosFlow->listarPorPlano($planoId));
    }
}
