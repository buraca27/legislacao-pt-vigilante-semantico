// Service worker do Legislação PT — extra, fora do F1-F9.
//
// Dois papéis: (1) satisfaz o critério de "instalável" da PWA (Chrome/
// Android exige um service worker registado, mesmo que não faça caching
// agressivo — este projeto não tenta funcionar offline a sério, os dados
// são sempre em tempo real); (2) mostra notificações push (ver
// App\Services\Notificacoes\PushSender) quando uma publicação relevante
// para um perfil de interesse é encontrada.

self.addEventListener('install', (event) => {
    self.skipWaiting();
});

self.addEventListener('activate', (event) => {
    event.waitUntil(self.clients.claim());
});

// Sem cache agressivo de propósito: os dados (leis, notificações) mudam
// com frequência, e uma versão desatualizada em cache seria pior do que
// não ter cache nenhum. Isto só existe para cumprir o requisito técnico
// de instalabilidade — deixa tudo passar direto à rede.
self.addEventListener('fetch', (event) => {
    event.respondWith(fetch(event.request));
});

self.addEventListener('push', (event) => {
    if (!event.data) return;

    let dados;
    try {
        dados = event.data.json();
    } catch (e) {
        dados = { titulo: 'Legislação PT', corpo: event.data.text() };
    }

    event.waitUntil(
        self.registration.showNotification(dados.titulo ?? 'Legislação PT', {
            body: dados.corpo ?? '',
            icon: '/icon-192.png',
            badge: '/icon-192.png',
            data: { url: dados.url ?? '/dashboard' },
        }),
    );
});

self.addEventListener('notificationclick', (event) => {
    event.notification.close();
    const url = event.notification.data?.url ?? '/dashboard';

    event.waitUntil(
        self.clients
            .matchAll({ type: 'window', includeUncontrolled: true })
            .then((clientList) => {
                for (const client of clientList) {
                    if (client.url.includes(url) && 'focus' in client) {
                        return client.focus();
                    }
                }
                if (self.clients.openWindow) {
                    return self.clients.openWindow(url);
                }
            }),
    );
});
