<?php

namespace Src\Domain\PlanoTeste\Enums;

enum TipoPlano: string
{
    case GERAL = 'geral';
    case CORRECAO = 'correcao';
    case RELEASE = 'release';

    public function rotulo(): string
    {
        return match ($this) {
            self::GERAL => 'Geral',
            self::CORRECAO => 'Validação de correção',
            self::RELEASE => 'Release/Hotfix',
        };
    }
}
