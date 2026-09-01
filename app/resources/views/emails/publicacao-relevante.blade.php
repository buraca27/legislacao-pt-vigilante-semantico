<!DOCTYPE html>
<html lang="pt-PT">
<head>
    <meta charset="utf-8">
    <title>{{ $publicacao->titulo }}</title>
</head>
<body style="margin:0; padding:0; background-color:#f3f4f6; font-family: -apple-system, Segoe UI, Roboto, Helvetica, Arial, sans-serif; color:#111827;">
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="padding:32px 16px;">
        <tr>
            <td align="center">
                <table role="presentation" width="100%" style="max-width:600px; background-color:#ffffff; border-radius:8px; overflow:hidden;" cellpadding="0" cellspacing="0">
                    <tr>
                        <td style="background-color:#1f2937; padding:20px 24px;">
                            <span style="color:#ffffff; font-size:14px; font-weight:600;">Legislação PT: Vigilante Semântico</span>
                        </td>
                    </tr>
                    <tr>
                        <td style="padding:24px;">
                            <p style="margin:0 0 8px; font-size:13px; color:#6b7280;">
                                Relevante para o teu perfil "<strong>{{ $perfil->nome_perfil }}</strong>" — similaridade {{ number_format($score * 100, 0) }}%
                            </p>

                            <h1 style="margin:0 0 16px; font-size:20px; line-height:1.3; color:#111827;">
                                {{ $publicacao->titulo }}
                            </h1>

                            @if($explicacao)
                                <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background-color:#eff6ff; border-radius:6px; margin-bottom:20px;">
                                    <tr>
                                        <td style="padding:14px 16px; font-size:14px; color:#1e3a8a;">
                                            {{ $explicacao }}
                                        </td>
                                    </tr>
                                </table>
                            @endif

                            <p style="margin:0 0 20px; font-size:13px; color:#6b7280;">
                                Publicado em {{ $publicacao->data_publicacao->translatedFormat('d \d\e F \d\e Y') }}
                                &middot; {{ ucfirst($publicacao->tipo) }}
                            </p>

                            <a href="{{ route('legislacao.show', $publicacao) }}"
                               style="display:inline-block; background-color:#4f46e5; color:#ffffff; text-decoration:none; padding:10px 20px; border-radius:6px; font-size:14px; font-weight:600;">
                                Ver publicação completa
                            </a>
                        </td>
                    </tr>
                    <tr>
                        <td style="padding:16px 24px; border-top:1px solid #e5e7eb;">
                            <p style="margin:0; font-size:12px; color:#9ca3af;">
                                Estás a receber este email porque tens um perfil de interesse ativo em
                                "{{ $perfil->nome_perfil }}". Podes editar ou desativar este perfil a
                                qualquer momento na tua conta.
                            </p>
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>
