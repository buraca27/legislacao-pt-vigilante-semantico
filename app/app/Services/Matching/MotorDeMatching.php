<?php

namespace App\Services\Matching;

use App\Models\PerfilInteresse;
use App\Models\Publicacao;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Pgvector\Laravel\Distance;

/**
 * F4 — motor de matching semântico.
 *
 * A similaridade é calculada pelo próprio Postgres via pgvector (operador
 * `<=>`, distância de cosseno), não reimplementada em PHP — nearestNeighbors()
 * devolve os resultados já ordenados por proximidade, com a distância
 * acessível em `neighbor_distance`. Similaridade de cosseno = 1 - distância
 * de cosseno (é a definição matemática do que o pgvector calcula com
 * `vector_cosine_ops`; ver https://github.com/pgvector/pgvector-php).
 */
class MotorDeMatching
{
    /**
     * Publicações processadas desde $desde cuja similaridade com o perfil
     * atinge o threshold do próprio perfil. Cada Publicacao devolvida ganha
     * um atributo dinâmico `score_similaridade` (float, entre -1 e 1).
     */
    public function encontrarCandidatos(PerfilInteresse $perfil, Carbon $desde): Collection
    {
        if ($perfil->embedding === null) {
            return collect();
        }

        return Publicacao::query()
            ->whereNotNull('embedding')
            ->where('processado_em', '>=', $desde)
            ->nearestNeighbors('embedding', $perfil->embedding, Distance::Cosine)
            ->get()
            ->map(function (Publicacao $publicacao) {
                $publicacao->score_similaridade = 1 - (float) $publicacao->neighbor_distance;

                return $publicacao;
            })
            ->filter(fn (Publicacao $publicacao) => $publicacao->score_similaridade >= $perfil->threshold_similaridade)
            ->values();
    }
}
