<?php

namespace Src\Interfaces\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Src\Domain\CasoTeste\Enums\Prioridade;
use Src\Domain\PlanoTeste\Entities\PlanoTeste;
use Src\Domain\PlanoTeste\Enums\EtapaCorrecao;
use Src\Domain\PlanoTeste\Enums\OrigemExterna;

class RegistrarCorrecaoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return self::regras();
    }

    /** Regras compartilhadas com a ferramenta MCP registrar_validacao_correcao. */
    public static function regras(): array
    {
        $rastreabilidade = [];
        foreach (PlanoTeste::CAMPOS_RASTREABILIDADE as $campo) {
            $rastreabilidade["rastreabilidade.{$campo}"] = ['nullable', 'string', 'max:500'];
        }

        return [
            'ticket' => ['required', 'string', 'max:120'],
            'titulo' => ['required', 'string', 'max:120'],
            'origem' => ['nullable', Rule::enum(OrigemExterna::class)],
            'etapa' => ['nullable', Rule::enum(EtapaCorrecao::class)],
            'parecer' => ['nullable', 'string'],
            'modulo' => ['nullable', 'string', 'max:100'],
            'analise' => ['nullable', 'string'],
            'responsavel' => ['nullable', 'string', 'max:100'],
            'rastreabilidade' => ['nullable', 'array'],
            'criterios_aceite' => ['required', 'array', 'min:1', 'max:50'],
            'criterios_aceite.*' => ['required'],
            'casos' => ['required', 'array', 'min:1', 'max:100'],
            'casos.*.numero' => ['nullable', 'string', 'max:30'],
            'casos.*.titulo' => ['required', 'string', 'max:200'],
            'casos.*.pre_condicoes' => ['nullable', 'string'],
            'casos.*.passos' => ['required', 'string'],
            'casos.*.resultado_esperado' => ['required', 'string'],
            'casos.*.prioridade' => ['nullable', Rule::enum(Prioridade::class)],
            'casos.*.criterios' => ['nullable', 'array'],
            'casos.*.criterios.*' => ['string', 'max:20'],
        ] + $rastreabilidade;
    }
}
