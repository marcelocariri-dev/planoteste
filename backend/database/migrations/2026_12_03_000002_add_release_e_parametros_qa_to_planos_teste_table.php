<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('planos_teste', function (Blueprint $t) {
            $t->foreignId('release_id')->nullable()->after('id')->unique()->constrained('releases')->nullOnDelete();
            $t->text('objetivo')->nullable();
            $t->text('escopo')->nullable()->comment('Markdown');
            $t->text('fora_escopo')->nullable();
            $t->text('abordagem')->nullable()->comment('Estratégia, tipos e técnicas');
            $t->string('ambiente', 150)->nullable();
            $t->json('criterios_entrada')->nullable()->comment('[{descricao, atendido: bool|null}]');
            $t->json('criterios_saida')->nullable()->comment('[{descricao, atendido: bool|null}]');
            $t->text('criterios_suspensao')->nullable()->comment('Quando suspender e retomar os testes');
            $t->decimal('meta_execucao', 5, 2)->default(100.00)->comment('% de casos executados');
            $t->decimal('meta_aprovacao', 5, 2)->default(95.00)->comment('% de aprovação');
            $t->unsignedTinyInteger('limite_defeitos_criticos')->default(0)->comment('Abertos permitidos');
            $t->unsignedTinyInteger('limite_defeitos_altos')->default(0);
            $t->date('data_inicio_testes')->nullable();
            $t->date('data_fim_testes')->nullable();
            $t->string('decisao_go_no_go', 20)->nullable()->comment('go | no_go | go_com_ressalvas (decisão humana)');
            $t->text('decisao_justificativa')->nullable();
            $t->string('decisao_por', 100)->nullable();
            $t->dateTime('decisao_em')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('planos_teste', function (Blueprint $t) {
            $t->dropForeign(['release_id']);
            $t->dropUnique(['release_id']);
            $t->dropColumn(['release_id', 'objetivo', 'escopo', 'fora_escopo', 'abordagem', 'ambiente', 'criterios_entrada', 'criterios_saida',
                'criterios_suspensao', 'meta_execucao', 'meta_aprovacao', 'limite_defeitos_criticos', 'limite_defeitos_altos',
                'data_inicio_testes', 'data_fim_testes', 'decisao_go_no_go', 'decisao_justificativa', 'decisao_por', 'decisao_em']);
        });
    }
};
