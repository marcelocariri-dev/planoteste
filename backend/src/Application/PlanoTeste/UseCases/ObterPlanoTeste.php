<?php

namespace Src\Application\PlanoTeste\UseCases;

use Src\Application\PlanoTeste\Services\ResultadosDoPlano;
use Src\Application\PlanoTeste\Services\VeredictoDoPlano;
use Src\Domain\PlanoTeste\Repositories\PlanoTesteRepositoryInterface;
use Src\Domain\Shared\Exceptions\EntidadeNaoEncontradaException;

final class ObterPlanoTeste
{
    public function __construct(
        private readonly PlanoTesteRepositoryInterface $planos,
        private readonly ResultadosDoPlano $resultados,
        private readonly VeredictoDoPlano $veredito,
    ) {
    }

    public function executar(int $id): array
    {
        $plano = $this->planos->buscarPorId($id)
            ?? throw EntidadeNaoEncontradaException::para('Plano de teste', $id);

        ['casos' => $casos, 'resumo' => $resumo] = $this->resultados->carregar($id);

        return array_merge($plano->toArray(), ['veredito' => $this->veredito->calcular($plano, $casos)]) + [
            'resumo' => $resumo->toArray(),
            'casos' => array_map(fn ($c) => $c->toArray(), $casos),
        ];
    }
}
