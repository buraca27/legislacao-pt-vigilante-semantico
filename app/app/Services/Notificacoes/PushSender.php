<?php

namespace App\Services\Notificacoes;

use App\Models\PushSubscription;
use App\Models\User;
use Illuminate\Support\Facades\Log;
use Minishlink\WebPush\Subscription;
use Minishlink\WebPush\WebPush;

/**
 * Notificações push (extra, fora do F1-F9) — alternativa ao email (F6)
 * para quem tiver a PWA instalada e a subscrição ativa. Tal como
 * NotificacaoMailer, isolado num serviço próprio para uma falha de envio
 * nunca travar o job que a chama (ver NotificarPerfis).
 *
 * Um utilizador pode ter várias subscrições (vários dispositivos) — envia
 * para todas; uma subscrição "expirada" (o browser deixou de a reconhecer,
 * ex.: app desinstalada) é apagada automaticamente em vez de se tentar
 * para sempre contra um endpoint morto.
 */
class PushSender
{
    public function __construct(private readonly WebPush $webPush) {}

    public function enviarParaUtilizador(User $user, string $titulo, string $corpo, string $url): void
    {
        $subscricoes = $user->pushSubscriptions;

        if ($subscricoes->isEmpty()) {
            return;
        }

        $payload = json_encode(['titulo' => $titulo, 'corpo' => $corpo, 'url' => $url]);

        foreach ($subscricoes as $subscricao) {
            $this->webPush->queueNotification(
                Subscription::create([
                    'endpoint' => $subscricao->endpoint,
                    'keys' => [
                        'p256dh' => $subscricao->chave_p256dh,
                        'auth' => $subscricao->chave_auth,
                    ],
                ]),
                $payload,
            );
        }

        foreach ($this->webPush->flush() as $relatorio) {
            $endpoint = $relatorio->getEndpoint();

            if ($relatorio->isSubscriptionExpired()) {
                PushSubscription::where('endpoint', $endpoint)->delete();

                continue;
            }

            if (! $relatorio->isSuccess()) {
                Log::warning('PushSender: falha ao enviar notificação push', [
                    'user_id' => $user->id,
                    'endpoint' => $endpoint,
                    'razao' => $relatorio->getReason(),
                ]);
            }
        }
    }
}
