<?php

namespace Src\Domain\PlanoTeste\Enums;

enum StatusCriterio: string
{
    case PENDENTE = 'pendente';
    case ATENDIDO = 'atendido';
    case NAO_ATENDIDO = 'nao_atendido';

    public function rotulo(): string
    {
        return match ($this) {
            self::PENDENTE => 'Pendente',
            self::ATENDIDO => 'Atendido',
            self::NAO_ATENDIDO => 'Não atendido',
        };
    }
}
