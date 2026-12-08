// Service worker : notifications d'alerte uniquement (aucun cache, aucune donnée stockée).
self.addEventListener('push', (event) => {
    if (!event.data) {
        return;
    }

    let payload;
    try {
        payload = event.data.json();
    } catch {
        return;
    }

    const url =
        typeof payload.data?.url === 'string' &&
        payload.data.url.startsWith('/')
            ? payload.data.url
            : '/dashboard';

    event.waitUntil(
        self.registration.showNotification(
            String(payload.title || 'Smart Home Security'),
            {
                body: String(payload.body || ''),
                tag: payload.tag,
                requireInteraction: Boolean(payload.requireInteraction),
                data: { url },
            },
        ),
    );
});

self.addEventListener('notificationclick', (event) => {
    event.notification.close();
    // Lien relatif uniquement : jamais d'ouverture d'un site tiers.
    const target = new URL(
        event.notification.data?.url || '/dashboard',
        self.location.origin,
    );

    if (target.origin !== self.location.origin) {
        return;
    }

    event.waitUntil(
        self.clients
            .matchAll({ type: 'window', includeUncontrolled: true })
            .then((clients) => {
                for (const client of clients) {
                    if ('focus' in client) {
                        client.navigate(target.href);
                        return client.focus();
                    }
                }

                return self.clients.openWindow(target.href);
            }),
    );
});
