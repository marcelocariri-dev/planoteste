<?php

namespace Src\Interfaces\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class AlterarStatusCasoFlowRequest extends FormRequest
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
            'status_qa' => ['required', 'in:em_teste,aprovado,reprovado,bloqueado'],
            'comentario' => ['nullable', 'string', 'max:2000'],
            'por' => ['nullable', 'string', 'max:100'],
        ];
    }
}
