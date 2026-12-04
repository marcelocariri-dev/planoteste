<?php

namespace Src\Interfaces\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Src\Application\Codigo\UseCases\ColetarFatosCommit;
use Src\Application\Codigo\UseCases\ConsultarCodigo;
use Src\Application\Codigo\UseCases\ListarConsultasCodigo;
use Src\Application\Codigo\UseCases\RegistrarConsultaCodigo;
use Src\Application\Flow\Services\LocalizadorCasoFlow;
use Src\Interfaces\Http\Requests\RegistrarConsultaCodigoRequest;

class CodigoController
{
    /** Fatos do git local (ao vivo) dos commits do caso do Flow. ?repositorio= & ?sha= opcionais. */
    public function fatosDoCaso(int $id, Request $request, LocalizadorCasoFlow $localizador, ColetarFatosCommit $useCase): JsonResponse
    {
        $d = $request->validate(['repositorio' => ['nullable', 'string', 'max:60'], 'sha' => ['nullable', 'string', 'regex:/^[0-9a-fA-F]{7,40}$/']]);
        $caso = $localizador->porId($id);

        return response()->json(['data' => $useCase->executar($caso->numero(), $d['repositorio'] ?? null, $d['sha'] ?? null)]);
    }

    public function consultas(int $planoId, Request $request, ListarConsultasCodigo $useCase): JsonResponse
    {
        $d = $request->validate(['caso_flow_id' => ['nullable', 'integer'], 'busca' => ['nullable', 'string', 'max:200']]);

        return response()->json(['data' => $useCase->executar(null, $planoId, $d['busca'] ?? null, isset($d['caso_flow_id']) ? (int) $d['caso_flow_id'] : null)]);
    }

    /** Registro por uma pessoa na tela (autor_tipo = humano). */
    public function registrarConsulta(RegistrarConsultaCodigoRequest $request, RegistrarConsultaCodigo $useCase): JsonResponse
    {
        $dados = $request->validated();
        $dados['autor_tipo'] = 'humano';
        $dados['autor'] = $dados['autor'] ?? 'Painel web';

        return response()->json(['data' => $useCase->executar($dados)], Response::HTTP_CREATED);
    }

    public function repositorios(ConsultarCodigo $useCase): JsonResponse
    {
        return response()->json(['data' => $useCase->repositorios()]);
    }

    public function buscar(Request $request, ConsultarCodigo $useCase): JsonResponse
    {
        $d = $request->validate([
            'termo' => ['required', 'string', 'min:2', 'max:200'],
            'repositorio' => ['nullable', 'string', 'max:60'],
            'caminho' => ['nullable', 'string', 'max:300'],
            'regex' => ['nullable', 'boolean'],
            'ignorar_caixa' => ['nullable', 'boolean'],
            'limite' => ['nullable', 'integer', 'between:1,200'],
        ]);

        return response()->json(['data' => $useCase->buscar(
            $d['termo'], $d['repositorio'] ?? null, $d['caminho'] ?? null, $request->boolean('regex'),
            $request->has('ignorar_caixa') ? $request->boolean('ignorar_caixa') : true, (int) ($d['limite'] ?? 50),
        )]);
    }

    public function arquivo(Request $request, ConsultarCodigo $useCase): JsonResponse
    {
        $d = $request->validate([
            'repositorio' => ['required', 'string', 'max:60'],
            'caminho' => ['required', 'string', 'max:500'],
            'inicio' => ['nullable', 'integer', 'min:1'],
            'fim' => ['nullable', 'integer', 'min:1'],
            'ref' => ['nullable', 'string', 'max:120'],
        ]);

        return response()->json(['data' => $useCase->arquivo($d['repositorio'], $d['caminho'], $d['ref'] ?? null, (int) ($d['inicio'] ?? 1), isset($d['fim']) ? (int) $d['fim'] : null)]);
    }

    public function arquivos(Request $request, ConsultarCodigo $useCase): JsonResponse
    {
        $d = $request->validate([
            'repositorio' => ['required', 'string', 'max:60'],
            'caminho' => ['nullable', 'string', 'max:300'],
            'padrao' => ['nullable', 'string', 'max:120'],
            'limite' => ['nullable', 'integer', 'between:1,1000'],
        ]);

        return response()->json(['data' => $useCase->arquivos($d['repositorio'], $d['caminho'] ?? null, $d['padrao'] ?? null, (int) ($d['limite'] ?? 200))]);
    }

    public function log(Request $request, ConsultarCodigo $useCase): JsonResponse
    {
        $d = $request->validate([
            'repositorio' => ['nullable', 'string', 'max:60'],
            'caso' => ['nullable', 'integer', 'min:1'],
            'caminho' => ['nullable', 'string', 'max:300'],
            'desde' => ['nullable', 'date_format:Y-m-d'],
            'ref' => ['nullable', 'string', 'max:120'],
            'limite' => ['nullable', 'integer', 'between:1,200'],
        ]);

        return response()->json(['data' => $useCase->log($d['repositorio'] ?? null, isset($d['caso']) ? (int) $d['caso'] : null,
            $d['caminho'] ?? null, $d['desde'] ?? null, (int) ($d['limite'] ?? 30), $d['ref'] ?? null)]);
    }

    public function commit(Request $request, ConsultarCodigo $useCase): JsonResponse
    {
        $d = $request->validate([
            'repositorio' => ['required', 'string', 'max:60'],
            'sha' => ['required', 'string', 'max:120'],
            'caminho' => ['nullable', 'string', 'max:500'],
            'max_linhas' => ['nullable', 'integer', 'between:10,600'],
        ]);

        return response()->json(['data' => $useCase->commit($d['repositorio'], $d['sha'], $d['caminho'] ?? null, (int) ($d['max_linhas'] ?? 600))]);
    }
}
