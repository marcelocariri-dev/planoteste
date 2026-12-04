<?php

namespace Src\Domain\Codigo\Repositories;

use Src\Domain\Codigo\Entities\AnaliseCommit;

interface AnaliseCommitRepositoryInterface
{
    /** @return AnaliseCommit[] */
    public function listarPorCasoFlow(int $casoFlowId): array;

    /** @return AnaliseCommit[] todas as análises dos casos do Flow do plano */
    public function listarPorPlano(int $planoId): array;

    public function buscar(int $casoFlowId, string $repositorio, ?string $sha): ?AnaliseCommit;

    public function salvar(AnaliseCommit $analise): AnaliseCommit;
}
