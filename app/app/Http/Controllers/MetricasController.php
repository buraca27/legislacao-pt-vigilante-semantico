<?php

namespace App\Http\Controllers;

use App\Models\MetricaProcessamento;
use Inertia\Inertia;
use Inertia\Response;

/**
 * F9 — observabilidade. Não há sistema de papéis/admin nesta versão (ver
 * README, "Limitações conhecidas"); a página fica acessível a qualquer
 * utilizador autenticado, não só a administradores.
 */
class MetricasController extends Controller
{
    public function index(): Response
    {
        $metricas = MetricaProcessamento::query()
            ->orderByDesc('data')
            ->limit(60)
            ->get()
            ->map(fn (MetricaProcessamento $m) => [
                'data' => $m->data->toDateString(),
                'publicacoes_processadas' => $m->publicacoes_processadas,
                'publicacoes_com_erro' => $m->publicacoes_com_erro,
                'latencia_media_embedding_ms' => $m->latencia_media_embedding_ms,
                'notificacoes_enviadas' => $m->notificacoes_enviadas,
            ]);

        return Inertia::render('Metricas/Index', [
            'metricas' => $metricas,
        ]);
    }
}
