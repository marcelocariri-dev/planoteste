<?php

namespace Src\Domain\Codigo\ValueObjects;

use DateTimeImmutable;

/** Fatos brutos de um commit lidos do git (sem classificação). */
final class FatosCommit
{
    /** @param array<int, array{caminho: string, status: string, adicionadas: int, removidas: int}> $arquivos */
    public function __construct(
        public readonly string $repositorio,
        public readonly string $sha,
        public readonly string $autor,
        public readonly ?DateTimeImmutable $data,
        public readonly string $mensagem,
        public readonly array $arquivos,
        /** @var string[] */
        public readonly array $branches = [],
        /** Total de arquivos do commit (a lista $arquivos pode ser truncada) */
        public readonly int $totalArquivos = 0,
        public readonly int $linhasAdicionadas = 0,
        public readonly int $linhasRemovidas = 0,
        public readonly bool $arquivosTruncados = false,
    ) {
    }

    public function toArray(): array
    {
        return [
            'repositorio' => $this->repositorio,
            'sha' => $this->sha,
            'sha_curto' => substr($this->sha, 0, 9),
            'autor' => $this->autor,
            'data' => $this->data?->format(DATE_ATOM),
            'mensagem' => $this->mensagem,
            'branches' => $this->branches,
            'total_arquivos' => $this->totalArquivos,
            'linhas_adicionadas' => $this->linhasAdicionadas,
            'linhas_removidas' => $this->linhasRemovidas,
            'arquivos_truncados' => $this->arquivosTruncados,
            'arquivos' => $this->arquivos,
        ];
    }
}
