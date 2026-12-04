<?php

namespace Src\Interfaces\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Src\Domain\Execucao\Enums\ResultadoExecucao;
use Src\Domain\Execucao\Enums\Severidade;

class RegistrarExecucaoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return self::regras();
    }

    /** Regras compartilhadas com a ferramenta MCP registrar_execucao. */
    public static function regras(): array
    {
        return [
            'resultado' => ['required', Rule::enum(ResultadoExecucao::class)],
            'observacao' => ['nullable', 'string'],
            'executado_por' => ['nullable', 'string', 'max:100'],
            'severidade' => ['nullable', Rule::enum(Severidade::class)],
            'defeito_ref' => ['nullable', 'string', 'max:150'],
            'evidencia' => ['nullable', 'string', 'max:5000'],
            'ambiente' => ['nullable', 'string', 'max:150'],
        ];
    }
}
