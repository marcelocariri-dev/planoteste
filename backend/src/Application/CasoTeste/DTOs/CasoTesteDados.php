<?php

namespace Src\Application\CasoTeste\DTOs;

use Src\Domain\CasoTeste\Enums\Prioridade;

final class CasoTesteDados
{
    public function __construct(
        public readonly string $titulo,
        public readonly string $passos,
        public readonly string $resultadoEsperado,
        public readonly Prioridade $prioridade = Prioridade::MEDIA,
        public readonly ?string $preCondicoes = null,
        public readonly ?int $ordem = null,
        public readonly ?int $moduloId = null,
        /** @var array<string, mixed> parâmetros de QA informados (vazio = não informados; mantém os atuais) */
        public readonly array $qa = [],
    ) {
    }

    public const CAMPOS_QA = ['caso_flow_id', 'numero', 'tipo_teste', 'tecnica', 'risco_probabilidade', 'risco_impacto',
        'evidencia_obrigatoria', 'criterios', 'requisito_ref', 'automatizado'];

    public static function deArray(array $dados): self
    {
        return new self(
            titulo: (string) ($dados['titulo'] ?? ''),
            passos: (string) ($dados['passos'] ?? ''),
            resultadoEsperado: (string) ($dados['resultado_esperado'] ?? ''),
            prioridade: Prioridade::tryFrom((string) ($dados['prioridade'] ?? '')) ?? Prioridade::MEDIA,
            preCondicoes: $dados['pre_condicoes'] ?? null,
            ordem: isset($dados['ordem']) ? (int) $dados['ordem'] : null,
            moduloId: ! empty($dados['modulo_id']) ? (int) $dados['modulo_id'] : null,
            qa: array_intersect_key($dados, array_flip(self::CAMPOS_QA)),
        );
    }
}
