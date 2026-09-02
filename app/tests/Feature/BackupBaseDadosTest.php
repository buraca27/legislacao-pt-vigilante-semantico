<?php

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\Process\Process;

/*
| Corre pg_dump a sério (sem mock) contra a base de dados de teste real —
| o mesmo raciocínio do GitRepository (ver tests/Feature/IngestaoLegislacaoTest.php):
| testar contra o binário verdadeiro, não a nossa suposição sobre o que ele
| faz. `pg_dump` não está garantidamente disponível em todo o lado onde
| este teste possa correr (não está no host Windows local, por exemplo) —
| salta em vez de falhar quando o binário não existe, para nunca dar um
| falso negativo por causa do ambiente, não do código.
*/

function pgDumpDisponivel(): bool
{
    $processo = new Process(['pg_dump', '--version']);
    $processo->run();

    return $processo->isSuccessful();
}

beforeEach(function () {
    Storage::fake('local');
});

test('cria um dump comprimido e apaga backups mais antigos do que o limite pedido', function () {
    Artisan::call('legislacao:backup-bd', ['--manter' => 7]);

    $ficheiros = Storage::disk('local')->files('backups');
    expect($ficheiros)->toHaveCount(1);
    expect($ficheiros[0])->toEndWith('.dump');
    expect(Storage::disk('local')->size($ficheiros[0]))->toBeGreaterThan(0);
})->skip(fn () => ! pgDumpDisponivel(), 'pg_dump não está disponível neste ambiente');

test('apaga só backups mais antigos do que o limite pedido, mantém os recentes', function () {
    $disco = Storage::disk('local');
    $disco->makeDirectory('backups');
    $disco->put('backups/legislacao-pt_antigo.dump', 'conteúdo antigo');
    $disco->put('backups/legislacao-pt_recente.dump', 'conteúdo recente');

    // Storage::fake() não deixa controlar o mtime diretamente — mexe no
    // ficheiro físico do disco fake para simular um backup de há 10 dias.
    touch($disco->path('backups/legislacao-pt_antigo.dump'), now()->subDays(10)->timestamp);

    Artisan::call('legislacao:backup-bd', ['--manter' => 7]);

    $restantes = $disco->files('backups');
    expect($restantes)->not->toContain('backups/legislacao-pt_antigo.dump');
    expect($restantes)->toContain('backups/legislacao-pt_recente.dump');
})->skip(fn () => ! pgDumpDisponivel(), 'pg_dump não está disponível neste ambiente');
