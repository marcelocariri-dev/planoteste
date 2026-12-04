<?php

namespace Src\Interfaces\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Src\Domain\CasoTeste\Enums\Prioridade;
use Src\Domain\CasoTeste\Enums\TecnicaTeste;
use Src\Domain\CasoTeste\Enums\TipoTeste;

class CasoTesteRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'titulo' => ['required', 'string', 'max:200'],
            'pre_condicoes' => ['nullable', 'string'],
            'passos' => ['required', 'string'],
            'resultado_esperado' => ['required', 'string'],
            'prioridade' => ['required', Rule::enum(Prioridade::class)],
            'ordem' => ['nullable', 'integer', 'min:0'],
            'modulo_id' => ['nullable', 'integer', 'exists:modulos,id'],
            // parâmetros de QA (opcionais)
            'caso_flow_id' => ['nullable', 'integer', 'exists:casos_flow,id'],
            'numero' => ['nullable', 'string', 'max:20'],
            'tipo_teste' => ['nullable', Rule::enum(TipoTeste::class)],
            'tecnica' => ['nullable', Rule::enum(TecnicaTeste::class)],
            'risco_probabilidade' => ['nullable', 'integer', 'between:1,3'],
            'risco_impacto' => ['nullable', 'integer', 'between:1,3'],
            'evidencia_obrigatoria' => ['nullable', 'boolean'],
            'criterios' => ['nullable', 'array'],
            'criterios.*' => ['string', 'max:20'],
            'requisito_ref' => ['nullable', 'string', 'max:150'],
            'automatizado' => ['nullable', 'boolean'],
        ];
    }
}
