<?php

namespace Src\Application\Release\Services;

use Src\Domain\PlanoTeste\Entities\PlanoTeste;

/**
 * Sugere go / no-go a partir das metas do plano e das métricas. A decisão final é humana (plano.decisao_go_no_go).
 *
 * sugestao: "pendente" (nenhum teste executado) | "no_go" | "go_com_ressalvas" | "go".
 */
final class AvaliadorGoNoGo
{
    /** @return array{sugestao: string, motivos: string[], criterios_saida: array<int, array{descricao: string, atendido: bool}>} */
    public function avaliar(PlanoTeste $plano, array $m): array
    {
        $qa = $plano->parametrosQa();
        $abertos = $m['defeitos_abertos'];
        $motivosNoGo = [];

        if ($abertos['critica'] > $qa->limiteDefeitosCriticos) {
            $motivosNoGo[] = "{$abertos['critica']} defeito(s) crítico(s) aberto(s) (limite {$qa->limiteDefeitosCriticos}).";
        }
        if ($abertos['alta'] > $qa->limiteDefeitosAltos) {
            $motivosNoGo[] = "{$abertos['alta']} defeito(s) alto(s) aberto(s) (limite {$qa->limiteDefeitosAltos}).";
        }
        if ($m['casos_flow']['reprovados'] > 0) {
            $motivosNoGo[] = "{$m['casos_flow']['reprovados']} caso(s) do Flow reprovado(s).";
        }
        foreach ($m['migracoes_sem_validacao'] as $mg) {
            if ($mg['destrutiva']) {
                $motivosNoGo[] = "Migration destrutiva sem validação no caso #{$mg['numero']} ({$mg['repositorio']}).";
            }
        }

        $execOk = ($m['taxa_execucao'] ?? 0) >= $qa->metaExecucao && $m['casos_teste']['total'] > 0;
        $aprovOk = $m['casos_teste']['executados'] > 0 && ($m['taxa_aprovacao'] ?? 0) >= $qa->metaAprovacao;
        $riscoOk = $m['cobertura_risco']['total'] === 0 || $m['cobertura_risco']['percentual'] >= 100;
        $criterios = $m['cobertura_criterios'];
        $casosFlow = $m['casos_flow'];
        $pendentesCa = $this->criteriosPendentes($m);

        $saida = [
            ['descricao' => '100% dos casos de teste de risco alto/crítico executados', 'atendido' => $riscoOk],
            ['descricao' => "≥ {$this->n($qa->metaExecucao)}% dos casos de teste executados", 'atendido' => $execOk],
            ['descricao' => "≥ {$this->n($qa->metaAprovacao)}% dos casos executados aprovados", 'atendido' => $aprovOk],
            ['descricao' => "Defeitos abertos dentro do limite (críticos ≤ {$qa->limiteDefeitosCriticos}, altos ≤ {$qa->limiteDefeitosAltos})",
                'atendido' => $abertos['critica'] <= $qa->limiteDefeitosCriticos && $abertos['alta'] <= $qa->limiteDefeitosAltos],
            ['descricao' => 'Todos os critérios de aceite avaliados', 'atendido' => $casosFlow['total'] > 0 && $criterios['total'] > 0 && $pendentesCa === 0],
            ['descricao' => 'Toda migration validada por caso do tipo migracao_dados', 'atendido' => $m['migracoes_sem_validacao'] === []],
            ['descricao' => 'Regressão das áreas afetadas executada', 'atendido' => ! $m['regressao']['necessaria'] || $m['regressao']['executada']],
        ];

        if ($motivosNoGo !== []) {
            return ['sugestao' => 'no_go', 'motivos' => $motivosNoGo, 'criterios_saida' => $saida];
        }
        if ($m['casos_teste']['executados'] === 0) {
            return ['sugestao' => 'pendente', 'motivos' => ['Nenhum caso de teste foi executado ainda.'], 'criterios_saida' => $saida];
        }
        if (! $execOk || ! $aprovOk) {
            $motivos = [];
            $execOk || $motivos[] = "Execução de {$this->n((float) ($m['taxa_execucao'] ?? 0))}% abaixo da meta de {$this->n($qa->metaExecucao)}%.";
            $aprovOk || $motivos[] = "Aprovação de {$this->n((float) ($m['taxa_aprovacao'] ?? 0))}% abaixo da meta de {$this->n($qa->metaAprovacao)}%.";

            return ['sugestao' => 'no_go', 'motivos' => $motivos, 'criterios_saida' => $saida];
        }

        $pendencias = [];
        foreach ($saida as $s) {
            $s['atendido'] || $pendencias[] = "Critério de saída pendente: {$s['descricao']}.";
        }
        if ($m['casos_teste']['bloqueado'] > 0) {
            $pendencias[] = "{$m['casos_teste']['bloqueado']} caso(s) de teste bloqueado(s).";
        }
        if ($m['risco_medio_nao_coberto'] > 0) {
            $pendencias[] = "{$m['risco_medio_nao_coberto']} caso(s) de risco médio ainda não executado(s).";
        }
        if ($pendencias !== []) {
            return ['sugestao' => 'go_com_ressalvas', 'motivos' => $pendencias, 'criterios_saida' => $saida];
        }

        return ['sugestao' => 'go', 'motivos' => ['Todos os critérios de saída foram atendidos.'], 'criterios_saida' => $saida];
    }

    private function criteriosPendentes(array $m): int
    {
        return (int) array_sum(array_map(fn ($d) => $d['veredito']['resumo']['pendentes'], $m['por_caso_flow']));
    }

    private function n(float $v): string
    {
        return rtrim(rtrim(number_format($v, 2, '.', ''), '0'), '.');
    }
}
