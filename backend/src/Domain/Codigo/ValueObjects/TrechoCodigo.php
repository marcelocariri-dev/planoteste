<?php

namespace Src\Domain\Codigo\ValueObjects;

/** Trecho numerado de um arquivo de código. */
final class TrechoCodigo
{
    /** @param array<int, array{numero: int, texto: string}> $linhas */
    public function __construct(
        public readonly string $repositorio,
        public readonly string $caminho,
        public readonly ?string $ref,
        public readonly int $linhaInicio,
        public readonly int $linhaFim,
        public readonly int $totalLinhas,
        public readonly array $linhas,
        public readonly bool $truncado = false,
    ) {
    }

    public function toArray(): array
    {
        return [
            'repositorio' => $this->repositorio,
            'caminho' => $this->caminho,
            'ref' => $this->ref,
            'linha_inicio' => $this->linhaInicio,
            'linha_fim' => $this->linhaFim,
            'total_linhas' => $this->totalLinhas,
            'truncado' => $this->truncado,
            'linhas' => $this->linhas,
        ];
    }
}
