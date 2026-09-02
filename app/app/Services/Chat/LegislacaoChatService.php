<?php

namespace App\Services\Chat;

use App\Exceptions\ChatLlmException;
use App\Exceptions\EmbeddingsServiceException;
use App\Models\Publicacao;
use App\Models\PublicacaoChunk;
use App\Services\Embeddings\EmbeddingsClient;
use App\Services\Llm\OpenAiCompatibleClient;
use Illuminate\Support\Collection;
use Pgvector\Laravel\Distance;

/**
 * Assistente de perguntas e respostas sobre a legislação já ingerida
 * (RAG: recuperação semântica + geração). Funcionalidade extra, pedida
 * fora do âmbito original F1-F9 — ver README.
 *
 * Não gera respostas "no vazio": se não houver nenhuma publicação
 * suficientemente próxima da pergunta, devolve uma resposta fixa a dizer
 * isso em vez de arriscar uma alucinação do LLM sem fundamento nos dados
 * reais do sistema.
 */
class LegislacaoChatService
{
    private const SEM_RESULTADOS = 'Não encontrei nenhuma publicação na base de dados atual que pareça relacionada com esta pergunta. O sistema só conhece as leis que já foram ingeridas — experimenta perguntar sobre um tema para o qual já exista legislação processada.';

    public function __construct(
        private readonly EmbeddingsClient $embeddings,
        private readonly OpenAiCompatibleClient $llm,
    ) {}

    /**
     * @param  list<array{autor: string, texto: string}>  $historico  Trocas anteriores da mesma conversa, mais antiga primeiro (ver PerguntarChatRequest para os limites de tamanho).
     * @return array{resposta: string, fontes: Collection<int, Publicacao>}
     *
     * @throws EmbeddingsServiceException
     * @throws ChatLlmException
     */
    public function perguntar(string $pergunta, array $historico = []): array
    {
        $fontes = $this->recuperarFontes($pergunta, $historico);

        if ($fontes->isEmpty()) {
            return ['resposta' => self::SEM_RESULTADOS, 'fontes' => collect()];
        }

        $resposta = $this->llm->chat($this->construirMensagens($pergunta, $fontes, $historico));

        return ['resposta' => $resposta, 'fontes' => $fontes];
    }

    /**
     * Variante em streaming, para a UI mostrar a resposta a ser escrita à
     * medida que chega do LLM em vez de esperar pela resposta completa
     * (útil sobretudo com modelos "thinking", que podem demorar minutos).
     *
     * Produz eventos na forma:
     * - ['type' => 'fontes', 'fontes' => Collection<Publicacao>]  (sempre primeiro)
     * - ['type' => 'reasoning', 'text' => string]                 (0+, raciocínio interno do modelo, se o expuser)
     * - ['type' => 'content', 'text' => string]                   (0+, texto da resposta em si)
     *
     * @param  list<array{autor: string, texto: string}>  $historico  Trocas anteriores da mesma conversa, mais antiga primeiro.
     * @return \Generator<array{type: string, fontes?: Collection<int, Publicacao>, text?: string}>
     *
     * @throws EmbeddingsServiceException
     * @throws ChatLlmException
     */
    public function perguntarStream(string $pergunta, array $historico = []): \Generator
    {
        $fontes = $this->recuperarFontes($pergunta, $historico);

        yield ['type' => 'fontes', 'fontes' => $fontes];

        if ($fontes->isEmpty()) {
            yield ['type' => 'content', 'text' => self::SEM_RESULTADOS];

            return;
        }

        yield from $this->llm->chatStream($this->construirMensagens($pergunta, $fontes, $historico));
    }

    // Mesmo corte que GerarEmbeddingPublicacao::MAX_CHARS_ENVIADOS usa para
    // o embedding ao nível do documento — consistência entre os dois sítios
    // que ainda embutem "título + início do texto".
    private const CARACTERES_TRECHO_FALLBACK = 3000;

