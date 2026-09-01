<?php

namespace App\Http\Controllers;

use App\Jobs\CarregarHistoricoCompletoLei;
use App\Models\Publicacao;
use App\Services\Diff\DiffService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Redirect;
use Inertia\Inertia;
use Inertia\Response;

/**
 * F7 — vista de consolidação/diff de uma publicação e do seu histórico de
 * alterações. F8's "as minhas leis seguidas" tem a sua própria página
 * (DashboardController); esta é a navegação livre por toda a legislação
 * ingerida.
 */
class LegislacaoController extends Controller
{
    public function index(Request $request): Response
    {
        $termo = $request->string('q')->trim()->toString();

        $publicacoes = Publicacao::query()
            ->when($termo !== '', fn ($query) => $query
                ->where('titulo', 'ilike', "%{$termo}%")
                ->orWhere('eli_id', 'ilike', "%{$termo}%"))
            ->orderByDesc('data_publicacao')
            ->paginate(20)
            ->withQueryString()
            ->through(fn (Publicacao $p) => [
                'id' => $p->id,
                'eli_id' => $p->eli_id,
                'tipo' => $p->tipo,
                'titulo' => $p->titulo,
                'data_publicacao' => $p->data_publicacao->toDateString(),
            ]);

        return Inertia::render('Legislacao/Index', [
            'publicacoes' => $publicacoes,
            'termo' => $termo,
        ]);
    }

    public function show(Publicacao $publicacao, DiffService $diffService): Response
    {
        $alteracoes = $publicacao->historicoAlteracoes()
            ->orderBy('data_alteracao')
            ->get();

        $historico = $alteracoes->map(fn ($alteracao) => [
            'id' => $alteracao->id,
            'data_alteracao' => $alteracao->data_alteracao->toDateString(),
            'diploma_alterador_eli_id' => $alteracao->diploma_alterador_eli_id,
            'blocos' => $diffService->calcular(
                $alteracao->versao_anterior_texto,
                $alteracao->versao_nova_texto,
            ),
        ]);

        return Inertia::render('Legislacao/Show', [
            'publicacao' => [
                'id' => $publicacao->id,
                'eli_id' => $publicacao->eli_id,
                'tipo' => $publicacao->tipo,
                'titulo' => $publicacao->titulo,
                'texto_completo' => $publicacao->texto_completo,
                'data_publicacao' => $publicacao->data_publicacao->toDateString(),
            ],
            'historico' => $historico,
        ]);
    }

    /**
     * Extra (fora do F1-F9): despacha em segundo plano a reconstrução do
     * histórico completo de UMA lei — ver App\Jobs\CarregarHistoricoCompletoLei
     * para o motivo de isto nunca correr dentro do próprio pedido HTTP
     * (medido: ~9-10 minutos num repositório deste tamanho).
     */
    public function carregarHistoricoCompleto(Publicacao $publicacao): RedirectResponse
    {
        if ($publicacao->origem_path === null) {
            return back()->withErrors([
                'historico' => 'Esta publicação não tem um ficheiro de origem associado no legalize-pt.',
            ]);
        }

        CarregarHistoricoCompletoLei::dispatch($publicacao->id);

        return Redirect::route('legislacao.show', $publicacao)
            ->with('status', 'historico-em-processamento');
    }
}
