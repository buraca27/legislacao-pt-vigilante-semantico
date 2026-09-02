<?php

namespace App\Services\Notificacoes;

use App\Mail\PublicacaoRelevanteMail;
use App\Mail\ResumoDiarioMail;
use App\Models\NotificacaoEnviada;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Mail;

/**
 * Isola o envio de email (F6) num serviço com uma única responsabilidade —
 * além de manter o comando mais legível, permite mockar só este ponto nos
 * testes que simulam falha de envio, sem ter de lidar com a interface
 * fluente do Mail::to()->send() diretamente (Mail::fake() não deixa testar
 * o caminho de exceção porque, por definição, nunca falha).
 */
class NotificacaoMailer
{
    public function enviar(NotificacaoEnviada $notificacao): void
    {
        Mail::to($notificacao->perfilInteresse->user->email)
            ->send(new PublicacaoRelevanteMail($notificacao));
    }

    /**
     * @param  Collection<int, NotificacaoEnviada>  $notificacoes
     */
    public function enviarResumo(User $user, Collection $notificacoes): void
    {
        Mail::to($user->email)->send(new ResumoDiarioMail($notificacoes));
    }
}
