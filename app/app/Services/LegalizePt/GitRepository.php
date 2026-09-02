<?php

namespace App\Services\LegalizePt;

use App\Exceptions\LegalizePtSyncException;
use Illuminate\Contracts\Process\ProcessResult;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Process;
use Symfony\Component\Process\Exception\ProcessTimedOutException;

/**
 * Acesso ao checkout local do repositório legalize-pt via `git` de linha de
 * comandos (Illuminate\Support\Facades\Process). Não reimplementa lógica de
 * versionamento — delega tudo ao próprio git, tal como a spec pede.
 */
class GitRepository
{
    private const CLONE_TIMEOUT_SECONDS = 1800; // primeiro clone pode ser grande

    private const COMMAND_TIMEOUT_SECONDS = 60;

    // git reset --hard sobre o checkout inteiro (hoje ~164 mil ficheiros
    // sob pt/, e a crescer) é bem mais lento do que os outros comandos
    // desta classe — medido a sério: 1m24s. O timeout genérico de 60s
    // rebentava com isto sempre que corria a sério (não nos testes, que
    // usam fixtures pequenas), e um `.git/index.lock` deixado para trás
    // por essa falha bloqueava TODAS as corridas seguintes — descoberto
    // ao investigar porque é que a base de dados de produção tinha ficado
    // vazia. 300s dá margem generosa sobre o pior caso medido.
    private const RESET_TIMEOUT_SECONDS = 300;

    public function __construct(
        private readonly string $repoUrl,
        private readonly string $repoPath,
    ) {}

    /**
     * Garante que existe um checkout local funcional. Clona se ainda não
     * existir; não faz nada se já existir (a atualização é feita por
     * fetchAndReset()).
     *
     * `--depth=1`: bug real de viabilidade de instalação — um clone
     * completo do legalize-pt real são ~2,9GB. Medido a sério (não só
     * assumido): um clone raso do mesmo repositório real demora 4m25s e
     * fica com 507MB — ainda uma espera real (o conteúdo atual de ~110
     * mil ficheiros já pesa isso sozinho), mas ~83% mais pequeno, sem o
     * histórico de commits que o F1 nem precisa. O histórico completo por
     * lei só é pedido sob demanda (ver
     * CarregarHistoricoCompletoService::carregar() -> ensureFullHistory()),
     * altura em que se paga esse custo adicional uma vez, não em toda a
     * instalação.
     */
    public function ensureCloned(): void
    {
        if (is_dir($this->repoPath.DIRECTORY_SEPARATOR.'.git')) {
            return;
        }

        if (! is_dir($this->repoPath)) {
            if (! @mkdir($this->repoPath, 0775, recursive: true) && ! is_dir($this->repoPath)) {
                throw new LegalizePtSyncException("Não foi possível criar o diretório do repositório: {$this->repoPath}");
            }
        }

        $result = $this->run(['git', 'clone', '--quiet', '--depth=1', $this->repoUrl, '.'], self::CLONE_TIMEOUT_SECONDS);

        if ($result->failed()) {
            throw new LegalizePtSyncException(
                "Falha ao clonar {$this->repoUrl}: ".trim($result->errorOutput())
            );
        }
    }

    /**
     * Converte o checkout raso (ver ensureCloned()) num checkout com
     * histórico completo — chamado só quando algo precisa mesmo de
     * percorrer commits antigos (CarregarHistoricoCompletoService). Não
     * faz nada se o checkout já tiver o histórico completo (idempotente;
     * chamar isto repetidamente é seguro e barato depois da primeira vez).
     */
    public function ensureFullHistory(): void
    {
        $ehRaso = $this->run(['git', 'rev-parse', '--is-shallow-repository']);

        if ($ehRaso->failed()) {
            throw new LegalizePtSyncException(
                'Falha ao verificar se o checkout do legalize-pt é raso: '.trim($ehRaso->errorOutput())
            );
        }

        if (trim($ehRaso->output()) !== 'true') {
            return; // já tem o histórico completo
        }

        $unshallow = $this->run(['git', 'fetch', '--quiet', '--unshallow', 'origin'], self::CLONE_TIMEOUT_SECONDS);

        if ($unshallow->failed()) {
            throw new LegalizePtSyncException(
                'Falha ao obter o histórico completo do legalize-pt: '.trim($unshallow->errorOutput())
            );
        }
    }

