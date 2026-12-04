<?php

namespace Src\Infrastructure\Persistence\Eloquent\Models;

use Illuminate\Database\Eloquent\Model;

class CasoFlowModel extends Model
{
    protected $table = 'casos_flow';

    protected $fillable = ['release_id', 'plano_id', 'modulo_id', 'numero', 'resumo', 'tipo_abertura', 'modulo_flow', 'versao_flow', 'status_flow',
        'status_flow_id', 'status_qa', 'status_sincronizacao', 'dev', 'qa', 'importancia', 'aberto_em', 'url', 'criterios_aceite', 'analise',
        'parecer', 'importado_em', 'status_qa_em', 'status_qa_por'];

    protected $casts = [
        'criterios_aceite' => 'array', 'importado_em' => 'datetime', 'status_qa_em' => 'datetime', 'numero' => 'integer',
        'release_id' => 'integer', 'plano_id' => 'integer', 'modulo_id' => 'integer', 'status_flow_id' => 'integer',
    ];
}
