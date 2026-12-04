<?php

namespace Src\Application\Codigo\UseCases;

use Src\Application\Flow\Services\LocalizadorCasoFlow;
use Src\Domain\Codigo\Entities\ConsultaCodigo;
use Src\Domain\Codigo\Repositories\ConsultaCodigoRepositoryInterface;
use Src\Domain\PlanoTeste\Repositories\PlanoTesteRepositoryInterface;
use Src\Domain\Shared\Exceptions\EntidadeNaoEncontradaException;

/** Grava "o que foi dito sobre o código": pergunta, conclusão e referências (arquivo/linhas). */
final class RegistrarConsultaCodigo
{
    public function __construct(
        private readonly ConsultaCodigoRepositoryInterface $consultas,
        private readonly LocalizadorCasoFlow $localizador,
        private readonly PlanoTesteRepositoryInterface $planos,
    ) {
    }

    /**
     * @param array{pergunta: string, conclusao: string, caso?: ?int, versao?: ?string, caso_flow_id?: ?int, plano_id?: ?int, caso_teste_id?: ?int,
     *   referencias?: array, tags?: array, confianca?: ?string, autor?: ?string, autor_tipo?: ?string} $d
     */
    public function executar(array $d): array
    {
        $casoFlowId = isset($d['caso_flow_id']) ? (int) $d['caso_flow_id'] : null;
        $planoId = isset($d['plano_id']) ? (int) $d['plano_id'] : null;

        if (! empty($d['caso'])) {
            $caso = $this->localizador->porNumero((int) $d['caso'], $d['versao'] ?? null);
            $casoFlowId = $caso->id();
            $planoId ??= $caso->planoId();
        } elseif ($casoFlowId !== null) {
            $planoId ??= $this->localizador->porId($casoFlowId)->planoId();
        }
        if ($planoId !== null && $this->planos->buscarPorId($planoId) === null) {
            throw EntidadeNaoEncontradaException::para('Plano de teste', $planoId);
        }

        $consulta = ConsultaCodigo::criar(
            (string) ($d['pergunta'] ?? ''), (string) ($d['conclusao'] ?? ''), $planoId, $casoFlowId,
            isset($d['caso_teste_id']) ? (int) $d['caso_teste_id'] : null,
            (array) ($d['referencias'] ?? []), (array) ($d['tags'] ?? []),
            (string) ($d['autor_tipo'] ?? 'ia'), $d['autor'] ?? null, $d['confianca'] ?? null,
        );

        return $this->consultas->salvar($consulta)->toArray();
    }
}
