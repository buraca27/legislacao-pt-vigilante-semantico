<?php

namespace App\Console\Commands;

use App\Services\Auditoria\AuditLogger;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;

/**
 * Backups automáticos da base de dados (extra, fora do F1-F9). Correm
 * `pg_dump` diretamente via Process em vez de um pacote como
 * spatie/laravel-backup — mais simples e transparente para o único caso
 * real que este projeto tem (um Postgres, um disco local), sem trazer uma
 * dependência maior do que é preciso.
 *
 * Formato `-Fc` (custom, comprimido nativamente pelo próprio pg_dump — sem
 * precisar de canalizar para gzip à parte) — restaura-se com
 * `pg_restore --clean --if-exists -d <bd> ficheiro.dump`. Requer o
 * binário `pg_dump` no container (`postgresql16-client`, ver Dockerfile —
 * a versão 16 escolhida para bater certo com a imagem do servidor,
 * `pgvector/pgvector:pg16`).
 */
class BackupBaseDados extends Command
{
    protected $signature = 'legislacao:backup-bd
        {--manter=7 : Backups mais antigos do que N dias são apagados após um backup bem-sucedido}';

    protected $description = 'Cria um dump comprimido da base de dados Postgres e apaga backups antigos';

    public function handle(AuditLogger $auditoria): int
    {
        $config = config('database.connections.pgsql');
        $disco = Storage::disk('local');
        $nomeFicheiro = 'backups/legislacao-pt_'.now()->format('Y-m-d_His').'.dump';
        $caminhoCompleto = $disco->path($nomeFicheiro);

        $disco->makeDirectory('backups');

        $processo = new Process([
            'pg_dump',
            '--host', (string) $config['host'],
            '--port', (string) $config['port'],
            '--username', (string) $config['username'],
            '--format', 'custom',
            '--file', $caminhoCompleto,
            (string) $config['database'],
        ], env: ['PGPASSWORD' => (string) $config['password']]);

        // Sem timeout: um dump de ~1GB (o tamanho real medido da base
        // completa, ver README) pode legitimamente demorar minutos; o que
        // interessa aqui é nunca ficar preso silenciosamente, não um limite
        // arbitrário de tempo.
        $processo->setTimeout(null);
        $processo->run();

        if (! $processo->isSuccessful()) {
            $this->error('pg_dump falhou: '.$processo->getErrorOutput());

            return self::FAILURE;
        }

        $tamanhoMb = round(filesize($caminhoCompleto) / 1024 / 1024, 1);
        $this->info("Backup criado: {$nomeFicheiro} ({$tamanhoMb} MB).");
        $auditoria->registar('backup.criado', null, ['ficheiro' => $nomeFicheiro, 'tamanho_mb' => $tamanhoMb]);

        $apagados = $this->apagarBackupsAntigos($disco, (int) $this->option('manter'));
        if ($apagados > 0) {
            $this->info("Apagados {$apagados} backup(s) com mais de {$this->option('manter')} dia(s).");
        }

        return self::SUCCESS;
    }

    private function apagarBackupsAntigos($disco, int $diasParaManter): int
    {
        $limite = now()->subDays($diasParaManter);
        $apagados = 0;

        foreach ($disco->files('backups') as $ficheiro) {
            if (! Str::endsWith($ficheiro, '.dump')) {
                continue;
            }

            if ($disco->lastModified($ficheiro) < $limite->timestamp) {
                $disco->delete($ficheiro);
                $apagados++;
            }
        }

        return $apagados;
    }
}
