<?php

namespace Src\Domain\PlanoTeste\Enums;

/** Etapa do fluxo de análise: triagem do report ou homologação da correção. */
enum EtapaCorrecao: string
{
    case REPORT = 'report';
    case CORRECAO = 'correcao';

    public function rotulo(): string
    {
        return match ($this) {
            self::REPORT => 'Triagem do report',
            self::CORRECAO => 'Validação da correção',
        };
    }
}
