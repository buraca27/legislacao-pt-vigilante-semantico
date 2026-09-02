<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Preferência "resumo diário" (extra, fora do F1-F9) — um único email com
 * todas as publicações relevantes encontradas no dia, em vez de um email
 * por publicação (ver App\Console\Commands\EnviarResumoDiario).
 */
class ResumoDiarioMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public readonly Collection $notificacoes) {}

    public function envelope(): Envelope
    {
        $total = $this->notificacoes->count();

        return new Envelope(
            subject: $total === 1
                ? 'Resumo diário: 1 publicação relevante'
                : "Resumo diário: {$total} publicações relevantes",
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.resumo-diario',
            with: ['notificacoes' => $this->notificacoes],
        );
    }
}
