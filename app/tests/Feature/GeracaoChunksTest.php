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

/**
 * O microserviço devolve um embedding por texto do lote — a fake precisa
 * de responder com o mesmo número de embeddings que texts recebidos, daí
 * ser uma closure e não uma resposta estática.
 */
function fakeEmbedBatch(): void
{
    Http::fake([
        '*/embed-batch' => fn ($request) => Http::response([
            'embeddings' => array_fill(0, count($request['texts']), array_fill(0, 768, 0.01)),
        ], 200),
    ]);
}

test('gera um chunk por parágrafo curto e guarda o embedding de cada um', function () {
    fakeEmbedBatch();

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

    Http::assertSent(fn ($request) => str_ends_with($request->url(), '/embed-batch') && $request['type'] === 'passage');
});

test('lei longa fica em vários chunks, todos pedidos num único lote', function () {
    fakeEmbedBatch();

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

    // Menos de 16 chunks (o tamanho do lote) -> um único pedido HTTP, não
    // um pedido por chunk. É este o ganho de performance do batch.
    Http::assertSentCount(1);
});

test('lei muito longa (mais de 16 chunks) é pedida em vários lotes', function () {
    fakeEmbedBatch();

    // 20 parágrafos que não cabem juntos no limite de 2500 chars do
    // TextChunker -> 20 chunks -> 2 lotes (16 + 4). Lote pequeno de
    // propósito (ver comentário em GerarChunksPublicacao::TAMANHO_LOTE) —
    // um lote de 64 textos grandes chegou a demorar 497s contra o
    // microserviço real quando vários workers processavam diplomas
    // gigantes ao mesmo tempo.
    $paragrafos = array_fill(0, 20, str_repeat('x', 2400));
    $publicacao = criarPublicacaoProcessada([
        'texto_completo' => implode("\n\n", $paragrafos),
    ]);

    (new GerarChunksPublicacao($publicacao->id))->handle(
        app(EmbeddingsClient::class),
        app(TextChunker::class),
    );

    $chunks = PublicacaoChunk::where('publicacao_id', $publicacao->id)->orderBy('ordem')->get();

    expect($chunks)->toHaveCount(20);
    expect($chunks->pluck('ordem')->all())->toBe(range(0, 19));
    Http::assertSentCount(2);
});

test('publicação já com chunks não é reprocessada (job duplicado é inofensivo)', function () {
    fakeEmbedBatch();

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

test('falha do microserviço a meio (no 2.º lote) não deixa chunks parciais para trás', function () {
    // Primeiro lote (16 chunks, o tamanho do lote) ok, segundo lote (4
    // chunks) falha — sem transação, ficariam 16 chunks órfãos sem os
    // restantes 4. fakeSequence() só aceita corpos estáticos (não uma
    // closure como Http::fake()), por isso o tamanho do 1.º lote está
    // fixo em 16 — tem de bater certo com GerarChunksPublicacao::TAMANHO_LOTE.
    Http::fakeSequence()
        ->push(['embeddings' => array_fill(0, 16, array_fill(0, 768, 0.01))], 200)
        ->push(null, 503);

    $paragrafos = array_fill(0, 20, str_repeat('x', 2400));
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

test('EmbeddingsClient::embedBatch rejeita resposta malformada (sem o campo embeddings)', function () {
    Http::fake(['*/embed-batch' => Http::response(['isto' => 'não tem o campo embeddings'], 200)]);

    expect(fn () => app(EmbeddingsClient::class)->embedBatch(['a', 'b'], 'passage'))
        ->toThrow(EmbeddingsServiceException::class);
});

test('EmbeddingsClient::embedBatch rejeita resposta com número de embeddings diferente do pedido', function () {
    Http::fake(['*/embed-batch' => Http::response([
        'embeddings' => [array_fill(0, 768, 0.1)], // só 1, para 2 textos pedidos
    ], 200)]);

    expect(fn () => app(EmbeddingsClient::class)->embedBatch(['a', 'b'], 'passage'))
        ->toThrow(EmbeddingsServiceException::class);
});

test('o job tem um timeout generoso, não o default de 60s do worker', function () {
    // Bug real: o default de 60s fazia as leis mais longas (que
    // legislacao:gerar-chunks-pendentes agora processa primeiro) falharem
    // por timeout antes de terminar todos os lotes — e mesmo 900s não
    // chegava para o diploma mais extremo do corpus real (3,3 milhões de
    // caracteres, ~1300 chunks).
    expect((new GerarChunksPublicacao(1))->timeout)->toBeGreaterThanOrEqual(1800);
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

test('comando de sweep prioriza as publicações mais longas primeiro', function () {
    fakeEmbedBatch();

    // Recurso via candidatosSemChunks já cobre leis curtas razoavelmente
    // bem — as longas ("códigos") é que o chunking veio corrigir a sério,
    // por isso são processadas primeiro (ver README).
    $curta = criarPublicacaoProcessada(['eli_id' => 'CURTA', 'texto_completo' => str_repeat('a', 100)]);
    $longa = criarPublicacaoProcessada(['eli_id' => 'LONGA', 'texto_completo' => str_repeat('a', 100000)]);
    $media = criarPublicacaoProcessada(['eli_id' => 'MEDIA', 'texto_completo' => str_repeat('a', 5000)]);

    Artisan::call('legislacao:gerar-chunks-pendentes', ['--limite' => 1]);

    // Com limite de 1, só a lei mais longa pode ter sido processada.
    expect(PublicacaoChunk::where('publicacao_id', $longa->id)->exists())->toBeTrue();
    expect(PublicacaoChunk::where('publicacao_id', $media->id)->exists())->toBeFalse();
    expect(PublicacaoChunk::where('publicacao_id', $curta->id)->exists())->toBeFalse();
});
