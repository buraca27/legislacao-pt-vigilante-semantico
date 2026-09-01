<?php

namespace App\Jobs;

use App\Exceptions\EmbeddingsServiceException;
use App\Models\Publicacao;
use App\Services\Embeddings\EmbeddingsClient;
use App\Services\MetricasRecorder;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * F2 — gera e guarda o embedding de uma publicação.
 *
 * Falha de forma resiliente: se o microserviço estiver indisponível, a
 * publicação continua com processado_em = null (candidata a retry, nunca
 * perdida) e erro_processamento fica com o motivo. O Laravel volta a
 * tentar este job automaticamente ($tries/backoff); o comando
 * `legislacao:gerar-embeddings-pendentes` funciona como rede de segurança
 * adicional para publicações cujo job nunca chegou a correr ou esgotou as
 * tentativas da fila.
 */
class GerarEmbeddingPublicacao implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    // Limite de caracteres de texto enviado ao microserviço: o modelo
    // (multilingual-e5-base) tem um max_seq_length de ~512 tokens; texto
    // além disso já não muda o embedding de forma significativa, só
    // desperdiça latência e largura de banda. 3000 caracteres é uma
    // aproximação generosa (pt-PT jurídico ronda ~5 chars/token).
    private const MAX_CHARS_ENVIADOS = 3000;

    public function __construct(public readonly int $publicacaoId) {}

    public function backoff(): array
    {
        return [30, 120, 300];
    }

    public function handle(EmbeddingsClient $client, MetricasRecorder $metricas): void
    {
        $publicacao = Publicacao::find($this->publicacaoId);

        if ($publicacao === null) {
            return; // apagada entretanto
        }

        if ($publicacao->processado_em !== null) {
            return; // já processada (ex.: job duplicado por corrida do sweep)
        }

        $texto = mb_substr($publicacao->titulo."\n\n".$publicacao->texto_completo, 0, self::MAX_CHARS_ENVIADOS);

        try {
            $resultado = $client->embed($texto, 'passage');
        } catch (EmbeddingsServiceException $e) {
            $publicacao->increment('tentativas_embedding');
            $publicacao->erro_processamento = $e->getMessage();
            $publicacao->save();

            throw $e; // deixa o mecanismo de retry/backoff da fila atuar
        }

        $publicacao->embedding = $resultado['embedding'];
        $publicacao->processado_em = now();
        $publicacao->erro_processamento = null;
        $publicacao->save();

        $metricas->registarEmbedding($resultado['latency_ms']);
    }

    public function failed(Throwable $exception): void
    {
        Log::error('GerarEmbeddingPublicacao: falhou definitivamente', [
            'publicacao_id' => $this->publicacaoId,
            'erro' => $exception->getMessage(),
        ]);
    }
}
