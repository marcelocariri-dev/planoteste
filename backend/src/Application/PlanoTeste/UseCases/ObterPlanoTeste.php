<?php

namespace Src\Application\PlanoTeste\UseCases;

use Src\Application\PlanoTeste\Services\ResultadosDoPlano;
use Src\Application\PlanoTeste\Services\VeredictoDoPlano;
use Src\Domain\Flow\Repositories\CasoFlowRepositoryInterface;
use Src\Domain\PlanoTeste\Repositories\PlanoTesteRepositoryInterface;
use Src\Domain\Release\Repositories\ReleaseRepositoryInterface;
use Src\Domain\Shared\Exceptions\EntidadeNaoEncontradaException;

final class ObterPlanoTeste
{
    public function __construct(
        private readonly PlanoTesteRepositoryInterface $planos,
        private readonly ResultadosDoPlano $resultados,
        private readonly VeredictoDoPlano $veredito,
        private readonly ReleaseRepositoryInterface $releases,
        private readonly CasoFlowRepositoryInterface $casosFlow,
    ) {
    }

    public function executar(int $id): array
    {
        $plano = $this->planos->buscarPorId($id)
            ?? throw EntidadeNaoEncontradaException::para('Plano de teste', $id);

        ['casos' => $casos, 'resumo' => $resumo] = $this->resultados->carregar($id);

        $dados = array_merge($plano->toArray(), ['veredito' => $this->veredito->calcular($plano, $casos)]) + [
            'resumo' => $resumo->toArray(),
            'casos' => array_map(fn ($c) => $c->toArray(), $casos),
        ];

        // planos de release: release e casos do Flow resumidos (detalhes em /releases/{id} e /planos/{id}/casos-flow)
        if ($plano->ehRelease()) {
            $dados['release'] = $plano->releaseId() ? $this->releases->buscarPorId($plano->releaseId())?->toArray() : null;
            $dados['casos_flow'] = array_map(fn ($c) => [
                'id' => $c->id(), 'numero' => $c->numero(), 'resumo' => $c->resumo(), 'url' => $c->url(), 'status_flow' => $c->statusFlow(),
                'status_qa' => $c->statusQa()->value, 'status_sincronizacao' => $c->statusSincronizacao(),
            ], $this->casosFlow->listarPorPlano($id));
        }

        return $dados;
    }
}
