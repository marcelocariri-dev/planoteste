<?php

namespace Src\Interfaces\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class RegistrarConsultaCodigoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return self::regras();
    }

    /** Regras compartilhadas com a ferramenta MCP registrar_consulta_codigo. */
    public static function regras(): array
    {
        return [
            'pergunta' => ['required', 'string', 'max:1000'],
            'conclusao' => ['required', 'string'],
            'caso' => ['nullable', 'integer', 'min:1'],
            'versao' => ['nullable', 'string', 'max:50'],
            'caso_flow_id' => ['nullable', 'integer', 'exists:casos_flow,id'],
            'plano_id' => ['nullable', 'integer', 'exists:planos_teste,id'],
            'caso_teste_id' => ['nullable', 'integer', 'exists:casos_teste,id'],
            'referencias' => ['nullable', 'array', 'max:30'],
            'referencias.*.repositorio' => ['required', 'string', 'max:60'],
            'referencias.*.caminho' => ['required', 'string', 'max:500'],
            'referencias.*.linha_inicio' => ['nullable', 'integer', 'min:1'],
            'referencias.*.linha_fim' => ['nullable', 'integer', 'min:1'],
            'referencias.*.ref' => ['nullable', 'string', 'max:120'],
            'referencias.*.trecho' => ['nullable', 'string'],
            'tags' => ['nullable', 'array', 'max:20'],
            'tags.*' => ['string', 'max:50'],
            'confianca' => ['nullable', 'in:alta,media,baixa'],
            'autor' => ['nullable', 'string', 'max:100'],
        ];
    }
}
