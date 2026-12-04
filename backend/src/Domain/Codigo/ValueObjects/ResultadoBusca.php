<?php

namespace Src\Domain\Codigo\ValueObjects;

/** Uma ocorrência de busca no código. */
final class ResultadoBusca
{
    public function __construct(
        public readonly string $repositorio,
        public readonly string $caminho,
        public readonly int $linha,
        public readonly string $texto,
    ) {
    }

    public function toArray(): array
    {
        return ['repositorio' => $this->repositorio, 'caminho' => $this->caminho, 'linha' => $this->linha, 'texto' => $this->texto];
    }
}
