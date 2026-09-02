<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Redirect;

/**
 * Preferência "resumo diário vs. email imediato" (extra, fora do F1-F9).
 * Isolado do ProfileController (nome/email/password, âmbito original do
 * Breeze) — o mesmo raciocínio que já separou PushSubscriptionController.
 */
class PreferenciasNotificacaoController extends Controller
{
    public function update(Request $request): RedirectResponse
    {
        $dados = $request->validate([
            'frequencia_notificacao' => ['required', 'in:imediata,diaria'],
        ]);

        $request->user()->update($dados);

        return Redirect::route('profile.edit')->with('status', 'preferencias-atualizadas');
    }
}
