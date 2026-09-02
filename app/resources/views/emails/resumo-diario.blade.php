<!DOCTYPE html>
<html lang="pt-PT">
<head>
    <meta charset="utf-8">
    <title>Resumo diário</title>
</head>
<body style="margin:0; padding:0; background-color:#f3f4f6; font-family: -apple-system, Segoe UI, Roboto, Helvetica, Arial, sans-serif; color:#111827;">
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="padding:32px 16px;">
        <tr>
            <td align="center">
                <table role="presentation" width="100%" style="max-width:600px; background-color:#ffffff; border-radius:8px; overflow:hidden;" cellpadding="0" cellspacing="0">
                    <tr>
                        <td style="background-color:#1f2937; padding:20px 24px;">
                            <span style="color:#ffffff; font-size:14px; font-weight:600;">Legislação PT: Vigilante Semântico — resumo diário</span>
                        </td>
                    </tr>
                    <tr>
                        <td style="padding:24px;">
                            <p style="margin:0 0 20px; font-size:13px; color:#6b7280;">
                                {{ $notificacoes->count() }} publicação(ões) relevante(s) encontrada(s) desde o último resumo.
                            </p>

                            @foreach ($notificacoes as $notificacao)
                                <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="border-top:1px solid #e5e7eb; padding-top:16px; margin-top:16px;">
                                    <tr>
                                        <td>
                                            <p style="margin:0 0 4px; font-size:12px; color:#6b7280;">
                                                Perfil "<strong>{{ $notificacao->perfilInteresse->nome_perfil }}</strong>" &middot; similaridade {{ number_format($notificacao->score_similaridade * 100, 0) }}%
                                            </p>
                                            <h2 style="margin:0 0 8px; font-size:16px; color:#111827;">
                                                <a href="{{ route('legislacao.show', $notificacao->publicacao) }}" style="color:#4f46e5; text-decoration:none;">
                                                    {{ $notificacao->publicacao->titulo }}
                                                </a>
                                            </h2>
                                        </td>
                                    </tr>
                                </table>
                            @endforeach
                        </td>
                    </tr>
                    <tr>
                        <td style="padding:16px 24px; border-top:1px solid #e5e7eb;">
                            <p style="margin:0; font-size:12px; color:#9ca3af;">
                                Estás a receber um resumo diário em vez de um email por publicação
                                porque escolheste essa preferência na tua conta. Podes mudar isto a
                                qualquer momento em Profile.
                            </p>
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>