    /**
     * Atualiza o checkout local para o HEAD remoto (fetch + reset --hard).
     * Usa reset em vez de merge/pull propositadamente: este checkout é um
     * espelho só-de-leitura, nunca tem alterações locais para preservar, e
     * um reset é imune a conflitos de merge que um `git pull` automatizado
     * não saberia resolver sozinho.
     */
    public function fetchAndReset(string $branch = 'main'): void
    {
        $this->removerLockObsoleto();

        $fetch = $this->run(['git', 'fetch', '--quiet', 'origin', $branch], self::CLONE_TIMEOUT_SECONDS);
        if ($fetch->failed()) {
            throw new LegalizePtSyncException(
                'Falha ao atualizar (fetch) o repositório legalize-pt: '.trim($fetch->errorOutput())
            );
        }

        $reset = $this->run(['git', 'reset', '--quiet', '--hard', "origin/{$branch}"], self::RESET_TIMEOUT_SECONDS);
        if ($reset->failed()) {
            throw new LegalizePtSyncException(
                'Falha ao aplicar (reset) a atualização do legalize-pt: '.trim($reset->errorOutput())
            );
        }
    }

    /**
     * Bug real corrigido: se uma corrida anterior do `git reset` (ou
     * `fetch`) fosse morta ao exceder o timeout (`ProcessTimedOutException`
     * envia SIGTERM/SIGKILL ao processo), o git podia deixar
     * `.git/index.lock` para trás, sem o ter conseguido limpar sozinho.
     * Todas as corridas seguintes falhavam de imediato com "Unable to
     * create '.git/index.lock': File exists" — silenciosamente, todas as
     * horas, sem nunca recuperar sozinho. Descoberto ao investigar porque
     * é que a base de dados de produção tinha ficado vazia (ver README).
     *
     * Seguro remover: este processo é o único escritor deste checkout
     * (`Schedule::command('legislacao:ingerir')->withoutOverlapping()`
     * garante que nunca há duas corridas em simultâneo) — um lock mais
     * velho do que o pior timeout configurado nesta classe só pode ser
     * lixo deixado por uma corrida anterior, nunca um processo genuíno
     * ainda a decorrer.
     */
    private function removerLockObsoleto(): void
    {
        $lock = $this->repoPath.DIRECTORY_SEPARATOR.'.git'.DIRECTORY_SEPARATOR.'index.lock';

        if (! file_exists($lock)) {
            return;
        }

        $idadeSegundos = time() - (int) filemtime($lock);
        if ($idadeSegundos <= self::RESET_TIMEOUT_SECONDS) {
            return; // pode ainda ser um processo genuíno em curso
        }

        Log::warning('GitRepository: .git/index.lock obsoleto encontrado e removido', [
            'idade_segundos' => $idadeSegundos,
        ]);

        @unlink($lock);
    }

    public function headHash(): string
    {
        $result = $this->run(['git', 'rev-parse', 'HEAD']);
        if ($result->failed()) {
            throw new LegalizePtSyncException('Falha ao obter o commit HEAD: '.trim($result->errorOutput()));
        }

        return trim($result->output());
    }

    /**
     * Lista os caminhos (relativos) de todos os ficheiros .md sob pt/ no
     * commit atualmente em checkout (HEAD).
     *
     * @return list<string>
     */
    public function listCurrentMarkdownFiles(): array
    {
        $result = $this->run(['git', 'ls-files', 'pt/*.md']);
        if ($result->failed()) {
            throw new LegalizePtSyncException('Falha ao listar ficheiros do legalize-pt: '.trim($result->errorOutput()));
        }

        return array_values(array_filter(explode("\n", trim($result->output()))));
    }

    /**
     * Caminhos (relativos) que mudaram entre dois commits, restritos a pt/.
     *
     * @return list<string>
     */
    public function changedMarkdownFilesBetween(string $fromHash, string $toHash): array
    {
        $result = $this->run(['git', 'diff', '--name-only', $fromHash, $toHash, '--', 'pt/*.md']);
        if ($result->failed()) {
            throw new LegalizePtSyncException(
                "Falha ao comparar {$fromHash}..{$toHash}: ".trim($result->errorOutput())
            );
        }

        return array_values(array_filter(explode("\n", trim($result->output()))));
    }

    /**
     * Lê o conteúdo de um ficheiro tal como está no working tree (HEAD).
     */
    public function readWorkingTreeFile(string $relativePath): string
    {
        $fullPath = $this->repoPath.DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $relativePath);

        if (! is_file($fullPath)) {
            throw new LegalizePtSyncException("Ficheiro não encontrado no checkout: {$relativePath}");
        }

        $content = @file_get_contents($fullPath);
        if ($content === false) {
            throw new LegalizePtSyncException("Falha ao ler o ficheiro: {$relativePath}");
        }

