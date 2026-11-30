<?php

namespace Src\Interfaces\Mcp;

use Closure;

/**
 * Uma ferramenta exposta ao Claude via MCP.
 */
final class Ferramenta
{
    /**
     * @param array<string, mixed> $propriedades  JSON Schema das propriedades de entrada
     * @param string[] $obrigatorios
     * @param array<string, mixed> $regras  regras de validação do Laravel
     * @param Closure(array): mixed $executor
     */
    public function __construct(
        public readonly string $nome,
        public readonly string $titulo,
        public readonly string $descricao,
        public readonly array $propriedades,
        public readonly array $obrigatorios,
        public readonly array $regras,
        public readonly bool $somenteLeitura,
        public readonly Closure $executor,
    ) {
    }

    public function definicao(): array
    {
        return [
            'name' => $this->nome,
            'title' => $this->titulo,
            'description' => $this->descricao,
            'inputSchema' => [
                'type' => 'object',
                'properties' => (object) $this->propriedades,
                'required' => $this->obrigatorios,
            ],
            'annotations' => [
                'title' => $this->titulo,
                'readOnlyHint' => $this->somenteLeitura,
                'destructiveHint' => false, // nenhuma ferramenta apaga dados
                'idempotentHint' => $this->somenteLeitura,
                'openWorldHint' => false,
            ],
        ];
    }
}
