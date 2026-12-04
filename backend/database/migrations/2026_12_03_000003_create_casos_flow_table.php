<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('casos_flow', function (Blueprint $t) {
            $t->id();
            $t->foreignId('release_id')->constrained('releases')->cascadeOnDelete();
            $t->foreignId('plano_id')->nullable()->constrained('planos_teste')->nullOnDelete();
            $t->foreignId('modulo_id')->nullable()->constrained('modulos')->nullOnDelete();
            $t->unsignedInteger('numero')->comment('Número do caso no Flow, ex.: 104981');
            $t->string('resumo', 500);
            $t->string('tipo_abertura', 10)->nullable()->comment('CASO | REPORT');
            $t->string('modulo_flow', 120)->nullable();
            $t->string('versao_flow', 50)->nullable();
            $t->string('status_flow', 40)->comment('Último status lido do Flow (nome): Aguardando Teste...');
            $t->unsignedSmallInteger('status_flow_id')->nullable();
            $t->string('status_qa', 20)->default('pendente')->comment('pendente | em_teste | aprovado | reprovado | bloqueado');
            $t->string('status_sincronizacao', 20)->default('sincronizado')->comment('sincronizado | pendente | erro');
            $t->string('dev', 100)->nullable();
            $t->string('qa', 100)->nullable();
            $t->string('importancia', 20)->nullable();
            $t->date('aberto_em')->nullable();
            $t->string('url', 300)->nullable();
            $t->json('criterios_aceite')->nullable()->comment('[{codigo CA-01, descricao, status, evidencia, avaliado_em, avaliado_por}]');
            $t->longText('analise')->nullable()->comment('Resumo da IA (markdown)');
            $t->string('parecer', 500)->nullable();
            $t->dateTime('importado_em')->nullable();
            $t->dateTime('status_qa_em')->nullable();
            $t->string('status_qa_por', 100)->nullable();
            $t->timestamps();
            $t->unique(['release_id', 'numero']);
            $t->index('numero');
            $t->index(['plano_id', 'status_qa']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('casos_flow');
    }
};
