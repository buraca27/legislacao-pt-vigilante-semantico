<?php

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
