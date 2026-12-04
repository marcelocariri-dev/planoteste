<?php

namespace Src\Domain\Codigo\ValueObjects;

/** Arquivo de um commit já classificado (módulo, migration, crítico). */
final class ArquivoAlterado
{
    public function __construct(
        public readonly string $caminho,
        public readonly string $status,
        public readonly int $adicionadas,
        public readonly int $removidas,
        public readonly ?string $modulo = null,
        public readonly bool $migration = false,
        public readonly bool $critico = false,
        public readonly ?string $motivoCritico = null,
    ) {
    }

    public function toArray(): array
    {
        return [
            'caminho' => $this->caminho,
            'status' => $this->status,
            'adicionadas' => $this->adicionadas,
            'removidas' => $this->removidas,
            'modulo' => $this->modulo,
            'migration' => $this->migration,
            'critico' => $this->critico,
            'motivo_critico' => $this->motivoCritico,
        ];
    }
}
