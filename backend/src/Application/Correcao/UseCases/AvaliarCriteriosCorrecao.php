<?php

namespace Src\Application\Correcao\UseCases;

use Src\Application\PlanoTeste\UseCases\ObterPlanoTeste;
use Src\Application\Shared\TransactionManagerInterface;
use Src\Domain\PlanoTeste\Entities\PlanoTeste;
use Src\Domain\PlanoTeste\Repositories\PlanoTesteRepositoryInterface;
use Src\Domain\Shared\Exceptions\DomainException;
use Src\Domain\Shared\Exceptions\EntidadeNaoEncontradaException;

/** Marca critérios de aceite de um plano de correção como atendidos ou não atendidos. */
final class AvaliarCriteriosCorrecao
{
    public const AVALIADOR_PADRAO = 'Claude (MCP)';

    public function __construct(
        private readonly PlanoTesteRepositoryInterface $planos,
        private readonly ObterPlanoTeste $obterPlano,
        private readonly TransactionManagerInterface $transacao,
    ) {
    }

    /**
     * @param array<int, array{codigo: string, atendido: bool, evidencia?: ?string}> $avaliacoes
     * @return array plano detalhado (com critérios, casos e veredito)
     */
    public function executar(int $planoId, array $avaliacoes, ?string $avaliadoPor = null): array
    {
        $plano = $this->planos->buscarPorId($planoId)
            ?? throw EntidadeNaoEncontradaException::para('Plano de teste', $planoId);

        if (! $plano->ehCorrecao()) {
            throw new DomainException('Este plano não é de validação de correção; não possui critérios de aceite.');
        }
        if ($avaliacoes === []) {
            throw new DomainException('Informe ao menos uma avaliação de critério.');
        }

        $avaliador = trim((string) $avaliadoPor) ?: self::AVALIADOR_PADRAO;

        $this->transacao->executar(function () use ($plano, $avaliacoes, $avaliador) {
            foreach ($avaliacoes as $a) {
                $a = (array) $a;
                $plano->avaliarCriterio(
                    (string) ($a['codigo'] ?? ''),
                    filter_var($a['atendido'] ?? null, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE)
                        ?? throw new DomainException('Informe "atendido" (true/false) para cada critério.'),
                    $a['evidencia'] ?? null,
                    $avaliador,
                );
            }
            $this->planos->salvar($plano);
        });

        return $this->obterPlano->executar($planoId);
    }
}
