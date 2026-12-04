<?php

namespace Src\Application\Flow\Services;

use DateTimeImmutable;
use Src\Domain\CasoTeste\Entities\CasoTeste;
use Src\Domain\Execucao\Entities\Execucao;
use Src\Domain\Execucao\Enums\ResultadoExecucao;
use Src\Domain\Flow\Entities\CasoFlow;
use Src\Domain\Flow\Enums\StatusQaCaso;
use Src\Domain\PlanoTeste\Entities\PlanoTeste;
use Src\Domain\PlanoTeste\Enums\VeredictoCorrecao;
use Src\Domain\Release\Entities\Release;

/** Monta o texto pronto para colar como anotação no caso do Flow. Sem dados pessoais de clientes. */
final class MontadorAnotacaoFlow
{
    /**
     * @param CasoTeste[] $casosTeste casos de teste do caso do Flow (já com resultado atual)
     * @param array<int, Execucao> $ultimasExecucoes última execução por caso de teste
     * @param array{nome: string, id: ?int}|null $destino
     */
    public function montar(
        CasoFlow $caso, Release $release, PlanoTeste $plano, StatusQaCaso $status, ?array $destino, array $casosTeste, array $ultimasExecucoes,
        ?string $comentario = null, ?string $por = null, ?DateTimeImmutable $em = null,
    ): string {
        $em ??= new DateTimeImmutable();
        $conta = fn (ResultadoExecucao $r) => count(array_filter($casosTeste, fn (CasoTeste $c) => $c->resultadoAtual() === $r));
        $passou = $conta(ResultadoExecucao::PASSOU);
        $falhou = $conta(ResultadoExecucao::FALHOU);
        $bloqueado = $conta(ResultadoExecucao::BLOQUEADO);
        $executados = $passou + $falhou + $bloqueado;

        $parecer = $caso->parecer() ?: VeredictoCorrecao::calcular($caso->criterios()->toArray(), array_map(fn ($c) => $c->resultadoAtual(), $casosTeste))->rotulo();
        $linhas = [];
        $linhas[] = "[QA - Plano de Teste] Caso #{$caso->numero()} – Release {$release->versao()}";
        $linhas[] = 'Resultado: ' . mb_strtoupper($status->rotulo()) . " ({$parecer})"
            . ' | Status sugerido no Flow: ' . ($destino['nome'] ?? 'sem alteração de status');

        $criterios = array_map(fn ($c) => $c['codigo'] . ' ' . match ($c['status']) {
            'atendido' => 'atendido', 'nao_atendido' => 'NÃO atendido', default => 'pendente',
        }, $caso->criterios()->toArray());
        $linhas[] = 'Critérios: ' . ($criterios ? implode('; ', $criterios) : 'não definidos');
        $linhas[] = "Casos de teste: {$executados} executados ({$passou} passou, {$falhou} falhou, {$bloqueado} bloqueado) de " . count($casosTeste);

        $defeitos = [];
        $evidencias = [];
        foreach ($casosTeste as $c) {
            $u = $ultimasExecucoes[$c->id()] ?? null;
            if (! $u) {
                continue;
            }
            if ($u->resultado() === ResultadoExecucao::FALHOU && ! $u->defeitoResolvido()) {
                $defeitos[] = trim(($u->defeitoRef() ?? $c->titulo()) . ($u->severidade() ? " [{$u->severidade()->rotulo()}]" : ''));
            }
            if ($u->evidencia() !== null) {
                $evidencias[] = $u->evidencia();
            }
        }
        $linhas[] = 'Defeitos: ' . ($defeitos ? implode('; ', array_unique($defeitos)) : 'nenhum')
            . ' | Evidências: ' . ($evidencias ? implode(' ', array_unique($evidencias)) : 'nenhuma');

        if ($comentario !== null && trim($comentario) !== '') {
            $linhas[] = 'Comentário: ' . trim($comentario);
        }
        $linhas[] = 'Ambiente: ' . ($plano->parametrosQa()->ambiente ?? "Homologação {$release->versao()}")
            . ' | Avaliado por: ' . ($por !== null && trim($por) !== '' ? trim($por) : 'QA') . ' em ' . $em->format('d/m/Y');
        $linhas[] = 'Plano: ' . rtrim((string) config('app.frontend_url', 'http://localhost:5180'), '/') . '/planos/' . $plano->id();

        return implode("\n", $linhas);
    }
}
