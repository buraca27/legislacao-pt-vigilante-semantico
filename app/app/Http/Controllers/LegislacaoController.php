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
    // Taxonomia fixa do legalize-pt (confirmada contra os dados reais:
    // `Publicacao::select('tipo')->distinct()->pluck('tipo')`) — fixo em
    // código em vez de um SELECT DISTINCT a cada pedido, porque isto muda
    // tão raramente quanto a própria classificação do legalize-pt.
    private const TIPOS = [
        'decreto',
        'decreto-legislativo-regional',
        'decreto-lei',
        'decreto-regulamentar',
        'decreto-regulamentar-regional',
        'lei',
        'lei-constitucional',
        'lei-organica',
        'portaria',
        'resolucao',
    ];

    public function index(Request $request): Response
    {
        $termo = $request->string('q')->trim()->toString();
        $tipo = $request->string('tipo')->trim()->toString();
        $dataInicio = $request->string('data_inicio')->trim()->toString();
        $dataFim = $request->string('data_fim')->trim()->toString();

        $publicacoes = Publicacao::query()
            ->when($termo !== '', fn ($query) => $query->where(
                // Agrupado explicitamente num closure aninhado — um
                // orWhere() direto no query builder de topo "escaparia"
                // e passaria a combinar-se por OR com os filtros de tipo/
                // data abaixo em vez de AND, um bug real que só apareceria
                // ao juntar aqui os novos filtros a este where() já
                // existente.
                fn ($q) => $q
                    ->where('titulo', 'ilike', "%{$termo}%")
                    ->orWhere('eli_id', 'ilike', "%{$termo}%")
            ))
            ->when($tipo !== '' && in_array($tipo, self::TIPOS, true), fn ($query) => $query->where('tipo', $tipo))
            ->when($dataInicio !== '', fn ($query) => $query->whereDate('data_publicacao', '>=', $dataInicio))
            ->when($dataFim !== '', fn ($query) => $query->whereDate('data_publicacao', '<=', $dataFim))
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
            'tipo' => $tipo,
            'dataInicio' => $dataInicio,
            'dataFim' => $dataFim,
            'tipos' => self::TIPOS,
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
