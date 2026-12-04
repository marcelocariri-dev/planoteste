<?php

namespace Src\Domain\Flow\Enums;

enum SituacaoSincronizacao: string
{
    case PENDENTE = 'pendente';
    case PROCESSANDO = 'processando';
    case SINCRONIZADO = 'sincronizado';
    case ERRO = 'erro';
    case DESCARTADO = 'descartado';
    case MANUAL = 'manual';

    public function rotulo(): string
    {
        return match ($this) {
            self::PENDENTE => 'Pendente no Flow',
            self::PROCESSANDO => 'Processando',
            self::SINCRONIZADO => 'Sincronizado',
            self::ERRO => 'Erro',
            self::DESCARTADO => 'Descartado',
            self::MANUAL => 'Aplicado manualmente',
        };
    }

    /** Ainda precisa ser aplicada no Flow. */
    public function emAberto(): bool
    {
        return in_array($this, [self::PENDENTE, self::PROCESSANDO, self::ERRO], true);
    }
}
