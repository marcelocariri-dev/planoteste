<?php

namespace Src\Interfaces\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Src\Application\Ia\UseCases\AgenteIa;

class IaController
{
    public function __construct(private readonly AgenteIa $ia)
    {
    }

    public function index(): JsonResponse
    {
        return response()->json(['data' => $this->ia->listar()]);
    }

    public function store(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->ia->salvar(null, $this->validar($request, true))], 201);
    }

    public function update(int $id, Request $request): JsonResponse
    {
        return response()->json(['data' => $this->ia->salvar($id, $this->validar($request, false))]);
    }

    public function destroy(int $id)
    {
        $this->ia->excluir($id);

        return response()->noContent();
    }

    public function consultar(Request $request): JsonResponse
    {
        $d = $request->validate([
            'provedor_id' => ['required', 'integer'],
            'conexao_ids' => ['required', 'array', 'min:1'],
            'conexao_ids.*' => ['integer'],
            'prompt' => ['required', 'string', 'max:20000'],
            'extrair_casos' => ['nullable', 'boolean'],
        ]);

        return response()->json(['data' => $this->ia->consultar($d['provedor_id'], $d['conexao_ids'], $d['prompt'], (bool) ($d['extrair_casos'] ?? false))]);
    }

    private function validar(Request $request, bool $criando): array
    {
        return $request->validate([
            'nome' => ['required', 'string', 'max:100'],
            'tipo' => ['required', 'in:anthropic,openai'],
            'modelo' => ['required', 'string', 'max:100'],
            'api_key' => [$criando ? 'required' : 'nullable', 'string'],
            'base_url' => ['nullable', 'url', 'max:300'],
            'ativo' => ['nullable', 'boolean'],
        ]);
    }
}
