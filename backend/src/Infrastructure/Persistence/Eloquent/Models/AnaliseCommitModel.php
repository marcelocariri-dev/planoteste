<?php

namespace Src\Infrastructure\Persistence\Eloquent\Models;

use Illuminate\Database\Eloquent\Model;

class AnaliseCommitModel extends Model
{
    protected $table = 'analises_commit';

    protected $guarded = ['id'];

    protected $casts = [
        'data_commit' => 'datetime', 'arquivos' => 'array', 'modulos_afetados' => 'array', 'tem_migration' => 'boolean',
        'migration_destrutiva' => 'boolean', 'migrations' => 'array', 'altera_regra_critica' => 'boolean', 'regras_criticas' => 'array',
        'brainiac_documentos' => 'array', 'criterios_sugeridos' => 'array', 'areas_regressao' => 'array',
        'arquivos_qtde' => 'integer', 'linhas_adicionadas' => 'integer', 'linhas_removidas' => 'integer',
        'risco_probabilidade' => 'integer', 'risco_impacto' => 'integer',
    ];
}
