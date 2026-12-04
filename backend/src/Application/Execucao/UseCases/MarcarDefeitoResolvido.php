<?php

namespace Src\Application\Execucao\UseCases;

use Src\Domain\Execucao\Repositories\ExecucaoRepositoryInterface;
use Src\Domain\Shared\Exceptions\EntidadeNaoEncontradaException;

/** Marca (ou desmarca) o defeito de uma execução como resolvido; defeitos resolvidos não contam como abertos nas métricas. */
final class MarcarDefeitoResolvido
{
    public function __construct(private readonly ExecucaoRepositoryInterface $execucoes)
    {
    }

    public function executar(int $execucaoId, bool $resolvido): array
    {
        return ($this->execucoes->marcarDefeitoResolvido($execucaoId, $resolvido)
            ?? throw EntidadeNaoEncontradaException::para('Execução', $execucaoId))->toArray();
    }
}
