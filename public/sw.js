/**
 * glulando Service Worker v2.1 - PUSH URL FIX
 * v2.1: FIX - Payload-Struktur wurde falsch gelesen: alle Services senden
 *        {title, body, data: {url}} - SW hat aber flach data.url gelesen
 *        und ist auf '/' zurueckgefallen. Alle Push-Klicks landeten falsch.
 *        + tag/renotify Propagation
 *        + besseres Window-Matching beim Click (Origin-aware)
 * v2.0: Kein Caching mehr, nur Push-Notifications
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

/**
 * URL aus Payload extrahieren - unterstuetzt beide Strukturen:
 *   {data: {url: "..."}}    (Standard, alle PHP-Services nutzen das)
 *   {url: "..."}            (flache Legacy-Variante)
 *   {click_url: "..."}      (alte Legacy-Variante)
 */
function extractUrl(data) {
    if (!data) return '/';
    if (data.data && typeof data.data.url === 'string' && data.data.url) return data.data.url;
    if (typeof data.url === 'string' && data.url) return data.url;
    if (typeof data.click_url === 'string' && data.click_url) return data.click_url;
    return '/';
}

/**
 * Macht aus relativer URL (/dashboard) eine absolute URL im Origin des SW.
 * SW ist pro Origin registriert - das passt automatisch zur Tenant-Subdomain.
 */
function absoluteUrl(url) {
    try {
        return new URL(url, self.location.origin).href;
    } catch(e) {
        return self.location.origin + '/';
    }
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

    var opts = {
        body: data.body || '',
        icon: data.icon || '/assets/icons/icon-192.png',
        badge: data.badge || '/assets/icons/icon-72.png',
        // Absolute URL im data ablegen, damit notificationclick sie direkt nutzen kann
        data: Object.assign({}, data.data || {}, { url: absoluteUrl(url) }),
        vibrate: [200, 100, 200],
        requireInteraction: !!data.requireInteraction
    };

    // v2.1: tag und renotify propagieren (vorher gingen die verloren -> Duplikat-Benachrichtigungen)
    if (data.tag) opts.tag = data.tag;
    if (data.renotify) opts.renotify = true;
    if (data.image) opts.image = data.image;
    if (data.actions && Array.isArray(data.actions)) opts.actions = data.actions;

    e.waitUntil(self.registration.showNotification(title, opts));
});

self.addEventListener('notificationclick', function(e) {
    e.notification.close();

    // 'later' - Notification einfach schliessen, keine Navigation
    if (e.action === 'later') return;

    // Action-spezifische URL (falls in Payload definiert)
    var data = e.notification.data || {};
    var targetUrl = data.url || '/';
    if (e.action && data.actionUrls && data.actionUrls[e.action]) {
        targetUrl = absoluteUrl(data.actionUrls[e.action]);
    }

    // Sichere absolute URL erzeugen (fuer openWindow Pflicht)
    var finalUrl = absoluteUrl(targetUrl);
    var finalOrigin;
    try { finalOrigin = new URL(finalUrl).origin; } catch(e) { finalOrigin = self.location.origin; }

    e.waitUntil(
        self.clients.matchAll({ type: 'window', includeUncontrolled: true }).then(function(list) {
            // Bestehenden Tab auf gleicher Origin finden -> fokussieren + navigieren
            for (var i = 0; i < list.length; i++) {
                var client = list[i];
                var clientOrigin;
                try { clientOrigin = new URL(client.url).origin; } catch(e) { continue; }

                if (clientOrigin === finalOrigin && 'focus' in client) {
                    // Erst fokussieren, dann navigieren (navigate() ist nicht ueberall verfuegbar)
                    return client.focus().then(function(c) {
                        if (c && 'navigate' in c) {
                            return c.navigate(finalUrl).catch(function() { return c; });
                        }
                        return c;
                    });
                }
            }
            // Kein passender Tab - neues Fenster oeffnen
            if (self.clients.openWindow) return self.clients.openWindow(finalUrl);
        })
    );
});
