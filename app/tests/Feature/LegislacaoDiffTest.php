<?php

use App\Models\Favorito;
use App\Models\HistoricoAlteracao;
use App\Models\Publicacao;
use App\Models\User;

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
