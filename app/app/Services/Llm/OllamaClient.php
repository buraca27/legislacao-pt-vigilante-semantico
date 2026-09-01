<?php

namespace App\Services\Llm;

use App\Exceptions\OllamaException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Cliente HTTP mínimo para o Ollama local (F5). Usa POST /api/generate com
 * stream desligado — API real documentada em
 * https://github.com/ollama/ollama/blob/main/docs/api.md#generate-a-completion
 */
class OllamaClient
{
    public function __construct(
        private readonly string $baseUrl,
        private readonly string $model,
        private readonly int $timeoutSeconds,
    ) {}

    /**
     * @throws OllamaException
     */
    public function gerar(string $prompt): string
    {
        try {
            $resposta = Http::timeout($this->timeoutSeconds)
                ->post(rtrim($this->baseUrl, '/').'/api/generate', [
                    'model' => $this->model,
                    'prompt' => $prompt,
                    'stream' => false,
                ]);
        } catch (ConnectionException $e) {
            throw new OllamaException("Ollama indisponível em {$this->baseUrl}: {$e->getMessage()}", previous: $e);
        }

        if ($resposta->failed()) {
            throw new OllamaException("Ollama devolveu erro (HTTP {$resposta->status()}): ".$resposta->body());
        }

        $corpo = $resposta->json();

        if (! is_array($corpo) || ! isset($corpo['response']) || ! is_string($corpo['response'])) {
            Log::warning('ollama: resposta malformada', ['corpo' => $resposta->body()]);

            throw new OllamaException('Resposta malformada do Ollama (campo "response" em falta).');
        }

        return trim($corpo['response']);
    }
}
