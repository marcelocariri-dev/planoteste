<?php

namespace Src\Domain\Execucao\Repositories;

use Src\Domain\Execucao\Entities\Execucao;
use Src\Domain\Execucao\Enums\ResultadoExecucao;

interface ExecucaoRepositoryInterface
{
    public function salvar(Execucao $execucao): Execucao;

    /** @return Execucao[] mais recentes primeiro */
    public function listarPorCaso(int $casoId): array;

    /**
     * Resultado da última execução de cada caso informado.
     *
     * @param  int[]  $casoIds
     * @return array<int, ResultadoExecucao> chave = caso_id (casos sem execução não aparecem)
     */
    public function ultimosResultados(array $casoIds): array;

    /**
     * Última execução (completa) de cada caso informado.
     *
     * @param  int[]  $casoIds
     * @return array<int, Execucao> chave = caso_id
     */
    public function ultimas(array $casoIds): array;

    /**
     * Todas as execuções com resultado "falhou" dos casos informados (para contar defeitos distintos).
     *
     * @param  int[]  $casoIds
     * @return Execucao[]
     */
    public function falhasDosCasos(array $casoIds): array;

    public function marcarDefeitoResolvido(int $execucaoId, bool $resolvido): ?Execucao;
}
