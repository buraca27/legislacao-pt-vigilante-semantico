<?php

namespace App\Jobs;

use App\Exceptions\EmbeddingsServiceException;
use App\Models\Publicacao;
use App\Models\PublicacaoChunk;
use App\Services\Chunking\TextChunker;
use App\Services\Embeddings\EmbeddingsClient;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Extra (fora do F1-F9): gera os pedaços (chunks) de uma publicação para o
 * assistente de chat conseguir recuperar e citar artigos concretos de leis
 * longas, não só o preâmbulo — ver a migration create_publicacao_chunks_table
 * para o bug real que motivou isto.
 *
 * Idempotente como GerarEmbeddingPublicacao: se a publicação já tem chunks,
 * não repete o trabalho (nem a chamada ao microserviço, que é o custo
 * real). Tudo dentro de uma transação — uma falha a meio (ex.: microserviço
 * cai no 3º de 10 chunks) não deixa um conjunto parcial de chunks para
 * trás; o job falha por completo e a fila tenta de novo.
 */
class GerarChunksPublicacao implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public function __construct(public readonly int $publicacaoId) {}

    public function backoff(): array
    {
        return [30, 120, 300];
    }

    public function handle(EmbeddingsClient $client, TextChunker $chunker): void
    {
        $publicacao = Publicacao::find($this->publicacaoId);

        if ($publicacao === null) {
            return; // apagada entretanto
        }

        if (PublicacaoChunk::where('publicacao_id', $publicacao->id)->exists()) {
            return; // já processada (ex.: job duplicado)
        }

        $pedacos = $chunker->dividir($publicacao->texto_completo);

        if ($pedacos === []) {
            return; // texto vazio, nada para embutir
        }

        try {
            DB::transaction(function () use ($publicacao, $pedacos, $client) {
                foreach ($pedacos as $indice => $texto) {
                    $resultado = $client->embed($texto, 'passage');

                    PublicacaoChunk::create([
                        'publicacao_id' => $publicacao->id,
                        'ordem' => $indice,
                        'texto' => $texto,
                        'embedding' => $resultado['embedding'],
                    ]);
                }
            });
        } catch (EmbeddingsServiceException $e) {
            Log::warning('GerarChunksPublicacao: falha a embutir, a tentar de novo', [
                'publicacao_id' => $this->publicacaoId,
                'erro' => $e->getMessage(),
            ]);

            throw $e; // deixa o mecanismo de retry/backoff da fila atuar
        }
    }

    public function failed(Throwable $exception): void
    {
        Log::error('GerarChunksPublicacao: falhou definitivamente', [
            'publicacao_id' => $this->publicacaoId,
            'erro' => $exception->getMessage(),
        ]);
    }
}
