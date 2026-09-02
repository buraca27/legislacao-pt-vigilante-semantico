<?php

namespace App\Http\Controllers;

use App\Jobs\CarregarHistoricoCompletoLei;
use App\Models\Publicacao;
use App\Services\Diff\DiffService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Redirect;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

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

        $favoritoIds = $request->user()->favoritos()->pluck('publicacao_id')->all();

        $publicacoes = Publicacao::query()
            ->when($termo !== '', fn ($query) => $query->where(
                // Agrupado explicitamente num closure aninhado — um
                // orWhere() direto no query builder de topo "escaparia"
                // e passaria a combinar-se por OR com os filtros de tipo/
                // data abaixo em vez de AND, um bug real que só apareceria
                // ao juntar aqui os novos filtros a este where() já
                // existente.
                //
                // word_similarity(?, titulo) (pg_trgm, extensão ativada em
                // 2026_09_02_000003_enable_pg_trgm.php) torna a pesquisa
                // tolerante a pequenos erros de escrita — ILIKE sozinho só
                // encontra substring exata, "portaira" nunca encontrava
                // "portaria". word_similarity() (não similarity() simples)
                // porque compara o termo contra a MELHOR palavra/substring
                // do título, não o título inteiro — "Portaira" contra
                // "Portaria sobre transportes públicos" dá 0.13 em
                // similarity() (título inteiro é longo de mais) mas 0.55 em
                // word_similarity() (compara só com "Portaria"), medido a
                // sério contra o Postgres real. Threshold 0.4 escolhido por
                // teste manual: encontra erros de 1-2 letras sem começar a
                // devolver palavras só vagamente parecidas.
                fn ($q) => $q
                    ->where('titulo', 'ilike', "%{$termo}%")
                    ->orWhere('eli_id', 'ilike', "%{$termo}%")
                    ->orWhereRaw('word_similarity(?, titulo) > 0.4', [$termo])
            ))
            ->when($tipo !== '' && in_array($tipo, self::TIPOS, true), fn ($query) => $query->where('tipo', $tipo))
            ->when($dataInicio !== '', fn ($query) => $query->whereDate('data_publicacao', '>=', $dataInicio))
            ->when($dataFim !== '', fn ($query) => $query->whereDate('data_publicacao', '<=', $dataFim))
            // Com um termo de pesquisa, os resultados mais parecidos
            // (correspondência exata ou quase) aparecem primeiro; sem
            // termo, mantém-se a ordem cronológica original.
            ->when(
                $termo !== '',
                fn ($query) => $query->orderByRaw('word_similarity(?, titulo) DESC', [$termo])->orderByDesc('data_publicacao'),
                fn ($query) => $query->orderByDesc('data_publicacao')
            )
            ->paginate(20)
            ->withQueryString()
            ->through(fn (Publicacao $p) => [
                'id' => $p->id,
                'eli_id' => $p->eli_id,
                'tipo' => $p->tipo,
                'serie' => $p->serie,
                'titulo' => $p->titulo,
                'data_publicacao' => $p->data_publicacao->toDateString(),
                'favorito' => in_array($p->id, $favoritoIds, true),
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

    public function show(Request $request, Publicacao $publicacao, DiffService $diffService): Response
    {
        $alteracoes = $publicacao->historicoAlteracoes()
            ->orderBy('data_alteracao')
            ->get();

        // Nomes dos diplomas alteradores identificados pela heurística
        // (ver App\Services\LegalizePt\DiplomaAlteradorHeuristica), para
        // mostrar o título em vez de só o eli_id em bruto — numa única
        // query, não uma por alteração.
        $eliIdsAlteradores = $alteracoes->pluck('diploma_alterador_eli_id')->filter()->unique();
        $titulosAlteradores = Publicacao::whereIn('eli_id', $eliIdsAlteradores)->pluck('titulo', 'eli_id');

        $historico = $alteracoes->map(fn ($alteracao) => [
            'id' => $alteracao->id,
            'data_alteracao' => $alteracao->data_alteracao->toDateString(),
            'diploma_alterador_eli_id' => $alteracao->diploma_alterador_eli_id,
            'diploma_alterador_titulo' => $alteracao->diploma_alterador_eli_id !== null
                ? ($titulosAlteradores[$alteracao->diploma_alterador_eli_id] ?? null)
                : null,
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
                'serie' => $publicacao->serie,
                'titulo' => $publicacao->titulo,
                'texto_completo' => $publicacao->texto_completo,
                'data_publicacao' => $publicacao->data_publicacao->toDateString(),
                'favorito' => $request->user()->favoritos()->where('publicacao_id', $publicacao->id)->exists(),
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

    /**
     * Comparação lado-a-lado de duas versões de uma lei (extra, fora do
     * F1-F9) — ao contrário do DiffView (F7, diff linha-a-linha estilo
     * GitHub), aqui mostram-se os dois textos completos lado a lado, útil
     * para ler uma versão inteira em contexto em vez de só o que mudou.
     * As "versões" disponíveis vêm inteiramente de historico_alteracoes +
     * o texto atual — não há um histórico de versões guardado à parte.
     */
    public function comparar(Request $request, Publicacao $publicacao): Response
    {
        $alteracoes = $publicacao->historicoAlteracoes()->orderBy('data_alteracao')->get();

        $versoes = [];
        if ($alteracoes->isNotEmpty()) {
            $versoes[] = [
                'id' => 'inicial',
                'label' => 'Versão mais antiga registada',
                'texto' => $alteracoes->first()->versao_anterior_texto,
            ];
        }
        foreach ($alteracoes as $alteracao) {
            $versoes[] = [
                'id' => (string) $alteracao->id,
                'label' => "Após alteração de {$alteracao->data_alteracao->toDateString()}",
                'texto' => $alteracao->versao_nova_texto,
            ];
        }
        $versoes[] = [
            'id' => 'atual',
            'label' => 'Versão atual',
            'texto' => $publicacao->texto_completo,
        ];

        $ids = array_column($versoes, 'id');
        $de = $request->string('de')->toString();
        $para = $request->string('para')->toString();
        if (! in_array($de, $ids, true)) {
            $de = $ids[0];
        }
        if (! in_array($para, $ids, true)) {
            $para = end($ids);
        }

        $porId = collect($versoes)->keyBy('id');

        return Inertia::render('Legislacao/Comparar', [
            'publicacao' => [
                'id' => $publicacao->id,
                'titulo' => $publicacao->titulo,
            ],
            // A lista de opções não leva o texto completo (só id/label) —
            // só as duas versões escolhidas o levam, para não mandar N
            // cópias inteiras de uma lei ao browser de cada vez.
            'opcoes' => collect($versoes)->map(fn ($v) => ['id' => $v['id'], 'label' => $v['label']])->values(),
            'de' => ['id' => $de, 'texto' => $porId[$de]['texto']],
            'para' => ['id' => $para, 'texto' => $porId[$para]['texto']],
        ]);
    }

    /**
     * Exportar uma lei em PDF (extra, fora do F1-F9). Str::markdown() (via
     * league/commonmark, já uma dependência transitiva do Laravel) gera o
     * mesmo HTML que o react-markdown mostra no ecrã, consistente com
     * Show.jsx — dompdf não sabe interpretar Markdown diretamente.
     */
    public function exportarPdf(Publicacao $publicacao): HttpResponse
    {
        $html = view('pdf.publicacao', [
            'publicacao' => $publicacao,
            'corpoHtml' => Str::markdown($publicacao->texto_completo),
        ])->render();

        return Pdf::loadHTML($html)
            ->download("{$publicacao->eli_id}.pdf");
    }

    public function exportarHistoricoPdf(Publicacao $publicacao): HttpResponse
    {
        $alteracoes = $publicacao->historicoAlteracoes()->orderBy('data_alteracao')->get();

        $html = view('pdf.historico', [
            'publicacao' => $publicacao,
            'alteracoes' => $alteracoes,
        ])->render();

        return Pdf::loadHTML($html)
            ->download("{$publicacao->eli_id}-historico.pdf");
    }
}
