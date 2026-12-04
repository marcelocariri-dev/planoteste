<?php

namespace Src\Infrastructure\Persistence\Eloquent\Models;

use Illuminate\Database\Eloquent\Model;

class SincronizacaoFlowModel extends Model
{
    protected $table = 'sincronizacoes_flow';

    protected $fillable = ['caso_flow_id', 'numero_caso', 'operacao', 'status_qa', 'status_flow_destino', 'status_flow_destino_id', 'anotacao', 'situacao',
        'tentativas', 'ultimo_erro', 'chave_idempotencia', 'solicitado_por', 'sincronizado_por', 'sincronizado_em'];

    protected $casts = ['sincronizado_em' => 'datetime', 'tentativas' => 'integer', 'status_flow_destino_id' => 'integer'];
}
