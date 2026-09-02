<?php

use App\Jobs\CarregarHistoricoCompletoLei;
use App\Models\HistoricoAlteracao;
use App\Models\Publicacao;
use App\Models\User;
use App\Services\LegalizePt\CarregarHistoricoCompletoService;
use App\Services\LegalizePt\GitRepository;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Queue;

/*
| Repositório de fixture próprio (não reutiliza os helpers de
| IngestaoLegislacaoTest.php, que também se chamam git()/escreverLei() —
| evita colisão de nomes de função quando o Pest carrega todos os
| ficheiros de teste no mesmo processo).
*/

function historicoGit(string $cwd, array $args): void
{
    $result = Process::path($cwd)->run(['git', ...$args]);
    if ($result->failed()) {
        throw new RuntimeException('git '.implode(' ', $args)." falhou em {$cwd}: ".$result->errorOutput());
    }
}

function historicoEscreverVersao(string $dir, string $ficheiro, string $corpo): void
{
    $yaml = <<<'YAML'
        title: "Lei de teste"
        identifier: "DRE-L-TESTE-2024"
        rank: "lei"
        publication_date: "2024-01-01"
        YAML;

    file_put_contents("{$dir}/pt/{$ficheiro}", "---\n{$yaml}\n---\n{$corpo}\n");
}

/**
 * Cria um repositório com TRÊS versões (dois commits de alteração) do
 * mesmo ficheiro, simulando uma lei que já tinha sido alterada duas vezes
 * antes de o sistema alguma vez a ter acompanhado.
 */
function criarRepositorioComHistorico(): string
{
    $dir = sys_get_temp_dir().'/historico-fixture-'.uniqid();
    mkdir($dir.'/pt', recursive: true);

    historicoGit($dir, ['init', '--quiet', '-b', 'main']);
    historicoGit($dir, ['config', 'user.email', 'fixture@example.com']);
    historicoGit($dir, ['config', 'user.name', 'Fixture']);

    historicoEscreverVersao($dir, 'DRE-L-TESTE-2024.md', "# Lei de teste\n\nVersão 1 do artigo único.");
    historicoGit($dir, ['add', '-A']);
    historicoGit($dir, ['commit', '--quiet', '-m', '[new] versão inicial']);

    historicoEscreverVersao($dir, 'DRE-L-TESTE-2024.md', "# Lei de teste\n\nVersão 2 do artigo único, já alterada.");
    historicoGit($dir, ['add', '-A']);
    historicoGit($dir, ['commit', '--quiet', '-m', '[reform] primeira alteração']);

    historicoEscreverVersao($dir, 'DRE-L-TESTE-2024.md', "# Lei de teste\n\nVersão 3 do artigo único, alterada outra vez.");
    historicoGit($dir, ['add', '-A']);
    historicoGit($dir, ['commit', '--quiet', '-m', '[reform] segunda alteração']);

    return $dir;
}

beforeEach(function () {
    $this->origem = criarRepositorioComHistorico();
    $this->destino = sys_get_temp_dir().'/historico-checkout-'.uniqid();

    config([
        'legislacao.legalize_pt.repo_url' => $this->origem,
        'legislacao.legalize_pt.repo_path' => $this->destino,
    ]);
});

afterEach(function () {
    foreach ([$this->origem, $this->destino] as $dir) {
        if (is_dir($dir)) {
            Process::run(['cmd', '/c', 'rmdir', '/s', '/q', str_replace('/', '\\', $dir)]);
        }
    }
});

test('reconstrói retroativamente as alterações anteriores ao início do acompanhamento', function () {
    // Simula o F1 em modo bootstrap: só a versão MAIS RECENTE foi
    // capturada, sem nenhum historico_alteracoes (é exatamente o cenário
    // que este serviço existe para resolver).
    $publicacao = Publicacao::factory()->create([
        'origem_path' => 'pt/DRE-L-TESTE-2024.md',
        'texto_completo' => 'Versão 3 do artigo único, alterada outra vez.',
    ]);
    expect($publicacao->historicoAlteracoes()->count())->toBe(0);

    $criadas = app(CarregarHistoricoCompletoService::class)->carregar($publicacao);

    // 3 versões = 2 transições (v1->v2, v2->v3).
    expect($criadas)->toBe(2);
    expect($publicacao->historicoAlteracoes()->count())->toBe(2);

    $historico = $publicacao->historicoAlteracoes()->orderBy('data_alteracao')->get();
    expect($historico[0]->versao_anterior_texto)->toContain('Versão 1');
    expect($historico[0]->versao_nova_texto)->toContain('Versão 2');
    expect($historico[1]->versao_anterior_texto)->toContain('Versão 2');
    expect($historico[1]->versao_nova_texto)->toContain('Versão 3');
});

