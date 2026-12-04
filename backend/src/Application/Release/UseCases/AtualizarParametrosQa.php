<?php

namespace Src\Application\Release\UseCases;

use Src\Application\PlanoTeste\UseCases\ObterPlanoTeste;
use Src\Domain\PlanoTeste\Repositories\PlanoTesteRepositoryInterface;
use Src\Domain\Shared\Exceptions\EntidadeNaoEncontradaException;

/** Atualiza os parâmetros de QA do plano (escopo, abordagem, critérios de entrada/saída, metas, janela de teste). */
final class AtualizarParametrosQa
{
    public function __construct(
        private readonly PlanoTesteRepositoryInterface $planos,
        private readonly ObterPlanoTeste $obterPlano,
    ) {
    }

    public function executar(int $planoId, array $dados): array
    {
        $plano = $this->planos->buscarPorId($planoId) ?? throw EntidadeNaoEncontradaException::para('Plano de teste', $planoId);
        $plano->atualizarParametrosQa($dados);
        $this->planos->salvar($plano);

        return $this->obterPlano->executar($planoId);
    }
}
