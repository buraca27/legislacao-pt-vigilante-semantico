<?php

use App\Models\Favorito;
use App\Models\HistoricoAlteracao;
use App\Models\Publicacao;
use App\Models\User;
use Illuminate\Support\Facades\Http;

function vetorLegislacao(int $indiceComValor1, float $valor = 1.0): array
{
    $v = array_fill(0, 768, 0.0);
    $v[$indiceComValor1] = $valor;

    return $v;
}

test('lei sem alterações mostra o texto atual e histórico vazio', function () {
    $user = User::factory()->create();
    $publicacao = Publicacao::factory()->create([
        'texto_completo' => 'Texto original, nunca alterado.',
    ]);

    $response = $this->actingAs($user)->get(route('legislacao.show', $publicacao));

    $response->assertOk();
    $response->assertInertia(fn ($page) => $page
        ->component('Legislacao/Show')
        ->where('publicacao.texto_completo', 'Texto original, nunca alterado.')
        ->where('historico', [])
    );
});

test('lei com uma alteração mostra um diff entre a versão antiga e a nova', function () {
    $user = User::factory()->create();
    $publicacao = Publicacao::factory()->create([
        'texto_completo' => 'Artigo 1.º\n\nTexto novo.',
    ]);

    HistoricoAlteracao::create([
        'publicacao_id' => $publicacao->id,
        'versao_anterior_texto' => "Artigo 1.º\n\nTexto antigo.",
        'versao_nova_texto' => "Artigo 1.º\n\nTexto novo.",
        'data_alteracao' => '2024-05-01',
        'diploma_alterador_eli_id' => null,
        'hash_commit' => 'abc123',
    ]);

    $response = $this->actingAs($user)->get(route('legislacao.show', $publicacao));

    $response->assertOk();
    $response->assertInertia(function ($page) {
        $page->component('Legislacao/Show')
            ->has('historico', 1);

        $historico = $page->toArray()['props']['historico'];
        expect($historico[0]['blocos'])->not->toBeEmpty();

        // O diff deve mesmo conter as linhas antiga e nova em algum bloco.
        $todasAsLinhas = collect($historico[0]['blocos'])
            ->flatten(1)
            ->flatMap(fn ($bloco) => array_merge($bloco['old']['lines'], $bloco['new']['lines']))
            ->implode(' | ');

        expect($todasAsLinhas)->toContain('Texto antigo.');
        expect($todasAsLinhas)->toContain('Texto novo.');
    });
});

test('lei com múltiplas alterações mostra o histórico ordenado da mais antiga para a mais recente', function () {
    $user = User::factory()->create();
    $publicacao = Publicacao::factory()->create([
        'texto_completo' => 'Versão 3',
    ]);

    HistoricoAlteracao::create([
        'publicacao_id' => $publicacao->id,
        'versao_anterior_texto' => 'Versão 2',
        'versao_nova_texto' => 'Versão 3',
        'data_alteracao' => '2024-06-01',
        'hash_commit' => 'c3',
    ]);
    HistoricoAlteracao::create([
        'publicacao_id' => $publicacao->id,
        'versao_anterior_texto' => 'Versão 1',
        'versao_nova_texto' => 'Versão 2',
        'data_alteracao' => '2024-01-01',
        'hash_commit' => 'c1',
    ]);

    $response = $this->actingAs($user)->get(route('legislacao.show', $publicacao));

    $response->assertOk();
    $response->assertInertia(function ($page) {
        $page->component('Legislacao/Show')->has('historico', 2);

        $historico = $page->toArray()['props']['historico'];
        expect($historico[0]['data_alteracao'])->toBe('2024-01-01');
        expect($historico[1]['data_alteracao'])->toBe('2024-06-01');
    });
});

test('pesquisa de legislação filtra por título', function () {
    $user = User::factory()->create();
    Publicacao::factory()->create(['titulo' => 'Decreto-Lei sobre TVDE']);
    Publicacao::factory()->create(['titulo' => 'Portaria sobre pescas']);

    $response = $this->actingAs($user)->get(route('legislacao.index', ['q' => 'TVDE']));

    $response->assertOk();
    $response->assertInertia(fn ($page) => $page
        ->component('Legislacao/Index')
        ->has('publicacoes.data', 1)
        ->where('publicacoes.data.0.titulo', 'Decreto-Lei sobre TVDE')
    );
});

