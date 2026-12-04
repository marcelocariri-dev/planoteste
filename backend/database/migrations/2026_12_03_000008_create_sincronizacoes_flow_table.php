<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sincronizacoes_flow', function (Blueprint $t) {
            $t->id();
            $t->foreignId('caso_flow_id')->constrained('casos_flow')->cascadeOnDelete();
            $t->unsignedInteger('numero_caso');
            $t->string('operacao', 20)->default('alterar_status')->comment('alterar_status | anotar');
            $t->string('status_qa', 20)->comment('Status local que originou: aprovado | reprovado | bloqueado | em_teste');
            $t->string('status_flow_destino', 40)->nullable()->comment('Concluido | Retorno | Requisito Incompleto');
            $t->unsignedSmallInteger('status_flow_destino_id')->nullable();
            $t->text('anotacao')->comment('Texto pronto para colar no Flow');
            $t->string('situacao', 20)->default('pendente')->comment('pendente | processando | sincronizado | erro | descartado | manual');
            $t->unsignedSmallInteger('tentativas')->default(0);
            $t->text('ultimo_erro')->nullable();
            $t->string('chave_idempotencia', 120)->unique();
            $t->string('solicitado_por', 100)->nullable();
            $t->string('sincronizado_por', 100)->nullable()->comment('adapter | ia | humano');
            $t->dateTime('sincronizado_em')->nullable();
            $t->timestamps();
            $t->index(['situacao', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sincronizacoes_flow');
    }
};
