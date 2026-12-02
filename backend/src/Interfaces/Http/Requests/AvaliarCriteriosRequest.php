<?php

namespace Src\Interfaces\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class AvaliarCriteriosRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return self::regras();
    }

    /** Regras compartilhadas com a ferramenta MCP avaliar_criterios_correcao. */
    public static function regras(): array
    {
        return [
            'avaliacoes' => ['required', 'array', 'min:1', 'max:100'],
            'avaliacoes.*.codigo' => ['required', 'string', 'max:20'],
            'avaliacoes.*.atendido' => ['required', 'boolean'],
            'avaliacoes.*.evidencia' => ['nullable', 'string'],
            'avaliado_por' => ['nullable', 'string', 'max:100'],
        ];
    }
}
