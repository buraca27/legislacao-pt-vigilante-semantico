<?php

namespace App\Http\Controllers;

use App\Exceptions\EmbeddingsServiceException;
use App\Jobs\CarregarHistoricoCompletoLei;
use App\Models\HistoricoAlteracao;
use App\Models\Publicacao;
use App\Services\Diff\DiffService;
use App\Services\Embeddings\EmbeddingsClient;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Redirect;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Pgvector\Laravel\Distance;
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

    public function __construct(private readonly EmbeddingsClient $embeddings) {}

    public function index(Request $request): Response
    {
        $termo = $request->string('q')->trim()->toString();
        $tipo = $request->string('tipo')->trim()->toString();
        $dataInicio = $request->string('data_inicio')->trim()->toString();
        $dataFim = $request->string('data_fim')->trim()->toString();

        $favoritoIds = $request->user()->favoritos()->pluck('publicacao_id')->all();

        $publicacoes = $this->filtrarPublicacoes($termo, $tipo, $dataInicio, $dataFim)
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

    /**
     * Filtros de pesquisa partilhados entre a listagem (paginada) e a
     * exportação de tema em PDF (não paginada, com limite à parte) — para
     * as duas nunca divergirem sobre o que conta como "resultado desta
     * pesquisa".
     */
    private function filtrarPublicacoes(string $termo, string $tipo, string $dataInicio, string $dataFim): Builder
    {
        // Pesquisa híbrida (extra, fora do F1-F9): além do texto/fuzzy já
        // existente, também embeda o termo e encontra publicações
        // semanticamente parecidas — "carro elétrico" passa a encontrar
        // leis sobre "veículos de mobilidade elétrica" mesmo sem a palavra
        // "carro" aparecer no título. Silenciosamente ignorado se o
        // microserviço de embeddings estiver indisponível: a pesquisa de
        // texto continua a funcionar sozinha, nunca falha por causa disto.
        $idsSemanticos = [];
        if ($termo !== '' && mb_strlen($termo) >= 5) {
            try {
                $vetor = $this->embeddings->embed($termo, 'query')['embedding'];
                $idsSemanticos = Publicacao::query()
                    ->whereNotNull('embedding')
                    ->when($tipo !== '' && in_array($tipo, self::TIPOS, true), fn ($query) => $query->where('tipo', $tipo))
                    ->when($dataInicio !== '', fn ($query) => $query->whereDate('data_publicacao', '>=', $dataInicio))
                    ->when($dataFim !== '', fn ($query) => $query->whereDate('data_publicacao', '<=', $dataFim))
                    ->nearestNeighbors('embedding', $vetor, Distance::Cosine)
                    ->limit(15)
                    ->get()
                    // Só considerada "parecida" de facto — um vizinho mais
                    // próximo ainda pode ser irrelevante (distância de
                    // cosseno perto de 1), não faz sentido incluir tudo.
                    ->filter(fn (Publicacao $p) => (1 - (float) $p->neighbor_distance) >= 0.75)
                    ->pluck('id')
                    ->all();
            } catch (EmbeddingsServiceException $e) {
                Log::info('Legislacao: pesquisa semântica indisponível, a usar só texto', ['erro' => $e->getMessage()]);
            }
        }

        return Publicacao::query()
            ->when($termo !== '' || $idsSemanticos !== [], fn ($query) => $query->where(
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
                    ->when($termo !== '', fn ($q2) => $q2
                        ->where('titulo', 'ilike', "%{$termo}%")
                        ->orWhere('eli_id', 'ilike', "%{$termo}%")
                        ->orWhereRaw('word_similarity(?, titulo) > 0.4', [$termo]))
                    ->when($idsSemanticos !== [], fn ($q2) => $q2->orWhereIn('id', $idsSemanticos))
            ))
            ->when($tipo !== '' && in_array($tipo, self::TIPOS, true), fn ($query) => $query->where('tipo', $tipo))
            ->when($dataInicio !== '', fn ($query) => $query->whereDate('data_publicacao', '>=', $dataInicio))
            ->when($dataFim !== '', fn ($query) => $query->whereDate('data_publicacao', '<=', $dataFim))
            // Com um termo de pesquisa, os resultados mais parecidos
            // (correspondência exata ou quase) aparecem primeiro; os que só
            // vieram da pesquisa semântica (word_similarity ~0) ficam mais
            // abaixo — a ordem lê-se como "melhores primeiro", tanto por
            // texto como por significado. Sem termo, mantém-se a ordem
            // cronológica original.
            ->when(
                $termo !== '',
                fn ($query) => $query->orderByRaw('word_similarity(?, titulo) DESC', [$termo])->orderByDesc('data_publicacao'),
                fn ($query) => $query->orderByDesc('data_publicacao')
            );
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
            'temGrafo' => $historico->isNotEmpty() || HistoricoAlteracao::where('diploma_alterador_eli_id', $publicacao->eli_id)->exists(),
            'leisParecidas' => $this->leisParecidas($publicacao),
        ]);
    }

    /**
     * "Leis parecidas com esta" (extra, fora do F1-F9) — vizinhos mais
     * próximos pelo embedding do documento inteiro (o mesmo que a F4 já
     * usa para o matching de perfis), não uma funcionalidade nova de
     * geração de embeddings. Threshold mais alto do que a pesquisa híbrida
     * (0,8 vs. 0,75) porque aqui não há um termo de pesquisa a validar a
     * relevância — só a proximidade no espaço vetorial, por isso mais
     * conservador para não sugerir leis só vagamente relacionadas.
     */
    private function leisParecidas(Publicacao $publicacao): array
    {
        if ($publicacao->embedding === null) {
            return [];
        }

        return Publicacao::query()
            ->whereNotNull('embedding')
            ->where('id', '!=', $publicacao->id)
            ->nearestNeighbors('embedding', $publicacao->embedding, Distance::Cosine)
            ->limit(5)
            ->get()
            ->map(fn (Publicacao $p) => [
                'id' => $p->id,
                'titulo' => $p->titulo,
                'tipo' => $p->tipo,
                'score_similaridade' => round(1 - (float) $p->neighbor_distance, 4),
            ])
            ->filter(fn (array $p) => $p['score_similaridade'] >= 0.8)
            ->values()
            ->all();
    }

    /**
     * Grafo de citações (extra, fora do F1-F9) — quais diplomas alteraram
     * esta lei, e quais leis esta própria lei alterou (pesquisa inversa
     * por `diploma_alterador_eli_id`, atribuído pela heurística de
     * DiplomaAlteradorHeuristica). Um só salto a partir da lei atual, não
     * um grafo completo do corpus — mantém-se legível e a query barata.
     */
    public function grafo(Publicacao $publicacao): Response
    {
        $alteradaPor = $publicacao->historicoAlteracoes()
            ->whereNotNull('diploma_alterador_eli_id')
            ->get()
            ->pluck('diploma_alterador_eli_id')
            ->unique();

        $alterou = HistoricoAlteracao::where('diploma_alterador_eli_id', $publicacao->eli_id)
            ->with('publicacao:id,eli_id,titulo')
            ->get()
            ->pluck('publicacao')
            ->filter()
            ->unique('id');

        $titulosAlteradores = Publicacao::whereIn('eli_id', $alteradaPor)->get(['id', 'eli_id', 'titulo']);

        return Inertia::render('Legislacao/Grafo', [
            'publicacao' => [
                'id' => $publicacao->id,
                'eli_id' => $publicacao->eli_id,
                'titulo' => $publicacao->titulo,
            ],
            'alteradaPor' => $titulosAlteradores->map(fn (Publicacao $p) => [
                'id' => $p->id,
                'titulo' => $p->titulo,
            ])->values(),
            'alterou' => $alterou->map(fn (Publicacao $p) => [
                'id' => $p->id,
                'titulo' => $p->titulo,
            ])->values(),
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

    /**
     * Exportar todas as leis de um "tema" (a pesquisa/filtros atuais da
     * Legislação) num único PDF (extra, fora do F1-F9) — mesmos filtros
     * de `index()`, sem paginação. Limite explícito (200) para nunca gerar
     * um PDF de milhares de páginas sem aviso nenhum — se houver mais
     * resultados do que isso, a mensagem diz exatamente quantos ficaram de
     * fora, em vez de silenciosamente cortar.
     */
    private const LIMITE_EXPORTACAO_TEMA = 200;

    // Bug real encontrado em produção (verificação manual, 2026-09-02):
    // um pedido sem filtros nenhuns (q/tipo vazios) apanha as primeiras 200
    // publicações da BD "como calhar" — e algumas leis (ex.: códigos
    // grandes) têm texto_completo de mais de 2MB. O dompdf a renderizar
    // ~200 textos completos, um deles gigante, estourava sempre o limite
    // de 30s do PHP (erro real: "Maximum execution time of 30 seconds
    // exceeded" em dompdf/.../Style.php, pedido cancelado pelo browser
    // com 499). O problema não era o número de leis, era o volume de
    // texto: 95% das leis têm menos de 30KB, mas a cauda longa (a maior
    // tem 2,3MB) sozinha já chega para rebentar o limite. Corrigido
    // truncando o corpo de cada lei neste PDF-resumo (quem quiser o texto
    // completo de uma lei tem o botão de exportar PDF individual, que já
    // existia) — isto também torna o ficheiro mais utilizável: um PDF com
    // o texto integral de 200 leis não seria realmente lido por ninguém.
    private const LIMITE_CARACTERES_POR_LEI = 4000;

    public function exportarTemaPdf(Request $request): HttpResponse
    {
        $termo = $request->string('q')->trim()->toString();
        $tipo = $request->string('tipo')->trim()->toString();
        $dataInicio = $request->string('data_inicio')->trim()->toString();
        $dataFim = $request->string('data_fim')->trim()->toString();

        // clone() em vez de chamar filtrarPublicacoes() duas vezes — evita
        // uma segunda chamada HTTP ao microserviço de embeddings só para
        // contar quantos resultados existem.
        $query = $this->filtrarPublicacoes($termo, $tipo, $dataInicio, $dataFim);
        $total = (clone $query)->count();
        $publicacoes = $query->limit(self::LIMITE_EXPORTACAO_TEMA)->get();

        // Rede de segurança adicional: mesmo com o texto truncado por lei,
        // 200 leis com formatação markdown+dompdf ainda pode ser lento.
        // Este pedido é explícito e iniciado pelo próprio utilizador (não
        // é um endpoint que possa ser martelado sem se notar — já tem
        // throttle:app), por isso vale a pena dar-lhe mais tempo do que o
        // limite geral de 30s em vez de simplesmente falhar.
        set_time_limit(120);

        $html = view('pdf.tema', [
            'publicacoes' => $publicacoes,
            'termo' => $termo,
            'tipo' => $tipo,
            'total' => $total,
            'limite' => self::LIMITE_EXPORTACAO_TEMA,
            'limiteCaracteresPorLei' => self::LIMITE_CARACTERES_POR_LEI,
        ])->render();

        return Pdf::loadHTML($html)
            ->download('legislacao-tema.pdf');
    }
}
