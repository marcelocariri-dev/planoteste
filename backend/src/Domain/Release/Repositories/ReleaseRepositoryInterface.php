<?php

namespace Src\Domain\Release\Repositories;

use Src\Domain\Release\Entities\Release;

interface ReleaseRepositoryInterface
{
    public function buscarPorId(int $id): ?Release;

    public function buscarPorVersao(string $produto, string $versao): ?Release;

    /** @return Release[] mais recentes primeiro */
    public function listar(?string $tipo = null, ?string $status = null): array;

    public function salvar(Release $release): Release;
}
