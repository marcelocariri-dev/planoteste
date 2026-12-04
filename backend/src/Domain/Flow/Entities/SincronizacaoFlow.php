<?php

namespace Src\Domain\Flow\Entities;

use DateTimeImmutable;
use Src\Domain\Flow\Enums\SituacaoSincronizacao;
use Src\Domain\Flow\Enums\StatusQaCaso;
use Src\Domain\Shared\Exceptions\DomainException;

/** Linha da outbox: alteração de status/anotação que precisa ser aplicada no Flow. */
final class SincronizacaoFlow
{
    private function __construct(
        private ?int $id,
        private int $casoFlowId,
        private int $numeroCaso,
        private string $operacao,
        private StatusQaCaso $statusQa,
        private ?string $statusFlowDestino,
        private ?int $statusFlowDestinoId,
        private string $anotacao,
        private SituacaoSincronizacao $situacao,
        private int $tentativas,
        private ?string $ultimoErro,
        private string $chaveIdempotencia,
        private ?string $solicitadoPor,
        private ?string $sincronizadoPor,
        private ?DateTimeImmutable $sincronizadoEm,
        private ?DateTimeImmutable $criadoEm = null,
    ) {
        if (trim($this->anotacao) === '') {
            throw new DomainException('A anotação da sincronização não pode ficar vazia.');
        }
    }

    public static function criar(
        int $casoFlowId, int $numeroCaso, StatusQaCaso $statusQa, ?string $statusFlowDestino, ?int $statusFlowDestinoId, string $anotacao,
        string $chaveIdempotencia, ?string $solicitadoPor = null, string $operacao = 'alterar_status',
    ): self {
        return new self(null, $casoFlowId, $numeroCaso, $operacao, $statusQa, $statusFlowDestino, $statusFlowDestinoId, $anotacao,
            SituacaoSincronizacao::PENDENTE, 0, null, $chaveIdempotencia, $solicitadoPor, null, null);
    }

    public static function restaurar(
        int $id, int $casoFlowId, int $numeroCaso, string $operacao, StatusQaCaso $statusQa, ?string $statusFlowDestino, ?int $statusFlowDestinoId,
        string $anotacao, SituacaoSincronizacao $situacao, int $tentativas, ?string $ultimoErro, string $chaveIdempotencia, ?string $solicitadoPor,
        ?string $sincronizadoPor, ?DateTimeImmutable $sincronizadoEm, ?DateTimeImmutable $criadoEm = null,
    ): self {
        return new self($id, $casoFlowId, $numeroCaso, $operacao, $statusQa, $statusFlowDestino, $statusFlowDestinoId, $anotacao, $situacao,
            $tentativas, $ultimoErro, $chaveIdempotencia, $solicitadoPor, $sincronizadoPor, $sincronizadoEm, $criadoEm);
    }

    public function marcarSincronizada(string $por = 'adapter'): void
    {
        $this->encerrar(SituacaoSincronizacao::SINCRONIZADO, $por);
    }

    /** Aplicada à mão por um humano (ou pela IA a pedido dele) no Flow. */
    public function marcarManual(string $por = 'humano'): void
    {
        $this->encerrar(SituacaoSincronizacao::MANUAL, $por);
    }

    public function marcarErro(string $mensagem): void
    {
        $this->garantirEmAberto();
        $this->situacao = SituacaoSincronizacao::ERRO;
        $this->ultimoErro = mb_substr($mensagem, 0, 2000);
        $this->tentativas++;
    }

    /** Registra o motivo de a linha continuar pendente (sem contar tentativa). */
    public function registrarPendencia(string $motivo): void
    {
        $this->garantirEmAberto();
        $this->ultimoErro = mb_substr($motivo, 0, 2000);
    }

    public function descartar(): void
    {
        $this->garantirEmAberto();
        $this->situacao = SituacaoSincronizacao::DESCARTADO;
    }

    private function encerrar(SituacaoSincronizacao $situacao, string $por): void
    {
        $this->garantirEmAberto();
        $this->situacao = $situacao;
        $this->sincronizadoPor = $por;
        $this->sincronizadoEm = new DateTimeImmutable();
        $this->ultimoErro = null;
    }

    private function garantirEmAberto(): void
    {
        if (! $this->situacao->emAberto()) {
            throw new DomainException(sprintf('A sincronização #%s já está "%s".', $this->id, $this->situacao->rotulo()));
        }
    }

    public function definirId(int $id): void
    {
        if ($this->id !== null) {
            throw new DomainException('A sincronização já possui identificador.');
        }
        $this->id = $id;
    }

    public function id(): ?int { return $this->id; }
    public function casoFlowId(): int { return $this->casoFlowId; }
    public function numeroCaso(): int { return $this->numeroCaso; }
    public function operacao(): string { return $this->operacao; }
    public function statusQa(): StatusQaCaso { return $this->statusQa; }
    public function statusFlowDestino(): ?string { return $this->statusFlowDestino; }
    public function statusFlowDestinoId(): ?int { return $this->statusFlowDestinoId; }
    public function anotacao(): string { return $this->anotacao; }
    public function situacao(): SituacaoSincronizacao { return $this->situacao; }
    public function tentativas(): int { return $this->tentativas; }
    public function ultimoErro(): ?string { return $this->ultimoErro; }
    public function chaveIdempotencia(): string { return $this->chaveIdempotencia; }
    public function solicitadoPor(): ?string { return $this->solicitadoPor; }
    public function sincronizadoPor(): ?string { return $this->sincronizadoPor; }
    public function sincronizadoEm(): ?DateTimeImmutable { return $this->sincronizadoEm; }

    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'caso_flow_id' => $this->casoFlowId,
            'numero_caso' => $this->numeroCaso,
            'operacao' => $this->operacao,
            'status_qa' => $this->statusQa->value,
            'status_flow_destino' => $this->statusFlowDestino,
            'status_flow_destino_id' => $this->statusFlowDestinoId,
            'anotacao' => $this->anotacao,
            'situacao' => $this->situacao->value,
            'situacao_rotulo' => $this->situacao->rotulo(),
            'tentativas' => $this->tentativas,
            'ultimo_erro' => $this->ultimoErro,
            'chave_idempotencia' => $this->chaveIdempotencia,
            'solicitado_por' => $this->solicitadoPor,
            'sincronizado_por' => $this->sincronizadoPor,
            'sincronizado_em' => $this->sincronizadoEm?->format(DATE_ATOM),
            'criado_em' => $this->criadoEm?->format(DATE_ATOM),
            'url' => rtrim((string) config('flow.url_casos'), '/') . '/' . $this->numeroCaso,
        ];
    }
}
