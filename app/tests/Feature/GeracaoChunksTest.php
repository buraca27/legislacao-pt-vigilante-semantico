<?php

use App\Exceptions\EmbeddingsServiceException;
use App\Jobs\GerarChunksPublicacao;
use App\Models\Publicacao;
use App\Models\PublicacaoChunk;
use App\Services\Chunking\TextChunker;
use App\Services\Embeddings\EmbeddingsClient;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

function criarPublicacaoProcessada(array $overrides = []): Publicacao
{
    return Publicacao::factory()->create(array_merge([
        'processado_em' => now(),
    ], $overrides));
}

test('gera um chunk por parágrafo curto e guarda o embedding de cada um', function () {
    Http::fake([
        '*/embed' => Http::response(['embedding' => array_fill(0, 768, 0.01)], 200),
    ]);

    $publicacao = criarPublicacaoProcessada([
        'texto_completo' => "Artigo 1.º\n\nPrimeira disposição.\n\nArtigo 2.º\n\nSegunda disposição.",
    ]);

    (new GerarChunksPublicacao($publicacao->id))->handle(
        app(EmbeddingsClient::class),
        app(TextChunker::class),
    );

    $chunks = PublicacaoChunk::where('publicacao_id', $publicacao->id)->orderBy('ordem')->get();

    expect($chunks)->toHaveCount(1); // texto curto cabe tudo num só chunk
    expect($chunks[0]->embedding->toArray())->toHaveCount(768);

    Http::assertSent(fn ($request) => str_ends_with($request->url(), '/embed') && $request['type'] === 'passage');
});

test('lei longa fica em vários chunks, cada um com o seu próprio embedding', function () {
    Http::fake([
        '*/embed' => Http::response(['embedding' => array_fill(0, 768, 0.01)], 200),
    ]);

    $paragrafos = array_fill(0, 6, str_repeat('Texto de artigo longo. ', 150)); // ~3450 chars cada
    $publicacao = criarPublicacaoProcessada([
        'texto_completo' => implode("\n\n", $paragrafos),
    ]);

    (new GerarChunksPublicacao($publicacao->id))->handle(
        app(EmbeddingsClient::class),
        app(TextChunker::class),
    );

    $chunks = PublicacaoChunk::where('publicacao_id', $publicacao->id)->orderBy('ordem')->get();

    expect(count($chunks))->toBeGreaterThan(1);
    expect($chunks->pluck('ordem')->all())->toBe(range(0, count($chunks) - 1));
});

test('publicação já com chunks não é reprocessada (job duplicado é inofensivo)', function () {
    Http::fake(['*/embed' => Http::response(['embedding' => array_fill(0, 768, 0.01)], 200)]);

    $publicacao = criarPublicacaoProcessada();
    PublicacaoChunk::create([
        'publicacao_id' => $publicacao->id,
        'ordem' => 0,
        'texto' => 'já processado',
        'embedding' => array_fill(0, 768, 0.5),
    ]);

    (new GerarChunksPublicacao($publicacao->id))->handle(
        app(EmbeddingsClient::class),
        app(TextChunker::class),
    );

    Http::assertNothingSent();
    expect(PublicacaoChunk::where('publicacao_id', $publicacao->id)->count())->toBe(1);
});

test('falha do microserviço a meio não deixa chunks parciais para trás', function () {
    // Primeira chamada ok, segunda falha — sem transação, ficaria 1 chunk
    // órfão sem os restantes.
    Http::fakeSequence()
        ->push(['embedding' => array_fill(0, 768, 0.01)], 200)
        ->push(null, 503);

    $paragrafos = array_fill(0, 6, str_repeat('Texto de artigo longo. ', 150));
    $publicacao = criarPublicacaoProcessada([
        'texto_completo' => implode("\n\n", $paragrafos),
    ]);

    expect(fn () => (new GerarChunksPublicacao($publicacao->id))->handle(
        app(EmbeddingsClient::class),
        app(TextChunker::class),
    ))->toThrow(EmbeddingsServiceException::class);

    expect(PublicacaoChunk::where('publicacao_id', $publicacao->id)->count())->toBe(0);
});

test('publicação sem texto não gera chunks nem chama o microserviço', function () {
    Http::fake();

    $publicacao = criarPublicacaoProcessada(['texto_completo' => '   ']);

    (new GerarChunksPublicacao($publicacao->id))->handle(
        app(EmbeddingsClient::class),
        app(TextChunker::class),
    );

    Http::assertNothingSent();
    expect(PublicacaoChunk::where('publicacao_id', $publicacao->id)->count())->toBe(0);
});

test('comando de sweep despacha só publicações processadas sem nenhum chunk', function () {
    Queue::fake();

    $semChunks = criarPublicacaoProcessada(['eli_id' => 'A']);
    $comChunks = criarPublicacaoProcessada(['eli_id' => 'B']);
    PublicacaoChunk::create([
        'publicacao_id' => $comChunks->id,
        'ordem' => 0,
        'texto' => 'x',
        'embedding' => array_fill(0, 768, 0.1),
    ]);
    $aindaNaoProcessada = Publicacao::factory()->create(['eli_id' => 'C', 'processado_em' => null]);

    Artisan::call('legislacao:gerar-chunks-pendentes');

    Queue::assertPushed(GerarChunksPublicacao::class, fn ($job) => $job->publicacaoId === $semChunks->id);
    Queue::assertNotPushed(GerarChunksPublicacao::class, fn ($job) => $job->publicacaoId === $comChunks->id);
    Queue::assertNotPushed(GerarChunksPublicacao::class, fn ($job) => $job->publicacaoId === $aindaNaoProcessada->id);
});
