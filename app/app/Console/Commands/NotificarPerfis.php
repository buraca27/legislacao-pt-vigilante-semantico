<?php

namespace App\Console\Commands;

use App\Models\NotificacaoEnviada;
use App\Models\PerfilInteresse;
use App\Services\Llm\ExplicacaoRelevanciaService;
use App\Services\Matching\MotorDeMatching;
use App\Services\MetricasRecorder;
use App\Services\Notificacoes\NotificacaoMailer;
use App\Services\Notificacoes\PushSender;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * F4 + F5 + F6 — job noturno completo: para cada perfil ativo, encontra
 * publicações candidatas por similaridade semântica (F4), gera uma
 * explicação via Ollama (F5, nunca bloqueia se falhar) e envia o email
 * (F6, falha de envio fica registada e não trava o job).
 */
class NotificarPerfis extends Command
{
    protected $signature = 'legislacao:notificar-perfis
        {--janela-horas=24 : Considera publicações processadas (embedding gerado) nas últimas N horas}';

    protected $description = 'Motor de matching semântico: notifica perfis sobre publicações relevantes (F4/F5/F6)';

    public function handle(
        MotorDeMatching $motor,
        ExplicacaoRelevanciaService $explicacoes,
        MetricasRecorder $metricas,
        NotificacaoMailer $mailer,
        PushSender $push,
    ): int {
        $desde = now()->subHours((int) $this->option('janela-horas'));

        $perfis = PerfilInteresse::query()
            ->where('ativo', true)
            ->whereNotNull('embedding')
            ->get();

        $this->info("A avaliar {$perfis->count()} perfil(is) ativo(s) contra publicações desde {$desde->toDateTimeString()}.");

        $totalNotificacoes = 0;

        foreach ($perfis as $perfil) {
            $candidatos = $motor->encontrarCandidatos($perfil, $desde);

            foreach ($candidatos as $publicacao) {
                // A constraint UNIQUE(perfil_interesse_id, publicacao_id) é a
                // garantia definitiva contra duplicados; verificamos antes
                // só para não gastar uma chamada ao Ollama em vão.
                $jaNotificada = NotificacaoEnviada::where('perfil_interesse_id', $perfil->id)
                    ->where('publicacao_id', $publicacao->id)
                    ->exists();

                if ($jaNotificada) {
                    continue;
                }

                $explicacao = $explicacoes->gerar($perfil, $publicacao);

                try {
                    $notificacao = DB::transaction(function () use ($perfil, $publicacao, $explicacao) {
                        return NotificacaoEnviada::create([
                            'perfil_interesse_id' => $perfil->id,
                            'publicacao_id' => $publicacao->id,
                            'score_similaridade' => $publicacao->score_similaridade,
                            'explicacao_gerada' => $explicacao,
                            'enviado_em' => now(),
                        ]);
                    });
                } catch (Throwable $e) {
                    // Corrida entre workers, ou qualquer outra violação da
                    // constraint UNIQUE — não é um erro fatal, só significa
                    // que outra execução já tratou deste par.
                    Log::info('legislacao:notificar-perfis - notificação já existia (corrida evitada pela constraint)', [
                        'perfil_interesse_id' => $perfil->id,
                        'publicacao_id' => $publicacao->id,
                    ]);

                    continue;
                }

                // Partilha de perfis (extra, fora do F1-F9): o dono e
                // quem tiver acesso partilhado recebem TODOS a notificação
                // — cada um no seu canal preferido, cada envio isolado do
                // resto (a falha a notificar uma pessoa nunca impede as
                // outras).
                foreach ($perfil->todosOsUtilizadores() as $destinatario) {
                    // Preferência "resumo diário" (extra, fora do F1-F9):
                    // quem escolheu isto não recebe este email imediato —
                    // recebe, em vez disso, um único resumo mais tarde
                    // (ver App\Console\Commands\EnviarResumoDiario). A
                    // notificação já está gravada de qualquer forma; só o
                    // canal de envio imediato é que é saltado.
                    if ($destinatario->frequencia_notificacao === 'imediata') {
                        try {
                            $mailer->enviar($notificacao, $destinatario);
                        } catch (Throwable $e) {
                            // F6: falha de envio fica registada, não trava o job —
                            // a notificação já está gravada, não se perde o match.
                            Log::error('legislacao:notificar-perfis - falha ao enviar email', [
                                'notificacao_id' => $notificacao->id,
                                'user_id' => $destinatario->id,
                                'erro' => $e->getMessage(),
                            ]);
                        }
                    }

                    try {
                        $push->enviarParaUtilizador(
                            $destinatario,
                            'Nova publicação relevante',
                            $publicacao->titulo,
                            route('legislacao.show', $publicacao->id),
                        );
                    } catch (Throwable $e) {
                        // Mesmo raciocínio do email: nunca perder a notificação
                        // já gravada por causa de um canal de envio a falhar.
                        Log::error('legislacao:notificar-perfis - falha ao enviar push', [
                            'notificacao_id' => $notificacao->id,
                            'user_id' => $destinatario->id,
                            'erro' => $e->getMessage(),
                        ]);
                    }
                }

                $totalNotificacoes++;
            }
        }

        $metricas->registarNotificacoesEnviadas($totalNotificacoes);
        $this->info("Concluído: {$totalNotificacoes} notificação(ões) enviada(s).");

        return self::SUCCESS;
    }
}
