<?php

namespace App\Services\Embeddings;

use App\Exceptions\EmbeddingsServiceException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Cliente HTTP para o microserviço FastAPI de embeddings (F2).
 *
 * 'type' segue a convenção do modelo intfloat/multilingual-e5-base: textos
 * "query" (perfis de interesse, curtos) e "passage" (publicações do DRE,
 * documentos completos) são embedados de forma assimétrica — ver
 * embeddings-service/app/main.py para a justificação.
 */
class EmbeddingsClient
{
    public function __construct(
        private readonly string $baseUrl,
        private readonly int $timeoutSeconds,
    ) {}

    /**
     * @return array{embedding: array<float>, latency_ms: float}
     *
     * @throws EmbeddingsServiceException
     */
    public function embed(string $texto, string $tipo): array
    {
        $inicio = microtime(true);

        try {
            $resposta = Http::timeout($this->timeoutSeconds)
                ->post(rtrim($this->baseUrl, '/').'/embed', [
                    'text' => $texto,
                    'type' => $tipo,
                ]);
        } catch (ConnectionException $e) {
            throw new EmbeddingsServiceException(
                "Microserviço de embeddings indisponível em {$this->baseUrl}: {$e->getMessage()}",
                previous: $e
            );
        }

        $latenciaMs = (microtime(true) - $inicio) * 1000;

        if ($resposta->serverError() || $resposta->status() === 503) {
            throw new EmbeddingsServiceException(
                "Microserviço de embeddings devolveu erro {$resposta->status()}: ".$resposta->body()
            );
        }

        if ($resposta->failed()) {
            throw new EmbeddingsServiceException(
                "Pedido de embedding rejeitado (HTTP {$resposta->status()}): ".$resposta->body()
            );
        }

        $corpo = $resposta->json();

        if (! is_array($corpo) || ! isset($corpo['embedding']) || ! is_array($corpo['embedding'])) {
            Log::error('embeddings-service: resposta malformada', ['corpo' => $resposta->body()]);

            throw new EmbeddingsServiceException('Resposta malformada do microserviço de embeddings (campo "embedding" em falta).');
        }

        return [
            'embedding' => $corpo['embedding'],
            'latency_ms' => $latenciaMs,
        ];
    }

    /**
     * Variante em lote de embed(): um único pedido HTTP para vários textos
     * do MESMO tipo — pensada para App\Jobs\GerarChunksPublicacao enviar
     * todos os chunks de uma publicação de uma vez, em vez de um pedido por
     * chunk. O limite de tamanho do lote é imposto pelo próprio
     * microserviço (embeddings-service/app/main.py::MAX_BATCH_SIZE); aqui
     * confiamos nesse 422 e deixamo-lo propagar como falha do pedido.
     *
     * @param  list<string>  $textos
     * @return array{embeddings: list<array<float>>, latency_ms: float}
     *
     * @throws EmbeddingsServiceException
     */
    public function embedBatch(array $textos, string $tipo): array
    {
        $inicio = microtime(true);

        try {
            $resposta = Http::timeout($this->timeoutSeconds)
                ->post(rtrim($this->baseUrl, '/').'/embed-batch', [
                    'texts' => $textos,
                    'type' => $tipo,
                ]);
        } catch (ConnectionException $e) {
            throw new EmbeddingsServiceException(
                "Microserviço de embeddings indisponível em {$this->baseUrl}: {$e->getMessage()}",
                previous: $e
            );
        }

        $latenciaMs = (microtime(true) - $inicio) * 1000;

        if ($resposta->serverError() || $resposta->status() === 503) {
            throw new EmbeddingsServiceException(
                "Microserviço de embeddings devolveu erro {$resposta->status()}: ".$resposta->body()
            );
        }

        if ($resposta->failed()) {
            throw new EmbeddingsServiceException(
                "Pedido de embedding em lote rejeitado (HTTP {$resposta->status()}): ".$resposta->body()
            );
        }

        $corpo = $resposta->json();

        if (! is_array($corpo) || ! isset($corpo['embeddings']) || ! is_array($corpo['embeddings'])) {
            Log::error('embeddings-service: resposta em lote malformada', ['corpo' => $resposta->body()]);

            throw new EmbeddingsServiceException('Resposta malformada do microserviço de embeddings (campo "embeddings" em falta).');
        }

        if (count($corpo['embeddings']) !== count($textos)) {
            throw new EmbeddingsServiceException(
                'Resposta em lote com número de embeddings diferente do número de textos pedidos: '
                .count($corpo['embeddings']).' vs. '.count($textos)
            );
        }

        return [
            'embeddings' => $corpo['embeddings'],
            'latency_ms' => $latenciaMs,
        ];
    }
}
