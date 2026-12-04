<?php

namespace Src\Application\Flow\UseCases;

use Src\Application\Flow\Services\LocalizadorCasoFlow;
use Src\Application\Flow\Services\MontadorAnotacaoFlow;
use Src\Application\PlanoTeste\Services\ResultadosDoPlano;
use Src\Application\Shared\TransactionManagerInterface;
use Src\Domain\Execucao\Repositories\ExecucaoRepositoryInterface;
use Src\Domain\Flow\Entities\SincronizacaoFlow;
use Src\Domain\Flow\Enums\StatusQaCaso;
use Src\Domain\Flow\Repositories\CasoFlowRepositoryInterface;
use Src\Domain\Flow\Repositories\SincronizacaoFlowRepositoryInterface;
use Src\Domain\Flow\Services\MapeadorStatusFlow;
use Src\Domain\PlanoTeste\Repositories\PlanoTesteRepositoryInterface;
use Src\Domain\Release\Repositories\ReleaseRepositoryInterface;
use Src\Domain\Shared\Exceptions\DomainException;
use Src\Domain\Shared\Exceptions\EntidadeNaoEncontradaException;

/**
 * Muda o status de QA de um caso do Flow NO PLANO DE TESTE e coloca na outbox ("pendente no Flow") a alteração a aplicar no Flow,
 * com a anotação pronta para copiar. Só a última alteração pendente de cada caso vale (as anteriores são descartadas).
 */
final class AlterarStatusCasoFlow
{
    public function __construct(
        private readonly LocalizadorCasoFlow $localizador,
        private readonly CasoFlowRepositoryInterface $casos,
        private readonly ReleaseRepositoryInterface $releases,
        private readonly PlanoTesteRepositoryInterface $planos,
        private readonly ResultadosDoPlano $resultados,
        private readonly ExecucaoRepositoryInterface $execucoes,
        private readonly SincronizacaoFlowRepositoryInterface $sincronizacoes,
        private readonly MontadorAnotacaoFlow $montador,
        private readonly ProcessarSincronizacoesFlow $processar,
        private readonly TransactionManagerInterface $transacao,
    ) {
    }

    /** @return array{caso_flow: array, sincronizacao: array, anotacao: string, reaproveitada: bool} */
    public function executar(int $casoFlowId, string $statusQa, ?string $comentario = null, ?string $por = null): array
    {
        return $this->aplicar($this->localizador->porId($casoFlowId), $statusQa, $comentario, $por);
    }

    public function executarPorNumero(int $numero, ?string $versao, string $statusQa, ?string $comentario = null, ?string $por = null): array
    {
        return $this->aplicar($this->localizador->porNumero($numero, $versao), $statusQa, $comentario, $por);
    }

    private function aplicar(\Src\Domain\Flow\Entities\CasoFlow $caso, string $statusQa, ?string $comentario, ?string $por): array
    {
        $status = StatusQaCaso::tryFrom($statusQa) ?? throw new DomainException('Status de QA inválido. Use: em_teste, aprovado, reprovado ou bloqueado.');
        if ($status === StatusQaCaso::PENDENTE) {
            throw new DomainException('Use em_teste, aprovado, reprovado ou bloqueado (pendente é o estado inicial).');
        }

        $release = $this->releases->buscarPorId($caso->releaseId()) ?? throw EntidadeNaoEncontradaException::para('Release', $caso->releaseId());
        $plano = ($caso->planoId() ? $this->planos->buscarPorId($caso->planoId()) : $this->planos->buscarPorRelease($release->id()))
            ?? throw new EntidadeNaoEncontradaException("A release {$release->versao()} não tem plano de teste.");
        $plano->garantirEditavel();

        ['casos' => $todos] = $this->resultados->carregar($plano->id());
        $meus = array_values(array_filter($todos, fn ($c) => $c->qa()->casoFlowId === $caso->id()));
        $ultimas = $this->execucoes->ultimas(array_map(fn ($c) => $c->id(), $meus));
        $destino = MapeadorStatusFlow::dasConfiguracoes()->destino($status);
        $por = trim((string) $por) ?: 'QA';

        $anotacao = $this->montador->montar($caso, $release, $plano, $status, $destino, $meus, $ultimas, $comentario, $por);
        $chave = "caso:{$caso->numero()}:{$status->value}:" . sha1($anotacao);

        $res = $this->transacao->executar(function () use ($caso, $release, $status, $destino, $anotacao, $chave, $por) {
            // mesma alteração com a mesma anotação ainda em aberto: idempotente
            if ($existente = $this->sincronizacoes->buscarPorChave($chave)) {
                if ($existente->situacao()->emAberto() && $caso->statusQa() === $status) {
                    return [$caso, $existente, true];
                }
                $chave .= ':' . substr(md5(uniqid('', true)), 0, 6); // voltou ao mesmo status depois de ter mudado: nova linha
            }

            $caso->alterarStatusQa($status, $por);
            $caso = $this->casos->salvar($caso);

            $release->iniciarTestes();
            $this->releases->salvar($release);

            foreach ($this->sincronizacoes->pendentesDoCaso($caso->id()) as $anterior) {
                $anterior->descartar();
                $this->sincronizacoes->salvar($anterior);
            }

            $s = $this->sincronizacoes->salvar(SincronizacaoFlow::criar(
                $caso->id(), $caso->numero(), $status, $destino['nome'] ?? null, $destino['id'] ?? null, $anotacao, $chave, $por,
                $destino === null ? 'anotar' : 'alterar_status',
            ));

            return [$caso, $s, false];
        });

        [$caso, $s, $reaproveitada] = $res;

        // depois do commit: tenta aplicar no Flow (com o writer manual, a linha continua pendente com a explicação)
        if (! $reaproveitada) {
            $this->processar->executar($s->id());
            $s = $this->sincronizacoes->buscarPorId($s->id());
            $caso = $this->casos->buscarPorId($caso->id());
        }

        return ['caso_flow' => $caso->toArray(), 'sincronizacao' => $s->toArray(), 'anotacao' => $s->anotacao(), 'reaproveitada' => $reaproveitada];
    }
}
