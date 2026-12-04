<?php

namespace Src\Infrastructure\Persistence\Eloquent\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PlanoTesteModel extends Model
{
    protected $table = 'planos_teste';

    protected $fillable = ['nome', 'descricao', 'projeto', 'versao', 'responsavel', 'status',
        'tipo', 'referencia_externa', 'origem_externa', 'analise', 'criterios_aceite', 'etapa', 'parecer', 'rastreabilidade',
        'release_id', 'objetivo', 'escopo', 'fora_escopo', 'abordagem', 'ambiente', 'criterios_entrada', 'criterios_saida', 'criterios_suspensao',
        'meta_execucao', 'meta_aprovacao', 'limite_defeitos_criticos', 'limite_defeitos_altos', 'data_inicio_testes', 'data_fim_testes',
        'decisao_go_no_go', 'decisao_justificativa', 'decisao_por', 'decisao_em'];

    protected $casts = [
        'criterios_aceite' => 'array', 'rastreabilidade' => 'array', 'criterios_entrada' => 'array', 'criterios_saida' => 'array',
        'meta_execucao' => 'float', 'meta_aprovacao' => 'float', 'limite_defeitos_criticos' => 'integer', 'limite_defeitos_altos' => 'integer',
        'release_id' => 'integer', 'decisao_em' => 'datetime',
    ];

    public function casos(): HasMany
    {
        return $this->hasMany(CasoTesteModel::class, 'plano_id');
    }
}
