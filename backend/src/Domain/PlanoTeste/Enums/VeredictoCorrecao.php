<?php

namespace Src\Domain\PlanoTeste\Enums;

use Src\Domain\Execucao\Enums\ResultadoExecucao;

/** Conclusão sobre a correção: aprovada, reprovada ou pendente de avaliação/execução. */
enum VeredictoCorrecao: string
{
    case APROVADA = 'aprovada';
    case REPROVADA = 'reprovada';
    case PENDENTE = 'pendente';

    public function rotulo(): string
    {
        return match ($this) {
            self::APROVADA => 'Aprovado no escopo testado',
            self::REPROVADA => 'Reprovado',
            self::PENDENTE => 'Inconclusivo / pendente',
        };
    }

    /**
     * @param  array<int, array{status?: string}>  $criterios  critérios de aceite do plano
     * @param  array<int, ?ResultadoExecucao>  $resultadosCasos  último resultado de cada caso (null = não executado)
     *
     * - reprovada: algum critério não atendido OU algum caso falhou;
     * - aprovada: há critérios e casos, todos os critérios atendidos e todos os casos com resultado "passou"
     *   (bloqueado ou não executado impedem a aprovação);
     * - pendente: nos demais casos.
     */
    public static function calcular(array $criterios, array $resultadosCasos): self
    {
        $statusCriterios = array_map(fn (array $c) => $c['status'] ?? StatusCriterio::PENDENTE->value, $criterios);

        if (in_array(StatusCriterio::NAO_ATENDIDO->value, $statusCriterios, true)
            || in_array(ResultadoExecucao::FALHOU, $resultadosCasos, true)) {
            return self::REPROVADA;
        }

        $todosCriteriosAtendidos = $statusCriterios !== []
            && count(array_filter($statusCriterios, fn ($s) => $s === StatusCriterio::ATENDIDO->value)) === count($statusCriterios);
        $todosCasosPassaram = $resultadosCasos !== []
            && count(array_filter($resultadosCasos, fn ($r) => $r === ResultadoExecucao::PASSOU)) === count($resultadosCasos);

        return $todosCriteriosAtendidos && $todosCasosPassaram ? self::APROVADA : self::PENDENTE;
    }
}
