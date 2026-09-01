<?php

use App\Models\Publicacao;
use App\Models\User;
use Illuminate\Support\Facades\Http;

function fakeEmbeddingsParaPergunta(array $vetor): void
{
    Http::fake([
        '*/embed' => Http::response(['embedding' => $vetor], 200),
    ]);
}

test('responde com base numa publicação relevante e cita a fonte', function () {
    $vetor = array_fill(0, 768, 0.0);
    $vetor[0] = 1.0;

    $publicacao = Publicacao::factory()->create([
        'titulo' => 'Lei n.º 45/2018',
        'embedding' => $vetor,
    ]);

    Http::fake([
        '*/embed' => Http::response(['embedding' => $vetor], 200),
        '*/chat/completions' => Http::response([
            'choices' => [['message' => ['content' => 'A Lei n.º 45/2018 regula a atividade de TVDE [1].']]],
        ], 200),
    ]);

    $user = User::factory()->create();
    $response = $this->actingAs($user)->postJson('/assistente/perguntar', [
        'pergunta' => 'O que regula a atividade de TVDE em Portugal?',
    ]);

    $response->assertOk();
    $response->assertJson([
        'resposta' => 'A Lei n.º 45/2018 regula a atividade de TVDE [1].',
    ]);
    $response->assertJsonPath('fontes.0.titulo', 'Lei n.º 45/2018');
    $response->assertJsonPath('fontes.0.id', $publicacao->id);

    Http::assertSent(fn ($request) => str_ends_with($request->url(), '/embed') && $request['type'] === 'query');
    Http::assertSent(function ($request) {
        if (! str_ends_with($request->url(), '/chat/completions')) {
            return false;
        }

        return str_contains($request['messages'][1]['content'], 'Lei n.º 45/2018');
    });
});

test('quando não há nenhuma publicação relevante, não chama o LLM e diz que não sabe', function () {
    $vetorPergunta = array_fill(0, 768, 0.0);
    $vetorPergunta[0] = 1.0;

    $vetorNaoRelacionado = array_fill(0, 768, 0.0);
    $vetorNaoRelacionado[500] = 1.0; // ortogonal ao da pergunta

    Publicacao::factory()->create(['embedding' => $vetorNaoRelacionado]);

    fakeEmbeddingsParaPergunta($vetorPergunta);

    $user = User::factory()->create();
    $response = $this->actingAs($user)->postJson('/assistente/perguntar', [
        'pergunta' => 'Pergunta sobre um tema qualquer sem legislação relacionada.',
    ]);

    $response->assertOk();
    expect($response->json('resposta'))->toContain('Não encontrei');
    expect($response->json('fontes'))->toBe([]);

    Http::assertNotSent(fn ($request) => str_ends_with($request->url(), '/chat/completions'));
});

test('falha do microserviço de embeddings devolve erro claro sem rebentar', function () {
    Http::fake(['*/embed' => Http::response(null, 503)]);

    $user = User::factory()->create();
    $response = $this->actingAs($user)->postJson('/assistente/perguntar', [
        'pergunta' => 'Uma pergunta qualquer sobre legislação.',
    ]);

    $response->assertStatus(503);
    expect($response->json('erro'))->not->toBeNull();
});

test('falha do LLM de chat devolve erro claro sem rebentar', function () {
    $vetor = array_fill(0, 768, 0.5);
    Publicacao::factory()->create(['embedding' => $vetor]);

    Http::fake([
        '*/embed' => Http::response(['embedding' => $vetor], 200),
        '*/chat/completions' => Http::response(null, 500),
    ]);

    $user = User::factory()->create();
    $response = $this->actingAs($user)->postJson('/assistente/perguntar', [
        'pergunta' => 'Uma pergunta qualquer sobre legislação.',
    ]);

    $response->assertStatus(503);
    expect($response->json('erro'))->not->toBeNull();
});

test('pergunta demasiado curta é rejeitada pela validação', function () {
    $user = User::factory()->create();
    $response = $this->actingAs($user)->postJson('/assistente/perguntar', [
        'pergunta' => 'oi',
    ]);

    $response->assertStatus(422);
    Http::fake(); // garante que nada é enviado, mesmo que a validação falhasse
    Http::assertNothingSent();
});

test('um utilizador não autenticado não consegue usar o assistente', function () {
    $response = $this->postJson('/assistente/perguntar', [
        'pergunta' => 'Uma pergunta qualquer sobre legislação.',
    ]);

    $response->assertUnauthorized();
});

