<?php

use App\Models\Publicacao;
use App\Models\PublicacaoChunk;
use App\Models\User;
use Illuminate\Support\Facades\Http;

test('a página de estado é acessível sem autenticação', function () {
    $response = $this->get(route('estado.index'));

    $response->assertOk();
    $response->assertInertia(fn ($page) => $page->component('Estado/Index'));
});

test('a página de estado mostra contagens reais', function () {
    Http::fake(['*/health' => Http::response(['model_loaded' => true], 200)]);

    User::factory()->count(2)->create();
    $publicacao = Publicacao::factory()->create(['embedding' => array_fill(0, 768, 0.1)]);
    PublicacaoChunk::create([
        'publicacao_id' => $publicacao->id,
        'ordem' => 0,
        'texto' => 'chunk de teste',
        'embedding' => array_fill(0, 768, 0.1),
    ]);

    $response = $this->get(route('estado.index'));

    $response->assertOk();
    $response->assertInertia(fn ($page) => $page
        ->component('Estado/Index')
        ->where('totalPublicacoes', 1)
        ->where('totalComEmbedding', 1)
        ->where('totalChunks', 1)
        ->where('totalUtilizadores', 2)
        ->where('embeddingsServiceOk', true)
    );
});

test('a página de estado assinala o microserviço como indisponível sem esconder o resto', function () {
    Http::fake(['*/health' => Http::response(null, 500)]);

    $response = $this->get(route('estado.index'));

    $response->assertOk();
    $response->assertInertia(fn ($page) => $page->where('embeddingsServiceOk', false));
});

test('a página de estado não expõe dados pessoais de utilizadores', function () {
    $user = User::factory()->create(['email' => 'privado@example.com']);

    $response = $this->get(route('estado.index'));

    $response->assertOk();
    $response->assertDontSee('privado@example.com');
});
