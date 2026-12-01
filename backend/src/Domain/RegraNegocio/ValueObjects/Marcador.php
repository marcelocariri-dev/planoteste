<?php

namespace Src\Domain\RegraNegocio\ValueObjects;

use Src\Domain\CasoTeste\Enums\Prioridade;
use Src\Domain\RegraNegocio\Enums\TipoMarcador;

/** Trecho da regra marcado com uma tag. Um "caso" pode conter regra, critério, exceção e dúvida. */
final class Marcador
{
    /** @param Marcador[] $filhos */
    public function __construct(
        public readonly TipoMarcador $tipo,
        public readonly string $titulo,
        public readonly string $conteudo,
        public readonly int $linha,
        public readonly ?Prioridade $prioridade = null,
        public readonly ?string $numero = null,
        public readonly array $filhos = [],
        public readonly ?int $linhaPai = null,
    ) {
    }

    public function toArray(): array
    {
        return [
            'tipo' => $this->tipo->value,
            'tipo_rotulo' => $this->tipo->rotulo(),
            'numero' => $this->numero,
            'titulo' => $this->titulo,
            'conteudo' => $this->conteudo,
            'linha' => $this->linha,
            'prioridade' => $this->prioridade?->value,
            'linha_pai' => $this->linhaPai, // linha do caso que contém esta tag (null = tag solta)
        ];
    }
}
