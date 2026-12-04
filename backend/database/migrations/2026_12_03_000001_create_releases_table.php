<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('releases', function (Blueprint $t) {
            $t->id();
            $t->string('produto', 100)->default('SOFTCOMSHOP');
            $t->unsignedInteger('flow_produto_id')->nullable()->comment('Ex.: 92');
            $t->string('versao', 50)->comment('Forma do Flow: 3.07.02');
            $t->string('versao_git', 50)->nullable()->comment('Forma do branch: 03.07.02');
            $t->unsignedInteger('flow_versao_id')->nullable()->comment('Ex.: 4753');
            $t->string('tipo', 10)->comment('release | hotfix | outro');
            $t->string('branch', 120)->nullable()->comment('hotfix/03.07.02 | release/03.07.00');
            $t->string('status', 20)->default('planejada')->comment('planejada | em_teste | aprovada | reprovada | liberada | cancelada');
            $t->date('data_prevista')->nullable();
            $t->date('data_inicio_testes')->nullable();
            $t->date('data_fim_testes')->nullable();
            $t->date('data_liberacao')->nullable();
            $t->dateTime('ultima_importacao_em')->nullable();
            $t->text('observacoes')->nullable();
            $t->timestamps();
            $t->unique(['produto', 'versao']);
            $t->index(['tipo', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('releases');
    }
};
