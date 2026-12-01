<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('casos_teste', function (Blueprint $table) {
            $table->foreignId('modulo_id')->nullable()->after('plano_id')->constrained('modulos')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('casos_teste', function (Blueprint $table) {
            $table->dropConstrainedForeignId('modulo_id');
        });
    }
};
