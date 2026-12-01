<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('regras_negocio', function (Blueprint $table) {
            $table->date('data_entrega')->nullable()->after('autor')->comment('Data de entrega prevista da melhoria/módulo');
            $table->index('data_entrega');
        });
    }

    public function down(): void
    {
        Schema::table('regras_negocio', function (Blueprint $table) {
            $table->dropIndex(['data_entrega']);
            $table->dropColumn('data_entrega');
        });
    }
};
