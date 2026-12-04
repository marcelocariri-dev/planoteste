<?php

namespace Src\Domain\Flow\Repositories;

use Src\Domain\Flow\Entities\CasoFlow;

interface CasoFlowRepositoryInterface
{
    public function buscarPorId(int $id): ?CasoFlow;

    /** Com $releaseId, busca naquela release; sem, devolve o caso mais recente com esse número. */
    public function buscarPorNumero(int $numero, ?int $releaseId = null): ?CasoFlow;

    /** @return CasoFlow[] ordenados por número */
    public function listarPorPlano(int $planoId): array;

    /** @return CasoFlow[] */
    public function listarPorRelease(int $releaseId): array;

    public function salvar(CasoFlow $caso): CasoFlow;
}
