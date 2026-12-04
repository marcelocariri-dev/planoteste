<?php

namespace Src\Domain\CasoTeste\Enums;

enum TipoTeste: string
{
    case FUNCIONAL = 'funcional';
    case REGRESSAO = 'regressao';
    case SMOKE = 'smoke';
    case INTEGRACAO = 'integracao';
    case MIGRACAO_DADOS = 'migracao_dados';
    case NEGATIVO = 'negativo';
    case EXPLORATORIO = 'exploratorio';
    case NAO_FUNCIONAL = 'nao_funcional';
    case ACEITACAO = 'aceitacao';

    public function rotulo(): string
    {
        return match ($this) {
            self::FUNCIONAL => 'Funcional',
            self::REGRESSAO => 'Regressão',
            self::SMOKE => 'Smoke',
            self::INTEGRACAO => 'Integração',
            self::MIGRACAO_DADOS => 'Migração de dados',
            self::NEGATIVO => 'Negativo',
            self::EXPLORATORIO => 'Exploratório',
            self::NAO_FUNCIONAL => 'Não funcional',
            self::ACEITACAO => 'Aceitação',
        };
    }
}
