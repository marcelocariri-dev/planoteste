<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('execucoes_teste', function (Blueprint $t) {
            $t->string('severidade', 10)->nullable()->comment('critica | alta | media | baixa (obrigatória quando falhou)');
            $t->string('defeito_ref', 150)->nullable()->comment('Nº do caso de retorno no Flow ou link');
            $t->text('evidencia')->nullable()->comment('Link ou caminho do relatório/print');
            $t->string('ambiente', 150)->nullable();
            $t->boolean('defeito_resolvido')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('execucoes_teste', function (Blueprint $t) {
            $t->dropColumn(['severidade', 'defeito_ref', 'evidencia', 'ambiente', 'defeito_resolvido']);
        });
    }
};