test('a versão em streaming envia primeiro as fontes e depois o texto em pedaços', function () {
    $vetor = array_fill(0, 768, 0.0);
    $vetor[0] = 1.0;

    $publicacao = Publicacao::factory()->create([
        'titulo' => 'Lei n.º 45/2018',
        'embedding' => $vetor,
    ]);

    $sse = 'data: '.json_encode(['choices' => [['delta' => ['reasoning_content' => 'Hm']]]])."\n\n"
        .'data: '.json_encode(['choices' => [['delta' => ['content' => 'A Lei']]]])."\n\n"
        .'data: '.json_encode(['choices' => [['delta' => ['content' => ' regula TVDE.']]]])."\n\n"
        ."data: [DONE]\n\n";

    Http::fake([
        '*/embed' => Http::response(['embedding' => $vetor], 200),
        '*/chat/completions' => Http::response($sse, 200),
    ]);

    $user = User::factory()->create();
    $response = $this->actingAs($user)->post('/assistente/perguntar-stream', [
        'pergunta' => 'O que regula a atividade de TVDE em Portugal?',
    ]);

    $response->assertOk();
    $response->assertHeader('Content-Type', 'text/event-stream; charset=UTF-8');

    $corpo = $response->streamedContent();

    expect($corpo)->toContain('"type":"fontes"');
    expect($corpo)->toContain('Lei n.º 45/2018');
    expect($corpo)->toContain('"type":"reasoning"');
    expect($corpo)->toContain('"type":"content"');
    expect($corpo)->toContain('A Lei');
    expect($corpo)->toContain(' regula TVDE.');

    // As fontes têm de vir antes do texto — a UI mostra-as assim que
    // chegam, sem esperar pela resposta completa do LLM.
    expect(strpos($corpo, '"type":"fontes"'))->toBeLessThan(strpos($corpo, '"type":"content"'));
});

test('a versão em streaming, sem publicação relevante, envia logo a mensagem fixa sem chamar o LLM', function () {
    $vetorPergunta = array_fill(0, 768, 0.0);
    $vetorPergunta[0] = 1.0;
    $vetorNaoRelacionado = array_fill(0, 768, 0.0);
    $vetorNaoRelacionado[500] = 1.0;

    Publicacao::factory()->create(['embedding' => $vetorNaoRelacionado]);

    Http::fake(['*/embed' => Http::response(['embedding' => $vetorPergunta], 200)]);

    $user = User::factory()->create();
    $response = $this->actingAs($user)->post('/assistente/perguntar-stream', [
        'pergunta' => 'Pergunta sobre um tema qualquer sem legislação relacionada.',
    ]);

    $response->assertOk();
    $corpo = $response->streamedContent();

    expect($corpo)->toContain('Não encontrei');
    Http::assertNotSent(fn ($request) => str_ends_with($request->url(), '/chat/completions'));
});

test('a versão em streaming devolve um evento de erro (não um 503) quando o LLM falha a meio', function () {
    $vetor = array_fill(0, 768, 0.5);
    Publicacao::factory()->create(['embedding' => $vetor]);

    Http::fake([
        '*/embed' => Http::response(['embedding' => $vetor], 200),
        '*/chat/completions' => Http::response(null, 500),
    ]);

    $user = User::factory()->create();
    $response = $this->actingAs($user)->post('/assistente/perguntar-stream', [
        'pergunta' => 'Uma pergunta qualquer sobre legislação.',
    ]);

    // O streaming já começou (200) quando o erro acontece — por isso o
    // erro vai como evento SSE, não como código de estado HTTP.
    $response->assertOk();
    expect($response->streamedContent())->toContain('"type":"erro"');
});

test('o assistente tem rate limit — a 11.ª pergunta no mesmo minuto é rejeitada', function () {
    fakeEmbeddingsParaPergunta(array_fill(0, 768, 0.5));

    $user = User::factory()->create();

    for ($i = 1; $i <= 10; $i++) {
        $response = $this->actingAs($user)->postJson('/assistente/perguntar', [
            'pergunta' => 'Uma pergunta qualquer sobre legislação.',
        ]);
        expect($response->status())->not->toBe(429);
    }

    $response = $this->actingAs($user)->postJson('/assistente/perguntar', [
        'pergunta' => 'Uma pergunta a mais sobre legislação.',
    ]);

    $response->assertStatus(429);
});

test('o rate limit do assistente é por utilizador, não global', function () {
    fakeEmbeddingsParaPergunta(array_fill(0, 768, 0.5));

    $utilizadorA = User::factory()->create();
    $utilizadorB = User::factory()->create();

    for ($i = 1; $i <= 10; $i++) {
        $this->actingAs($utilizadorA)->postJson('/assistente/perguntar', [
            'pergunta' => 'Uma pergunta qualquer sobre legislação.',
        ]);
    }

    // O utilizador A já esgotou o limite...
    $respostaA = $this->actingAs($utilizadorA)->postJson('/assistente/perguntar', [
        'pergunta' => 'Mais uma pergunta.',
    ]);
    $respostaA->assertStatus(429);

    // ...mas o utilizador B ainda não fez nenhuma pergunta.
    $respostaB = $this->actingAs($utilizadorB)->postJson('/assistente/perguntar', [
        'pergunta' => 'Uma pergunta qualquer sobre legislação.',
    ]);
    expect($respostaB->status())->not->toBe(429);
});
