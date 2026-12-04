<?php

namespace Src\Infrastructure\Persistence\Eloquent\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ExecucaoModel extends Model
{
    protected $table = 'execucoes_teste';

    protected $fillable = ['caso_id', 'resultado', 'observacao', 'executado_por', 'executado_em', 'severidade', 'defeito_ref', 'evidencia', 'ambiente', 'defeito_resolvido'];

    protected $casts = ['executado_em' => 'immutable_datetime', 'caso_id' => 'integer', 'defeito_resolvido' => 'boolean'];

    public function caso(): BelongsTo
    {
        return $this->belongsTo(CasoTesteModel::class, 'caso_id');
    }
}
