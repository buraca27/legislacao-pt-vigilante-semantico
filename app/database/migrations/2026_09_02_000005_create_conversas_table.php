<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Histórico de conversas do assistente (extra, fora do F1-F9) — antes
 * disto, as mensagens só viviam em estado React no browser; recarregar a
 * página ou navegar para outro sítio perdia tudo. Guarda por conversa
 * (com um título derivado da primeira pergunta) e por mensagem.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('conversas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('titulo', 200)->nullable();
            $table->timestamps();
        });

        Schema::create('mensagens_conversa', function (Blueprint $table) {
            $table->id();
            $table->foreignId('conversa_id')->constrained('conversas')->cascadeOnDelete();
            $table->string('autor', 20);
            $table->text('texto');
            // Fontes citadas (id/titulo/eli_id/score) só nas mensagens do
            // assistente — guardadas tal como a UI as mostra, para reabrir
            // uma conversa antiga sem ter de recalcular nada.
            $table->json('fontes')->nullable();
            $table->timestamp('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mensagens_conversa');
        Schema::dropIfExists('conversas');
    }
};
