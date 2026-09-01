<?php

namespace App\Http\Controllers;

use App\Exceptions\LegalizePtSyncException;
use App\Models\Publicacao;
use App\Services\Diff\DiffService;
use App\Services\LegalizePt\CarregarHistoricoCompletoService;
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
     * Extra (fora do F1-F9): reconstrói o histórico completo de UMA lei a
     * partir de todos os commits do legalize-pt que tocam o seu ficheiro —
     * ver App\Services\LegalizePt\CarregarHistoricoCompletoService.
     */
    public function carregarHistoricoCompleto(Publicacao $publicacao, CarregarHistoricoCompletoService $service): RedirectResponse
    {
        try {
            $criadas = $service->carregar($publicacao);
        } catch (LegalizePtSyncException $e) {
            return back()->withErrors([
                'historico' => 'Não foi possível carregar o histórico completo agora: '.$e->getMessage(),
            ]);
        }

        return Redirect::route('legislacao.show', $publicacao)
            ->with('status', $criadas > 0 ? "historico-carregado:{$criadas}" : 'historico-sem-novidades');
    }
}
