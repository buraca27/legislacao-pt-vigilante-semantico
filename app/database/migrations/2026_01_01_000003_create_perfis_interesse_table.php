<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('perfis_interesse', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('nome_perfil');
            $table->text('descricao_texto');
            $table->vector('embedding', 768)->nullable();
            $table->float('threshold_similaridade')->default(0.75);
            $table->boolean('ativo')->default(true);
            $table->timestamps();

            $table->index(['user_id', 'ativo']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('perfis_interesse');
    }
};
