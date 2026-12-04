<?php

namespace Src\Application\Release\Services;

use Src\Application\PlanoTeste\Services\ResultadosDoPlano;
use Src\Domain\Codigo\Repositories\AnaliseCommitRepositoryInterface;
use Src\Domain\Execucao\Entities\Execucao;
use Src\Domain\Execucao\Enums\ResultadoExecucao;
use Src\Domain\Flow\Enums\StatusQaCaso;
use Src\Domain\Flow\Repositories\CasoFlowRepositoryInterface;
use Src\Domain\Execucao\Repositories\ExecucaoRepositoryInterface;
use Src\Domain\PlanoTeste\Enums\VeredictoCorrecao;
use Src\Domain\Shared\Enums\NivelRisco;

/**
 * Métricas de qualidade de uma release (plano tipo release). Tudo é calculado na hora; nada é gravado.
 */
final class MetricasQualidadeRelease
{
    public function __construct(
        private readonly ResultadosDoPlano $resultados,
        private readonly CasoFlowRepositoryInterface $casosFlow,
        private readonly AnaliseCommitRepositoryInterface $analises,
        private readonly ExecucaoRepositoryInterface $execucoes,
    ) {
    }

    public function calcular(int $planoId): array
    {
        ['casos' => $casos] = $this->resultados->carregar($planoId);
        $casosFlow = $this->casosFlow->listarPorPlano($planoId);
        $analises = $this->analises->listarPorPlano($planoId);
        $ids = array_map(fn ($c) => $c->id(), $casos);
        $ultimas = $this->execucoes->ultimas($ids);
        $falhas = $this->execucoes->falhasDosCasos($ids);

        $total = count($casos);
        $conta = fn (?ResultadoExecucao $r) => count(array_filter($casos, fn ($c) => $c->resultadoAtual() === $r));
        $passou = $conta(ResultadoExecucao::PASSOU);
        $falhou = $conta(ResultadoExecucao::FALHOU);
        $bloqueado = $conta(ResultadoExecucao::BLOQUEADO);
        $executados = $passou + $falhou + $bloqueado;

        // casos de teste por caso do Flow
        $porFlow = [];
        foreach ($casos as $c) {
            if ($c->qa()->casoFlowId !== null) {
                $porFlow[$c->qa()->casoFlowId][] = $c;
            }
        }
        $analisesPorFlow = [];
        foreach ($analises as $a) {
            $analisesPorFlow[$a->casoFlowId()][] = $a;
        }

        // critérios, cobertura e veredito por caso do Flow
        $criteriosTotal = $criteriosCobertos = 0;
        $detalhe = [];
        $flowCobertos = 0;
        $migracoesSemValidacao = [];
        $defeitosAbertosPorFlow = [];

        foreach ($casosFlow as $cf) {
            $meus = $porFlow[$cf->id()] ?? [];
            $codigos = $cf->codigosDosCriterios();
            $cobertos = array_values(array_filter($codigos, function (string $codigo) use ($meus) {
                foreach ($meus as $c) {
                    if (in_array($codigo, $c->qa()->criterios, true)) {
                        return true;
                    }
                }

                return false;
            }));
            $criteriosTotal += count($codigos);
            $criteriosCobertos += count($cobertos);

            $resultadosCasos = array_map(fn ($c) => $c->resultadoAtual(), $meus);
            $veredito = VeredictoCorrecao::calcular($cf->criterios()->toArray(), $resultadosCasos);
            $conta2 = fn (?string $v) => count(array_filter($resultadosCasos, fn ($r) => ($r?->value) === $v));

            $minhasAnalises = $analisesPorFlow[$cf->id()] ?? [];
            if ($meus !== [] && $minhasAnalises !== []) {
                $flowCobertos++;
            }

            $migracaoValidada = (bool) array_filter($meus, fn ($c) => $c->qa()->tipoTeste->value === 'migracao_dados' && $c->resultadoAtual() === ResultadoExecucao::PASSOU);
            foreach ($minhasAnalises as $a) {
                if ($a->temMigration() && ! $migracaoValidada) {
                    $migracoesSemValidacao[] = ['caso_flow_id' => $cf->id(), 'numero' => $cf->numero(), 'repositorio' => $a->repositorio(),
                        'sha' => $a->sha(), 'destrutiva' => $a->migracaoDestrutiva()];
                }
            }

            $abertos = 0;
            foreach ($meus as $c) {
                $u = $ultimas[$c->id()] ?? null;
                if ($u && $u->resultado() === ResultadoExecucao::FALHOU && ! $u->defeitoResolvido()) {
                    $abertos++;
                }
            }
            $defeitosAbertosPorFlow[$cf->id()] = $abertos;

            $niveis = array_map(fn ($a) => $a->riscoNivel(), $minhasAnalises);
            $ordem = ['baixo' => 1, 'medio' => 2, 'alto' => 3, 'critico' => 4];
            usort($niveis, fn ($x, $y) => $ordem[$y] <=> $ordem[$x]);

            $detalhe[$cf->id()] = [
                'caso_flow_id' => $cf->id(),
                'numero' => $cf->numero(),
                'veredito' => [
                    'valor' => $veredito->value,
                    'rotulo' => $veredito->rotulo(),
                    'resumo' => $cf->criterios()->resumo() + [
                        'casos_total' => count($meus),
                        'casos_passou' => $conta2('passou'),
                        'casos_falhou' => $conta2('falhou'),
                        'casos_bloqueado' => $conta2('bloqueado'),
                        'casos_nao_executado' => $conta2(null),
                    ],
                ],
                'casos_teste' => count($meus),
                'criterios_total' => count($codigos),
                'criterios_cobertos' => count($cobertos),
                'criterios_sem_caso' => array_values(array_diff($codigos, $cobertos)),
                'defeitos_abertos' => $abertos,
                'analises' => [
                    'total' => count($minhasAnalises),
                    'tem_migration' => (bool) array_filter($minhasAnalises, fn ($a) => $a->temMigration()),
                    'migration_destrutiva' => (bool) array_filter($minhasAnalises, fn ($a) => $a->migracaoDestrutiva()),
                    'altera_regra_critica' => (bool) array_filter($minhasAnalises, fn ($a) => $a->alteraRegraCritica()),
                    'risco_nivel' => $niveis[0] ?? null,
                    'fatos_verificados' => $minhasAnalises !== [] && ! array_filter($minhasAnalises, fn ($a) => ($a->dados()['fonte_fatos'] ?? '') !== 'git_local'),
                    'sem_commit' => $minhasAnalises === [],
                ],
            ];
        }

        // risco dos casos de teste (alto/crítico)
        $altos = array_filter($casos, fn ($c) => $c->qa()->riscoNivel()?->exigeAtencao());
        $altosExecutados = array_filter($altos, fn ($c) => $c->resultadoAtual() !== null);

        // defeitos
        $abertosSev = ['critica' => 0, 'alta' => 0, 'media' => 0, 'baixa' => 0, 'sem_severidade' => 0];
        foreach ($ultimas as $u) {
            if ($u->resultado() === ResultadoExecucao::FALHOU && ! $u->defeitoResolvido()) {
                $abertosSev[$u->severidade()?->value ?? 'sem_severidade']++;
            }
        }
        $abertosTotal = array_sum($abertosSev);
        $distintos = [];
        foreach ($falhas as $f) {
            /** @var Execucao $f */
            $distintos[$f->defeitoRef() !== null ? 'ref:' . mb_strtolower($f->defeitoRef()) : 'exec:' . $f->id()] = true;
        }
        $defeitosDistintos = count($distintos);
        $arquivosTotal = (int) array_sum(array_map(fn ($a) => $a->arquivosQtde(), $analises));

        $avaliados = array_filter($casosFlow, fn ($c) => in_array($c->statusQa(), [StatusQaCaso::APROVADO, StatusQaCaso::REPROVADO, StatusQaCaso::BLOQUEADO], true));
        $reprovados = array_filter($casosFlow, fn ($c) => $c->statusQa() === StatusQaCaso::REPROVADO);
        $pct = fn (int|float $a, int|float $b) => $b > 0 ? round($a / $b * 100, 1) : null;

        $regressaoExecutada = (bool) array_filter($casos, fn ($c) => $c->qa()->tipoTeste->value === 'regressao' && in_array($c->resultadoAtual(), [ResultadoExecucao::PASSOU, ResultadoExecucao::FALHOU], true));
        $precisaRegressao = (bool) array_filter($analises, fn ($a) => ! empty($a->dados()['areas_regressao']));

        $statusQa = array_fill_keys(array_column(StatusQaCaso::cases(), 'value'), 0);
        foreach ($casosFlow as $cf) {
            $statusQa[$cf->statusQa()->value]++;
        }

        return [
            'casos_teste' => ['total' => $total, 'passou' => $passou, 'falhou' => $falhou, 'bloqueado' => $bloqueado,
                'nao_executado' => $total - $executados, 'executados' => $executados],
            'taxa_execucao' => $pct($executados, $total),
            'taxa_aprovacao' => $pct($passou, $executados),
            'taxa_bloqueio' => $pct($bloqueado, $total),
            'cobertura_criterios' => ['total' => $criteriosTotal, 'cobertos' => $criteriosCobertos, 'percentual' => $pct($criteriosCobertos, $criteriosTotal)],
            'cobertura_risco' => ['total' => count($altos), 'executados' => count($altosExecutados), 'percentual' => $pct(count($altosExecutados), count($altos))],
            'cobertura_casos_flow' => ['total' => count($casosFlow), 'cobertos' => $flowCobertos, 'percentual' => $pct($flowCobertos, count($casosFlow))],
            'densidade_defeitos' => [
                'defeitos' => $defeitosDistintos,
                'por_caso_flow' => count($casosFlow) ? round($defeitosDistintos / count($casosFlow), 2) : null,
                'por_10_arquivos' => $arquivosTotal > 0 ? round($defeitosDistintos / ($arquivosTotal / 10), 2) : null,
                'arquivos_alterados' => $arquivosTotal,
            ],
            'defeitos_abertos' => $abertosSev + ['total' => $abertosTotal],
            'taxa_retorno' => $pct(count($reprovados), count($avaliados)),
            'casos_flow' => [
                'total' => count($casosFlow), 'avaliados' => count($avaliados), 'reprovados' => count($reprovados),
                'por_status_qa' => $statusQa,
                'sem_commit' => count(array_filter($detalhe, fn ($d) => $d['analises']['sem_commit'])),
                'sem_casos_teste' => count(array_filter($detalhe, fn ($d) => $d['casos_teste'] === 0)),
            ],
            'migracoes_sem_validacao' => $migracoesSemValidacao,
            'regressao' => ['necessaria' => $precisaRegressao, 'executada' => $regressaoExecutada],
            'risco_medio_nao_coberto' => count(array_filter($casos, fn ($c) => $c->qa()->riscoNivel() === NivelRisco::MEDIO && $c->resultadoAtual() === null)),
            'por_caso_flow' => $detalhe,
        ];
    }
}
