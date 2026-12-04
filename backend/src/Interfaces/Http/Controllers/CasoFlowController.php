<?php

namespace Src\Interfaces\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Src\Application\Codigo\UseCases\ListarAnalisesCommit;
use Src\Application\Flow\UseCases\AlterarStatusCasoFlow;
use Src\Application\Flow\UseCases\AvaliarCriteriosCasoFlow;
use Src\Application\Flow\UseCases\ListarCasosFlow;
use Src\Domain\PlanoTeste\Repositories\PlanoTesteRepositoryInterface;
use Src\Domain\Shared\Exceptions\EntidadeNaoEncontradaException;
use Src\Interfaces\Http\Requests\AlterarStatusCasoFlowRequest;
use Src\Interfaces\Http\Requests\AvaliarCriteriosRequest;

class CasoFlowController
{
    public function index(int $planoId, PlanoTesteRepositoryInterface $planos, ListarCasosFlow $useCase): JsonResponse
    {
        $planos->buscarPorId($planoId) ?? throw EntidadeNaoEncontradaException::para('Plano de teste', $planoId);

        return response()->json(['data' => $useCase->executar($planoId)]);
    }

    public function status(int $id, AlterarStatusCasoFlowRequest $request, AlterarStatusCasoFlow $useCase): JsonResponse
    {
        $d = $request->validated();

        return response()->json(['data' => $useCase->executar($id, $d['status_qa'], $d['comentario'] ?? null, $d['por'] ?? 'Painel web')]);
    }

    public function criterios(int $id, AvaliarCriteriosRequest $request, AvaliarCriteriosCasoFlow $useCase): JsonResponse
    {
        $d = $request->validated();

        return response()->json(['data' => $useCase->executar($id, $d['avaliacoes'], $d['avaliado_por'] ?? 'Painel web')]);
    }

    public function analises(int $id, ListarAnalisesCommit $useCase): JsonResponse
    {
        return response()->json(['data' => $useCase->doCasoFlow($id)]);
    }

    public function analisesDoPlano(int $planoId, ListarAnalisesCommit $useCase): JsonResponse
    {
        return response()->json(['data' => $useCase->doPlano($planoId)]);
    }
}