test('legislação filtra por tipo', function () {
    $user = User::factory()->create();
    Publicacao::factory()->create(['titulo' => 'Uma lei', 'tipo' => 'lei']);
    Publicacao::factory()->create(['titulo' => 'Uma portaria', 'tipo' => 'portaria']);

    $response = $this->actingAs($user)->get(route('legislacao.index', ['tipo' => 'portaria']));

    $response->assertOk();
    $response->assertInertia(fn ($page) => $page
        ->component('Legislacao/Index')
        ->has('publicacoes.data', 1)
        ->where('publicacoes.data.0.titulo', 'Uma portaria')
    );
});

test('legislação filtra por intervalo de datas', function () {
    $user = User::factory()->create();
    Publicacao::factory()->create(['titulo' => 'Lei antiga', 'data_publicacao' => '2020-01-01']);
    Publicacao::factory()->create(['titulo' => 'Lei recente', 'data_publicacao' => '2024-06-15']);

    $response = $this->actingAs($user)->get(route('legislacao.index', [
        'data_inicio' => '2024-01-01',
        'data_fim' => '2024-12-31',
    ]));

    $response->assertOk();
    $response->assertInertia(fn ($page) => $page
        ->component('Legislacao/Index')
        ->has('publicacoes.data', 1)
        ->where('publicacoes.data.0.titulo', 'Lei recente')
    );
});

test('pesquisa por texto combinada com filtro de tipo aplica AMBOS, não um OU global', function () {
    // Bug real evitado: um orWhere() do termo de pesquisa não isolado num
    // closure aninhado "escapa" e combina-se por OR com o filtro de tipo
    // em vez de AND — esta lei bateria certo com o termo TVDE mas tem o
    // tipo errado, por isso NÃO pode aparecer.
    $user = User::factory()->create();
    Publicacao::factory()->create(['titulo' => 'Decreto-Lei sobre TVDE', 'tipo' => 'decreto-lei']);
    Publicacao::factory()->create(['titulo' => 'Lei sobre pescas', 'tipo' => 'lei']);

    $response = $this->actingAs($user)->get(route('legislacao.index', [
        'q' => 'TVDE',
        'tipo' => 'lei',
    ]));

    $response->assertOk();
    $response->assertInertia(fn ($page) => $page
        ->component('Legislacao/Index')
        ->has('publicacoes.data', 0)
    );
});

test('pesquisa tolera um pequeno erro de escrita no título (pg_trgm)', function () {
    $user = User::factory()->create();
    Publicacao::factory()->create(['titulo' => 'Portaria sobre transportes públicos']);
    Publicacao::factory()->create(['titulo' => 'Lei sobre pescas']);

    // "Portaira" em vez de "Portaria" — ILIKE sozinho não encontraria isto.
    $response = $this->actingAs($user)->get(route('legislacao.index', ['q' => 'Portaira']));

    $response->assertOk();
    $response->assertInertia(fn ($page) => $page
        ->component('Legislacao/Index')
        ->has('publicacoes.data', 1)
        ->where('publicacoes.data.0.titulo', 'Portaria sobre transportes públicos')
    );
});

test('marcar e desmarcar uma lei como favorita', function () {
    $user = User::factory()->create();
    $publicacao = Publicacao::factory()->create();

    $this->actingAs($user)->post(route('favoritos.store', $publicacao));
    $this->assertDatabaseHas('favoritos', ['user_id' => $user->id, 'publicacao_id' => $publicacao->id]);

    $show = $this->actingAs($user)->get(route('legislacao.show', $publicacao));
    $show->assertInertia(fn ($page) => $page->where('publicacao.favorito', true));

    $this->actingAs($user)->delete(route('favoritos.destroy', $publicacao));
    $this->assertDatabaseMissing('favoritos', ['user_id' => $user->id, 'publicacao_id' => $publicacao->id]);
});

test('favoritar a mesma lei duas vezes não duplica a linha', function () {
    $user = User::factory()->create();
    $publicacao = Publicacao::factory()->create();

    $this->actingAs($user)->post(route('favoritos.store', $publicacao));
    $this->actingAs($user)->post(route('favoritos.store', $publicacao));

    expect(Favorito::where('publicacao_id', $publicacao->id)->count())->toBe(1);
});

