<?php

use App\Exceptions\LegalizePtSyncException;
use App\Services\LegalizePt\GitRepository;
use Illuminate\Support\Facades\Process;

/*
| Bug real corrigido: um .git/index.lock deixado para trás por uma corrida
| anterior morta por timeout bloqueava TODAS as sincronizações seguintes,
| silenciosamente, para sempre — descoberto ao investigar porque é que a
| base de dados de produção tinha ficado vazia (ver README). Testado com
| um repositório git real, não mockado (mesmo raciocínio das fixtures de
| tests/Feature/IngestaoLegislacaoTest.php).
*/

function git2(string $cwd, array $args): void
{
    $result = Process::path($cwd)->run(['git', ...$args]);
    if ($result->failed()) {
        throw new RuntimeException('git '.implode(' ', $args)." falhou em {$cwd}: ".$result->errorOutput());
    }
}

function criarRepositorioComClone(): array
{
    $origem = sys_get_temp_dir().'/legalize-pt-lock-origem-'.uniqid();
    mkdir($origem, recursive: true);
    git2($origem, ['init', '--quiet', '-b', 'main']);
    git2($origem, ['config', 'user.email', 'fixture@example.com']);
    git2($origem, ['config', 'user.name', 'Fixture']);
    file_put_contents($origem.'/ficheiro.txt', 'conteúdo inicial');
    git2($origem, ['add', '.']);
    git2($origem, ['commit', '--quiet', '-m', 'inicial']);

    $destino = sys_get_temp_dir().'/legalize-pt-lock-checkout-'.uniqid();
    git2(sys_get_temp_dir(), ['clone', '--quiet', $origem, $destino]);

    return [$origem, $destino];
}

afterEach(function () {
    foreach ($this->paths ?? [] as $dir) {
        if (is_dir($dir)) {
            Process::run(['cmd', '/c', 'rmdir', '/s', '/q', str_replace('/', '\\', $dir)]);
        }
    }
});

test('um lock obsoleto (mais velho do que o timeout) é removido antes de sincronizar', function () {
    [$origem, $destino] = criarRepositorioComClone();
    $this->paths = [$origem, $destino];

    // Simula uma corrida anterior morta a meio: cria o lock e torna-o
    // "velho" o suficiente para já não poder ser um processo genuíno.
    $lock = $destino.'/.git/index.lock';
    touch($lock, time() - 400); // > RESET_TIMEOUT_SECONDS (300s)

    $repo = new GitRepository($origem, $destino);
    $repo->fetchAndReset();

    expect(file_exists($lock))->toBeFalse();
});

test('um lock recente (dentro do timeout) NÃO é removido — pode ser um processo genuíno', function () {
    [$origem, $destino] = criarRepositorioComClone();
    $this->paths = [$origem, $destino];

    $lock = $destino.'/.git/index.lock';
    touch($lock); // acabado de criar

    $repo = new GitRepository($origem, $destino);

    // O próprio git recusa-se a continuar com um lock presente — a
    // sincronização tem de falhar, não ignorar o lock silenciosamente.
    expect(fn () => $repo->fetchAndReset())->toThrow(LegalizePtSyncException::class);
    expect(file_exists($lock))->toBeTrue();

    @unlink($lock); // limpeza manual, já que fetchAndReset não o fez
});

test('sem nenhum lock presente, sincroniza normalmente', function () {
    [$origem, $destino] = criarRepositorioComClone();
    $this->paths = [$origem, $destino];

    file_put_contents($origem.'/ficheiro.txt', 'conteúdo atualizado');
    git2($origem, ['add', '.']);
    git2($origem, ['commit', '--quiet', '-m', 'atualização']);

    $repo = new GitRepository($origem, $destino);
    $repo->fetchAndReset();

    expect(file_get_contents($destino.'/ficheiro.txt'))->toBe('conteúdo atualizado');
});
