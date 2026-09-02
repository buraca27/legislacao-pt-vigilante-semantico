import { usePage } from '@inertiajs/react';
import { useEffect, useState } from 'react';

// A Push API pede a chave VAPID como bytes brutos (Uint8Array), não a
// string base64url que o servidor guarda/expõe — conversão padrão exigida
// pela própria spec do W3C Push API, não uma escolha deste projeto.
function base64UrlParaUint8Array(base64Url) {
    const padding = '='.repeat((4 - (base64Url.length % 4)) % 4);
    const base64 = (base64Url + padding).replace(/-/g, '+').replace(/_/g, '/');
    const bruto = window.atob(base64);
    return Uint8Array.from([...bruto].map((c) => c.charCodeAt(0)));
}

function lerCookie(nome) {
    const match = document.cookie.match(new RegExp('(?:^|; )' + nome + '=([^;]*)'));
    return match ? decodeURIComponent(match[1]) : null;
}

/**
 * Notificações push (extra, fora do F1-F9) — alternativa ao email para
 * quem instalar a PWA (ver public/sw.js). Precisa de HTTPS (Web Push só
 * funciona em "contexto seguro") e de o utilizador conceder permissão
 * explicitamente — o browser recusa-se a mostrar isto de outra forma.
 */
export default function PushNotificationsForm({ className = '' }) {
    const { vapidPublicKey } = usePage().props;
    const [suportado, setSuportado] = useState(true);
    const [subscrito, setSubscrito] = useState(false);
    const [aProcessar, setAProcessar] = useState(false);
    const [erro, setErro] = useState(null);

    useEffect(() => {
        if (!('serviceWorker' in navigator) || !('PushManager' in window)) {
            setSuportado(false);

            return;
        }

        navigator.serviceWorker.ready.then((registo) =>
            registo.pushManager.getSubscription().then((sub) => {
                setSubscrito(!!sub);
            }),
        );
    }, []);

    const ativar = async () => {
        setErro(null);
        setAProcessar(true);

        try {
            const permissao = await Notification.requestPermission();
            if (permissao !== 'granted') {
                setErro(
                    'Permissão de notificações recusada — tens de a conceder nas definições do browser para ativar isto.',
                );

                return;
            }

            const registo = await navigator.serviceWorker.ready;
            const subscricao = await registo.pushManager.subscribe({
                userVisibleOnly: true,
                applicationServerKey: base64UrlParaUint8Array(vapidPublicKey),
            });

            await fetch(route('push.subscribe'), {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-XSRF-TOKEN': lerCookie('XSRF-TOKEN'),
                },
                body: JSON.stringify(subscricao.toJSON()),
            });

            setSubscrito(true);
        } catch (e) {
            setErro('Não foi possível ativar as notificações push agora.');
        } finally {
            setAProcessar(false);
        }
    };

    const desativar = async () => {
        setErro(null);
        setAProcessar(true);

        try {
            const registo = await navigator.serviceWorker.ready;
            const subscricao = await registo.pushManager.getSubscription();

            if (subscricao) {
                const endpoint = subscricao.endpoint;
                await subscricao.unsubscribe();

                await fetch(route('push.unsubscribe'), {
                    method: 'DELETE',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-XSRF-TOKEN': lerCookie('XSRF-TOKEN'),
                    },
                    body: JSON.stringify({ endpoint }),
                });
            }

            setSubscrito(false);
        } catch (e) {
            setErro('Não foi possível desativar as notificações push agora.');
        } finally {
            setAProcessar(false);
        }
    };

    return (
        <section className={className}>
            <header>
                <h2 className="text-lg font-medium text-gray-900 dark:text-gray-100">
                    Notificações push
                </h2>
                <p className="mt-1 text-sm text-gray-600 dark:text-gray-400">
                    Recebe um aviso diretamente neste dispositivo quando uma
                    publicação relevante para um dos teus perfis for
                    encontrada — além do email, não em vez dele.
                </p>
            </header>

            {!suportado ? (
                <p className="mt-4 text-sm text-gray-500">
                    Este browser não suporta notificações push.
                </p>
            ) : !vapidPublicKey ? (
                <p className="mt-4 text-sm text-gray-500">
                    Notificações push não estão configuradas neste servidor.
                </p>
            ) : (
                <div className="mt-4">
                    <button
                        type="button"
                        onClick={subscrito ? desativar : ativar}
                        disabled={aProcessar}
                        className={`rounded-md px-4 py-2 text-sm font-medium text-white disabled:opacity-50 ${
                            subscrito
                                ? 'bg-gray-600 hover:bg-gray-500'
                                : 'bg-indigo-600 hover:bg-indigo-500'
                        }`}
                    >
                        {aProcessar
                            ? 'A processar...'
                            : subscrito
                              ? 'Desativar notificações push'
                              : 'Ativar notificações push'}
                    </button>
                    {erro && (
                        <p className="mt-2 text-sm text-red-600">{erro}</p>
                    )}
                </div>
            )}
        </section>
    );
}
