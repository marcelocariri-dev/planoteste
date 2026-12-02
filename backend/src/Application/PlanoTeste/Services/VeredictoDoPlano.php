<?php

namespace Src\Application\PlanoTeste\Services;

use Src\Domain\CasoTeste\Entities\CasoTeste;
use Src\Domain\PlanoTeste\Entities\PlanoTeste;
use Src\Domain\PlanoTeste\Enums\VeredictoCorrecao;

/**
 * Calcula o veredito de um plano de correção cruzando critérios de aceite (no plano) e resultados dos casos.
 */
final class VeredictoDoPlano
{
    /**
     * @param CasoTeste[] $casos casos já com o resultado atual definido
     * @return array{valor: string, rotulo: string, resumo: array<string, int>}|null  null para planos que não são de correção
     */
    public function calcular(PlanoTeste $plano, array $casos): ?array
    {
        if (! $plano->ehCorrecao()) {
            return null;
        }

        $resultados = array_map(fn (CasoTeste $c) => $c->resultadoAtual(), $casos);
        $veredito = VeredictoCorrecao::calcular($plano->criteriosAceite(), $resultados);

        $contaCasos = fn (?string $valor) => count(array_filter($resultados, fn ($r) => ($r?->value) === $valor));

        return [
            'valor' => $veredito->value,
            'rotulo' => $veredito->rotulo(),
            'resumo' => $plano->resumoCriterios() + [
                'casos_total' => count($casos),
                'casos_passou' => $contaCasos('passou'),
                'casos_falhou' => $contaCasos('falhou'),
                'casos_bloqueado' => $contaCasos('bloqueado'),
                'casos_nao_executado' => $contaCasos(null),
            ],
        ];
    }
}
