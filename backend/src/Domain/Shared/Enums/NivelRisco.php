<?php

namespace Src\Domain\Shared\Enums;

/** Nível de risco = probabilidade (1-3) x impacto (1-3): 1-2 baixo, 3-4 médio, 6 alto, 9 crítico. */
enum NivelRisco: string
{
    case BAIXO = 'baixo';
    case MEDIO = 'medio';
    case ALTO = 'alto';
    case CRITICO = 'critico';

    public static function calcular(int $probabilidade, int $impacto): self
    {
        $produto = max(1, min(3, $probabilidade)) * max(1, min(3, $impacto));

        return match (true) {
            $produto >= 9 => self::CRITICO,
            $produto >= 6 => self::ALTO,
            $produto >= 3 => self::MEDIO,
            default => self::BAIXO,
        };
    }

    public function rotulo(): string
    {
        return match ($this) {
            self::BAIXO => 'Baixo',
            self::MEDIO => 'Médio',
            self::ALTO => 'Alto',
            self::CRITICO => 'Crítico',
        };
    }

    /** Alto e crítico exigem execução obrigatória e evidência. */
    public function exigeAtencao(): bool
    {
        return $this === self::ALTO || $this === self::CRITICO;
    }
}
