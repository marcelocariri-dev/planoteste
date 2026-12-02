<?php

namespace Src\Domain\PlanoTeste\Enums;

/** Sistema de onde veio o ticket que originou um plano de correção. */
enum OrigemExterna: string
{
    case SOFTFLOW = 'softflow';
    case FLOW = 'flow';
    case BRAINIAC = 'brainiac';
    case OUTRO = 'outro';

    public function rotulo(): string
    {
        return match ($this) {
            self::SOFTFLOW => 'SoftFlow',
            self::FLOW => 'Flow',
            self::BRAINIAC => 'Brainiac',
            self::OUTRO => 'Outro',
        };
    }
}
