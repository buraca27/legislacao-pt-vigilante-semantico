<?php

use App\Models\PerfilInteresse;
use App\Models\User;
use Illuminate\Support\Facades\Http;

function fakeEmbeddingService(): void
{
    Http::fake([
        '*/embed' => Http::response([
            'embedding' => array_fill(0, 768, 0.05),
            'dimensions' => 768,
            'model' => 'intfloat/multilingual-e5-base',
        ], 200),
    ]);
}

test('utilizador autenticado consegue criar um perfil de interesse com embedding', function () {
    fakeEmbeddingService();
    $user = User::factory()->create();

    $response = $this->actingAs($user)->post('/perfis-interesse', [
        'nome_perfil' => 'TVDE',
        'descricao_texto' => 'Regulação da atividade de transporte individual remunerado de passageiros em veículos descaracterizados.',
        'threshold_similaridade' => 0.8,
    ]);

    $response->assertRedirect(route('perfis-interesse.index'));

    $perfil = PerfilInteresse::where('user_id', $user->id)->first();
    expect($perfil)->not->toBeNull();
    expect($perfil->nome_perfil)->toBe('TVDE');
    expect($perfil->threshold_similaridade)->toBe(0.8);
    expect($perfil->ativo)->toBeTrue();
    expect($perfil->embedding->toArray())->toHaveCount(768);

    Http::assertSent(fn ($request) => $request['type'] === 'query');
});

test('um utilizador pode ter vários perfis ativos em simultâneo', function () {
    fakeEmbeddingService();
    $user = User::factory()->create();

    $this->actingAs($user)->post('/perfis-interesse', [
        'nome_perfil' => 'Trabalho',
        'descricao_texto' => 'Alterações ao Código do Trabalho e legislação laboral em geral.',
    ]);
    $this->actingAs($user)->post('/perfis-interesse', [
        'nome_perfil' => 'TVDE',
        'descricao_texto' => 'Regulação da atividade de TVDE e transporte de passageiros.',
    ]);

    expect(PerfilInteresse::where('user_id', $user->id)->where('ativo', true)->count())->toBe(2);
});

test('descrição vazia ou demasiado curta é rejeitada e nenhum perfil é criado', function () {
    fakeEmbeddingService();
    $user = User::factory()->create();

    $response = $this->actingAs($user)->post('/perfis-interesse', [
        'nome_perfil' => 'Teste',
        'descricao_texto' => 'curta',
    ]);

    $response->assertSessionHasErrors('descricao_texto');
    expect(PerfilInteresse::count())->toBe(0);
    Http::assertNothingSent();
});

test('se o microserviço de embeddings falhar, o perfil não é criado', function () {
    Http::fake(['*/embed' => Http::response(null, 503)]);
    $user = User::factory()->create();

    $response = $this->actingAs($user)->post('/perfis-interesse', [
        'nome_perfil' => 'TVDE',
        'descricao_texto' => 'Regulação da atividade de TVDE e transporte de passageiros.',
    ]);

    $response->assertSessionHasErrors('descricao_texto');
    expect(PerfilInteresse::count())->toBe(0);
});

test('editar a descrição regenera o embedding', function () {
    fakeEmbeddingService();
    $user = User::factory()->create();
    $perfil = PerfilInteresse::factory()->for($user)->create([
        'descricao_texto' => 'Texto original sobre TVDE.',
        'embedding' => array_fill(0, 768, 0.1),
    ]);

    $this->actingAs($user)->put("/perfis-interesse/{$perfil->id}", [
        'nome_perfil' => $perfil->nome_perfil,
        'descricao_texto' => 'Texto atualizado sobre TVDE e plataformas eletrónicas.',
        'threshold_similaridade' => $perfil->threshold_similaridade,
        'ativo' => true,
    ]);

    Http::assertSentCount(1);
    expect($perfil->fresh()->descricao_texto)->toBe('Texto atualizado sobre TVDE e plataformas eletrónicas.');
});

test('editar sem mudar a descrição não chama o microserviço de embeddings outra vez', function () {
    fakeEmbeddingService();
    $user = User::factory()->create();
    $perfil = PerfilInteresse::factory()->for($user)->create([
        'descricao_texto' => 'Texto que não muda.',
        'embedding' => array_fill(0, 768, 0.1),
    ]);

    $this->actingAs($user)->put("/perfis-interesse/{$perfil->id}", [
        'nome_perfil' => 'Nome novo',
        'descricao_texto' => 'Texto que não muda.',
        'threshold_similaridade' => 0.9,
        'ativo' => false,
    ]);

    Http::assertNothingSent();
    $perfil->refresh();
    expect($perfil->nome_perfil)->toBe('Nome novo');
    expect($perfil->ativo)->toBeFalse();
    expect($perfil->threshold_similaridade)->toBe(0.9);
});

test('um utilizador não pode editar o perfil de outro utilizador', function () {
    fakeEmbeddingService();
    $dono = User::factory()->create();
    $outro = User::factory()->create();
    $perfil = PerfilInteresse::factory()->for($dono)->create();

    $response = $this->actingAs($outro)->put("/perfis-interesse/{$perfil->id}", [
        'nome_perfil' => 'Hackeado',
        'descricao_texto' => 'Tentativa de editar perfil alheio.',
        'ativo' => true,
    ]);

    $response->assertForbidden();
    expect($perfil->fresh()->nome_perfil)->not->toBe('Hackeado');
});

test('um utilizador não pode apagar o perfil de outro utilizador', function () {
    $dono = User::factory()->create();
    $outro = User::factory()->create();
    $perfil = PerfilInteresse::factory()->for($dono)->create();

    $response = $this->actingAs($outro)->delete("/perfis-interesse/{$perfil->id}");

    $response->assertForbidden();
    expect(PerfilInteresse::find($perfil->id))->not->toBeNull();
});
