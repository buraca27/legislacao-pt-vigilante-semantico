<?php

namespace App\Http\Controllers;

use App\Models\PushSubscription;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Notificações push (extra, fora do F1-F9) — guarda/remove a subscrição
 * que o browser cria via `PushManager.subscribe()` no frontend.
 */
class PushSubscriptionController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        $dados = $request->validate([
            'endpoint' => ['required', 'string', 'max:500'],
            'keys.p256dh' => ['required', 'string'],
            'keys.auth' => ['required', 'string'],
        ]);

        // updateOrCreate pelo endpoint (não pelo user_id): o mesmo browser
        // a subscrever duas vezes (ex.: permissão pedida outra vez) tem de
        // atualizar a mesma linha, não criar um duplicado — o endpoint já
        // é único na base de dados por definição do próprio protocolo Web
        // Push (identifica o "buzão" do browser, não o utilizador).
        PushSubscription::updateOrCreate(
            ['endpoint' => $dados['endpoint']],
            [
                'user_id' => $request->user()->id,
                'chave_p256dh' => $dados['keys']['p256dh'],
                'chave_auth' => $dados['keys']['auth'],
            ],
        );

        return response()->json(['status' => 'subscrito']);
    }

    public function destroy(Request $request): JsonResponse
    {
        $dados = $request->validate([
            'endpoint' => ['required', 'string', 'max:500'],
        ]);

        $request->user()
            ->pushSubscriptions()
            ->where('endpoint', $dados['endpoint'])
            ->delete();

        return response()->json(['status' => 'dessubscrito']);
    }
}
