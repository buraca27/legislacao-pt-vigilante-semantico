<?php

namespace App\Jobs;

use App\Models\Publicacao;
use App\Services\LegalizePt\CarregarHistoricoCompletoService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Extra (fora do F1-F9): corre CarregarHistoricoCompletoService em segundo
 * plano, nunca dentro do próprio pedido HTTP.
 *
 * Medido diretamente no repositório real (~110 mil commits) antes desta
 * decisão: `git log --follow` sobre um ÚNICO ficheiro demora ~9-10 minutos,
 * mesmo depois de gerar Bloom filters no commit-graph — `--follow` desativa
 * essa otimização porque tem de fazer deteção de renomeações por conteúdo,
 * commit a commit, e não há forma de evitar isso mantendo a garantia de
 * capturar o histórico anterior a uma renomeação do ficheiro. Um pedido
 * síncrono não sobrevive a isso (o nginx corta aos 200s); por isso corre em
 * segundo plano e o utilizador vê o resultado ao voltar à página da lei.
 */
class CarregarHistoricoCompletoLei implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public int $timeout = 900;

    public function __construct(public readonly int $publicacaoId) {}

    public function handle(CarregarHistoricoCompletoService $service): void
    {
        $publicacao = Publicacao::find($this->publicacaoId);

        if ($publicacao === null) {
            return; // apagada entretanto
        }

        $criadas = $service->carregar($publicacao);

        Log::info('CarregarHistoricoCompletoLei: concluído', [
            'publicacao_id' => $this->publicacaoId,
            'criadas' => $criadas,
        ]);
    }

    public function failed(Throwable $exception): void
    {
        Log::error('CarregarHistoricoCompletoLei: falhou', [
            'publicacao_id' => $this->publicacaoId,
            'erro' => $exception->getMessage(),
        ]);
    }
}
