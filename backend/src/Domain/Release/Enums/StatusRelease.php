<?php

namespace Src\Domain\Release\Enums;

enum StatusRelease: string
{
    case PLANEJADA = 'planejada';
    case EM_TESTE = 'em_teste';
    case APROVADA = 'aprovada';
    case REPROVADA = 'reprovada';
    case LIBERADA = 'liberada';
    case CANCELADA = 'cancelada';

    public function rotulo(): string
    {
        return match ($this) {
            self::PLANEJADA => 'Planejada',
            self::EM_TESTE => 'Em teste',
            self::APROVADA => 'Aprovada',
            self::REPROVADA => 'Reprovada',
            self::LIBERADA => 'Liberada',
            self::CANCELADA => 'Cancelada',
        };
    }
}