test('correr duas vezes não duplica entradas já existentes', function () {
    $publicacao = Publicacao::factory()->create([
        'origem_path' => 'pt/DRE-L-TESTE-2024.md',
        'texto_completo' => 'Versão 3 do artigo único, alterada outra vez.',
    ]);

    $service = app(CarregarHistoricoCompletoService::class);
    $service->carregar($publicacao);
    $segundaCorrida = $service->carregar($publicacao);

    expect($segundaCorrida)->toBe(0);
    expect(HistoricoAlteracao::where('publicacao_id', $publicacao->id)->count())->toBe(2);
});

test('ensureFullHistory() converte um checkout raso em completo, e é idempotente', function () {
    // Bug real de viabilidade de instalação: um clone completo do
    // legalize-pt real são ~2,9GB / minutos no primeiro arranque, quase
    // tudo histórico de commits que o F1 nem precisa (só o snapshot
    // atual) — GitRepository::ensureCloned() usa --depth=1 por isso.
    // Esta funcionalidade específica (histórico completo de uma lei) é a
    // única que precisa do histórico, e só na primeira vez que for pedida.
    //
    // --no-local força aqui o comportamento real de um clone raso —
    // clonar de um caminho local (o que os testes fazem, ao contrário da
    // produção, que clona de https://github.com/...) tem um atalho por
    // hardlinks que ignora --depth silenciosamente sem isto.
    historicoGit(sys_get_temp_dir(), ['clone', '--quiet', '--depth=1', '--no-local', $this->origem, $this->destino]);

    $ehRaso = fn () => trim(
        Process::path($this->destino)->run(['git', 'rev-parse', '--is-shallow-repository'])->output()
    );
    expect($ehRaso())->toBe('true');

    $repo = app(GitRepository::class);
    $repo->ensureFullHistory();

    expect($ehRaso())->toBe('false');

    // Idempotente: chamar outra vez com o histórico já completo não
    // rebenta nem tenta fazer "unshallow" a um checkout que já não é raso.
    $repo->ensureFullHistory();

    expect($ehRaso())->toBe('false');
});

test('devolve 0 sem rebentar quando a publicação não tem origem_path', function () {
    $publicacao = Publicacao::factory()->create(['origem_path' => null]);

    $criadas = app(CarregarHistoricoCompletoService::class)->carregar($publicacao);

    expect($criadas)->toBe(0);
});

test('o botão na página real despacha o job em segundo plano', function () {
    // Não corre CarregarHistoricoCompletoService dentro do pedido HTTP: git
    // log --follow sobre o repositório real (~110 mil commits) demora
    // ~9-10 minutos, mesmo com Bloom filters no commit-graph — ver
    // App\Jobs\CarregarHistoricoCompletoLei. Por isso este teste confirma
    // só que o job é despachado, não que o histórico já está carregado.
    Queue::fake();

    $user = User::factory()->create();
    $publicacao = Publicacao::factory()->create([
        'origem_path' => 'pt/DRE-L-TESTE-2024.md',
        'texto_completo' => 'Versão 3 do artigo único, alterada outra vez.',
    ]);

    $response = $this->actingAs($user)->post(route('legislacao.historico-completo', $publicacao));

    $response->assertRedirect(route('legislacao.show', $publicacao));
    $response->assertSessionHas('status', 'historico-em-processamento');
    Queue::assertPushed(CarregarHistoricoCompletoLei::class, fn ($job) => $job->publicacaoId === $publicacao->id);
});

test('o job em fila reconstrói o histórico quando corre', function () {
    $publicacao = Publicacao::factory()->create([
        'origem_path' => 'pt/DRE-L-TESTE-2024.md',
        'texto_completo' => 'Versão 3 do artigo único, alterada outra vez.',
    ]);

    (new CarregarHistoricoCompletoLei($publicacao->id))->handle(app(CarregarHistoricoCompletoService::class));

    expect($publicacao->historicoAlteracoes()->count())->toBe(2);
});
