<?php

namespace App\Console\Commands;

use App\Exceptions\LegalizePtSyncException;
use App\Jobs\GerarChunksPublicacao;
use App\Jobs\GerarEmbeddingPublicacao;
use App\Models\HistoricoAlteracao;
use App\Models\Publicacao;
use App\Services\LegalizePt\DiplomaAlteradorHeuristica;
use App\Services\LegalizePt\FrontmatterParseException;
use App\Services\LegalizePt\GitRepository;
use App\Services\LegalizePt\PublicacaoFrontmatter;
use App\Services\MetricasRecorder;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * F1 — Ingestão e versionamento.
 *
 * Sincroniza `publicacoes` (e `historico_alteracoes`, quando aplicável) a
 * partir do checkout local do legalize-pt. Idempotente: correr duas vezes
 * seguidas sem novos commits no repositório de origem não altera nada
 * (guardamos o hash já processado em cache e comparamos com o HEAD atual).
 *
 * Modo bootstrap (primeira corrida, sem cursor guardado): lê o estado
 * ATUAL de cada ficheiro em pt/*.md como a linha de base. Não replica
 * retroativamente décadas de histórico de alterações anteriores ao
 * arranque deste sistema — ver README, secção "Limitações conhecidas".
 *
 * Modo incremental (corridas seguintes): compara o HEAD anterior com o
 * novo, processa só os ficheiros que mudaram, e regista uma alteração em
 * historico_alteracoes quando o texto de uma publicação já existente muda.
 */
class IngerirLegislacao extends Command
{
    protected $signature = 'legislacao:ingerir
        {--desde= : Hash do commit a partir do qual sincronizar, ignorando o cursor guardado}
        {--branch=main : Branch do legalize-pt a seguir}
        {--limite= : Processa no máximo N ficheiros nesta corrida (o cursor só avança para o commit atual quando não há limite, para a próxima corrida continuar de onde esta parou)}';

    protected $description = 'Sincroniza publicações do DRE a partir do repositório legalize-pt (F1)';

    private const CACHE_KEY_ULTIMO_COMMIT = 'legalize_pt:ultimo_commit_processado';

    public function handle(MetricasRecorder $metricas): int
    {
        $repo = new GitRepository(
            repoUrl: config('legislacao.legalize_pt.repo_url'),
            repoPath: config('legislacao.legalize_pt.repo_path'),
        );

        try {
            $this->info('A garantir checkout local do legalize-pt...');
            $repo->ensureCloned();

            $branch = (string) $this->option('branch');
            $this->info("A atualizar para origin/{$branch}...");
            $repo->fetchAndReset($branch);

            $hashAtual = $repo->headHash();
            $hashAnterior = $this->option('desde') ?: Cache::get(self::CACHE_KEY_ULTIMO_COMMIT);
        } catch (LegalizePtSyncException $e) {
            $this->error("Falha ao sincronizar o repositório legalize-pt: {$e->getMessage()}");
            Log::error('legislacao:ingerir - falha de sincronização git', ['erro' => $e->getMessage()]);

            return self::FAILURE;
        }

        if ($hashAnterior === $hashAtual) {
            $this->info('Já atualizado — nenhum commit novo desde a última corrida.');

            return self::SUCCESS;
        }

        $ehBootstrap = $hashAnterior === null;

        try {
            if ($ehBootstrap) {
                $this->info('Sem cursor guardado — modo bootstrap (estado atual de cada lei).');
                $caminhos = $repo->listCurrentMarkdownFiles();
            } else {
                $this->info("A comparar {$hashAnterior}..{$hashAtual}...");
                $caminhos = $repo->changedMarkdownFilesBetween($hashAnterior, $hashAtual);
            }
        } catch (LegalizePtSyncException $e) {
            $this->error("Falha ao determinar ficheiros alterados: {$e->getMessage()}");
            Log::error('legislacao:ingerir - falha ao listar alterações', ['erro' => $e->getMessage()]);

            return self::FAILURE;
        }

        if ($ehBootstrap) {
            // Em modo bootstrap sem --limite não há problema em reprocessar
            // um ficheiro já ingerido (é idempotente). MAS com --limite,
            // array_slice() sozinho pegaria sempre nos mesmos N primeiros
            // ficheiros em cada corrida parcial — nunca avançaria para os
            // seguintes. Excluir os caminhos já presentes como origem_path
            // de alguma publicação é o que faz cada corrida parcial
            // continuar a partir de onde a anterior ficou.
            //
            // NÃO usar whereIn('origem_path', $caminhos) aqui: contra o
            // legalize-pt real (~110 mil ficheiros), isso gera uma query
            // com mais parâmetros do que o Postgres aceita numa única
            // instrução ("number of parameters must be between 0 and
            // 65535") — só apareceu a correr a sério, os testes (poucos
            // ficheiros de fixture) nunca o apanhavam. Ler todos os
            // origem_path já gravados (uma única SELECT sem parâmetros
            // variáveis) e cruzar em PHP não tem esse limite.
            $jaIngeridosSet = array_flip(
                Publicacao::whereNotNull('origem_path')->pluck('origem_path')->all()
            );
            $caminhos = array_values(array_filter(
                $caminhos,
                fn (string $caminho) => ! isset($jaIngeridosSet[$caminho])
            ));
        }

        $totalEncontrados = count($caminhos);
        $limite = $this->option('limite') !== null ? (int) $this->option('limite') : null;
        $foiTruncado = $limite !== null && $totalEncontrados > $limite;

        if ($foiTruncado) {
            $caminhos = array_slice($caminhos, 0, $limite);
        }

        $this->info(sprintf('%d ficheiro(s) a processar%s.', count($caminhos), $foiTruncado ? " (de {$totalEncontrados} encontrados, --limite aplicado)" : ''));

        $processadas = 0;
        $comErro = 0;

        foreach ($caminhos as $caminho) {
            try {
                $this->processarFicheiro($repo, $caminho, $hashAnterior, $hashAtual);
                $processadas++;
            } catch (FrontmatterParseException|LegalizePtSyncException $e) {
                // Um ficheiro malformado ou ilegível não pode parar o job
                // inteiro (critério de aceitação da F1) — regista-se o
                // erro e continua-se para o próximo.
                $comErro++;
                Log::warning('legislacao:ingerir - falha ao processar ficheiro', [
                    'ficheiro' => $caminho,
                    'erro' => $e->getMessage(),
                ]);
                $this->warn("  ✗ {$caminho}: {$e->getMessage()}");
            }
        }

        if ($foiTruncado) {
            // O cursor só avança quando esta corrida cobriu TODOS os
            // ficheiros alterados/atuais — se ficou algo por processar por
            // causa do --limite, a próxima corrida (mesmo sem --limite)
            // tem de voltar a ver a lista completa para não saltar nada.
            // Reprocessar ficheiros já ingeridos é seguro: o upsert por
            // eli_id é idempotente e não volta a disparar embeddings para
            // texto que não mudou.
            $this->warn(sprintf('%d ficheiro(s) por processar — corre o comando outra vez (sem --desde) para continuar.', $totalEncontrados - count($caminhos)));
        } else {
            // O cursor avança mesmo que alguns ficheiros tenham falhado:
            // esta é uma corrida de cadência diária, não um "at-least-once"
            // com retry automático por ficheiro. Um ficheiro que falhe fica
            // registado no log e pode ser reprocessado manualmente com
            // --desde=<hash-anterior-a-este>.
            Cache::forever(self::CACHE_KEY_ULTIMO_COMMIT, $hashAtual);
        }

        $metricas->registarIngestao($processadas, $comErro);

        $this->info("Concluído: {$processadas} processada(s), {$comErro} com erro.");

        return self::SUCCESS;
    }

