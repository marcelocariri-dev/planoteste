<?php

namespace Src\Interfaces\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class ParametrosQaRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return self::regras();
    }

    public static function regras(): array
    {
        return [
            'objetivo' => ['nullable', 'string'],
            'escopo' => ['nullable', 'string'],
            'fora_escopo' => ['nullable', 'string'],
            'abordagem' => ['nullable', 'string'],
            'ambiente' => ['nullable', 'string', 'max:150'],
            'criterios_entrada' => ['nullable', 'array', 'max:50'],
            'criterios_entrada.*.descricao' => ['required', 'string', 'max:500'],
            'criterios_entrada.*.atendido' => ['nullable', 'boolean'],
            'criterios_saida' => ['nullable', 'array', 'max:50'],
            'criterios_saida.*.descricao' => ['required', 'string', 'max:500'],
            'criterios_saida.*.atendido' => ['nullable', 'boolean'],
            'criterios_suspensao' => ['nullable', 'string'],
            'meta_execucao' => ['nullable', 'numeric', 'between:0,100'],
            'meta_aprovacao' => ['nullable', 'numeric', 'between:0,100'],
            'limite_defeitos_criticos' => ['nullable', 'integer', 'between:0,255'],
            'limite_defeitos_altos' => ['nullable', 'integer', 'between:0,255'],
            'data_inicio_testes' => ['nullable', 'date_format:Y-m-d'],
            'data_fim_testes' => ['nullable', 'date_format:Y-m-d'],
        ];
    }
}
