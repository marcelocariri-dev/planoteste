<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('provedores_ia', function (Blueprint $table) {
            $table->id();
            $table->string('nome', 100);
            $table->string('tipo', 20)->comment('anthropic | openai');
            $table->string('modelo', 100);
            $table->text('api_key')->comment('Criptografada (APP_KEY)');
            $table->string('base_url', 300)->nullable();
            $table->boolean('ativo')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('provedores_ia');
    }
};
