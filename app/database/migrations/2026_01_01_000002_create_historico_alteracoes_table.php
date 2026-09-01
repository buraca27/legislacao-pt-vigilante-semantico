<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('historico_alteracoes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('publicacao_id')->constrained('publicacoes')->cascadeOnDelete();
            $table->longText('versao_anterior_texto')->nullable();
            $table->longText('versao_nova_texto');
            $table->date('data_alteracao');
            $table->string('diploma_alterador_eli_id')->nullable();

            // Commit do legalize-pt correspondente a esta versão — permite à
            // vista de diff (F7) fazer `git show <hash>:<path>` sem ter de
            // adivinhar qual commit produziu qual texto.
            $table->string('hash_commit')->nullable();

            $table->timestamps();

            $table->index(['publicacao_id', 'data_alteracao']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('historico_alteracoes');
    }
};
