<?php

namespace Src\Infrastructure\Persistence\Eloquent\Models;

use Illuminate\Database\Eloquent\Model;

class ReleaseModel extends Model
{
    protected $table = 'releases';

    protected $fillable = ['produto', 'flow_produto_id', 'versao', 'versao_git', 'flow_versao_id', 'tipo', 'branch', 'status', 'data_prevista',
        'data_inicio_testes', 'data_fim_testes', 'data_liberacao', 'ultima_importacao_em', 'observacoes'];

    protected $casts = ['ultima_importacao_em' => 'datetime', 'flow_produto_id' => 'integer', 'flow_versao_id' => 'integer'];
}
