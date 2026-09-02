<?php

use App\Jobs\GerarEmbeddingPublicacao;
use App\Models\Publicacao;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Queue;

/*
| Estes testes cobrem só a F1 (ingestão). A F1, ao guardar uma publicação
| nova ou alterada, despacha um job de embedding (F2) — Queue::fake() aqui
| impede que esse job corra a sério (o que exigiria o microserviço de
| embeddings disponível) e mantém este ficheiro focado só na ingestão. Os
| testes da F2 (incluindo o caso de falha do microserviço) vivem em
| tests/Feature/GeracaoEmbeddingsTest.php.
*/

/*
|--------------------------------------------------------------------------
| Fixture: repositório "origem" real
|--------------------------------------------------------------------------
|
| Em vez de mockar a saída de comandos git (o que arrisca testar as minhas
| suposições sobre o formato dessa saída, não o comportamento real do
| git), estes testes criam um repositório git verdadeiro num diretório
| temporário e correm o comando F1 contra ele a sério. É mais lento do
| que um mock, mas testa a integração de facto.
*/

function git(string $cwd, array $args): void
{
    $result = Process::path($cwd)->run(['git', ...$args]);
    if ($result->failed()) {
        throw new RuntimeException('git '.implode(' ', $args)." falhou em {$cwd}: ".$result->errorOutput());
    }
}

function criarRepositorioOrigem(): string
{
    $dir = sys_get_temp_dir().'/legalize-pt-fixture-'.uniqid();
    mkdir($dir.'/pt', recursive: true);

    git($dir, ['init', '--quiet', '-b', 'main']);
    git($dir, ['config', 'user.email', 'fixture@example.com']);
    git($dir, ['config', 'user.name', 'Fixture']);

    escreverLei($dir, 'DRE-DL-7-2009.md', [
        'title' => 'Decreto-Lei n.º 7/2009',
        'identifier' => 'DRE-DL-7-2009',
        'rank' => 'decreto-lei',
        'publication_date' => '2009-01-12',
    ], "# Decreto-Lei n.º 7/2009\n\nAprova o Código do Trabalho.\n\n##### Artigo 1.º\n\nObjeto\n\nO presente diploma aprova o Código do Trabalho.");

    escreverLei($dir, 'DRE-P-180-2024.md', [
        'title' => 'Portaria n.º 180/2024',
        'identifier' => 'DRE-P-180-2024',
        'rank' => 'portaria',
        'publication_date' => '2024-07-15',
    ], "# Portaria n.º 180/2024\n\nFixa o valor da retribuição mínima mensal garantida.");

    git($dir, ['add', '-A']);
    git($dir, ['commit', '--quiet', '-m', '[new] duas leis de fixture']);

    return $dir;
}

function escreverLei(string $dir, string $ficheiro, array $frontmatter, string $corpo): void
{
    $yaml = collect($frontmatter)
        ->map(fn ($v, $k) => "{$k}: \"{$v}\"")
        ->implode("\n");

    file_put_contents(
        "{$dir}/pt/{$ficheiro}",
        "---\n{$yaml}\n---\n{$corpo}\n"
    );
}

beforeEach(function () {
    Queue::fake();

    $this->origem = criarRepositorioOrigem();
    $this->destino = sys_get_temp_dir().'/legalize-pt-checkout-'.uniqid();

    config([
        'legislacao.legalize_pt.repo_url' => $this->origem,
        'legislacao.legalize_pt.repo_path' => $this->destino,
    ]);
});

afterEach(function () {
    // Limpeza best-effort; a existência do diretório não é o que o teste
    // verifica, por isso não falhamos o teste se isto não conseguir apagar
    // tudo num sistema Windows com ficheiros ainda referenciados.
    foreach ([$this->origem, $this->destino] as $dir) {
        if (is_dir($dir)) {
            Process::run(['cmd', '/c', 'rmdir', '/s', '/q', str_replace('/', '\\', $dir)]);
        }
    }
});

test('bootstrap: ingere todas as publicações atuais do repositório', function () {
    Artisan::call('legislacao:ingerir');

    expect(Publicacao::count())->toBe(2);

    $lei = Publicacao::where('eli_id', 'DRE-DL-7-2009')->first();
    expect($lei)->not->toBeNull();
    expect($lei->titulo)->toBe('Decreto-Lei n.º 7/2009');
    expect($lei->tipo)->toBe('decreto-lei');
    expect($lei->data_publicacao->toDateString())->toBe('2009-01-12');
    expect($lei->hash_commit_origem)->not->toBeNull();
    expect($lei->texto_completo)->toContain('Aprova o Código do Trabalho');
    // Nenhuma das leis fixture declara 'series' no frontmatter — omissão
    // segura para 'I' (ver PublicacaoFrontmatter).
    expect($lei->serie)->toBe('I');

    Queue::assertPushed(GerarEmbeddingPublicacao::class, 2);
});

