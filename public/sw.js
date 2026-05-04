/**
 * glulando Service Worker v2.4 - ICON-FALLBACK FIX (Lite)
 * v2.4: FIX — Default-Icon /assets/icons/icon-192.png existierte nicht (404).
 *        Chrome verwarf Notifications stillschweigend. Fallback nun auf
 *        /favicon.svg (existiert). Badge nur setzen wenn Backend eines
 *        liefert (sonst Browser/OS-Default).
 * v2.3: Gamification-Pushes ("+X Punkte verdient", Streak, Achievement) werden
 *       still verworfen. DB-Awards + /rewards-Page bleiben unbeeinflusst —
 *       nur die Browser-Push-Anzeige wird geschluckt. Lite hat keine
 *       Punkte-Pushes mehr im Notification-Stream.
 * v2.2: + Tracking: notify-display -> track-open, click -> track-click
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

// v2.3: Gamification-Filter
// Matcht "+15 Punkte", "5 Punkte verdient", "Streak", "Achievement freigeschaltet"
// Bewusst breit gefasst, da Lite keine Punkte-Pushes mehr nutzt.
var GAMIFICATION_RX = /(\+\s*\d+\s*Punkte?\b|\bPunkte?\s+verdient\b|\bStreak\b|\bAchievement\b|\bLevel\s+aufgestiegen\b|\bXP\s+verdient\b)/i;

function isGamificationPush(data, title) {
    if (!data) return false;
    // 1) Strukturierter Hinweis aus Payload
    var dtype = (data.type || (data.data && data.data.type) || '').toString().toLowerCase();
    if (dtype === 'gamification' || dtype === 'points' || dtype === 'streak' || dtype === 'achievement') return true;
    var dtag = (data.tag || '').toString();
    if (/^gl-(gam|points|streak|achievement)/i.test(dtag)) return true;
    // 2) Textuelle Pattern in Title oder Body
    var t = (title || '') + ' ' + (data.body || '');
    return GAMIFICATION_RX.test(t);
}

// v2.3: Stilles Schlucken mit Pflicht-Notification (Chrome verlangt sichtbare Notif
// bei userVisibleOnly:true, sonst zeigt der Browser eine generische "Diese Seite
// hat eine Benachrichtigung gesendet"-Notif). Wir zeigen daher minimal+silent und
// schliessen direkt wieder.
function suppressNotification(registration) {
    var TAG = 'gl-suppressed';
    return registration.showNotification(' ', {
        tag: TAG, silent: true, renotify: false, requireInteraction: false, body: ''
    }).then(function() {
        return new Promise(function(resolve) {
            setTimeout(function() {
                registration.getNotifications({ tag: TAG }).then(function(nots) {
                    nots.forEach(function(n) { try { n.close(); } catch(e) {} });
                    resolve();
                }).catch(resolve);
            }, 80);
        });
    }).catch(function() { /* best-effort */ });
}

self.addEventListener('push', function(e) {
    var data = {};
    try {
        data = e.data ? e.data.json() : {};
    } catch(err) {
        data = { title: 'glulando', body: e.data ? e.data.text() : '' };
    }

    var title = data.title || 'glulando';

    // v2.3: Gamification-Pushes vor Anzeige schlucken
    if (isGamificationPush(data, title)) {
        e.waitUntil(suppressNotification(self.registration));
        return;
    }

    var url = extractUrl(data);
    var sendLogId = data.send_log_id || (data.data && data.data.send_log_id) || 0;

    // v2.4: Icon-Fallback auf /favicon.svg (existiert garantiert).
    // Vorher: /assets/icons/icon-192.png -> 404 -> Chrome verwarf Notification.
    var opts = {
        body: data.body || '',
        icon: data.icon || '/favicon.svg',
        data: Object.assign({}, data.data || {}, {
            url: absoluteUrl(url),
            send_log_id: sendLogId
        }),
        vibrate: [200, 100, 200],
        requireInteraction: !!data.requireInteraction
    };

    // v2.4: Badge nur setzen wenn Backend eines liefert; sonst OS-Default
    // (vorher hardcoded /assets/icons/icon-72.png -> ebenfalls 404).
    if (data.badge) opts.badge = data.badge;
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
