<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('casos_teste', function (Blueprint $t) {
            $t->foreignId('caso_flow_id')->nullable()->after('plano_id')->constrained('casos_flow')->nullOnDelete();
            $t->string('numero', 20)->nullable()->comment('CT-01');
            $t->string('tipo_teste', 20)->default('funcional');
            $t->string('tecnica', 30)->nullable();
            $t->unsignedTinyInteger('risco_probabilidade')->nullable()->comment('1 a 3');
            $t->unsignedTinyInteger('risco_impacto')->nullable()->comment('1 a 3');
            $t->boolean('evidencia_obrigatoria')->default(false);
            $t->json('criterios')->nullable()->comment('Códigos CA cobertos, ex.: ["CA-01"]');
            $t->string('requisito_ref', 150)->nullable();
            $t->boolean('automatizado')->default(false);
            $t->index(['plano_id', 'tipo_teste']);
        });
    }

    public function down(): void
    {
        Schema::table('casos_teste', function (Blueprint $t) {
            $t->dropIndex(['plano_id', 'tipo_teste']);
            $t->dropForeign(['caso_flow_id']);
            $t->dropColumn(['caso_flow_id', 'numero', 'tipo_teste', 'tecnica', 'risco_probabilidade', 'risco_impacto',
                'evidencia_obrigatoria', 'criterios', 'requisito_ref', 'automatizado']);
        });
    }
};