    /**
     * Recupera ao nível do CHUNK, não da publicação inteira — ver a
     * migration create_publicacao_chunks_table para o porquê: embutir uma
     * lei inteira (título + só os primeiros ~3000 caracteres) falha para
     * diplomas longos, cujos artigos concretos ficam muito depois do
     * preâmbulo. Cada publicação devolvida carrega o texto do MELHOR chunk
     * (não o texto completo) em `trecho_relevante`, para o LLM receber o
     * excerto que de facto respondeu à pergunta, não só o início do
     * diploma.
     *
     * Publicações que ainda não têm nenhum chunk (o backfill do corpus
     * inteiro é uma operação de horas — ver README) usam o embedding ao
     * nível do documento como recurso, para continuarem pesquisáveis
     * enquanto isso não acontece — sem isto, uma pergunta sobre uma lei
     * ainda não processada deixava de encontrar essa lei DE TODO, uma
     * regressão descoberta ao verificar o andamento do backfill em
     * produção (ver README).
     *
     * @param  list<array{autor: string, texto: string}>  $historico
     * @return Collection<int, Publicacao>
     *
     * @throws EmbeddingsServiceException
     */
    private function recuperarFontes(string $pergunta, array $historico = []): Collection
    {
        $vetor = $this->embeddings->embed($this->textoParaRecuperacao($pergunta, $historico), 'query')['embedding'];
        $maxFontes = (int) config('legislacao.chat.max_fontes');
        $threshold = (float) config('legislacao.chat.threshold_minimo');

        return $this->candidatosViaChunks($vetor, $maxFontes, $threshold, $pergunta)
            ->concat($this->candidatosSemChunks($vetor, $maxFontes, $threshold))
            ->sortByDesc('score_similaridade')
            ->take($maxFontes)
            ->values();
    }

    /**
     * Sigla real encontrada e reportada pelo utilizador: "O que regula a
     * atividade de TVDE em Portugal?" devolvia leis sobre TELEVISÃO (Lei
     * n.º 27/2007, "Lei da televisão"), não a Lei n.º 45/2018 (a real
     * regulação do TVDE — transporte individual e remunerado de
     * passageiros). Investigado a sério, não assumido — a causa raiz NÃO
     * é (só) o `multilingual-e5-base` confundir a sigla: uma pesquisa
     * exata por força bruta (`SET enable_indexscan = off`) confirma que a
     * Lei n.º 59/2026 (que altera a 45/2018) tem o MELHOR resultado
     * verdadeiro para esta pergunta, 84,82% — mas o índice HNSW
     * (aproximado, ver migration `..._add_ann_indexes_to_embeddings`)
     * falhava por completo em encontrá-la, mesmo dentro de uma janela de
     * 20-32 candidatos e mesmo com `hnsw.ef_search` a 200; só recuperava
     * parcialmente a partir de 1000 (ver migration
     * `..._increase_hnsw_ef_search` para os números medidos). Ou seja: a
     * causa principal é uma falha de recall do índice aproximado para
     * esta pergunta concreta, não (só) uma limitação do modelo de
     * embeddings. Correção cirúrgica que não depende de afinar
     * `ef_search` (caro para TODAS as pesquisas semânticas da app, e
     * mesmo assim não recuperava por completo este caso): quando a
     * pergunta contém uma sigla em maiúsculas (ex.: TVDE, IVA, IRS —
     * regex `[A-ZÀ-Ú]{2,}`), procura-se TAMBÉM, explicitamente, chunks
     * que contenham essa sigla literalmente (`ILIKE`) — uma subquery
     * filtrada e pequena o suficiente para não depender da aproximação do
     * HNSW, ordenados pela mesma distância semântica. Mesmo mecanismo,
     * cirurgicamente mais restrito, que já existe na pesquisa híbrida de
     * `LegislacaoController::filtrarPublicacoes`.
     *
     * @return list<string>
     */
    private function extrairSiglas(string $pergunta): array
    {
        preg_match_all('/\b[A-ZÀ-Ú]{2,}\b/u', $pergunta, $matches);

        return array_slice(array_unique($matches[0]), 0, 5);
    }

