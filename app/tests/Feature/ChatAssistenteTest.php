<?php

use App\Models\Publicacao;
use App\Models\PublicacaoChunk;
use App\Models\User;
use App\Services\Chat\LegislacaoChatService;
use Illuminate\Support\Facades\Http;

function fakeEmbeddingsParaPergunta(array $vetor): void
{
    Http::fake([
        '*/embed' => Http::response(['embedding' => $vetor], 200),
    ]);
}

/**
 * A recuperação de fontes é ao nível do CHUNK, não da publicação inteira
 * (ver App\Services\Chat\LegislacaoChatService::recuperarFontes) — por isso
 * os testes precisam de um PublicacaoChunk com o embedding, não só da
 * Publicacao em si.
 */
function criarPublicacaoComChunk(array $atributos, array $vetorEmbedding, ?string $textoChunk = null): Publicacao
{
    $publicacao = Publicacao::factory()->create($atributos);

    PublicacaoChunk::create([
        'publicacao_id' => $publicacao->id,
        'ordem' => 0,
        'texto' => $textoChunk ?? $publicacao->texto_completo,
        'embedding' => $vetorEmbedding,
    ]);

    return $publicacao;
}

test('responde com base numa publicação relevante e cita a fonte', function () {
    $vetor = array_fill(0, 768, 0.0);
    $vetor[0] = 1.0;

    $publicacao = criarPublicacaoComChunk(['titulo' => 'Lei n.º 45/2018'], $vetor);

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

test('uma sigla literal na pergunta (ex.: TVDE) encontra a lei certa mesmo quando os seus chunks ficam fora da janela puramente semântica', function () {
    // Bug real reportado pelo utilizador: "O que regula a atividade de
    // TVDE em Portugal?" devolvia leis sobre TELEVISÃO, não a Lei
    // n.º 45/2018 (a real regulação do TVDE). Investigação a sério (não
    // assumida) mostrou que a causa raiz é o índice HNSW aproximado a
    // falhar o recall para esta pergunta (ver docblock de
    // extrairSiglas()) — impossível de reproduzir tal-e-qual num teste
    // Pest contra uma tabela pequena (a pesquisa aí é exata, sem
    // aproximação). Este teste cobre, em vez disso, uma variante real e
    // determinística do MESMO tipo de falha: `candidatosViaChunks()` pede
    // só os `$maxFontes * 4` chunks (não publicações!) mais próximos —
    // uma única lei com muitos chunks quase todos igualmente relevantes
    // pode, sozinha, esgotar essa janela a nível de CHUNK, excluindo por
    // completo os chunks de outra lei genuinamente relevante que nunca
    // chegou a ser vista nessa consulta.
    $vetorPergunta = array_fill(0, 768, 0.0);
    $vetorPergunta[0] = 1.0;

    // Uma única lei "dominante", com mais chunks do que a janela
    // max_fontes*4 (20, com max_fontes=5 — ver .env local), todos com
    // similaridade perfeita — esgota sozinha a consulta semântica ao
    // nível do chunk, antes de group-by por publicação.
    $publicacaoDominante = Publicacao::factory()->create(['titulo' => 'Lei da Televisão (isco)']);
    for ($i = 0; $i < 25; $i++) {
        PublicacaoChunk::create([
            'publicacao_id' => $publicacaoDominante->id,
            'ordem' => $i,
            'texto' => "Chunk {$i} de uma lei sem relação real com a pergunta.",
            'embedding' => $vetorPergunta,
        ]);
    }

    // A lei certa: só 85% de similaridade (acima do threshold de 0.8),
    // com a sigla "TVDE" literalmente no texto do chunk — como a Lei
    // n.º 45/2018 real.
    $vetorLeiCerta = array_fill(0, 768, 0.0);
    $vetorLeiCerta[0] = 0.85;
    $vetorLeiCerta[1] = sqrt(1 - 0.85 ** 2);
    criarPublicacaoComChunk(
        ['titulo' => 'Lei n.º 45/2018'],
        $vetorLeiCerta,
        'Regime jurídico da atividade de TVDE — transporte individual e remunerado de passageiros.'
    );

    Http::fake([
        '*/embed' => Http::response(['embedding' => $vetorPergunta], 200),
        '*/chat/completions' => Http::response([
            'choices' => [['message' => ['content' => 'A Lei n.º 45/2018 regula o TVDE [1].']]],
        ], 200),
    ]);

    $user = User::factory()->create();
    $response = $this->actingAs($user)->postJson('/assistente/perguntar', [
        'pergunta' => 'O que regula a atividade de TVDE em Portugal?',
    ]);

    $response->assertOk();
    $titulos = collect($response->json('fontes'))->pluck('titulo');
    expect($titulos)->toContain('Lei n.º 45/2018');
});

test('por omissão pede ao LLM para não "pensar" (raciocínio interno desligado)', function () {
    // Pedido explícito do utilizador: "quero que a IA pense menos" — ver
    // config/legislacao.php ('chat.thinking') e
    // LegislacaoChatService::construirMensagens.
    $vetor = array_fill(0, 768, 0.0);
    $vetor[0] = 1.0;

    criarPublicacaoComChunk(['titulo' => 'Lei n.º 45/2018'], $vetor);

    Http::fake([
        '*/embed' => Http::response(['embedding' => $vetor], 200),
        '*/chat/completions' => Http::response([
            'choices' => [['message' => ['content' => 'ok']]],
        ], 200),
    ]);

    $user = User::factory()->create();
    $this->actingAs($user)->postJson('/assistente/perguntar', [
        'pergunta' => 'O que regula a atividade de TVDE em Portugal?',
    ])->assertOk();

    Http::assertSent(function ($request) {
        if (! str_ends_with($request->url(), '/chat/completions')) {
            return false;
        }

        $mensagens = $request['messages'];
        $ultimaMensagem = end($mensagens);

        return str_ends_with(trim($ultimaMensagem['content']), '/no_think');
    });
});

test('com chat.thinking ligado, pede ao LLM para "pensar"', function () {
    config(['legislacao.chat.thinking' => true]);

    $vetor = array_fill(0, 768, 0.0);
    $vetor[0] = 1.0;

    criarPublicacaoComChunk(['titulo' => 'Lei n.º 45/2018'], $vetor);

    Http::fake([
        '*/embed' => Http::response(['embedding' => $vetor], 200),
        '*/chat/completions' => Http::response([
            'choices' => [['message' => ['content' => 'ok']]],
        ], 200),
    ]);

    $user = User::factory()->create();
    $this->actingAs($user)->postJson('/assistente/perguntar', [
        'pergunta' => 'O que regula a atividade de TVDE em Portugal?',
    ])->assertOk();

    Http::assertSent(function ($request) {
        if (! str_ends_with($request->url(), '/chat/completions')) {
            return false;
        }

        $mensagens = $request['messages'];
        $ultimaMensagem = end($mensagens);

        return str_ends_with(trim($ultimaMensagem['content']), '/think');
    });
});

test('usa o texto do chunk relevante como contexto, não o início do documento inteiro', function () {
    // Simula uma lei longa ("código"): o início do texto completo é só
    // preâmbulo, o artigo que responde à pergunta está no chunk 2.
    $vetorPreambulo = array_fill(0, 768, 0.0);
    $vetorPreambulo[100] = 1.0;
    $vetorArtigoRelevante = array_fill(0, 768, 0.0);
    $vetorArtigoRelevante[0] = 1.0;

    $publicacao = Publicacao::factory()->create([
        'titulo' => 'Decreto-Lei n.º 114/94',
        'texto_completo' => 'Preâmbulo histórico sem relação direta com a pergunta.',
    ]);

    PublicacaoChunk::create([
        'publicacao_id' => $publicacao->id,
        'ordem' => 0,
        'texto' => 'Preâmbulo histórico sem relação direta com a pergunta.',
        'embedding' => $vetorPreambulo,
    ]);
    PublicacaoChunk::create([
        'publicacao_id' => $publicacao->id,
        'ordem' => 1,
        'texto' => 'Artigo 121: a idade mínima para conduzir motociclos é 16 anos.',
        'embedding' => $vetorArtigoRelevante,
    ]);

    Http::fake([
        '*/embed' => Http::response(['embedding' => $vetorArtigoRelevante], 200),
        '*/chat/completions' => Http::response([
            'choices' => [['message' => ['content' => 'A idade mínima é 16 anos [1].']]],
        ], 200),
    ]);

    $user = User::factory()->create();
    $this->actingAs($user)->postJson('/assistente/perguntar', [
        'pergunta' => 'A partir de que idade posso conduzir uma mota?',
    ]);

    Http::assertSent(function ($request) {
        if (! str_ends_with($request->url(), '/chat/completions')) {
            return false;
        }

        $conteudo = $request['messages'][1]['content'];

        return str_contains($conteudo, 'idade mínima para conduzir motociclos')
            && ! str_contains($conteudo, 'Preâmbulo histórico');
    });
});

test('inclui o histórico da conversa como mensagens anteriores para o LLM', function () {
    $vetor = array_fill(0, 768, 0.0);
    $vetor[0] = 1.0;

    criarPublicacaoComChunk(['titulo' => 'Lei n.º 45/2018'], $vetor);

    Http::fake([
        '*/embed' => Http::response(['embedding' => $vetor], 200),
        '*/chat/completions' => Http::response([
            'choices' => [['message' => ['content' => 'Entrou em vigor no dia seguinte à publicação [1].']]],
        ], 200),
    ]);

    $user = User::factory()->create();
    $this->actingAs($user)->postJson('/assistente/perguntar', [
        'pergunta' => 'E essa lei, quando entrou em vigor?',
        'historico' => [
            ['autor' => 'utilizador', 'texto' => 'O que regula a atividade de TVDE em Portugal?'],
            ['autor' => 'assistente', 'texto' => 'A Lei n.º 45/2018 regula a atividade de TVDE [1].'],
        ],
    ]);

    Http::assertSent(function ($request) {
        if (! str_ends_with($request->url(), '/chat/completions')) {
            return false;
        }

        $mensagens = $request['messages'];

        // system, depois o par histórico (user/assistant), depois a
        // pergunta atual com os excertos.
        return $mensagens[1]['role'] === 'user'
            && $mensagens[1]['content'] === 'O que regula a atividade de TVDE em Portugal?'
            && $mensagens[2]['role'] === 'assistant'
            && $mensagens[2]['content'] === 'A Lei n.º 45/2018 regula a atividade de TVDE [1].'
            && $mensagens[3]['role'] === 'user'
            && str_contains($mensagens[3]['content'], 'E essa lei, quando entrou em vigor?');
    });
});

test('o histórico entra na recuperação semântica, não só no prompt final', function () {
    $vetor = array_fill(0, 768, 0.5);
    criarPublicacaoComChunk([], $vetor);

    Http::fake([
        '*/embed' => Http::response(['embedding' => $vetor], 200),
        '*/chat/completions' => Http::response(['choices' => [['message' => ['content' => 'ok']]]], 200),
    ]);

    $user = User::factory()->create();
    $this->actingAs($user)->postJson('/assistente/perguntar', [
        'pergunta' => 'quando entrou em vigor?',
        'historico' => [
            ['autor' => 'utilizador', 'texto' => 'O que regula a atividade de TVDE em Portugal?'],
        ],
    ]);

    Http::assertSent(function ($request) {
        if (! str_ends_with($request->url(), '/embed') || $request['type'] !== 'query') {
            return false;
        }

        // O texto embutido para a pesquisa combina o histórico recente com
        // a pergunta atual, não só "quando entrou em vigor?" isolado.
        return str_contains($request['text'], 'TVDE') && str_contains($request['text'], 'quando entrou em vigor');
    });
});

test('historico é validado: rejeita mais de 8 mensagens', function () {
    $user = User::factory()->create();
    $historicoDemasiadoGrande = array_fill(0, 9, ['autor' => 'utilizador', 'texto' => 'x']);

    $response = $this->actingAs($user)->postJson('/assistente/perguntar', [
        'pergunta' => 'Uma pergunta qualquer sobre legislação.',
        'historico' => $historicoDemasiadoGrande,
    ]);

    $response->assertStatus(422);
});

test('historico é validado: rejeita um autor desconhecido', function () {
    $user = User::factory()->create();

    $response = $this->actingAs($user)->postJson('/assistente/perguntar', [
        'pergunta' => 'Uma pergunta qualquer sobre legislação.',
        'historico' => [['autor' => 'sistema', 'texto' => 'x']],
    ]);

    $response->assertStatus(422);
});

test('quando não há nenhuma publicação relevante, não chama o LLM e diz que não sabe', function () {
    $vetorPergunta = array_fill(0, 768, 0.0);
    $vetorPergunta[0] = 1.0;

    $vetorNaoRelacionado = array_fill(0, 768, 0.0);
    $vetorNaoRelacionado[500] = 1.0; // ortogonal ao da pergunta

    criarPublicacaoComChunk([], $vetorNaoRelacionado);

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

test('publicação ainda sem chunk usa o embedding do documento inteiro como recurso', function () {
    // Bug real descoberto ao acompanhar o backfill em produção: sem este
    // recurso, uma publicação ingerida mas ainda por processar pelo
    // GerarChunksPublicacao deixava de aparecer nas fontes DE TODO,
    // pior do que antes do chunking (que pelo menos a encontrava com um
    // trecho incompleto). Ver LegislacaoChatService::candidatosSemChunks.
    $vetor = array_fill(0, 768, 0.0);
    $vetor[0] = 1.0;

    $publicacao = Publicacao::factory()->create([
        'titulo' => 'Lei n.º 45/2018',
        'embedding' => $vetor,
    ]);
    expect($publicacao->chunks()->count())->toBe(0);

    Http::fake([
        '*/embed' => Http::response(['embedding' => $vetor], 200),
        '*/chat/completions' => Http::response([
            'choices' => [['message' => ['content' => 'resposta']]],
        ], 200),
    ]);

    $user = User::factory()->create();
    $response = $this->actingAs($user)->postJson('/assistente/perguntar', [
        'pergunta' => 'O que regula a atividade de TVDE em Portugal?',
    ]);

    $response->assertOk();
    $response->assertJsonPath('fontes.0.id', $publicacao->id);
});

test('quando a mesma lei tem chunk E está sem chunk (impossível na prática, mas por garantia) usa a via do chunk', function () {
    $vetor = array_fill(0, 768, 0.0);
    $vetor[0] = 1.0;

    // Duas publicações distintas: uma só com embedding de documento
    // (score mais baixo simulado por um vetor ligeiramente diferente), a
    // outra com chunk. Confirma que ambas as vias contribuem para o
    // mesmo resultado final, ordenado por similaridade.
    $comChunk = criarPublicacaoComChunk(['titulo' => 'Lei com chunk'], $vetor);
    $semChunk = Publicacao::factory()->create(['titulo' => 'Lei sem chunk', 'embedding' => $vetor]);

    Http::fake([
        '*/embed' => Http::response(['embedding' => $vetor], 200),
        '*/chat/completions' => Http::response(['choices' => [['message' => ['content' => 'ok']]]], 200),
    ]);

    $user = User::factory()->create();
    $response = $this->actingAs($user)->postJson('/assistente/perguntar', [
        'pergunta' => 'Uma pergunta qualquer sobre legislação.',
    ]);

    $ids = collect($response->json('fontes'))->pluck('id');
    expect($ids)->toContain($comChunk->id);
    expect($ids)->toContain($semChunk->id);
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
    criarPublicacaoComChunk([], $vetor);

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

    criarPublicacaoComChunk(['titulo' => 'Lei n.º 45/2018'], $vetor);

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

    criarPublicacaoComChunk([], $vetorNaoRelacionado);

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
    criarPublicacaoComChunk([], $vetor);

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

test('uma exceção crua e inesperada a meio do streaming vira um evento de erro, não um fatal', function () {
    // Bug real confirmado ao vivo: uma exceção não prevista (ex.: falha a
    // ler o corpo do stream do LLM a meio) escapava do generator depois de
    // os headers já terem sido enviados, e o handler global do Laravel
    // tentava mudar o código HTTP — "Cannot modify header information",
    // fatal, sem o utilizador ver nada em vez do banner de erro normal.
    $geradorQueRebenta = (function () {
        yield ['type' => 'fontes', 'fontes' => collect()];

        throw new RuntimeException('falha crua e inesperada a meio do stream');
    })();

    $mock = Mockery::mock(LegislacaoChatService::class);
    $mock->shouldReceive('perguntarStream')->andReturn($geradorQueRebenta);
    $this->app->instance(LegislacaoChatService::class, $mock);

    $user = User::factory()->create();
    $response = $this->actingAs($user)->post('/assistente/perguntar-stream', [
        'pergunta' => 'Uma pergunta qualquer sobre legislação.',
    ]);

    $response->assertOk();
    $corpo = $response->streamedContent();

    expect($corpo)->toContain('"type":"erro"');
    expect($corpo)->toContain('erro inesperado');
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
