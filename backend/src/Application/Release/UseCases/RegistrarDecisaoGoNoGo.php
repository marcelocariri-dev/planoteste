<?php

namespace Src\Application\Release\UseCases;

use Src\Application\PlanoTeste\UseCases\ObterPlanoTeste;
use Src\Application\Shared\TransactionManagerInterface;
use Src\Domain\PlanoTeste\Repositories\PlanoTesteRepositoryInterface;
use Src\Domain\Release\Enums\DecisaoGoNoGo;
use Src\Domain\Release\Enums\StatusRelease;
use Src\Domain\Release\Repositories\ReleaseRepositoryInterface;
use Src\Domain\Shared\Exceptions\DomainException;
use Src\Domain\Shared\Exceptions\EntidadeNaoEncontradaException;

/** Registra a decisão humana de go/no-go e reflete na situação da release (go -> aprovada; no_go -> reprovada). */
final class RegistrarDecisaoGoNoGo
{
    public function __construct(
        private readonly PlanoTesteRepositoryInterface $planos,
        private readonly ReleaseRepositoryInterface $releases,
        private readonly ObterPlanoTeste $obterPlano,
        private readonly TransactionManagerInterface $transacao,
    ) {
    }

    public function executar(int $planoId, string $decisao, ?string $justificativa, ?string $por): array
    {
        $plano = $this->planos->buscarPorId($planoId) ?? throw EntidadeNaoEncontradaException::para('Plano de teste', $planoId);
        $decisaoEnum = DecisaoGoNoGo::tryFrom($decisao) ?? throw new DomainException('Decisão inválida. Use: go, no_go ou go_com_ressalvas.');

        $this->transacao->executar(function () use ($plano, $decisaoEnum, $justificativa, $por) {
            $plano->registrarDecisao($decisaoEnum, $justificativa, $por);
            $this->planos->salvar($plano);

            if ($plano->releaseId() !== null && ($release = $this->releases->buscarPorId($plano->releaseId())) !== null) {
                $release->alterarStatus($decisaoEnum === DecisaoGoNoGo::NO_GO ? StatusRelease::REPROVADA : StatusRelease::APROVADA);
                $this->releases->salvar($release);
            }
        });

        return $this->obterPlano->executar($planoId);
    }
}
