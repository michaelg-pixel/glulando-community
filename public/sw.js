/**
 * glulando — Service Worker fuer Web Push Notifications
 * Wird pro Subdomain ausgeliefert (Scope: /)
 */

self.addEventListener('install', (e) => {
    self.skipWaiting();
});

self.addEventListener('activate', (e) => {
    e.waitUntil(self.clients.claim());
});

self.addEventListener('push', (e) => {
    if (!e.data) return;

    let data;
    try {
        data = e.data.json();
    } catch (err) {
        data = { title: 'Neue Nachricht', body: e.data.text() };
    }

    const options = {
        body: data.body || '',
        icon: data.icon || '/assets/img/icon-192.png',
        badge: data.badge || '/assets/img/icon-72.png',
        data: { url: data.url || '/' },
        vibrate: [100, 50, 100],
        requireInteraction: data.requireInteraction || false,
        tag: data.tag || 'glulando-' + Date.now(),
    };

    e.waitUntil(
        self.registration.showNotification(data.title || 'glulando', options)
    );
});

self.addEventListener('notificationclick', (e) => {
    e.notification.close();
    const url = e.notification.data?.url || '/';

    e.waitUntil(
        self.clients.matchAll({ type: 'window', includeUncontrolled: true })
            .then((clients) => {
                for (const client of clients) {
                    if (client.url.includes(self.location.origin) && 'focus' in client) {
                        client.navigate(url);
                        return client.focus();
                    }
                }
                return self.clients.openWindow(url);
            })
    );
});