test('a lista de favoritos só mostra os do utilizador autenticado', function () {
    $dono = User::factory()->create();
    $outro = User::factory()->create();
    $minha = Publicacao::factory()->create(['titulo' => 'A minha favorita']);
    $daOutraPessoa = Publicacao::factory()->create(['titulo' => 'Favorita de outra pessoa']);

    Favorito::create(['user_id' => $dono->id, 'publicacao_id' => $minha->id]);
    Favorito::create(['user_id' => $outro->id, 'publicacao_id' => $daOutraPessoa->id]);

    $response = $this->actingAs($dono)->get(route('favoritos.index'));

    $response->assertOk();
    $response->assertInertia(fn ($page) => $page
        ->component('Favoritos/Index')
        ->has('favoritos.data', 1)
        ->where('favoritos.data.0.titulo', 'A minha favorita')
    );
});

test('exporta uma lei em PDF', function () {
    $user = User::factory()->create();
    $publicacao = Publicacao::factory()->create(['titulo' => 'Lei para exportar', 'texto_completo' => '# Artigo 1.º

Texto.']);

    $response = $this->actingAs($user)->get(route('legislacao.pdf', $publicacao));

    $response->assertOk();
    $response->assertHeader('content-type', 'application/pdf');
});

test('exporta o histórico de alterações em PDF', function () {
    $user = User::factory()->create();
    $publicacao = Publicacao::factory()->create();
    HistoricoAlteracao::create([
        'publicacao_id' => $publicacao->id,
        'versao_anterior_texto' => 'Antes',
        'versao_nova_texto' => 'Depois',
        'data_alteracao' => '2024-05-01',
        'hash_commit' => 'abc123',
    ]);

    $response = $this->actingAs($user)->get(route('legislacao.historico-pdf', $publicacao));

    $response->assertOk();
    $response->assertHeader('content-type', 'application/pdf');
});

test('comparar versões devolve as duas versões escolhidas lado a lado', function () {
    $user = User::factory()->create();
    $publicacao = Publicacao::factory()->create(['texto_completo' => 'Versão atual']);
    $alteracao = HistoricoAlteracao::create([
        'publicacao_id' => $publicacao->id,
        'versao_anterior_texto' => 'Versão inicial',
        'versao_nova_texto' => 'Versão intermédia',
        'data_alteracao' => '2024-05-01',
        'hash_commit' => 'abc123',
    ]);

    $response = $this->actingAs($user)->get(route('legislacao.comparar', [
        'publicacao' => $publicacao,
        'de' => 'inicial',
        'para' => 'atual',
    ]));

    $response->assertOk();
    $response->assertInertia(fn ($page) => $page
        ->component('Legislacao/Comparar')
        ->where('de.texto', 'Versão inicial')
        ->where('para.texto', 'Versão atual')
    );
});

test('pesquisa híbrida encontra leis semanticamente parecidas mesmo sem correspondência de texto', function () {
    $vetor = vetorLegislacao(0);
    Http::fake(['*/embed' => Http::response(['embedding' => $vetor], 200)]);

    $user = User::factory()->create();
    $semanticamenteParecida = Publicacao::factory()->create([
        'titulo' => 'Regime da mobilidade elétrica urbana',
        'embedding' => $vetor,
    ]);
    Publicacao::factory()->create(['titulo' => 'Assunto completamente diferente', 'embedding' => vetorLegislacao(500)]);

    // O termo pesquisado não aparece literalmente no título nenhum — só a
    // pesquisa semântica pode encontrar isto.
    $response = $this->actingAs($user)->get(route('legislacao.index', ['q' => 'carros elétricos']));

    $response->assertOk();
    $response->assertInertia(fn ($page) => $page
        ->component('Legislacao/Index')
        ->has('publicacoes.data', 1)
        ->where('publicacoes.data.0.id', $semanticamenteParecida->id)
    );
});

test('pesquisa continua a funcionar por texto quando o microserviço de embeddings está em baixo', function () {
    Http::fake(['*/embed' => Http::response(null, 500)]);

    $user = User::factory()->create();
    Publicacao::factory()->create(['titulo' => 'Lei sobre TVDE em Portugal']);

    $response = $this->actingAs($user)->get(route('legislacao.index', ['q' => 'TVDE']));

    $response->assertOk();
    $response->assertInertia(fn ($page) => $page->has('publicacoes.data', 1));
});

test('a página de uma lei mostra leis parecidas por embedding', function () {
    $vetor = vetorLegislacao(0);
    $user = User::factory()->create();
    $publicacao = Publicacao::factory()->create(['embedding' => $vetor]);
    $parecida = Publicacao::factory()->create(['titulo' => 'Lei muito parecida', 'embedding' => $vetor]);
    Publicacao::factory()->create(['titulo' => 'Lei sem relação nenhuma', 'embedding' => vetorLegislacao(600)]);

    $response = $this->actingAs($user)->get(route('legislacao.show', $publicacao));

    $response->assertOk();
    $response->assertInertia(function ($page) use ($parecida) {
        $page->component('Legislacao/Show')->has('leisParecidas', 1);
        expect($page->toArray()['props']['leisParecidas'][0]['id'])->toBe($parecida->id);
    });
});

test('sem alterações nem citações, temGrafo é falso', function () {
    $user = User::factory()->create();
    $publicacao = Publicacao::factory()->create();

    $response = $this->actingAs($user)->get(route('legislacao.show', $publicacao));

    $response->assertInertia(fn ($page) => $page->where('temGrafo', false));
});

test('o grafo de citações mostra o que esta lei alterou e por quem foi alterada', function () {
    $user = User::factory()->create();
    $original = Publicacao::factory()->create(['eli_id' => 'DRE-L-1-2000', 'titulo' => 'Lei original']);
    $alteradora = Publicacao::factory()->create(['eli_id' => 'DRE-L-2-2010', 'titulo' => 'Lei que altera a original']);
    $alteradaPelaOriginal = Publicacao::factory()->create(['eli_id' => 'DRE-L-3-1990', 'titulo' => 'Lei alterada pela original']);

    // A original foi alterada pela "alteradora".
    HistoricoAlteracao::create([
        'publicacao_id' => $original->id,
        'versao_anterior_texto' => 'antes',
        'versao_nova_texto' => 'depois',
        'data_alteracao' => '2010-01-01',
        'diploma_alterador_eli_id' => $alteradora->eli_id,
        'hash_commit' => 'a1',
    ]);
    // A própria original alterou uma terceira lei.
    HistoricoAlteracao::create([
        'publicacao_id' => $alteradaPelaOriginal->id,
        'versao_anterior_texto' => 'antes',
        'versao_nova_texto' => 'depois',
        'data_alteracao' => '2000-01-01',
        'diploma_alterador_eli_id' => $original->eli_id,
        'hash_commit' => 'a2',
    ]);

    $response = $this->actingAs($user)->get(route('legislacao.grafo', $original));

    $response->assertOk();
    $response->assertInertia(fn ($page) => $page
        ->component('Legislacao/Grafo')
        ->has('alteradaPor', 1)
        ->where('alteradaPor.0.id', $alteradora->id)
        ->has('alterou', 1)
        ->where('alterou.0.id', $alteradaPelaOriginal->id)
    );
});

test('exporta várias leis de uma pesquisa num único PDF', function () {
    $user = User::factory()->create();
    Publicacao::factory()->count(3)->create(['titulo' => 'Lei sobre pescas marítimas']);

    $response = $this->actingAs($user)->get(route('legislacao.exportar-tema-pdf', ['q' => 'pescas']));

    $response->assertOk();
    $response->assertHeader('content-type', 'application/pdf');
});

test('exportação de tema em PDF trunca leis com texto muito grande em vez de estourar o tempo de execução', function () {
    // Bug real encontrado em produção: um pedido sem filtros apanhava, às
    // vezes, uma lei com texto_completo de mais de 2MB (ex.: um código
    // grande) e o dompdf estourava o limite de 30s do PHP a renderizá-la
    // por inteiro. Este teste garante que o corpo de cada lei é limitado
    // e não faz o pedido demorar um tempo não razoável.
    $user = User::factory()->create();
    Publicacao::factory()->create([
        'titulo' => 'Código gigante de teste',
        'texto_completo' => str_repeat('Artigo de teste. ', 500_000), // ~8,5MB
    ]);

    $inicio = microtime(true);
    $response = $this->actingAs($user)->get(route('legislacao.exportar-tema-pdf', []));
    $duracao = microtime(true) - $inicio;

    $response->assertOk();
    $response->assertHeader('content-type', 'application/pdf');
    expect($duracao)->toBeLessThan(25.0);
});
