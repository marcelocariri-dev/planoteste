<?php

namespace Src\Interfaces\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use Src\Application\Correcao\UseCases\AvaliarCriteriosCorrecao;
use Src\Application\Correcao\UseCases\RegistrarValidacaoCorrecao;
use Src\Interfaces\Http\Requests\AvaliarCriteriosRequest;
use Src\Interfaces\Http\Requests\RegistrarCorrecaoRequest;

class CorrecaoController
{
    public function registrar(RegistrarCorrecaoRequest $request, RegistrarValidacaoCorrecao $useCase): JsonResponse
    {
        $resultado = $useCase->executar($request->validated());

        return response()->json(['data' => $resultado], $resultado['plano_criado'] ? Response::HTTP_CREATED : Response::HTTP_OK);
    }

    public function avaliar(int $id, AvaliarCriteriosRequest $request, AvaliarCriteriosCorrecao $useCase): JsonResponse
    {
        $dados = $request->validated();

        return response()->json(['data' => $useCase->executar($id, $dados['avaliacoes'], $dados['avaliado_por'] ?? 'Painel web')]);
    }
}