    /**
     * @return Collection<int, Publicacao>
     */
    private function candidatosViaChunks(array $vetor, int $maxFontes, float $threshold, string $pergunta = ''): Collection
    {
        // Pede mais chunks do que o número final de fontes: uma lei longa
        // pode ter vários chunks relevantes, mas só queremos UMA entrada
        // por lei (a do seu melhor chunk) na lista final de fontes.
        $chunksSemanticos = PublicacaoChunk::query()
            ->whereNotNull('embedding')
            ->nearestNeighbors('embedding', $vetor, Distance::Cosine)
            ->take($maxFontes * 4)
            ->get();

        // Ver docblock de extrairSiglas() — reforço de recall para siglas
        // (TVDE, IVA, IRS, ...) que a pesquisa semântica pura pode não
        // discriminar bem, mesmo quando o texto as contém literalmente.
        $siglas = $this->extrairSiglas($pergunta);
        $chunksLiterais = $siglas === [] ? collect() : PublicacaoChunk::query()
            ->whereNotNull('embedding')
            ->where(function ($query) use ($siglas) {
                foreach ($siglas as $sigla) {
                    $query->orWhere('texto', 'ilike', '%'.$sigla.'%');
                }
            })
            ->nearestNeighbors('embedding', $vetor, Distance::Cosine)
            ->take($maxFontes * 2)
            ->get();

        $melhorChunkPorPublicacao = $chunksSemanticos->concat($chunksLiterais)
            ->unique('id')
            ->map(function (PublicacaoChunk $chunk) {
                $chunk->score_similaridade = 1 - (float) $chunk->neighbor_distance;

                return $chunk;
            })
            ->filter(fn (PublicacaoChunk $chunk) => $chunk->score_similaridade >= $threshold)
            ->groupBy('publicacao_id')
            ->map(fn (Collection $chunksDaMesmaLei) => $chunksDaMesmaLei->sortByDesc('score_similaridade')->first())
            ->sortByDesc('score_similaridade')
            ->take($maxFontes)
            ->values();

        $publicacoes = Publicacao::query()
            ->whereIn('id', $melhorChunkPorPublicacao->pluck('publicacao_id'))
            ->get()
            ->keyBy('id');

        return $melhorChunkPorPublicacao
            ->map(function (PublicacaoChunk $chunk) use ($publicacoes) {
                $publicacao = $publicacoes->get($chunk->publicacao_id);
                $publicacao->score_similaridade = $chunk->score_similaridade;
                $publicacao->trecho_relevante = $chunk->texto;

                return $publicacao;
            })
            ->values();
    }

    /**
     * Recurso temporário (ver docblock de recuperarFontes) para
     * publicações sem chunks ainda — o mesmo embedding ao nível do
     * documento que o F4 já usa, com o mesmo corte de texto que
     * GerarEmbeddingPublicacao aplicou ao gerá-lo.
     *
     * @return Collection<int, Publicacao>
     */
    private function candidatosSemChunks(array $vetor, int $maxFontes, float $threshold): Collection
    {
        return Publicacao::query()
            ->whereNotNull('embedding')
            ->whereDoesntHave('chunks')
            ->nearestNeighbors('embedding', $vetor, Distance::Cosine)
            ->take($maxFontes)
            ->get()
            ->map(function (Publicacao $publicacao) {
                $publicacao->score_similaridade = 1 - (float) $publicacao->neighbor_distance;
                $publicacao->trecho_relevante = mb_substr(
                    $publicacao->titulo."\n\n".$publicacao->texto_completo,
                    0,
                    self::CARACTERES_TRECHO_FALLBACK,
                );

                return $publicacao;
            })
            ->filter(fn (Publicacao $p) => $p->score_similaridade >= $threshold);
    }

