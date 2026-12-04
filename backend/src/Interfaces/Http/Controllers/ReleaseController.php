<?php

namespace Src\Interfaces\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Src\Application\Release\Services\AvaliadorGoNoGo;
use Src\Application\Release\Services\MetricasQualidadeRelease;
use Src\Application\Release\UseCases\AtualizarParametrosQa;
use Src\Application\Release\UseCases\ImportarCasosFlow;
use Src\Application\Release\UseCases\ListarReleases;
use Src\Application\Release\UseCases\ObterRelease;
use Src\Application\Release\UseCases\RegistrarDecisaoGoNoGo;
use Src\Domain\PlanoTeste\Repositories\PlanoTesteRepositoryInterface;
use Src\Domain\Shared\Exceptions\EntidadeNaoEncontradaException;
use Src\Interfaces\Http\Requests\DecisaoGoNoGoRequest;
use Src\Interfaces\Http\Requests\ImportarCasosFlowRequest;
use Src\Interfaces\Http\Requests\ParametrosQaRequest;

class ReleaseController
{
    public function index(Request $request, ListarReleases $useCase): JsonResponse
    {
        return response()->json(['data' => $useCase->executar($request->query('tipo') ?: null, $request->query('status') ?: null)]);
    }

    public function show(int $id, ObterRelease $useCase): JsonResponse
    {
        return response()->json(['data' => $useCase->executar($id)]);
    }

    public function importar(ImportarCasosFlowRequest $request, ImportarCasosFlow $useCase): JsonResponse
    {
        return response()->json(['data' => $useCase->executar($request->validated())]);
    }

    public function parametrosQa(int $id, ParametrosQaRequest $request, AtualizarParametrosQa $useCase): JsonResponse
    {
        return response()->json(['data' => $useCase->executar($id, $request->validated())]);
    }

    public function decisao(int $id, DecisaoGoNoGoRequest $request, RegistrarDecisaoGoNoGo $useCase): JsonResponse
    {
        $d = $request->validated();

        return response()->json(['data' => $useCase->executar($id, $d['decisao'], $d['justificativa'] ?? null, $d['por'] ?? null)]);
    }

    /** Métricas de qualidade e go/no-go sugerido de um plano de release. */
    public function metricas(int $id, PlanoTesteRepositoryInterface $planos, MetricasQualidadeRelease $metricas, AvaliadorGoNoGo $avaliador): JsonResponse
    {
        $plano = $planos->buscarPorId($id) ?? throw EntidadeNaoEncontradaException::para('Plano de teste', $id);
        $m = $metricas->calcular($id);

        return response()->json(['data' => ['metricas' => $m, 'go_no_go' => $avaliador->avaliar($plano, $m)]]);
    }
}
