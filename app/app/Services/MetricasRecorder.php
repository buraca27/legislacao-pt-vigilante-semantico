<?php

namespace App\Services;

use App\Models\MetricaProcessamento;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;

/**
 * Concentra a escrita em `metricas_processamento`. Vários jobs distintos
 * (ingestão, embeddings, matching/notificações) escrevem na mesma linha do
 * dia corrente; esta classe evita que cada um reinvente a lógica de
 * "upsert e soma" e documenta, num único sítio, o que cada coluna
 * realmente significa quando há mais do que uma corrida no mesmo dia.
 *
 * Definições adotadas (a spec original não as detalha ao ponto de remover
 * esta ambiguidade, por isso ficam registadas aqui):
 * - publicacoes_processadas / publicacoes_com_erro: contadores cumulativos
 *   do dia, somados a cada corrida do job de ingestão (F1).
 * - notificacoes_enviadas: contador cumulativo do dia, somado a cada
 *   corrida do motor de matching (F4/F6).
 * - latencia_media_embedding_ms: média corrida (incremental, fórmula de
 *   Welford: media' = media + (x - media) / n) das chamadas bem-sucedidas
 *   ao microserviço de embeddings nesse dia. A contagem de amostras usada
 *   na fórmula vive na cache (chave por dia), não numa coluna própria,
 *   porque a spec não reserva uma para isso.
 */
class MetricasRecorder
{
    public function registarIngestao(int $processadas, int $comErro, ?Carbon $data = null): MetricaProcessamento
    {
        $linha = $this->linhaDoDia($data);
        $linha->publicacoes_processadas += $processadas;
        $linha->publicacoes_com_erro += $comErro;
        $linha->save();

        return $linha;
    }

    public function registarEmbedding(float $latenciaMs, ?Carbon $data = null): MetricaProcessamento
    {
        $data ??= Carbon::today();
        $chaveContagem = 'metricas:'.$data->toDateString().':embedding_amostras';

        $contagemAnterior = (int) Cache::get($chaveContagem, 0);
        $novaContagem = $contagemAnterior + 1;
        Cache::forever($chaveContagem, $novaContagem);

        $linha = $this->linhaDoDia($data);
        $mediaAnterior = $linha->latencia_media_embedding_ms ?? 0.0;
        $linha->latencia_media_embedding_ms = $mediaAnterior + (($latenciaMs - $mediaAnterior) / $novaContagem);
        $linha->save();

        return $linha;
    }

    public function registarNotificacoesEnviadas(int $quantidade, ?Carbon $data = null): MetricaProcessamento
    {
        $linha = $this->linhaDoDia($data);
        $linha->notificacoes_enviadas += $quantidade;
        $linha->save();

        return $linha;
    }

    private function linhaDoDia(?Carbon $data): MetricaProcessamento
    {
        $data ??= Carbon::today();

        return MetricaProcessamento::firstOrCreate(
            ['data' => $data->toDateString()],
            [
                'publicacoes_processadas' => 0,
                'publicacoes_com_erro' => 0,
                'notificacoes_enviadas' => 0,
            ],
        );
    }
}
