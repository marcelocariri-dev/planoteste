<?php

namespace Src\Application\Release\UseCases;

use Src\Application\Flow\UseCases\ListarCasosFlow;
use Src\Application\PlanoTeste\UseCases\ObterPlanoTeste;
use Src\Application\Release\Services\AvaliadorGoNoGo;
use Src\Application\Release\Services\MetricasQualidadeRelease;
use Src\Domain\PlanoTeste\Repositories\PlanoTesteRepositoryInterface;
use Src\Domain\Release\Repositories\ReleaseRepositoryInterface;
use Src\Domain\Release\Services\ClassificadorVersao;
use Src\Domain\Shared\Exceptions\DomainException;
use Src\Domain\Shared\Exceptions\EntidadeNaoEncontradaException;

/** Release completa: plano (parâmetros de QA), casos do Flow, métricas e go/no-go sugerido. */
final class ObterRelease
{
    public function __construct(
        private readonly ReleaseRepositoryInterface $releases,
        private readonly PlanoTesteRepositoryInterface $planos,
        private readonly ObterPlanoTeste $obterPlano,
        private readonly ListarCasosFlow $listarCasosFlow,
        private readonly MetricasQualidadeRelease $metricas,
        private readonly AvaliadorGoNoGo $avaliador,
    ) {
    }

    public function executar(?int $id = null, ?string $versao = null, ?string $produto = null): array
    {
        if ($id === null && trim((string) $versao) === '') {
            throw new DomainException('Informe release_id ou versao.');
        }

        $release = $id !== null
            ? ($this->releases->buscarPorId($id) ?? throw EntidadeNaoEncontradaException::para('Release', $id))
            : ($this->releases->buscarPorVersao(trim((string) $produto) ?: (string) config('flow.produto'), ClassificadorVersao::classificar((string) $versao)['versao'])
                ?? throw new EntidadeNaoEncontradaException("Nenhuma release encontrada para a versão \"{$versao}\". Importe os casos com importar_casos_flow."));

        $plano = $this->planos->buscarPorRelease($release->id())
            ?? throw new EntidadeNaoEncontradaException("A release {$release->versao()} não tem plano de teste.");

        $metricas = $this->metricas->calcular($plano->id());
        $dadosPlano = $this->obterPlano->executar($plano->id());
        unset($dadosPlano['casos_flow'], $dadosPlano['release']); // vêm detalhados abaixo

        return [
            'release' => $release->toArray(),
            'plano' => $dadosPlano,
            'casos_flow' => $this->listarCasosFlow->executar($plano->id(), $metricas),
            'metricas' => $metricas,
            'go_no_go' => $this->avaliador->avaliar($plano, $metricas),
            'url' => rtrim((string) config('app.frontend_url', 'http://localhost:5180'), '/') . '/planos/' . $plano->id(),
        ];
    }
}
