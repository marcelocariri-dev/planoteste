<?php

namespace Src\Infrastructure\Persistence\Eloquent\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CasoTesteModel extends Model
{
    protected $table = 'casos_teste';

    protected $fillable = ['plano_id', 'modulo_id', 'titulo', 'pre_condicoes', 'passos', 'resultado_esperado', 'prioridade', 'ordem', 'origem', 'referencia',
        'caso_flow_id', 'numero', 'tipo_teste', 'tecnica', 'risco_probabilidade', 'risco_impacto', 'evidencia_obrigatoria', 'criterios', 'requisito_ref', 'automatizado'];

    protected $casts = [
        'ordem' => 'integer', 'plano_id' => 'integer', 'modulo_id' => 'integer', 'caso_flow_id' => 'integer',
        'risco_probabilidade' => 'integer', 'risco_impacto' => 'integer', 'evidencia_obrigatoria' => 'boolean',
        'criterios' => 'array', 'automatizado' => 'boolean',
    ];

    public function plano(): BelongsTo
    {
        return $this->belongsTo(PlanoTesteModel::class, 'plano_id');
    }

    public function execucoes(): HasMany
    {
        return $this->hasMany(ExecucaoModel::class, 'caso_id');
    }
}
