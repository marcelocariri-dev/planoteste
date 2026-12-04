<?php

namespace Src\Interfaces\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class ImportarCasosFlowRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return self::regras();
    }

    /** Regras compartilhadas com a ferramenta MCP importar_casos_flow. */
    public static function regras(): array
    {
        return [
            'versao' => ['required', 'string', 'max:50'],
            'flow_versao_id' => ['nullable', 'integer', 'min:1'],
            'produto' => ['nullable', 'string', 'max:100'],
            'flow_produto_id' => ['nullable', 'integer', 'min:1'],
            'data_prevista' => ['nullable', 'string', 'max:10'],
            'casos' => ['required', 'array', 'min:1', 'max:500'],
            'casos.*.numero' => ['required', 'integer', 'min:1'],
            'casos.*.resumo' => ['required', 'string', 'max:500'],
            'casos.*.status_flow' => ['required', 'string', 'max:40'],
            'casos.*.status_flow_id' => ['nullable', 'integer'],
            'casos.*.tipo' => ['nullable', 'string', 'max:10'],
            'casos.*.modulo' => ['nullable', 'string', 'max:120'],
            'casos.*.dev' => ['nullable', 'string', 'max:100'],
            'casos.*.qa' => ['nullable', 'string', 'max:100'],
            'casos.*.importancia' => ['nullable', 'string', 'max:20'],
            'casos.*.aberto_em' => ['nullable', 'string', 'max:10'],
            'casos.*.url' => ['nullable', 'string', 'max:300'],
        ];
    }
}