        return $content;
    }

    /**
     * Lê o conteúdo de um ficheiro tal como estava num commit específico.
     * Devolve null se o ficheiro não existia nesse commit (documento novo).
     */
    public function readFileAtCommit(string $hash, string $relativePath): ?string
    {
        $result = $this->run(['git', 'show', "{$hash}:{$relativePath}"]);

        if ($result->failed()) {
            // git show devolve exit code != 0 tanto para "ficheiro não existe
            // nesse commit" como para erros reais — distinguimos pelo texto.
            if (str_contains($result->errorOutput(), 'does not exist')
                || str_contains($result->errorOutput(), 'exists on disk, but not in')) {
                return null;
            }

            throw new LegalizePtSyncException(
                "Falha ao ler {$relativePath} no commit {$hash}: ".trim($result->errorOutput())
            );
        }

        return $result->output();
    }

    /**
     * Data do commit (ISO 8601), tal como registada no git (respeita a data
     * de publicação oficial usada pelo legalize-pt, não a data em que o
     * commit foi criado no servidor).
     */
    public function commitDate(string $hash): string
    {
        $result = $this->run(['git', 'log', '-1', '--format=%aI', $hash]);
        if ($result->failed()) {
            throw new LegalizePtSyncException("Falha ao obter a data do commit {$hash}: ".trim($result->errorOutput()));
        }

        return trim($result->output());
    }

    /**
     * Último commit (hash, data ISO 8601, mensagem) que tocou num caminho
     * dentro do intervalo (fromHash, toHash]. Devolve null se, por alguma
     * razão, o caminho não aparecer nesse intervalo (não devia acontecer
     * para um caminho devolvido por changedMarkdownFilesBetween(), mas
     * tratamos de forma defensiva em vez de assumir).
     *
     * @return array{hash: string, date: string, message: string}|null
     */
    public function lastCommitTouching(string $relativePath, string $fromHash, string $toHash): ?array
    {
        $result = $this->run([
            'git', 'log', '-1',
            '--format=%H|%aI|%s',
            "{$fromHash}..{$toHash}",
            '--', $relativePath,
        ]);

        if ($result->failed()) {
            throw new LegalizePtSyncException(
                "Falha ao obter o último commit de {$relativePath}: ".trim($result->errorOutput())
            );
        }

        $line = trim($result->output());
        if ($line === '') {
            return null;
        }

        [$hash, $date, $message] = array_pad(explode('|', $line, 3), 3, '');

        return ['hash' => $hash, 'date' => $date, 'message' => $message];
    }

    /**
     * Todos os commits que tocaram num caminho, do mais antigo para o mais
     * recente — usado para reconstruir o histórico completo de uma lei
     * específica sob pedido (não é feito para o repositório inteiro: para
     * ~110 mil ficheiros isso é caro; para UM ficheiro é rápido).
     *
     * @return list<array{hash: string, date: string, message: string}>
     */
    public function allCommitsTouching(string $relativePath): array
    {
        // Medido diretamente no repositório real (~110 mil commits):
        // --follow desativa a otimização por Bloom filters do commit-graph
        // (tem de fazer deteção de renomeações por conteúdo, commit a
        // commit) e demora ~9-10 minutos mesmo para um único ficheiro. O
        // timeout por omissão (60s) rebentaria sempre; 900s dá margem sobre
        // o pior caso medido. Só é seguro correr isto num job de fila
        // (ver App\Jobs\CarregarHistoricoCompletoLei), nunca num pedido
        // HTTP síncrono.
        $result = $this->run([
            'git', 'log', '--follow', '--reverse',
            '--format=%H|%aI|%s',
            '--', $relativePath,
        ], 900);

        if ($result->failed()) {
            throw new LegalizePtSyncException(
                "Falha ao obter o histórico completo de {$relativePath}: ".trim($result->errorOutput())
            );
        }

        $linhas = array_values(array_filter(explode("\n", trim($result->output()))));

        return array_map(function (string $linha) {
            [$hash, $date, $message] = array_pad(explode('|', $linha, 3), 3, '');

            return ['hash' => $hash, 'date' => $date, 'message' => $message];
        }, $linhas);
    }

    public function commitMessage(string $hash): string
    {
        $result = $this->run(['git', 'log', '-1', '--format=%s', $hash]);
        if ($result->failed()) {
            throw new LegalizePtSyncException("Falha ao obter a mensagem do commit {$hash}: ".trim($result->errorOutput()));
        }

        return trim($result->output());
    }

    private function run(array $command, ?int $timeout = null): ProcessResult
    {
        try {
            return Process::path($this->repoPath)
                ->timeout($timeout ?? self::COMMAND_TIMEOUT_SECONDS)
                ->run($command);
        } catch (ProcessTimedOutException $e) {
            Log::error('legalize-pt: comando git excedeu o tempo limite', [
                'command' => $command,
                'timeout' => $timeout ?? self::COMMAND_TIMEOUT_SECONDS,
            ]);

            throw new LegalizePtSyncException(
                'Comando git excedeu o tempo limite: '.implode(' ', $command),
                previous: $e
            );
        }
    }
}
