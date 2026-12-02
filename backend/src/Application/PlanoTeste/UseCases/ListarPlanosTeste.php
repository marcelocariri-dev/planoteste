<?php

namespace Src\Application\PlanoTeste\UseCases;

use Src\Application\PlanoTeste\Services\ResultadosDoPlano;
use Src\Application\PlanoTeste\Services\VeredictoDoPlano;
use Src\Domain\PlanoTeste\Repositories\PlanoTesteRepositoryInterface;

final class ListarPlanosTeste
{
    public function __construct(
        private readonly PlanoTesteRepositoryInterface $planos,
        private readonly ResultadosDoPlano $resultados,
        private readonly VeredictoDoPlano $veredito,
    ) {
    }

    public function executar(?string $busca = null, ?string $status = null, ?string $tipo = null): array
    {
        return array_map(function ($plano) {
            ['casos' => $casos, 'resumo' => $resumo] = $this->resultados->carregar($plano->id());

            return array_merge($plano->toArray(), ['veredito' => $this->veredito->calcular($plano, $casos)]) + ['resumo' => $resumo->toArray()];
        }, $this->planos->listar($busca, $status, $tipo));
    }
}
