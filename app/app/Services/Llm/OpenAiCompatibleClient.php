<?php

namespace App\Services\Llm;

use App\Exceptions\ChatLlmException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Cliente para qualquer servidor de LLM com API compatível com a da OpenAI
 * (POST /chat/completions) — cobre LM Studio, e também o próprio Ollama,
 * que expõe este mesmo formato em /v1/chat/completions além da sua API
 * nativa (usada por App\Services\Llm\OllamaClient, o cliente da F5).
 *
 * Não confundir com o OllamaClient: este serviço é usado só pelo
 * assistente de chat (funcionalidade extra, fora do F1-F9 da spec
 * original) — ver README. A F5 continua a falar com a API nativa do
 * Ollama, tal como a spec fixa.
 */
class OpenAiCompatibleClient
{
    public function __construct(
        private readonly string $baseUrl,
        private readonly string $model,
        private readonly int $timeoutSeconds,
    ) {}

    /**
     * @param  list<array{role: string, content: string}>  $mensagens
     *
     * @throws ChatLlmException
     */
    public function chat(array $mensagens): string
    {
        try {
            $resposta = Http::timeout($this->timeoutSeconds)
                ->post(rtrim($this->baseUrl, '/').'/chat/completions', [
                    'model' => $this->model,
                    'messages' => $mensagens,
                    'temperature' => 0.3,
                ]);
        } catch (ConnectionException $e) {
            throw new ChatLlmException("LLM de chat indisponível em {$this->baseUrl}: {$e->getMessage()}", previous: $e);
        }

        if ($resposta->failed()) {
            throw new ChatLlmException("LLM de chat devolveu erro (HTTP {$resposta->status()}): ".$resposta->body());
        }

        $conteudo = $resposta->json('choices.0.message.content');

        if (! is_string($conteudo) || trim($conteudo) === '') {
            Log::warning('chat-llm: resposta malformada ou vazia', ['corpo' => $resposta->body()]);

            throw new ChatLlmException('Resposta malformada ou vazia do LLM de chat.');
        }

        return trim($conteudo);
    }

    /**
     * Variante em streaming: vai produzindo pedaços à medida que chegam do
     * LLM (formato SSE compatível com OpenAI — confirmado contra o LM
     * Studio real, não assumido: `data: {"choices":[{"delta":{"content"|
     * "reasoning_content": "..."}}]}`, terminado por `data: [DONE]`).
     *
     * @param  list<array{role: string, content: string}>  $mensagens
     * @return \Generator<array{type: 'reasoning'|'content', text: string}>
     *
     * @throws ChatLlmException
     */
    public function chatStream(array $mensagens): \Generator
    {
        try {
            $resposta = Http::withOptions(['stream' => true])
                ->timeout($this->timeoutSeconds)
                ->post(rtrim($this->baseUrl, '/').'/chat/completions', [
                    'model' => $this->model,
                    'messages' => $mensagens,
                    'temperature' => 0.3,
                    'stream' => true,
                ]);
        } catch (ConnectionException $e) {
            throw new ChatLlmException("LLM de chat indisponível em {$this->baseUrl}: {$e->getMessage()}", previous: $e);
        }

        if ($resposta->failed()) {
            throw new ChatLlmException("LLM de chat devolveu erro (HTTP {$resposta->status()}): ".$resposta->body());
        }

        $body = $resposta->toPsrResponse()->getBody();
        $buffer = '';
        $recebeuAlgumPedaco = false;

        try {
            while (! $body->eof()) {
                $buffer .= $body->read(1024);

                while (($posicao = strpos($buffer, "\n")) !== false) {
                    $linha = trim(substr($buffer, 0, $posicao));
                    $buffer = substr($buffer, $posicao + 1);

                    if ($linha === '' || ! str_starts_with($linha, 'data: ')) {
                        continue;
                    }

                    $dados = substr($linha, strlen('data: '));

                    if ($dados === '[DONE]') {
                        continue;
                    }

                    $evento = json_decode($dados, associative: true);
                    $delta = $evento['choices'][0]['delta'] ?? null;

                    if (! is_array($delta)) {
                        continue;
                    }

                    if (isset($delta['reasoning_content']) && $delta['reasoning_content'] !== '') {
                        $recebeuAlgumPedaco = true;
                        yield ['type' => 'reasoning', 'text' => $delta['reasoning_content']];
                    }

                    if (isset($delta['content']) && $delta['content'] !== '') {
                        $recebeuAlgumPedaco = true;
                        yield ['type' => 'content', 'text' => $delta['content']];
                    }
                }
            }
        } catch (\Throwable $e) {
            // $body->read() pode rebentar a meio (timeout de leitura se o
            // LLM ficar muito tempo sem enviar nada — plausível com um
            // modelo "thinking" a pausar, ou a ligação a ser cortada) com
            // uma exceção do PSR-7/Guzzle que não é ConnectionException.
            // Confirmado ao vivo: sem isto, essa exceção "crua" escapava
            // até ao controller DEPOIS de o streaming já ter começado
            // (headers já enviados), rebentando com um fatal "headers
            // already sent" em vez do evento SSE de erro que a UI sabe
            // mostrar.
            Log::warning('chat-llm: falha a ler o stream a meio da resposta', ['erro' => $e->getMessage()]);

            throw new ChatLlmException('Falha ao ler a resposta em streaming do LLM de chat: '.$e->getMessage(), previous: $e);
        }

        if (! $recebeuAlgumPedaco) {
            throw new ChatLlmException('Resposta em streaming vazia ou malformada do LLM de chat.');
        }
    }
}
