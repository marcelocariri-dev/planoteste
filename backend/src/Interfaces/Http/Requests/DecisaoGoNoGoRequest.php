<?php

namespace Src\Interfaces\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class DecisaoGoNoGoRequest extends FormRequest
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
            'decisao' => ['required', 'in:go,no_go,go_com_ressalvas'],
            'justificativa' => ['nullable', 'string', 'max:5000'],
            'por' => ['nullable', 'string', 'max:100'],
        ];
    }
}
