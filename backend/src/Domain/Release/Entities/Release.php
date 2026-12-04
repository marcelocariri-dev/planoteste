<?php

namespace Src\Domain\Release\Entities;

use DateTimeImmutable;
use Src\Domain\Release\Enums\StatusRelease;
use Src\Domain\Release\Enums\TipoRelease;
use Src\Domain\Shared\Exceptions\DomainException;

/** Versão do Flow (release, hotfix ou pseudo-versão) que recebe um plano de teste. */
final class Release
{
    private function __construct(
        private ?int $id,
        private string $produto,
        private ?int $flowProdutoId,
        private string $versao,
        private ?string $versaoGit,
        private ?int $flowVersaoId,
        private TipoRelease $tipo,
        private ?string $branch,
        private StatusRelease $status,
        private ?string $dataPrevista,
        private ?string $dataInicioTestes,
        private ?string $dataFimTestes,
        private ?string $dataLiberacao,
        private ?DateTimeImmutable $ultimaImportacaoEm,
        private ?string $observacoes,
        private ?DateTimeImmutable $criadoEm = null,
    ) {
        if (trim($this->versao) === '') {
            throw new DomainException('A versão da release é obrigatória.');
        }
    }

    /** @param array{versao: string, versao_git: ?string, tipo: string, branch: ?string} $classificacao */
    public static function criar(string $produto, array $classificacao, ?int $flowProdutoId = null, ?int $flowVersaoId = null, ?string $dataPrevista = null): self
    {
        return new self(null, trim($produto) ?: 'SOFTCOMSHOP', $flowProdutoId, $classificacao['versao'], $classificacao['versao_git'], $flowVersaoId,
            TipoRelease::from($classificacao['tipo']), $classificacao['branch'], StatusRelease::PLANEJADA, $dataPrevista, null, null, null, null, null);
    }

    public static function restaurar(
        int $id, string $produto, ?int $flowProdutoId, string $versao, ?string $versaoGit, ?int $flowVersaoId, TipoRelease $tipo, ?string $branch,
        StatusRelease $status, ?string $dataPrevista, ?string $dataInicioTestes, ?string $dataFimTestes, ?string $dataLiberacao,
        ?DateTimeImmutable $ultimaImportacaoEm, ?string $observacoes, ?DateTimeImmutable $criadoEm = null,
    ): self {
        return new self($id, $produto, $flowProdutoId, $versao, $versaoGit, $flowVersaoId, $tipo, $branch, $status, $dataPrevista,
            $dataInicioTestes, $dataFimTestes, $dataLiberacao, $ultimaImportacaoEm, $observacoes, $criadoEm);
    }

    public function atualizarDatas(?string $dataPrevista = null, ?string $inicioTestes = null, ?string $fimTestes = null, ?string $liberacao = null): void
    {
        $this->dataPrevista = $dataPrevista ?? $this->dataPrevista;
        $this->dataInicioTestes = $inicioTestes ?? $this->dataInicioTestes;
        $this->dataFimTestes = $fimTestes ?? $this->dataFimTestes;
        $this->dataLiberacao = $liberacao ?? $this->dataLiberacao;
    }

    public function definirIdsDoFlow(?int $produtoId, ?int $versaoId): void
    {
        $this->flowProdutoId = $produtoId ?? $this->flowProdutoId;
        $this->flowVersaoId = $versaoId ?? $this->flowVersaoId;
    }

    public function iniciarTestes(?DateTimeImmutable $em = null): void
    {
        if ($this->status === StatusRelease::PLANEJADA) {
            $this->status = StatusRelease::EM_TESTE;
            $this->dataInicioTestes ??= ($em ?? new DateTimeImmutable())->format('Y-m-d');
        }
    }

    public function alterarStatus(StatusRelease $status): void
    {
        $this->status = $status;
        if (in_array($status, [StatusRelease::APROVADA, StatusRelease::REPROVADA], true)) {
            $this->dataFimTestes ??= (new DateTimeImmutable())->format('Y-m-d');
        }
    }

    public function registrarImportacao(?DateTimeImmutable $em = null): void
    {
        $this->ultimaImportacaoEm = $em ?? new DateTimeImmutable();
    }

    public function definirId(int $id): void
    {
        if ($this->id !== null) {
            throw new DomainException('A release já possui identificador.');
        }
        $this->id = $id;
    }

    public function id(): ?int { return $this->id; }
    public function produto(): string { return $this->produto; }
    public function flowProdutoId(): ?int { return $this->flowProdutoId; }
    public function versao(): string { return $this->versao; }
    public function versaoGit(): ?string { return $this->versaoGit; }
    public function flowVersaoId(): ?int { return $this->flowVersaoId; }
    public function tipo(): TipoRelease { return $this->tipo; }
    public function branch(): ?string { return $this->branch; }
    public function status(): StatusRelease { return $this->status; }
    public function dataPrevista(): ?string { return $this->dataPrevista; }
    public function dataInicioTestes(): ?string { return $this->dataInicioTestes; }
    public function dataFimTestes(): ?string { return $this->dataFimTestes; }
    public function dataLiberacao(): ?string { return $this->dataLiberacao; }
    public function ultimaImportacaoEm(): ?DateTimeImmutable { return $this->ultimaImportacaoEm; }
    public function observacoes(): ?string { return $this->observacoes; }

    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'produto' => $this->produto,
            'flow_produto_id' => $this->flowProdutoId,
            'versao' => $this->versao,
            'versao_git' => $this->versaoGit,
            'flow_versao_id' => $this->flowVersaoId,
            'tipo' => $this->tipo->value,
            'tipo_rotulo' => $this->tipo->rotulo(),
            'branch' => $this->branch,
            'status' => $this->status->value,
            'status_rotulo' => $this->status->rotulo(),
            'data_prevista' => $this->dataPrevista,
            'data_inicio_testes' => $this->dataInicioTestes,
            'data_fim_testes' => $this->dataFimTestes,
            'data_liberacao' => $this->dataLiberacao,
            'ultima_importacao_em' => $this->ultimaImportacaoEm?->format(DATE_ATOM),
            'observacoes' => $this->observacoes,
            'criado_em' => $this->criadoEm?->format(DATE_ATOM),
        ];
    }
}
