<?php

namespace Src\Domain\Release\Enums;

enum DecisaoGoNoGo: string
{
    case GO = 'go';
    case NO_GO = 'no_go';
    case GO_COM_RESSALVAS = 'go_com_ressalvas';

    public function rotulo(): string
    {
        return match ($this) {
            self::GO => 'Go',
            self::NO_GO => 'No-Go',
            self::GO_COM_RESSALVAS => 'Go com ressalvas',
        };
    }
}
