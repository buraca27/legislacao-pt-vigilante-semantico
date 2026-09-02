<?php

namespace App\Http\Controllers;

use App\Models\NotificacaoEnviada;
use App\Models\PerfilInteresse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Inertia\Inertia;
use Inertia\Response;

/**
 * F8 — "as minhas leis seguidas": perfis do utilizador + notificações
 * recentes recebidas em qualquer um deles.
 */
class DashboardController extends Controller
{
    public function index(Request $request): Response
    {
        $userId = $request->user()->id;

        $perfis = PerfilInteresse::query()
            ->where('user_id', $userId)
            ->withCount('notificacoesEnviadas')
            ->orderByDesc('created_at')
            ->get()
            ->map(fn (PerfilInteresse $perfil) => [
                'id' => $perfil->id,
                'nome_perfil' => $perfil->nome_perfil,
                'ativo' => $perfil->ativo,
                'notificacoes_count' => $perfil->notificacoes_enviadas_count,
            ]);

        $notificacoes = NotificacaoEnviada::query()
            ->whereHas('perfilInteresse', fn ($query) => $query->where('user_id', $userId))
            ->with(['perfilInteresse:id,nome_perfil', 'publicacao:id,titulo,eli_id,tipo,data_publicacao'])
            ->orderByDesc('enviado_em')
            ->paginate(10)
            ->withQueryString()
            ->through(fn (NotificacaoEnviada $n) => [
                'id' => $n->id,
                'perfil_nome' => $n->perfilInteresse->nome_perfil,
                'publicacao_id' => $n->publicacao->id,
                'publicacao_titulo' => $n->publicacao->titulo,
                'publicacao_tipo' => $n->publicacao->tipo,
                'score_similaridade' => $n->score_similaridade,
                'explicacao_gerada' => $n->explicacao_gerada,
                'enviado_em' => $n->enviado_em->toIso8601String(),
            ]);

        // Gráfico (extra, fora do F1-F9): notificações recebidas por dia,
        // últimos 14 dias — um dia sem nenhuma aparece como 0, não é
        // omitido, para o eixo do tempo não ficar com buracos.
        $desde = Carbon::today()->subDays(13);
        $porDia = NotificacaoEnviada::query()
            ->whereHas('perfilInteresse', fn ($query) => $query->where('user_id', $userId))
            ->where('enviado_em', '>=', $desde)
            ->selectRaw('DATE(enviado_em) as dia, COUNT(*) as total')
            ->groupBy('dia')
            ->pluck('total', 'dia');

        $notificacoesPorDia = collect(range(0, 13))
            ->map(fn ($i) => $desde->copy()->addDays($i)->toDateString())
            ->map(fn ($dia) => ['data' => $dia, 'total' => (int) ($porDia[$dia] ?? 0)])
            ->values();

        return Inertia::render('Dashboard', [
            'perfis' => $perfis,
            'notificacoes' => $notificacoes,
            'notificacoesPorDia' => $notificacoesPorDia,
        ]);
    }
}
