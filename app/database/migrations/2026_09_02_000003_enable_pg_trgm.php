<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Pesquisa tolerante a erros de escrita (extra, fora do F1-F9): a extensão
 * `pg_trgm` do Postgres dá `similarity()`, usada em LegislacaoController
 * para encontrar títulos parecidos mesmo com o termo mal escrito
 * ("portaira" continua a encontrar "portaria") — ILIKE sozinho só
 * encontra substring exata. Índice GIN de trigramas em `titulo` para a
 * função `similarity()` não fazer table scan a cada pesquisa (~110 mil
 * linhas).
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('CREATE EXTENSION IF NOT EXISTS pg_trgm');

        // Índice GIN sobre a operator class gin_trgm_ops — um GIN "normal"
        // (sem esta operator class) não serve a função similarity(); tem
        // de ser SQL em bruto, o Schema Builder do Laravel não expõe
        // operator classes de índice.
        DB::statement('CREATE INDEX publicacoes_titulo_trgm_idx ON publicacoes USING gin (titulo gin_trgm_ops)');
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS publicacoes_titulo_trgm_idx');
        DB::statement('DROP EXTENSION IF EXISTS pg_trgm');
    }
};
