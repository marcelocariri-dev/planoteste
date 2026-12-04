<?php

namespace Src\Domain\PlanoTeste\Repositories;

use Src\Domain\PlanoTeste\Entities\PlanoTeste;

interface PlanoTesteRepositoryInterface
{
    public function buscarPorId(int $id): ?PlanoTeste;

    /** @return PlanoTeste[] */
    public function listar(?string $busca = null, ?string $status = null, ?string $tipo = null): array;

    /** Plano de correção do ticket informado (sem diferenciar maiúsculas/minúsculas). */
    public function buscarCorrecaoPorReferencia(string $referencia): ?PlanoTeste;

    /** Plano de teste (tipo release) da release informada. */
    public function buscarPorRelease(int $releaseId): ?PlanoTeste;

    public function salvar(PlanoTeste $plano): PlanoTeste;

    public function excluir(int $id): void;
}
