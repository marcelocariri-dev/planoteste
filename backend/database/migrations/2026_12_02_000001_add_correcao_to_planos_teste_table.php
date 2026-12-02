<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('planos_teste', function (Blueprint $table) {
            $table->string('tipo', 20)->default('geral')->after('status')->comment('geral | correcao');
            $table->string('referencia_externa', 120)->nullable()->after('tipo')->comment('Ticket, ex.: FLOW-1234');
            $table->string('origem_externa', 40)->nullable()->after('referencia_externa')->comment('flow | brainiac | outro');
            $table->longText('analise')->nullable()->after('origem_externa')->comment('Análise da IA (markdown)');
            $table->json('criterios_aceite')->nullable()->after('analise')->comment('Critérios de aceite da correção e sua avaliação');
            $table->string('etapa', 20)->nullable()->after('criterios_aceite')->comment('report | correcao');
            $table->text('parecer')->nullable()->after('etapa')->comment('Parecer da IA');
            $table->json('rastreabilidade')->nullable()->after('parecer')->comment('Ambiente, empresa, versões, Brainiac, repositório, relatório');
            $table->index('referencia_externa');
        });
    }

    public function down(): void
    {
        Schema::table('planos_teste', function (Blueprint $table) {
            $table->dropIndex(['referencia_externa']);
            $table->dropColumn(['tipo', 'referencia_externa', 'origem_externa', 'analise', 'criterios_aceite', 'etapa', 'parecer', 'rastreabilidade']);
        });
    }
};
