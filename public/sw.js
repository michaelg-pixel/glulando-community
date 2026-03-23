/**
 * glulando — Service Worker v2.0 fuer Web Push Notifications
 * Wird pro Subdomain ausgeliefert (Scope: /)
 * Supports: image, action buttons, badge, vibrate, tag, renotify, actionUrls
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

    // URL + actionUrls aus verschachteltem data-Objekt oder Top-Level
    const innerData = data.data || {};
    const mainUrl = innerData.url || data.url || '/';
    const actionUrls = innerData.actionUrls || data.actionUrls || {};

    const options = {
        body: data.body || '',
        icon: data.icon || '/assets/img/icon-192.png',
        badge: data.badge || '/assets/img/icon-72.png',
        data: { url: mainUrl, actionUrls: actionUrls },
        vibrate: [100, 50, 100],
        requireInteraction: data.requireInteraction || false,
        tag: data.tag || 'glulando-' + Date.now(),
    };

    if (data.image) {
        options.image = data.image;
    }

    if (data.actions && Array.isArray(data.actions) && data.actions.length > 0) {
        options.actions = data.actions.slice(0, 2).map((a) => ({
            action: a.action || 'open',
            title: a.title || 'Oeffnen',
            icon: a.icon || undefined,
        }));
    }

    if (data.renotify) {
        options.renotify = true;
    }

    e.waitUntil(
        self.registration.showNotification(data.title || 'glulando', options)
    );
});

self.addEventListener('notificationclick', (e) => {
    e.notification.close();

    const nd = e.notification.data || {};
    let url = nd.url || '/';

    // Action-Button geklickt -> spezifische URL
    if (e.action && nd.actionUrls && nd.actionUrls[e.action]) {
        url = nd.actionUrls[e.action];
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
