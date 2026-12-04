<?php

namespace Src\Domain\Flow\Enums;

enum StatusQaCaso: string
{
    case PENDENTE = 'pendente';
    case EM_TESTE = 'em_teste';
    case APROVADO = 'aprovado';
    case REPROVADO = 'reprovado';
    case BLOQUEADO = 'bloqueado';

    public function rotulo(): string
    {
        return match ($this) {
            self::PENDENTE => 'Pendente',
            self::EM_TESTE => 'Em teste',
            self::APROVADO => 'Aprovado',
            self::REPROVADO => 'Reprovado',
            self::BLOQUEADO => 'Bloqueado',
        };
    }
}
