/**
 * glulando Service Worker v2.0 — MINIMAL
 * Kein Caching mehr! Nur noch Push-Notifications.
 * Alte Caches werden beim Aktivieren geloescht.
 */

// Sofort aktivieren
self.addEventListener('install', function(e) {
    self.skipWaiting();
});

// Alle alten Caches loeschen + sofort uebernehmen
self.addEventListener('activate', function(e) {
    e.waitUntil(
        caches.keys().then(function(keys) {
            return Promise.all(keys.map(function(k) { return caches.delete(k); }));
        }).then(function() {
            return self.clients.claim();
        })
    );
});

// KEIN fetch-Handler = Browser holt alles direkt vom Server

// Push-Notifications (bleibt aktiv)
self.addEventListener('push', function(e) {
    var data = {};
    try { data = e.data ? e.data.json() : {}; } catch(err) { data = { title: 'glulando', body: e.data ? e.data.text() : '' }; }
    var title = data.title || 'glulando';
    var opts = {
        body: data.body || '',
        icon: data.icon || '/assets/icons/icon-192.png',
        badge: '/assets/icons/icon-72.png',
        data: { url: data.url || data.click_url || '/' },
        vibrate: [200, 100, 200],
        requireInteraction: !!data.requireInteraction
    };
    if (data.image) opts.image = data.image;
    if (data.actions) opts.actions = data.actions;
    e.waitUntil(self.registration.showNotification(title, opts));
});

self.addEventListener('notificationclick', function(e) {
    e.notification.close();
    var url = (e.notification.data && e.notification.data.url) || '/';
    if (e.action === 'open' || !e.action) {
        e.waitUntil(
            clients.matchAll({ type: 'window', includeUncontrolled: true }).then(function(list) {
                for (var i = 0; i < list.length; i++) {
                    if (list[i].url.indexOf(url) !== -1 && 'focus' in list[i]) return list[i].focus();
                }
                if (clients.openWindow) return clients.openWindow(url);
            })
        );
    }
});
