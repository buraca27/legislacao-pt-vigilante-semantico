<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Achado real e sério, descoberto ao investigar um bug reportado ao vivo
 * (o assistente respondia "não sei" a "o que regula a atividade de TVDE em
 * Portugal?", citando leis sobre TELEVISÃO): o índice HNSW criado na
 * migration anterior usa o `hnsw.ef_search` por omissão do pgvector (40) —
 * e, para esta pergunta real, isso faz o índice aproximado falhar por
 * completo em encontrar a lei certa, mesmo dentro de uma janela de 20-32
 * candidatos.
 *
 * Confirmado empiricamente (não assumido): uma pesquisa exata por força
 * bruta (`SET enable_indexscan = off`) mostra que a Lei n.º 59/2026 (que
 * altera a Lei n.º 45/2018, a real regulação do TVDE) tem o MELHOR
 * resultado verdadeiro para esta pergunta, a 84,82% — mas com
 * `hnsw.ef_search` a 40 (omissão) OU mesmo a 200, essa lei não aparecia
 * NENHUMA vez nos 20 primeiros resultados devolvidos pelo índice
 * aproximado; só a partir de `ef_search = 1000` é que começou a aparecer
 * (4 em 20). Medido também o custo: 2,6ms a 40 vs. 22ms a 1000 — o
 * suficiente para não ser grátis em todas as pesquisas semânticas da app
 * (hybrid search, leis parecidas, F4/matching de perfis), não só o chat.
 *
 * Correção adotada: subir o valor por omissão da BASE DE DADOS (não só de
 * uma sessão) para 200 — uma melhoria de recall real e de baixo custo para
 * TODAS as pesquisas semânticas da aplicação, mas sem ir aos 1000 (que
 * ainda assim não recuperava por completo o resultado verdadeiro para
 * este caso concreto). Para o caso específico de siglas exatas (como
 * "TVDE") que a pesquisa semântica não discrimina bem, a correção
 * complementar e mais eficaz está em
 * `LegislacaoChatService::extrairSiglas()` — uma pesquisa literal
 * (`ILIKE`) que contorna por completo a aproximação do HNSW para esses
 * casos, em vez de depender só de afinar `ef_search`.
 *
 * `ALTER DATABASE ... SET` (não `SET` de sessão) para o valor aplicar-se a
 * TODAS as ligações novas — incluindo `queue`/`scheduler`, não só o `app` —
 * sem precisar de repetir isto em código em cada sítio que chama
 * `nearestNeighbors()`.
 */
return new class extends Migration
{
    public function up(): void
    {
        $base = DB::connection()->getDatabaseName();

        DB::statement("ALTER DATABASE \"{$base}\" SET hnsw.ef_search = 200");
    }

    public function down(): void
    {
        $base = DB::connection()->getDatabaseName();

        DB::statement("ALTER DATABASE \"{$base}\" RESET hnsw.ef_search");
    }
};
