<?php

namespace Src\Application\Flow\UseCases;

use Src\Application\Flow\Services\LocalizadorCasoFlow;
use Src\Domain\Flow\Repositories\CasoFlowRepositoryInterface;
use Src\Domain\PlanoTeste\Repositories\PlanoTesteRepositoryInterface;
use Src\Domain\Shared\Exceptions\DomainException;

/** Marca critérios de aceite de um caso do Flow como atendidos ou não atendidos. */
final class AvaliarCriteriosCasoFlow
{
    public const AVALIADOR_PADRAO = 'Claude (MCP)';

    public function __construct(
        private readonly LocalizadorCasoFlow $localizador,
        private readonly CasoFlowRepositoryInterface $casos,
        private readonly PlanoTesteRepositoryInterface $planos,
    ) {
    }

    /** @param array<int, array{codigo: string, atendido: bool, evidencia?: ?string}> $avaliacoes */
    public function executar(int $casoFlowId, array $avaliacoes, ?string $avaliadoPor = null): array
    {
        return $this->aplicar($this->localizador->porId($casoFlowId), $avaliacoes, $avaliadoPor);
    }

    public function executarPorNumero(int $numero, ?string $versao, array $avaliacoes, ?string $avaliadoPor = null): array
    {
        return $this->aplicar($this->localizador->porNumero($numero, $versao), $avaliacoes, $avaliadoPor);
    }

    private function aplicar(\Src\Domain\Flow\Entities\CasoFlow $caso, array $avaliacoes, ?string $avaliadoPor): array
    {
        if ($avaliacoes === []) {
            throw new DomainException('Informe ao menos uma avaliação de critério.');
        }
        if ($caso->planoId()) {
            $this->planos->buscarPorId($caso->planoId())?->garantirEditavel();
        }
        $avaliador = trim((string) $avaliadoPor) ?: self::AVALIADOR_PADRAO;

        foreach ($avaliacoes as $a) {
            $a = (array) $a;
            $caso->avaliarCriterio(
                (string) ($a['codigo'] ?? ''),
                filter_var($a['atendido'] ?? null, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE)
                    ?? throw new DomainException('Informe "atendido" (true/false) para cada critério.'),
                $a['evidencia'] ?? null,
                $avaliador,
            );
        }

        return $this->casos->salvar($caso)->toArray();
    }
}
