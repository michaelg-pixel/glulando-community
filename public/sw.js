/**
 * glulando Service Worker v2.2 - PUSH ANALYTICS TRACKING
 * v2.2: + Tracking: notify-display -> track-open, click -> track-click (analytics)
 * v2.1: FIX Payload-Struktur (data.url) + tag/renotify Propagation
 * v2.0: Kein Caching mehr, nur Push-Notifications
 */

self.addEventListener('install', function(e) {
    self.skipWaiting();
});

self.addEventListener('activate', function(e) {
    e.waitUntil(
        caches.keys().then(function(keys) {
            return Promise.all(keys.map(function(k) { return caches.delete(k); }));
        }).then(function() {
            return self.clients.claim();
        })
    );
});

function extractUrl(data) {
    if (!data) return '/';
    if (data.data && typeof data.data.url === 'string' && data.data.url) return data.data.url;
    if (typeof data.url === 'string' && data.url) return data.url;
    if (typeof data.click_url === 'string' && data.click_url) return data.click_url;
    return '/';
}

function absoluteUrl(url) {
    try {
        return new URL(url, self.location.origin).href;
    } catch(e) {
        return self.location.origin + '/';
    }
}

// Tracking-Helper: feuert POST an Origin-API, ignoriert Fehler
function track(kind, id) {
    if (!id || id <= 0) return Promise.resolve();
    var url = self.location.origin + '/api/v1/push/track-' + kind + '/' + id;
    return fetch(url, { method: 'POST', keepalive: true, credentials: 'omit' })
        .catch(function() { /* tracking ist best-effort */ });
}

self.addEventListener('push', function(e) {
    var data = {};
    try {
        data = e.data ? e.data.json() : {};
    } catch(err) {
        data = { title: 'glulando', body: e.data ? e.data.text() : '' };
    }

    var title = data.title || 'glulando';
    var url = extractUrl(data);
    var sendLogId = data.send_log_id || (data.data && data.data.send_log_id) || 0;

    var opts = {
        body: data.body || '',
        icon: data.icon || '/assets/icons/icon-192.png',
        badge: data.badge || '/assets/icons/icon-72.png',
        data: Object.assign({}, data.data || {}, {
            url: absoluteUrl(url),
            send_log_id: sendLogId
        }),
        vibrate: [200, 100, 200],
        requireInteraction: !!data.requireInteraction
    };

    if (data.tag) opts.tag = data.tag;
    if (data.renotify) opts.renotify = true;
    if (data.image) opts.image = data.image;
    if (data.actions && Array.isArray(data.actions)) opts.actions = data.actions;

    e.waitUntil(
        Promise.all([
            self.registration.showNotification(title, opts),
            track('open', sendLogId)
        ])
    );
});

self.addEventListener('notificationclick', function(e) {
    e.notification.close();

    var data = e.notification.data || {};
    var sendLogId = data.send_log_id || 0;

    if (e.action === 'later') {
        e.waitUntil(track('click', sendLogId));
        return;
    }

    var targetUrl = data.url || '/';
    if (e.action && data.actionUrls && data.actionUrls[e.action]) {
        targetUrl = absoluteUrl(data.actionUrls[e.action]);
    }

    var finalUrl = absoluteUrl(targetUrl);
    var finalOrigin;
    try { finalOrigin = new URL(finalUrl).origin; } catch(e) { finalOrigin = self.location.origin; }

    e.waitUntil(
        Promise.all([
            track('click', sendLogId),
            self.clients.matchAll({ type: 'window', includeUncontrolled: true }).then(function(list) {
                for (var i = 0; i < list.length; i++) {
                    var client = list[i];
                    var clientOrigin;
                    try { clientOrigin = new URL(client.url).origin; } catch(e) { continue; }

                    if (clientOrigin === finalOrigin && 'focus' in client) {
                        return client.focus().then(function(c) {
                            if (c && 'navigate' in c) {
                                return c.navigate(finalUrl).catch(function() { return c; });
                            }
                            return c;
                        });
                    }
                }
                if (self.clients.openWindow) return self.clients.openWindow(finalUrl);
            })
        ])
    );
});
