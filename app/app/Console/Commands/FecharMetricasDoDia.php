<?php

namespace App\Console\Commands;

use App\Services\MetricasRecorder;
use Illuminate\Console\Command;

/**
 * F9 — garante que existe sempre uma linha em metricas_processamento para o
 * dia corrente, mesmo num dia sem nenhuma publicação nova nem notificação
 * (sem isto, um dia "silencioso" simplesmente não apareceria no histórico,
 * o que é diferente de "zero atividade").
 */
class FecharMetricasDoDia extends Command
{
    protected $signature = 'legislacao:fechar-metricas-do-dia';

    protected $description = 'Garante que a linha de métricas do dia corrente existe (F9)';

    public function handle(MetricasRecorder $metricas): int
    {
        $linha = $metricas->registarIngestao(0, 0);

        $this->info("Linha de métricas de {$linha->data->toDateString()} confirmada.");

        return self::SUCCESS;
    }
}
