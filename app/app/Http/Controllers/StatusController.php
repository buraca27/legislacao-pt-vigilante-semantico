<?php

namespace App\Http\Controllers;

use App\Models\Publicacao;
use App\Models\PublicacaoChunk;
use App\Models\User;
use Illuminate\Support\Facades\Http;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Página de estado público (extra, fora do F1-F9) — sem autenticação
 * (pedido explícito), mas "público" só dentro da rede local: continua a
 * não haver exposição à internet (ver README, HTTPS local). Mostra números
 * agregados sobre a plataforma, nunca dados de utilizadores individuais
 * (nenhum email, nenhum perfil, nenhuma notificação) — é uma página de
 * confiança/transparência sobre o SISTEMA, não uma vista administrativa.
 */
class StatusController extends Controller
{
    public function index(): Response
    {
        $ultimaSincronizacao = Publicacao::max('updated_at');

        return Inertia::render('Estado/Index', [
            'totalPublicacoes' => Publicacao::count(),
            'totalComEmbedding' => Publicacao::whereNotNull('embedding')->count(),
            'totalChunks' => PublicacaoChunk::count(),
            'totalUtilizadores' => User::count(),
            'ultimaSincronizacao' => $ultimaSincronizacao,
            'embeddingsServiceOk' => $this->verificarEmbeddingsService(),
        ]);
    }

    /**
     * Verificação ao vivo, não um valor em cache — esta página existe
     * precisamente para responder "está tudo a funcionar?" com a
     * verdade do momento, não com o que estava certo há uma hora.
     * Timeout curto (3s): se o microserviço estiver mesmo em baixo, a
     * página de estado não pode ficar ela própria lenta por causa disso.
     */
    private function verificarEmbeddingsService(): bool
    {
        try {
            $resposta = Http::timeout(3)->get(
                rtrim(config('legislacao.embeddings.url'), '/').'/health'
            );

            return $resposta->successful() && ($resposta->json('model_loaded') === true);
        } catch (\Throwable $e) {
            return false;
        }
    }
}