    /**
     * Uma pergunta de seguimento ("e essa lei, quando entrou em vigor?")
     * não tem, sozinha, semântica suficiente para a pesquisa vetorial
     * encontrar a lei certa — a entidade concreta pode estar só na última
     * troca da conversa (frequentemente na PRÓPRIA resposta do
     * assistente, que costuma nomear a lei; por isso entra aqui, não só a
     * pergunta anterior do utilizador). Junta-se essa última troca ao
     * texto da pergunta antes de o embutir; `mb_substr` com início
     * negativo mantém o FIM da string se ultrapassar o limite — prioriza
     * a pergunta atual sobre contexto mais antigo.
     *
     * @param  list<array{autor: string, texto: string}>  $historico
     */
    private function textoParaRecuperacao(string $pergunta, array $historico): string
    {
        if ($historico === []) {
            return $pergunta;
        }

        $ultimaTroca = array_slice($historico, -2);
        $contextoRecente = implode(' ', array_column($ultimaTroca, 'texto'));

        return mb_substr(trim("{$contextoRecente} {$pergunta}"), -1500);
    }

    /**
     * @param  Collection<int, Publicacao>  $fontes
     * @param  list<array{autor: string, texto: string}>  $historico
     * @return list<array{role: string, content: string}>
     */
    private function construirMensagens(string $pergunta, Collection $fontes, array $historico = []): array
    {
        // trecho_relevante é o texto do chunk que fez esta publicação
        // aparecer nas fontes (ver recuperarFontes) — não o início do
        // documento, que para diplomas longos seria só o preâmbulo.
        $contexto = $fontes
            ->map(fn (Publicacao $p, int $i) => sprintf(
                "[%d] %s (%s)\n%s",
                $i + 1,
                $p->titulo,
                $p->eli_id,
                $p->trecho_relevante,
            ))
            ->implode("\n\n---\n\n");

        $mensagens = [
            [
                'role' => 'system',
                'content' => 'És um assistente que responde a perguntas sobre legislação portuguesa, com base APENAS nos excertos de diplomas fornecidos pelo utilizador. Lê todos os excertos antes de responder — a resposta pode estar espalhada por mais do que um diploma (ex.: uma lei-base e um decreto-lei que a altera), por isso cruza a informação entre eles em vez de olhar só para o primeiro. Se, mesmo assim, a resposta não estiver claramente nos excertos, diz que não tens essa informação disponível no sistema em vez de inventar. Responde em português europeu, de forma clara, direta e sem introduções desnecessárias. Quando usares um excerto, refere o número entre parêntesis retos, ex.: [1]. Se pensares em voz alta antes de responder, faz esse raciocínio também em português europeu, nunca em inglês. Podes receber mensagens anteriores desta mesma conversa antes da pergunta atual — usa-as só para perceber a perguntas de seguimento (ex.: "e essa lei, quando entrou em vigor?"), mas a resposta continua a ter de se basear apenas nos excertos fornecidos agora, não no que foi dito antes.',
            ],
        ];

        foreach ($historico as $turno) {
            $mensagens[] = [
                'role' => $turno['autor'] === 'utilizador' ? 'user' : 'assistant',
                'content' => $turno['texto'],
            ];
        }

        // Sufixo "/think" ou "/no_think" — ver comentário em
        // config/legislacao.php ('chat.thinking'). Tem de estar na ÚLTIMA
        // mensagem do utilizador (é aí que o template de chat do Qwen3/3.5
        // o procura), por isso entra aqui e não no system prompt.
        $sufixoRaciocinio = config('legislacao.chat.thinking') ? '/think' : '/no_think';

        $mensagens[] = [
            'role' => 'user',
            'content' => "Excertos de legislação disponíveis no sistema:\n\n{$contexto}\n\n---\n\nPergunta: {$pergunta} {$sufixoRaciocinio}",
        ];

        return $mensagens;
    }
}
