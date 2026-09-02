<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Índice ANN (HNSW) para os embeddings — deliberadamente adiado até o
 * backfill terminar (ver README): construir isto sobre um clustering de
 * dados incompleto seria trabalho desperdiçado. Com o backfill completo
 * (661 mil chunks, 164 mil publicações), a pesquisa é hoje exata (força
 * bruta) sobre todas as linhas — HNSW troca exatidão perfeita por
 * velocidade (aproximado, não garante os k vizinhos mais próximos exatos),
 * a troca certa para esta escala.
 *
 * `vector_cosine_ops` porque é o que App\Services\Matching\MotorDeMatching
 * e LegislacaoChatService já usam (nearestNeighbors(..., Distance::Cosine)
 * -> operador `<=>` do pgvector) — um índice com a operator class errada
 * simplesmente não seria usado por essas queries.
 *
 * NÃO usa CREATE INDEX CONCURRENTLY aqui — achado real: mesmo com
 * `$withinTransaction = false`, correr isso dentro do runner de migrações
 * do Laravel (`php artisan migrate`) fica preso indefinidamente (testado
 * a sério, dois casos reais). Correndo o mesmo SQL fora do runner de
 * migrações (`php artisan tinker`, ou `psql` diretamente) funciona bem e
 * é instantâneo. Por isso: esta migration usa CREATE INDEX normal
 * (bloqueia escritas durante a construção — aceitável para uma instalação
 * nova/tabela vazia, e é o que `php artisan migrate` corre em CI). Para
 * atualizar uma tabela já populada em produção sem bloquear escritas
 * (o caso real desta sessão, 661 mil linhas), correu-se antes à mão, via
 * tinker, com CONCURRENTLY — o `IF NOT EXISTS` torna esta migration segura
 * de correr a seguir, sem tentar reconstruir o que já existe.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('CREATE INDEX IF NOT EXISTS publicacoes_embedding_hnsw_idx ON publicacoes USING hnsw (embedding vector_cosine_ops)');
        DB::statement('CREATE INDEX IF NOT EXISTS publicacao_chunks_embedding_hnsw_idx ON publicacao_chunks USING hnsw (embedding vector_cosine_ops)');
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS publicacoes_embedding_hnsw_idx');
        DB::statement('DROP INDEX IF EXISTS publicacao_chunks_embedding_hnsw_idx');
    }
};
