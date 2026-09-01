<?php

use App\Exceptions\EmbeddingsServiceException;
use App\Jobs\GerarEmbeddingPublicacao;
use App\Models\Publicacao;
use App\Services\Embeddings\EmbeddingsClient;
use App\Services\MetricasRecorder;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

function criarPublicacaoPendente(array $overrides = []): Publicacao
{
    return Publicacao::create(array_merge([
        'eli_id' => 'DRE-DL-1-2024',
        'tipo' => 'decreto-lei',
        'serie' => 'I',
        'data_publicacao' => '2024-01-01',
        'titulo' => 'Decreto-Lei n.º 1/2024',
        'texto_completo' => 'Texto de teste para geração de embedding.',
        'processado_em' => null,
        'tentativas_embedding' => 0,
    ], $overrides));
}

test('gera e guarda o embedding quando o microserviço responde com sucesso', function () {
    $vetor = array_fill(0, 768, 0.01);

    Http::fake([
        '*/embed' => Http::response([
            'embedding' => $vetor,
            'dimensions' => 768,
            'model' => 'intfloat/multilingual-e5-base',
        ], 200),
    ]);

    $publicacao = criarPublicacaoPendente();

    (new GerarEmbeddingPublicacao($publicacao->id))->handle(
        app(EmbeddingsClient::class),
        app(MetricasRecorder::class),
    );

    $publicacao->refresh();

    expect($publicacao->processado_em)->not->toBeNull();
    expect($publicacao->erro_processamento)->toBeNull();
    expect($publicacao->embedding->toArray())->toHaveCount(768);

    Http::assertSent(function ($request) {
        return str_ends_with($request->url(), '/embed')
            && $request['type'] === 'passage';
    });
});

test('microserviço indisponível marca a publicação para retry sem a perder', function () {
    Http::fake([
        '*/embed' => Http::response(null, 503),
    ]);

    $publicacao = criarPublicacaoPendente();

    expect(fn () => (new GerarEmbeddingPublicacao($publicacao->id))->handle(
        app(EmbeddingsClient::class),
        app(MetricasRecorder::class),
    ))->toThrow(EmbeddingsServiceException::class);

    $publicacao->refresh();

    // Continua "pendente", não foi apagada nem marcada como processada —
    // é isto que a torna candidata a retry em vez de dados perdidos.
    expect($publicacao->processado_em)->toBeNull();
    expect($publicacao->erro_processamento)->not->toBeNull();
    expect($publicacao->tentativas_embedding)->toBe(1);
    expect(Publicacao::find($publicacao->id))->not->toBeNull();
});

test('falha de rede (timeout/indisponibilidade) também é tratada sem perder a publicação', function () {
    Http::fake(function () {
        throw new ConnectionException('Connection refused');
    });

    $publicacao = criarPublicacaoPendente();

    expect(fn () => (new GerarEmbeddingPublicacao($publicacao->id))->handle(
        app(EmbeddingsClient::class),
        app(MetricasRecorder::class),
    ))->toThrow(EmbeddingsServiceException::class);

    $publicacao->refresh();
    expect($publicacao->processado_em)->toBeNull();
    expect($publicacao->tentativas_embedding)->toBe(1);
});

test('resposta malformada do microserviço é tratada como falha, não como sucesso silencioso', function () {
    Http::fake([
        '*/embed' => Http::response(['isto' => 'não tem o campo embedding'], 200),
    ]);

    $publicacao = criarPublicacaoPendente();

    expect(fn () => (new GerarEmbeddingPublicacao($publicacao->id))->handle(
        app(EmbeddingsClient::class),
        app(MetricasRecorder::class),
    ))->toThrow(EmbeddingsServiceException::class);

    $publicacao->refresh();
    expect($publicacao->processado_em)->toBeNull();
});

test('publicação já processada não é reprocessada (job duplicado é inofensivo)', function () {
    Http::fake(['*/embed' => Http::response(['embedding' => array_fill(0, 768, 0.1)], 200)]);

    $publicacao = criarPublicacaoPendente([
        'processado_em' => now(),
        'embedding' => array_fill(0, 768, 0.5),
    ]);

    (new GerarEmbeddingPublicacao($publicacao->id))->handle(
        app(EmbeddingsClient::class),
        app(MetricasRecorder::class),
    );

    Http::assertNothingSent();
});

test('comando de sweep despacha apenas publicações pendentes abaixo do limite de tentativas', function () {
    Queue::fake();

    $pendenteNova = criarPublicacaoPendente(['eli_id' => 'A']);
    $pendenteComTentativas = criarPublicacaoPendente(['eli_id' => 'B', 'tentativas_embedding' => 10]);
    $jaProcessada = criarPublicacaoPendente(['eli_id' => 'C', 'processado_em' => now(), 'embedding' => array_fill(0, 768, 0.1)]);

    Artisan::call('legislacao:gerar-embeddings-pendentes', ['--max-tentativas' => 5]);

    Queue::assertPushed(GerarEmbeddingPublicacao::class, function ($job) use ($pendenteNova) {
        return $job->publicacaoId === $pendenteNova->id;
    });
    Queue::assertNotPushed(GerarEmbeddingPublicacao::class, function ($job) use ($pendenteComTentativas) {
        return $job->publicacaoId === $pendenteComTentativas->id;
    });
    Queue::assertNotPushed(GerarEmbeddingPublicacao::class, function ($job) use ($jaProcessada) {
        return $job->publicacaoId === $jaProcessada->id;
    });
});
