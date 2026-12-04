<?php

namespace Src\Application\Execucao\DTOs;

use Src\Domain\Execucao\Enums\ResultadoExecucao;
use Src\Domain\Execucao\Enums\Severidade;
use Src\Domain\Shared\Exceptions\DomainException;

final class RegistrarExecucaoDados
{
    public function __construct(
        public readonly ResultadoExecucao $resultado,
        public readonly ?string $observacao = null,
        public readonly ?string $executadoPor = null,
        public readonly ?Severidade $severidade = null,
        public readonly ?string $defeitoRef = null,
        public readonly ?string $evidencia = null,
        public readonly ?string $ambiente = null,
    ) {
    }

    public static function deArray(array $dados): self
    {
        $resultado = ResultadoExecucao::tryFrom((string) ($dados['resultado'] ?? ''))
            ?? throw new DomainException('Resultado de execução inválido.');

        $severidade = isset($dados['severidade']) && $dados['severidade'] !== ''
            ? (Severidade::tryFrom((string) $dados['severidade']) ?? throw new DomainException('Severidade inválida. Use: critica, alta, media ou baixa.'))
            : null;

        return new self($resultado, $dados['observacao'] ?? null, $dados['executado_por'] ?? null, $severidade,
            $dados['defeito_ref'] ?? null, $dados['evidencia'] ?? null, $dados['ambiente'] ?? null);
    }
}
