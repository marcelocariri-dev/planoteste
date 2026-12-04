<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('consultas_codigo', function (Blueprint $t) {
            $t->id();
            $t->foreignId('plano_id')->nullable()->constrained('planos_teste')->cascadeOnDelete();
            $t->foreignId('caso_flow_id')->nullable()->constrained('casos_flow')->cascadeOnDelete();
            $t->foreignId('caso_teste_id')->nullable()->constrained('casos_teste')->nullOnDelete();
            $t->string('pergunta', 1000);
            $t->longText('conclusao')->comment('O que foi dito sobre o código (markdown)');
            $t->json('referencias')->nullable()->comment('[{repositorio, caminho, linha_inicio, linha_fim, ref, trecho}]');
            $t->json('tags')->nullable();
            $t->string('autor_tipo', 10)->default('ia')->comment('ia | humano');
            $t->string('autor', 100)->nullable();
            $t->string('confianca', 10)->nullable()->comment('alta | media | baixa');
            $t->timestamps();
            $t->index(['plano_id', 'created_at']);
            $t->index('caso_flow_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('consultas_codigo');
    }
};
