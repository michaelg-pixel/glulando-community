/**
 * glulando — Service Worker fuer Web Push Notifications
 * Wird pro Subdomain ausgeliefert (Scope: /)
 * Supports: image, action buttons, badge, vibrate, tag, renotify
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

    // Grosses Bild (Chrome, Edge, Android)
    if (data.image) {
        options.image = data.image;
    }

    // Action-Buttons (max 2, Chrome + Android)
    if (data.actions && Array.isArray(data.actions) && data.actions.length > 0) {
        options.actions = data.actions.slice(0, 2).map((a) => ({
            action: a.action || 'open',
            title: a.title || 'Öffnen',
            icon: a.icon || undefined,
        }));
    }

    // Bei gleichem Tag trotzdem erneut benachrichtigen
    if (data.renotify) {
        options.renotify = true;
    }

    e.waitUntil(
        self.registration.showNotification(data.title || 'glulando', options)
    );
});

self.addEventListener('notificationclick', (e) => {
    e.notification.close();

    // Action-Button URL oder Fallback auf Standard-URL
    let url = e.notification.data?.url || '/';
    if (e.action) {
        const actions = e.notification.actions || [];
        const clicked = actions.find((a) => a.action === e.action);
        // Wenn Action eigene URL hat (via data), nutze diese
        if (e.notification.data?.actionUrls?.[e.action]) {
            url = e.notification.data.actionUrls[e.action];
        }
    }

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
