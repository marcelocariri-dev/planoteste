<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('analises_commit', function (Blueprint $t) {
            $t->id();
            $t->foreignId('caso_flow_id')->constrained('casos_flow')->cascadeOnDelete();
            $t->string('repositorio', 60)->comment('Alias: softcomshop | softcom-laravel | softcom-api-tools | ...');
            $t->string('sha', 40)->nullable();
            $t->string('branch', 120)->nullable();
            $t->string('autor', 120)->nullable();
            $t->dateTime('data_commit')->nullable();
            $t->string('mensagem', 500)->nullable();
            $t->unsignedInteger('arquivos_qtde')->default(0);
            $t->unsignedInteger('linhas_adicionadas')->default(0);
            $t->unsignedInteger('linhas_removidas')->default(0);
            $t->json('arquivos')->nullable()->comment('[{caminho, status A|M|D|R, adicionadas, removidas, modulo, migration, critico}]');
            $t->json('modulos_afetados')->nullable();
            $t->boolean('tem_migration')->default(false);
            $t->boolean('migration_destrutiva')->default(false)->comment('drop/rename/change detectado');
            $t->json('migrations')->nullable()->comment('[{caminho, operacoes, destrutiva}]');
            $t->boolean('altera_regra_critica')->default(false);
            $t->json('regras_criticas')->nullable()->comment('[{descricao, arquivo?, motivo, fonte: heuristica|ia|brainiac}]');
            $t->unsignedTinyInteger('risco_probabilidade')->default(1);
            $t->unsignedTinyInteger('risco_impacto')->default(1);
            $t->string('risco_nivel', 10)->default('baixo')->comment('baixo | medio | alto | critico (P x I)');
            $t->text('risco_justificativa')->nullable();
            $t->longText('resumo_brainiac')->nullable();
            $t->json('brainiac_documentos')->nullable()->comment('[{document_id, path, revision_id, titulo}]');
            $t->json('criterios_sugeridos')->nullable();
            $t->json('areas_regressao')->nullable();
            $t->string('fonte_fatos', 20)->default('git_local')->comment('git_local | ia | manual');
            $t->string('registrado_por', 100)->nullable();
            $t->timestamps();
            $t->unique(['caso_flow_id', 'repositorio', 'sha']);
            $t->index(['tem_migration', 'altera_regra_critica']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('analises_commit');
    }
};
