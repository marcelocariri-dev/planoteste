<?php

namespace Src\Domain\Codigo\Repositories;

use Src\Domain\Codigo\Entities\ConsultaCodigo;

interface ConsultaCodigoRepositoryInterface
{
    /** @return ConsultaCodigo[] mais recentes primeiro */
    public function listar(?int $planoId = null, ?int $casoFlowId = null, ?string $busca = null): array;

    public function salvar(ConsultaCodigo $consulta): ConsultaCodigo;
}