    private function processarFicheiro(GitRepository $repo, string $caminho, ?string $hashAnterior, string $hashAtual): void
    {
        $conteudoAtual = $repo->readWorkingTreeFile($caminho);
        $novo = PublicacaoFrontmatter::fromRawFile($conteudoAtual, $caminho);

        DB::transaction(function () use ($repo, $caminho, $novo, $hashAnterior, $hashAtual) {
            $publicacao = Publicacao::where('eli_id', $novo->eliId)->first();

            $textoMudou = $publicacao !== null && $publicacao->texto_completo !== $novo->corpo;

            if ($publicacao === null) {
                $publicacao = new Publicacao(['eli_id' => $novo->eliId]);
            }

            $publicacao->fill([
                'tipo' => $novo->tipo,
                'serie' => $novo->serie,
                'data_publicacao' => $novo->dataPublicacao->toDateString(),
                'titulo' => $novo->titulo,
                'texto_completo' => $novo->corpo,
                'hash_commit_origem' => $hashAtual,
                'origem_path' => $caminho,
            ]);

            if ($textoMudou) {
                // Texto novo invalida o embedding anterior — a F2 vai
                // reprocessar esta publicação no próximo ciclo.
                $publicacao->embedding = null;
                $publicacao->processado_em = null;
                $publicacao->erro_processamento = null;
                $publicacao->tentativas_embedding = 0;

                // Os chunks (extra, assistente de chat) também ficam
                // desatualizados — apagados aqui para o
                // GerarChunksPublicacao (idempotente, salta se já existirem)
                // os regenerar a partir do texto novo.
                if ($publicacao->exists) {
                    $publicacao->chunks()->delete();
                }
            }

            $textoAnterior = $publicacao->exists ? $publicacao->getOriginal('texto_completo') : null;
            $ehNova = ! $publicacao->exists;
            $publicacao->save();

            if ($ehNova || $textoMudou) {
                // Despachado só depois do commit da transação (afterCommit
                // por omissão na configuração da fila 'database'), para o
                // worker nunca ver uma publicação a meio de gravação.
                GerarEmbeddingPublicacao::dispatch($publicacao->id)->afterCommit();
                GerarChunksPublicacao::dispatch($publicacao->id)->afterCommit();
            }

            if ($textoMudou && $hashAnterior !== null) {
                $commitInfo = $repo->lastCommitTouching($caminho, $hashAnterior, $hashAtual);

                HistoricoAlteracao::create([
                    'publicacao_id' => $publicacao->id,
                    'versao_anterior_texto' => $textoAnterior,
                    'versao_nova_texto' => $novo->corpo,
                    'data_alteracao' => $commitInfo !== null
                        ? substr($commitInfo['date'], 0, 10)
                        : $novo->dataPublicacao->toDateString(),
                    // Atribuição automática por heurística (extra, fora do
                    // F1-F9) — procura uma citação inequívoca ao diploma
                    // alterador nas linhas que mudaram; fica null se não
                    // encontrar exatamente uma correspondência (nunca um
                    // palpite ambíguo). Ver DiplomaAlteradorHeuristica e a
                    // UI (Legislacao/Show.jsx), que assinala sempre isto
                    // como "provável", nunca como certeza.
                    'diploma_alterador_eli_id' => app(DiplomaAlteradorHeuristica::class)
                        ->inferir($textoAnterior, $novo->corpo),
                    'hash_commit' => $commitInfo['hash'] ?? $hashAtual,
                ]);
            }

            unset($ehNova); // mantido só para legibilidade da intenção acima
        });
    }
}
