<?php

namespace Src\Domain\Execucao\Enums;

/** Severidade do defeito (atributo da execução que falhou, não do caso de teste). */
enum Severidade: string
{
    case CRITICA = 'critica';
    case ALTA = 'alta';
    case MEDIA = 'media';
    case BAIXA = 'baixa';

    public function rotulo(): string
    {
        return match ($this) {
            self::CRITICA => 'Crítica',
            self::ALTA => 'Alta',
            self::MEDIA => 'Média',
            self::BAIXA => 'Baixa',
        };
    }
}
