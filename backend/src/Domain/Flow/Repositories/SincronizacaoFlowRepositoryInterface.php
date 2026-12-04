<?php

namespace Src\Domain\Flow\Repositories;

use Src\Domain\Flow\Entities\SincronizacaoFlow;

interface SincronizacaoFlowRepositoryInterface
{
    public function buscarPorId(int $id): ?SincronizacaoFlow;

    public function buscarPorChave(string $chave): ?SincronizacaoFlow;

    /** @return SincronizacaoFlow[] mais recentes primeiro. $situacao 'abertas' = pendente|processando|erro */
    public function listar(?string $situacao = null, ?int $planoId = null, ?int $numeroCaso = null): array;

    /** @return SincronizacaoFlow[] pendentes/em erro do caso */
    public function pendentesDoCaso(int $casoFlowId): array;

    public function salvar(SincronizacaoFlow $s): SincronizacaoFlow;
}