test('a série é lida do frontmatter real, não fixada sempre em "I"', function () {
    escreverLei($this->origem, 'DRE-2005-761-3089750.md', [
        'title' => 'Portaria n.º 761/2005 (2.ª série)',
        'identifier' => 'DRE-2005-761-3089750',
        'rank' => 'portaria',
        'publication_date' => '2005-07-20',
        'series' => 'II',
    ], 'Texto da portaria de Série II.');
    git($this->origem, ['add', '.']);
    git($this->origem, ['commit', '--quiet', '-m', '[new] Portaria de Série II']);

    Artisan::call('legislacao:ingerir');

    $portaria = Publicacao::where('eli_id', 'DRE-2005-761-3089750')->first();
    expect($portaria)->not->toBeNull();
    expect($portaria->serie)->toBe('II');
});

test('correr o job duas vezes seguidas não duplica publicações', function () {
    Artisan::call('legislacao:ingerir');
    expect(Publicacao::count())->toBe(2);

    Artisan::call('legislacao:ingerir');
    expect(Publicacao::count())->toBe(2);
});

test('uma alteração a uma lei existente atualiza o texto e regista histórico', function () {
    Artisan::call('legislacao:ingerir');
    $leiOriginal = Publicacao::where('eli_id', 'DRE-DL-7-2009')->first();
    expect($leiOriginal->historicoAlteracoes()->count())->toBe(0);

    // Simula uma nova reforma chegando ao repositório de origem.
    escreverLei($this->origem, 'DRE-DL-7-2009.md', [
        'title' => 'Decreto-Lei n.º 7/2009',
        'identifier' => 'DRE-DL-7-2009',
        'rank' => 'decreto-lei',
        'publication_date' => '2009-01-12',
    ], "# Decreto-Lei n.º 7/2009\n\nAprova o Código do Trabalho.\n\n##### Artigo 1.º\n\nObjeto\n\nO presente diploma aprova o Código do Trabalho, com as alterações posteriores.\n\n##### Artigo 2.º-A\n\nNorma aditada por reforma posterior.");
    git($this->origem, ['add', '-A']);
    git($this->origem, ['commit', '--quiet', '-m', '[alterado] segunda versão de teste']);

    Artisan::call('legislacao:ingerir');

    expect(Publicacao::count())->toBe(2); // não cria linha nova, atualiza a existente

    $leiAtualizada = Publicacao::where('eli_id', 'DRE-DL-7-2009')->first();
    expect($leiAtualizada->id)->toBe($leiOriginal->id);
    expect($leiAtualizada->texto_completo)->toContain('Norma aditada por reforma posterior');
    expect($leiAtualizada->embedding)->toBeNull(); // invalidado pela alteração de texto
    expect($leiAtualizada->processado_em)->toBeNull();

    expect($leiAtualizada->historicoAlteracoes()->count())->toBe(1);
    $historico = $leiAtualizada->historicoAlteracoes()->first();
    expect($historico->versao_anterior_texto)->toContain('Aprova o Código do Trabalho.');
    expect($historico->versao_anterior_texto)->not->toContain('Norma aditada');
    expect($historico->versao_nova_texto)->toContain('Norma aditada por reforma posterior');
});

test('um ficheiro malformado é registado com erro sem parar o job inteiro', function () {
    // Ficheiro sem o campo obrigatório "identifier".
    file_put_contents(
        "{$this->origem}/pt/DRE-DL-999-2024.md",
        "---\ntitle: \"Decreto-Lei sem identifier\"\nrank: \"decreto-lei\"\npublication_date: \"2024-01-01\"\n---\nTexto qualquer.\n"
    );
    escreverLei($this->origem, 'DRE-D-42-2024.md', [
        'title' => 'Decreto n.º 42/2024',
        'identifier' => 'DRE-D-42-2024',
        'rank' => 'decreto',
        'publication_date' => '2024-03-01',
    ], '# Decreto n.º 42/2024');
    git($this->origem, ['add', '-A']);
    git($this->origem, ['commit', '--quiet', '-m', '[new] um ficheiro bom e um malformado']);

    $exitCode = Artisan::call('legislacao:ingerir');

    expect($exitCode)->toBe(0); // o job não rebenta por causa de um ficheiro mau
    expect(Publicacao::where('eli_id', 'DRE-D-42-2024')->exists())->toBeTrue();
    expect(Publicacao::count())->toBe(3); // as 2 do bootstrap + a boa nova; a malformada não entra

    $saida = Artisan::output();
    expect($saida)->toContain('com erro');
});

test('--limite processa parcialmente e a corrida seguinte retoma sem perder ficheiros', function () {
    // O bootstrap tem 2 ficheiros; limitamos a 1 por corrida.
    Artisan::call('legislacao:ingerir', ['--limite' => 1]);
    expect(Publicacao::count())->toBe(1);

    // Corrida seguinte (ainda sem cursor guardado, porque a anterior ficou
    // truncada) processa o que faltou.
    Artisan::call('legislacao:ingerir', ['--limite' => 1]);
    expect(Publicacao::count())->toBe(2);

    // E agora sim, uma corrida normal fecha o cursor e não duplica nada.
    Artisan::call('legislacao:ingerir');
    expect(Publicacao::count())->toBe(2);
});
