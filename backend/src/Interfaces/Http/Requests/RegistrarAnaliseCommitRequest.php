<?php

namespace Src\Interfaces\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class RegistrarAnaliseCommitRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return self::regras();
    }

    /** Regras compartilhadas com a ferramenta MCP registrar_analise_commit. */
    public static function regras(): array
    {
        return [
            'caso' => ['required', 'integer', 'min:1'],
            'versao' => ['nullable', 'string', 'max:50'],
            'repositorio' => ['required', 'string', 'max:60'],
            'sha' => ['nullable', 'string', 'regex:/^[0-9a-fA-F]{7,40}$/'],
            'resumo_brainiac' => ['nullable', 'string'],
            'brainiac_documentos' => ['nullable', 'array', 'max:20'],
            'brainiac_documentos.*.document_id' => ['required', 'string', 'max:100'],
            'brainiac_documentos.*.path' => ['nullable', 'string', 'max:300'],
            'brainiac_documentos.*.revision_id' => ['required', 'string', 'max:100'],
            'brainiac_documentos.*.titulo' => ['nullable', 'string', 'max:200'],
            'regras_criticas' => ['nullable', 'array', 'max:50'],
            'regras_criticas.*.descricao' => ['required', 'string', 'max:500'],
            'regras_criticas.*.arquivo' => ['nullable', 'string', 'max:300'],
            'regras_criticas.*.motivo' => ['required', 'string', 'max:500'],
            'regras_criticas.*.fonte' => ['nullable', 'in:ia,brainiac'],
            'criterios_sugeridos' => ['nullable', 'array', 'max:50'],
            'criterios_sugeridos.*' => ['string', 'max:500'],
            'areas_regressao' => ['nullable', 'array', 'max:50'],
            'areas_regressao.*' => ['string', 'max:300'],
            'risco' => ['nullable', 'array'],
            'risco.probabilidade' => ['required_with:risco', 'integer', 'between:1,3'],
            'risco.impacto' => ['required_with:risco', 'integer', 'between:1,3'],
            'risco.justificativa' => ['nullable', 'string', 'max:2000'],
            'arquivos' => ['nullable', 'array', 'max:300'],
            'arquivos.*.caminho' => ['required', 'string', 'max:500'],
            'arquivos.*.status' => ['nullable', 'string', 'max:1'],
            'arquivos.*.adicionadas' => ['nullable', 'integer', 'min:0'],
            'arquivos.*.removidas' => ['nullable', 'integer', 'min:0'],
            'arquivos.*.modulo' => ['nullable', 'string', 'max:120'],
            'arquivos.*.migration' => ['nullable', 'boolean'],
            'arquivos.*.critico' => ['nullable', 'boolean'],
            'tem_migration' => ['nullable', 'boolean'],
            'migrations' => ['nullable', 'array', 'max:50'],
            'migrations.*.caminho' => ['required', 'string', 'max:500'],
            'migrations.*.operacoes' => ['nullable', 'array'],
            'migrations.*.operacoes.*' => ['string', 'max:40'],
            'migrations.*.destrutiva' => ['nullable', 'boolean'],
            'branch' => ['nullable', 'string', 'max:120'],
            'autor' => ['nullable', 'string', 'max:120'],
            'mensagem' => ['nullable', 'string', 'max:500'],
            'data_commit' => ['nullable', 'date'],
            'registrado_por' => ['nullable', 'string', 'max:100'],
        ];
    }
}
