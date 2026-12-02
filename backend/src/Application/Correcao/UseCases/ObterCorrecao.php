<?php

namespace Src\Application\Correcao\UseCases;

use Src\Application\PlanoTeste\UseCases\ObterPlanoTeste;
use Src\Domain\PlanoTeste\Repositories\PlanoTesteRepositoryInterface;
use Src\Domain\Shared\Exceptions\DomainException;
use Src\Domain\Shared\Exceptions\EntidadeNaoEncontradaException;

/** Plano de correção (critérios, casos com último resultado e veredito), localizado por ticket ou por id. */
final class ObterCorrecao
{
    public function __construct(
        private readonly PlanoTesteRepositoryInterface $planos,
        private readonly ObterPlanoTeste $obterPlano,
    ) {
    }

    public function executar(?int $planoId, ?string $ticket): array
    {
        if ($planoId === null && trim((string) $ticket) === '') {
            throw new DomainException('Informe o ticket ou o plano_id.');
        }

        $plano = $planoId !== null
            ? ($this->planos->buscarPorId($planoId) ?? throw EntidadeNaoEncontradaException::para('Plano de teste', $planoId))
            : ($this->planos->buscarCorrecaoPorReferencia((string) $ticket)
                ?? throw new EntidadeNaoEncontradaException("Nenhum plano de correção encontrado para o ticket \"{$ticket}\"."));

        if (! $plano->ehCorrecao()) {
            throw new DomainException('Este plano não é de validação de correção.');
        }

        return $this->obterPlano->executar($plano->id()) + [
            'url' => rtrim((string) config('app.frontend_url', 'http://localhost:5180'), '/') . '/planos/' . $plano->id(),
        ];
    }
}
