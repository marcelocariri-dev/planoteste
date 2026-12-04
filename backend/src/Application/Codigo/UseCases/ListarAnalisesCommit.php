<?php

namespace Src\Application\Codigo\UseCases;

use Src\Application\Flow\Services\LocalizadorCasoFlow;
use Src\Domain\Codigo\Repositories\AnaliseCommitRepositoryInterface;
use Src\Domain\PlanoTeste\Repositories\PlanoTesteRepositoryInterface;
use Src\Domain\Shared\Exceptions\EntidadeNaoEncontradaException;

final class ListarAnalisesCommit
{
    public function __construct(
        private readonly AnaliseCommitRepositoryInterface $analises,
        private readonly PlanoTesteRepositoryInterface $planos,
        private readonly LocalizadorCasoFlow $localizador,
    ) {
    }

    public function doCasoFlow(int $casoFlowId): array
    {
        $this->localizador->porId($casoFlowId);

        return array_map(fn ($a) => $a->toArray(), $this->analises->listarPorCasoFlow($casoFlowId));
    }

    public function doPlano(int $planoId): array
    {
        $this->planos->buscarPorId($planoId) ?? throw EntidadeNaoEncontradaException::para('Plano de teste', $planoId);

        return array_map(fn ($a) => $a->toArray(), $this->analises->listarPorPlano($planoId));
    }
}
