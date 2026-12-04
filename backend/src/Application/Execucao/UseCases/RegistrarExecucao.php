<?php

namespace Src\Application\Execucao\UseCases;

use Src\Application\Execucao\DTOs\RegistrarExecucaoDados;
use Src\Application\Shared\TransactionManagerInterface;
use Src\Domain\CasoTeste\Repositories\CasoTesteRepositoryInterface;
use Src\Domain\Execucao\Entities\Execucao;
use Src\Domain\Execucao\Enums\ResultadoExecucao;
use Src\Domain\Execucao\Repositories\ExecucaoRepositoryInterface;
use Src\Domain\PlanoTeste\Enums\StatusPlano;
use Src\Domain\PlanoTeste\Repositories\PlanoTesteRepositoryInterface;
use Src\Domain\Shared\Exceptions\DomainException;
use Src\Domain\Shared\Exceptions\EntidadeNaoEncontradaException;

final class RegistrarExecucao
{
    public function __construct(
        private readonly PlanoTesteRepositoryInterface $planos,
        private readonly CasoTesteRepositoryInterface $casos,
        private readonly ExecucaoRepositoryInterface $execucoes,
        private readonly TransactionManagerInterface $transacao,
    ) {
    }

    public function executar(int $casoId, RegistrarExecucaoDados $dados): array
    {
        $caso = $this->casos->buscarPorId($casoId)
            ?? throw EntidadeNaoEncontradaException::para('Caso de teste', $casoId);

        $plano = $this->planos->buscarPorId($caso->planoId())
            ?? throw EntidadeNaoEncontradaException::para('Plano de teste', $caso->planoId());

        // Em planos de release/Flow, falha exige a severidade do defeito, e casos com evidência obrigatória exigem evidência
        // ao passar ou falhar. (Planos gerais seguem como antes: severidade opcional.)
        $noFlow = $plano->ehRelease() || $caso->qa()->casoFlowId !== null;
        if ($noFlow && $dados->resultado === ResultadoExecucao::FALHOU && $dados->severidade === null) {
            throw new DomainException('Informe a severidade do defeito (critica, alta, media ou baixa) quando o resultado for "Falhou".');
        }
        if ($caso->qa()->evidenciaObrigatoria && $dados->resultado !== ResultadoExecucao::BLOQUEADO && trim((string) $dados->evidencia) === '') {
            throw new DomainException('Este caso exige evidência (link ou caminho do relatório/print) ao passar ou falhar.');
        }

        // valida a execução antes de qualquer alteração de estado
        $execucao = Execucao::registrar($casoId, $dados->resultado, $dados->observacao, $dados->executadoPor,
            severidade: $dados->severidade, defeitoRef: $dados->defeitoRef, evidencia: $dados->evidencia, ambiente: $dados->ambiente);

        $statusAnterior = $plano->status();
        $plano->iniciarExecucao(); // lança exceção se o plano estiver concluído

        return $this->transacao->executar(function () use ($plano, $statusAnterior, $execucao) {
            if ($statusAnterior === StatusPlano::RASCUNHO) {
                $this->planos->salvar($plano);
            }

            return $this->execucoes->salvar($execucao)->toArray();
        });
    }
}
