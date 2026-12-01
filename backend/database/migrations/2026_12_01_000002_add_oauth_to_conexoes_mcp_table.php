<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('conexoes_mcp', function (Blueprint $table) {
            $table->text('oauth')->nullable()->after('cabecalhos')->comment('JSON criptografado: client_id, tokens OAuth 2.1');
        });
    }

    public function down(): void
    {
        Schema::table('conexoes_mcp', function (Blueprint $table) {
            $table->dropColumn('oauth');
        });
    }
};
