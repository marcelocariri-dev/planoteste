<?php

namespace Src\Domain\CasoTeste\Repositories;

use Src\Domain\CasoTeste\Entities\CasoTeste;

interface CasoTesteRepositoryInterface
{
    public function buscarPorId(int $id): ?CasoTeste;

    /** @return CasoTeste[] ordenados por ordem/id */
    public function listarPorPlano(int $planoId): array;

    /** @return CasoTeste[] casos de teste ligados a um caso do Flow */
    public function listarPorCasoFlow(int $casoFlowId): array;

    public function proximaOrdem(int $planoId): int;

    /** @return string[] referências já existentes no plano (para não importar duplicado) */
    public function referenciasDoPlano(int $planoId): array;

    public function salvar(CasoTeste $caso): CasoTeste;

    public function excluir(int $id): void;
}
