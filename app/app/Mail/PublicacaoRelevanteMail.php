<?php

namespace App\Mail;

use App\Models\NotificacaoEnviada;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * F6 — email de notificação de uma publicação relevante.
 */
class PublicacaoRelevanteMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public readonly NotificacaoEnviada $notificacao) {}

    public function envelope(): Envelope
    {
        $tituloPublicacao = $this->notificacao->publicacao->titulo;

        return new Envelope(
            subject: "Nova publicação relevante: {$tituloPublicacao}",
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.publicacao-relevante',
            with: [
                'perfil' => $this->notificacao->perfilInteresse,
                'publicacao' => $this->notificacao->publicacao,
                'score' => $this->notificacao->score_similaridade,
                'explicacao' => $this->notificacao->explicacao_gerada,
            ],
        );
    }
}
