<?php

namespace Src\Interfaces\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Src\Application\Flow\UseCases\MarcarSincronizacaoFlow;
use Src\Application\Flow\UseCases\ProcessarSincronizacoesFlow;
use Src\Domain\Flow\Repositories\SincronizacaoFlowRepositoryInterface;

class SincronizacaoFlowController
{
    /** ?situacao=pendente|processando|sincronizado|erro|descartado|manual|abertas (pendente+processando+erro); sem filtro = todas */
    public function index(Request $request, SincronizacaoFlowRepositoryInterface $repo): JsonResponse
    {
        $d = $request->validate([
            'situacao' => ['nullable', 'in:pendente,processando,sincronizado,erro,descartado,manual,abertas'],
            'plano_id' => ['nullable', 'integer'],
            'caso' => ['nullable', 'integer'],
        ]);

        return response()->json(['data' => array_map(fn ($s) => $s->toArray(),
            $repo->listar($d['situacao'] ?? null, isset($d['plano_id']) ? (int) $d['plano_id'] : null, isset($d['caso']) ? (int) $d['caso'] : null))]);
    }

    public function processar(Request $request, ProcessarSincronizacoesFlow $useCase): JsonResponse
    {
        $d = $request->validate(['plano_id' => ['nullable', 'integer'], 'id' => ['nullable', 'integer']]);

        return response()->json(['data' => $useCase->executar($d['id'] ?? null, $d['plano_id'] ?? null)]);
    }

    public function marcar(int $id, Request $request, MarcarSincronizacaoFlow $useCase): JsonResponse
    {
        $d = $request->validate([
            'resultado' => ['required', 'in:' . implode(',', MarcarSincronizacaoFlow::RESULTADOS)],
            'detalhe' => ['nullable', 'string', 'max:2000'],
            'por' => ['nullable', 'string', 'max:100'],
        ]);

        return response()->json(['data' => $useCase->executar($id, $d['resultado'], $d['por'] ?? 'Painel web', $d['detalhe'] ?? null)]);
    }
}
