<?php

namespace Src\Application\Codigo\UseCases;

use Src\Application\Flow\Services\LocalizadorCasoFlow;
use Src\Domain\Codigo\Repositories\ConsultaCodigoRepositoryInterface;

final class ListarConsultasCodigo
{
    public function __construct(
        private readonly ConsultaCodigoRepositoryInterface $consultas,
        private readonly LocalizadorCasoFlow $localizador,
    ) {
    }

    /** @param ?int $caso número do caso no Flow; $casoFlowId id interno */
    public function executar(?int $caso = null, ?int $planoId = null, ?string $busca = null, ?int $casoFlowId = null, ?string $versao = null): array
    {
        if ($caso !== null) {
            $casoFlowId = $this->localizador->porNumero($caso, $versao)->id();
        }

        return array_map(fn ($c) => $c->toArray(), $this->consultas->listar($planoId, $casoFlowId, $busca !== null && trim($busca) !== '' ? trim($busca) : null));
    }
}
