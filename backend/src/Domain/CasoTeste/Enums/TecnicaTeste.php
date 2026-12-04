<?php

namespace Src\Domain\CasoTeste\Enums;

enum TecnicaTeste: string
{
    case PARTICAO_EQUIVALENCIA = 'particao_equivalencia';
    case VALOR_LIMITE = 'valor_limite';
    case TABELA_DECISAO = 'tabela_decisao';
    case TRANSICAO_ESTADO = 'transicao_estado';
    case CASO_DE_USO = 'caso_de_uso';
    case EXPLORATORIA = 'exploratoria';
    case SUPOSICAO_ERRO = 'suposicao_erro';
    case BASEADA_CHECKLIST = 'baseada_checklist';

    public function rotulo(): string
    {
        return match ($this) {
            self::PARTICAO_EQUIVALENCIA => 'Partição de equivalência',
            self::VALOR_LIMITE => 'Análise de valor limite',
            self::TABELA_DECISAO => 'Tabela de decisão',
            self::TRANSICAO_ESTADO => 'Transição de estado',
            self::CASO_DE_USO => 'Caso de uso',
            self::EXPLORATORIA => 'Exploratória',
            self::SUPOSICAO_ERRO => 'Suposição de erro',
            self::BASEADA_CHECKLIST => 'Baseada em checklist',
        };
    }
}
