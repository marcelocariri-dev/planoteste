<?php

namespace Src\Domain\Codigo\Entities;

use DateTimeImmutable;
use Src\Domain\Shared\Exceptions\DomainException;
use Src\Domain\Shared\Support\Texto;

/** "O que foi dito sobre o código": pergunta, conclusão e referências (arquivo/linhas) registradas pela IA ou por uma pessoa. */
final class ConsultaCodigo
{
    public const AUTORES = ['ia', 'humano'];
    public const CONFIANCAS = ['alta', 'media', 'baixa'];
    public const MAX_TRECHO = 4000;

    /** @param array<int, array<string, mixed>> $referencias @param string[] $tags */
    private function __construct(
        private ?int $id,
        private ?int $planoId,
        private ?int $casoFlowId,
        private ?int $casoTesteId,
        private string $pergunta,
        private string $conclusao,
        private array $referencias,
        private array $tags,
        private string $autorTipo,
        private ?string $autor,
        private ?string $confianca,
        private ?DateTimeImmutable $criadoEm,
    ) {
        if (trim($this->pergunta) === '') {
            throw new DomainException('Informe a pergunta da consulta de código.');
        }
        if (trim($this->conclusao) === '') {
            throw new DomainException('Informe a conclusão da consulta de código.');
        }
        if (! in_array($this->autorTipo, self::AUTORES, true)) {
            throw new DomainException('Tipo de autor inválido. Use: ia ou humano.');
        }
        if ($this->confianca !== null && ! in_array($this->confianca, self::CONFIANCAS, true)) {
            throw new DomainException('Confiança inválida. Use: alta, media ou baixa.');
        }
    }

    public static function criar(
        string $pergunta, string $conclusao, ?int $planoId = null, ?int $casoFlowId = null, ?int $casoTesteId = null,
        array $referencias = [], array $tags = [], string $autorTipo = 'ia', ?string $autor = null, ?string $confianca = null,
    ): self {
        return new self(null, $planoId, $casoFlowId, $casoTesteId, mb_substr(trim($pergunta), 0, 1000), trim($conclusao),
            self::normalizarReferencias($referencias), array_values(array_unique(array_filter(array_map(fn ($t) => trim((string) $t), $tags)))),
            $autorTipo, Texto::vazioParaNull($autor), $confianca, null);
    }

    public static function restaurar(
        int $id, ?int $planoId, ?int $casoFlowId, ?int $casoTesteId, string $pergunta, string $conclusao, array $referencias, array $tags,
        string $autorTipo, ?string $autor, ?string $confianca, ?DateTimeImmutable $criadoEm,
    ): self {
        return new self($id, $planoId, $casoFlowId, $casoTesteId, $pergunta, $conclusao, $referencias, $tags, $autorTipo, $autor, $confianca, $criadoEm);
    }

    /** @return array<int, array<string, mixed>> */
    private static function normalizarReferencias(array $referencias): array
    {
        $lista = [];
        foreach ($referencias as $r) {
            $r = (array) $r;
            $repo = trim((string) ($r['repositorio'] ?? ''));
            $caminho = trim((string) ($r['caminho'] ?? ''));
            if ($repo === '' || $caminho === '') {
                throw new DomainException('Toda referência de código precisa de repositorio e caminho.');
            }
            $trecho = isset($r['trecho']) ? (string) $r['trecho'] : null;
            $lista[] = [
                'repositorio' => $repo,
                'caminho' => $caminho,
                'linha_inicio' => isset($r['linha_inicio']) ? (int) $r['linha_inicio'] : null,
                'linha_fim' => isset($r['linha_fim']) ? (int) $r['linha_fim'] : null,
                'ref' => isset($r['ref']) && trim((string) $r['ref']) !== '' ? trim((string) $r['ref']) : null,
                'trecho' => $trecho !== null ? mb_substr($trecho, 0, self::MAX_TRECHO) : null,
            ];
        }

        return $lista;
    }

    public function definirId(int $id): void
    {
        if ($this->id !== null) {
            throw new DomainException('A consulta já possui identificador.');
        }
        $this->id = $id;
    }

    public function id(): ?int { return $this->id; }
    public function planoId(): ?int { return $this->planoId; }
    public function casoFlowId(): ?int { return $this->casoFlowId; }
    public function casoTesteId(): ?int { return $this->casoTesteId; }
    public function pergunta(): string { return $this->pergunta; }
    public function conclusao(): string { return $this->conclusao; }
    public function referencias(): array { return $this->referencias; }
    public function tags(): array { return $this->tags; }
    public function autorTipo(): string { return $this->autorTipo; }
    public function autor(): ?string { return $this->autor; }
    public function confianca(): ?string { return $this->confianca; }

    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'plano_id' => $this->planoId,
            'caso_flow_id' => $this->casoFlowId,
            'caso_teste_id' => $this->casoTesteId,
            'pergunta' => $this->pergunta,
            'conclusao' => $this->conclusao,
            'referencias' => $this->referencias,
            'tags' => $this->tags,
            'autor_tipo' => $this->autorTipo,
            'autor' => $this->autor,
            'confianca' => $this->confianca,
            'criado_em' => $this->criadoEm?->format(DATE_ATOM),
        ];
    }
}
