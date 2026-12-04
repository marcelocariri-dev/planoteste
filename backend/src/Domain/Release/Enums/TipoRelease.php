<?php

namespace Src\Domain\Release\Enums;

enum TipoRelease: string
{
    case RELEASE = 'release';
    case HOTFIX = 'hotfix';
    case OUTRO = 'outro';

    public function rotulo(): string
    {
        return match ($this) {
            self::RELEASE => 'Release',
            self::HOTFIX => 'Hotfix',
            self::OUTRO => 'Outro',
        };
    }
}
