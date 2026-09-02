<?php

namespace App\Http\Middleware;

use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that is loaded on the first page visit.
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determine the current asset version.
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        return [
            ...parent::share($request),
            'auth' => [
                'user' => $request->user(),
            ],
            'flash' => [
                'status' => fn () => $request->session()->get('status'),
            ],
            // Notificações push (extra, fora do F1-F9): a chave pública
            // VAPID não é secreta (é enviada ao browser por definição do
            // protocolo Web Push, para ele confirmar a identidade deste
            // servidor perante o serviço de push) — partilhada em todas as
            // páginas para o botão de subscrição funcionar em qualquer
            // sítio sem um pedido extra.
            'vapidPublicKey' => config('legislacao.push.vapid_public_key'),
        ];
    }
}
