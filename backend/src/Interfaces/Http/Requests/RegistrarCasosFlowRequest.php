<?php

namespace Src\Interfaces\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Src\Domain\CasoTeste\Enums\Prioridade;
use Src\Domain\CasoTeste\Enums\TecnicaTeste;
use Src\Domain\CasoTeste\Enums\TipoTeste;

class RegistrarCasosFlowRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return self::regras();
    }

    /** Regras compartilhadas com a ferramenta MCP registrar_casos_flow. */
    public static function regras(): array
    {
        return [
            'caso' => ['required', 'integer', 'min:1'],
            'versao' => ['nullable', 'string', 'max:50'],
            'analise' => ['nullable', 'string'],
            'parecer' => ['nullable', 'string', 'max:500'],
            'modulo' => ['nullable', 'string', 'max:100'],
            'criterios_aceite' => ['required', 'array', 'min:1', 'max:50'],
            'criterios_aceite.*' => ['required'],
            'casos' => ['required', 'array', 'min:1', 'max:100'],
            'casos.*.numero' => ['nullable', 'string', 'max:20'],
            'casos.*.titulo' => ['required', 'string', 'max:200'],
            'casos.*.pre_condicoes' => ['nullable', 'string'],
            'casos.*.passos' => ['required', 'string'],
            'casos.*.resultado_esperado' => ['required', 'string'],
            'casos.*.prioridade' => ['nullable', Rule::enum(Prioridade::class)],
            'casos.*.tipo_teste' => ['nullable', Rule::enum(TipoTeste::class)],
            'casos.*.tecnica' => ['nullable', Rule::enum(TecnicaTeste::class)],
            'casos.*.risco_probabilidade' => ['nullable', 'integer', 'between:1,3'],
            'casos.*.risco_impacto' => ['nullable', 'integer', 'between:1,3'],
            'casos.*.evidencia_obrigatoria' => ['nullable', 'boolean'],
            'casos.*.criterios' => ['nullable', 'array'],
            'casos.*.criterios.*' => ['string', 'max:20'],
            'casos.*.requisito_ref' => ['nullable', 'string', 'max:150'],
            'casos.*.automatizado' => ['nullable', 'boolean'],
        ];
    }
}
