<?php

namespace Src\Infrastructure\Persistence\Eloquent\Models;

use Illuminate\Database\Eloquent\Model;

class ConsultaCodigoModel extends Model
{
    protected $table = 'consultas_codigo';

    protected $fillable = ['plano_id', 'caso_flow_id', 'caso_teste_id', 'pergunta', 'conclusao', 'referencias', 'tags', 'autor_tipo', 'autor', 'confianca'];

    protected $casts = ['referencias' => 'array', 'tags' => 'array'];
}
