<?php

use App\Exceptions\ChatLlmException;
use App\Services\Llm\OpenAiCompatibleClient;
use Illuminate\Support\Facades\Http;

/*
| Formato SSE confirmado contra um LM Studio real (não inventado) — ver
| app/Services/Llm/OpenAiCompatibleClient.php::chatStream() e a nota no
| README sobre a verificação manual do assistente.
*/
function sseChunk(array $delta, ?string $finishReason = null): string
{
    return 'data: '.json_encode([
        'id' => 'chatcmpl-teste',
        'object' => 'chat.completion.chunk',
        'choices' => [['index' => 0, 'delta' => $delta, 'finish_reason' => $finishReason]],
    ])."\n\n";
}

test('chatStream separa eventos de raciocínio e de conteúdo pela ordem real', function () {
    $sse = sseChunk(['role' => 'assistant', 'reasoning_content' => 'A pensar'])
        .sseChunk(['reasoning_content' => '...'])
        .sseChunk(['content' => 'A '])
        .sseChunk(['content' => 'resposta.'])
        .sseChunk([], 'stop')
        ."data: [DONE]\n\n";

    Http::fake(['*/chat/completions' => Http::response($sse, 200)]);

    $client = new OpenAiCompatibleClient('http://fake/v1', 'modelo-teste', 30);

    $eventos = iterator_to_array($client->chatStream([['role' => 'user', 'content' => 'oi']]));

    expect($eventos)->toBe([
        ['type' => 'reasoning', 'text' => 'A pensar'],
        ['type' => 'reasoning', 'text' => '...'],
        ['type' => 'content', 'text' => 'A '],
        ['type' => 'content', 'text' => 'resposta.'],
    ]);
});

test('chatStream falha com stream vazio em vez de devolver sucesso silencioso', function () {
    Http::fake(['*/chat/completions' => Http::response("data: [DONE]\n\n", 200)]);

    $client = new OpenAiCompatibleClient('http://fake/v1', 'modelo-teste', 30);

    expect(fn () => iterator_to_array($client->chatStream([['role' => 'user', 'content' => 'oi']])))
        ->toThrow(ChatLlmException::class);
});

test('chatStream propaga erro HTTP do servidor como ChatLlmException', function () {
    Http::fake(['*/chat/completions' => Http::response(null, 500)]);

    $client = new OpenAiCompatibleClient('http://fake/v1', 'modelo-teste', 30);

    expect(fn () => iterator_to_array($client->chatStream([['role' => 'user', 'content' => 'oi']])))
        ->toThrow(ChatLlmException::class);
});
