<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Extra (fora do F1-F9): o assistente de chat (RAG) recuperava e embutia
 * publicações inteiras — um único embedding por lei, gerado a partir do
 * título + só os primeiros ~3000 caracteres (GerarEmbeddingPublicacao).
 * Para leis longas ("códigos": Código da Estrada, Código Civil, etc.) isso
 * cobre apenas o preâmbulo, nunca os artigos concretos mais adiante no
 * texto — confirmado ao vivo: uma pergunta real sobre idade mínima para
 * conduzir mota não encontrou o Código da Estrada (79,26% de similaridade,
 * abaixo do threshold de 80%) porque o artigo relevante está muito depois
 * dos primeiros 3000 caracteres do diploma. Esta tabela guarda pedaços
 * (chunks) de cada publicação, cada um com o seu próprio embedding —
 * ver App\Services\Chunking\TextChunker.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('publicacao_chunks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('publicacao_id')->constrained('publicacoes')->cascadeOnDelete();
            $table->unsignedInteger('ordem');
            $table->text('texto');
            $table->vector('embedding', 768)->nullable();
            $table->timestamps();

            $table->unique(['publicacao_id', 'ordem']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('publicacao_chunks');
    }
};
