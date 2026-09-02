<?php

use App\Models\Conversa;
use App\Models\MensagemConversa;
use App\Models\Publicacao;
use App\Models\PublicacaoChunk;
use App\Models\User;
use Illuminate\Support\Facades\Http;

function criarPublicacaoComChunkParaHistorico(array $vetorEmbedding): Publicacao
{
    $publicacao = Publicacao::factory()->create(['titulo' => 'Lei n.º 45/2018']);

    PublicacaoChunk::create([
        'publicacao_id' => $publicacao->id,
        'ordem' => 0,
        'texto' => $publicacao->texto_completo,
        'embedding' => $vetorEmbedding,
    ]);

    return $publicacao;
}

function fakeChatCompleto(array $vetor, string $resposta = 'A Lei n.º 45/2018 regula a atividade de TVDE.'): void
{
    $sse = 'data: '.json_encode(['choices' => [['delta' => ['content' => $resposta]]]])."\n\n"
        ."data: [DONE]\n\n";

    Http::fake([
        '*/embed' => Http::response(['embedding' => $vetor], 200),
        '*/chat/completions' => Http::response($sse, 200),
    ]);
}

test('perguntar sem conversa_id cria uma conversa nova com as duas mensagens', function () {
    $vetor = array_fill(0, 768, 0.0);
    $vetor[0] = 1.0;
    criarPublicacaoComChunkParaHistorico($vetor);
    fakeChatCompleto($vetor);

    $user = User::factory()->create();
    $response = $this->actingAs($user)->post('/assistente/perguntar-stream', [
        'pergunta' => 'O que regula a atividade de TVDE em Portugal?',
    ]);

    $response->assertOk();
    $corpo = $response->streamedContent();
    expect($corpo)->toContain('"type":"conversa"');

    $conversa = Conversa::where('user_id', $user->id)->first();
    expect($conversa)->not->toBeNull();
    expect($conversa->titulo)->toContain('O que regula a atividade de TVDE');
    expect($conversa->mensagens)->toHaveCount(2);
    expect($conversa->mensagens[0]->autor)->toBe('utilizador');
    expect($conversa->mensagens[1]->autor)->toBe('assistente');
    expect($conversa->mensagens[1]->texto)->toBe('A Lei n.º 45/2018 regula a atividade de TVDE.');
});

test('perguntar com um conversa_id existente acrescenta mensagens à mesma conversa, sem criar outra', function () {
    $vetor = array_fill(0, 768, 0.0);
    $vetor[0] = 1.0;
    criarPublicacaoComChunkParaHistorico($vetor);
    fakeChatCompleto($vetor);

    $user = User::factory()->create();
    $conversa = Conversa::create(['user_id' => $user->id, 'titulo' => 'Conversa existente']);

    $response = $this->actingAs($user)->post('/assistente/perguntar-stream', [
        'pergunta' => 'Uma pergunta de seguimento qualquer.',
        'conversa_id' => $conversa->id,
    ]);

    $response->assertOk();
    $corpo = $response->streamedContent();
    // Não é uma conversa nova — o evento "conversa" não deve aparecer.
    expect($corpo)->not->toContain('"type":"conversa"');

    expect(Conversa::count())->toBe(1);
    expect($conversa->fresh()->mensagens)->toHaveCount(2);
});

test('não é possível continuar a conversa de outro utilizador', function () {
    $dono = User::factory()->create();
    $outro = User::factory()->create();
    $conversa = Conversa::create(['user_id' => $dono->id, 'titulo' => 'Privada']);

    $response = $this->actingAs($outro)->post('/assistente/perguntar-stream', [
        'pergunta' => 'Pergunta qualquer.',
        'conversa_id' => $conversa->id,
    ]);

    $response->assertForbidden();
});

test('abrir uma conversa mostra as mensagens guardadas', function () {
    $user = User::factory()->create();
    $conversa = Conversa::create(['user_id' => $user->id, 'titulo' => 'TVDE']);
    MensagemConversa::create(['conversa_id' => $conversa->id, 'autor' => 'utilizador', 'texto' => 'Pergunta?']);
    MensagemConversa::create(['conversa_id' => $conversa->id, 'autor' => 'assistente', 'texto' => 'Resposta.', 'fontes' => [['id' => 1, 'titulo' => 'Lei X', 'eli_id' => 'DRE-L-1-2020', 'score_similaridade' => 0.9]]]);

    $response = $this->actingAs($user)->get(route('chat.show', $conversa));

    $response->assertOk();
    $response->assertInertia(fn ($page) => $page
        ->component('Chat/Index')
        ->has('conversaAtual.mensagens', 2)
        ->where('conversaAtual.mensagens.0.texto', 'Pergunta?')
        ->where('conversaAtual.mensagens.1.fontes.0.titulo', 'Lei X')
    );
});

test('não é possível abrir a conversa de outro utilizador', function () {
    $dono = User::factory()->create();
    $outro = User::factory()->create();
    $conversa = Conversa::create(['user_id' => $dono->id, 'titulo' => 'Privada']);

    $response = $this->actingAs($outro)->get(route('chat.show', $conversa));

    $response->assertForbidden();
});

test('apaga uma conversa e as suas mensagens', function () {
    $user = User::factory()->create();
    $conversa = Conversa::create(['user_id' => $user->id, 'titulo' => 'A apagar']);
    MensagemConversa::create(['conversa_id' => $conversa->id, 'autor' => 'utilizador', 'texto' => 'X']);

    $this->actingAs($user)->delete(route('chat.destroy', $conversa));

    $this->assertDatabaseMissing('conversas', ['id' => $conversa->id]);
    $this->assertDatabaseMissing('mensagens_conversa', ['conversa_id' => $conversa->id]);
});

test('a página inicial do assistente lista as conversas do utilizador, mais recente primeiro', function () {
    $user = User::factory()->create();
    $antiga = Conversa::create(['user_id' => $user->id, 'titulo' => 'Antiga']);
    $antiga->forceFill(['updated_at' => now()->subDay()])->save();
    Conversa::create(['user_id' => $user->id, 'titulo' => 'Recente']);

    $response = $this->actingAs($user)->get(route('chat.index'));

    $response->assertOk();
    $response->assertInertia(fn ($page) => $page
        ->component('Chat/Index')
        ->where('conversas.0.titulo', 'Recente')
        ->where('conversas.1.titulo', 'Antiga')
    );
});
