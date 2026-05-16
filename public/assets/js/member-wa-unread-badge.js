/**
 * member-wa-unread-badge.js v1.0 (16.05.2026)
 * Zeigt ein rotes Badge mit Anzahl ungelesener Nachrichten auf dem
 * "Chats"-Tab (Mobile-Bottom-Nav UND Desktop-Sidebar-Rail).
 *
 * Quellen:
 *   - GET /chat-rooms/unread-count    → DMs und Gruppen
 *   - GET /hub/channels                → Community-Channel-Unreads (best-effort)
 *
 * Verhalten:
 *   - Polling alle 45 Sek im /dashboard
 *   - Sofort-Reload bei Tab-Focus (visibility change)
 *   - Sofort-Reload nach Chat-Open (Beim Klick auf Chat-Item)
 *   - Badge versteckt wenn 0; "99+" bei >=100
 *   - Animiert beim Erscheinen (subtil)
 */
(function () {
    'use strict';

    var POLL_MS = 45000;
    var _pollTimer = null;
    var _lastCount = -1;
    var _inflight = false;

    function injectCSS() {
        if (document.getElementById('wa-unread-badge-css')) return;
        var s = document.createElement('style');
        s.id = 'wa-unread-badge-css';
        s.textContent = ''
            + '.wa-tab-badge{position:absolute;top:2px;right:50%;transform:translateX(18px);'
            + 'background:#ef4444;color:#fff;font-size:10px;font-weight:700;line-height:1;'
            + 'min-width:16px;height:16px;padding:0 4px;border-radius:8px;'
            + 'display:inline-flex;align-items:center;justify-content:center;'
            + 'box-shadow:0 0 0 2px #fff;pointer-events:none;'
            + 'animation:waBadgePop .2s ease-out}'
            + '@keyframes waBadgePop{from{transform:translateX(18px) scale(.5);opacity:0}'
            + 'to{transform:translateX(18px) scale(1);opacity:1}}'
            + '.wa-rb .wa-tab-badge{top:4px;right:4px;transform:none;box-shadow:0 0 0 2px #fff}'
            + '.wa-rb .wa-tab-badge.wa-tab-badge--rail{animation:none}'
            + 'body.dark .wa-tab-badge{box-shadow:0 0 0 2px #1a1a1a}';
        document.head.appendChild(s);
    }

    function setBadge(count) {
        // Mobile Bottom-Tab + Desktop Sidebar-Rail
        var targets = document.querySelectorAll(
            '.wa-mob-tabs button[data-s="chats"], .wa-rb[data-s="chats"]'
        );

        targets.forEach(function (el) {
            var existing = el.querySelector('.wa-tab-badge');
            if (count <= 0) {
                if (existing) existing.remove();
                return;
            }
            var txt = count > 99 ? '99+' : String(count);
            if (existing) {
                if (existing.textContent !== txt) existing.textContent = txt;
                return;
            }
            // Positioning context sicherstellen
            var cs = window.getComputedStyle(el).position;
            if (cs === 'static' || !cs) el.style.position = 'relative';

            var b = document.createElement('span');
            b.className = 'wa-tab-badge';
            if (el.classList.contains('wa-rb')) b.classList.add('wa-tab-badge--rail');
            b.textContent = txt;
            el.appendChild(b);
        });
    }

    async function fetchUnread() {
        if (_inflight) return;
        if (typeof API === 'undefined' || !API.get) return;
        _inflight = true;
        try {
            var promises = [
                API.get('/chat-rooms/unread-count').catch(function () { return null; }),
                API.get('/hub/channels').catch(function () { return null; })
            ];
            var results = await Promise.all(promises);

            var roomsUnread = parseInt(results[0] && results[0].unread, 10) || 0;
            var channels = (results[1] && results[1].channels) || [];
            var channelsUnread = 0;
            if (Array.isArray(channels)) {
                channels.forEach(function (c) {
                    var n = parseInt(c.unread_count || c.unread || 0, 10);
                    if (!isNaN(n) && n > 0) channelsUnread += n;
                });
            }
            var total = roomsUnread + channelsUnread;
            if (total !== _lastCount) {
                _lastCount = total;
                setBadge(total);
            }
        } catch (e) {
            // silent
        } finally {
            _inflight = false;
        }
    }

    function startPolling() {
        stopPolling();
        // Erst sofort, dann alle POLL_MS
        fetchUnread();
        _pollTimer = setInterval(function () {
            // Nur pollen wenn Tab sichtbar UND auf /dashboard
            if (document.hidden) return;
            if (location.pathname !== '/dashboard' && !location.pathname.startsWith('/messages')) return;
            fetchUnread();
        }, POLL_MS);
    }

    function stopPolling() {
        if (_pollTimer) {
            clearInterval(_pollTimer);
            _pollTimer = null;
        }
    }

    // Sofort-Reload bei Tab-Focus
    document.addEventListener('visibilitychange', function () {
        if (!document.hidden && (location.pathname === '/dashboard' || location.pathname.startsWith('/messages'))) {
            fetchUnread();
        }
    });

    // Sofort-Reload nach Klick auf Chat-Item (User liest ihn → unread sinkt)
    document.addEventListener('click', function (e) {
        var item = e.target.closest('.wa-it[data-id^="rm-"], .wa-it[data-id^="ch-"]');
        if (!item) return;
        // Nach kurzer Verzoegerung damit Backend /read verarbeitet hat
        setTimeout(fetchUnread, 1200);
    }, true);

    // Start wenn /dashboard aktiv und Bottom-Nav existiert
    var bootTries = 0;
    var bootPoll = setInterval(function () {
        if (location.pathname !== '/dashboard' && !location.pathname.startsWith('/messages')) return;
        var hasTab = document.querySelector('.wa-mob-tabs button[data-s="chats"], .wa-rb[data-s="chats"]');
        if (!hasTab) {
            if (++bootTries > 200) clearInterval(bootPoll);
            return;
        }
        clearInterval(bootPoll);
        injectCSS();
        startPolling();
    }, 250);

    // Route-Change-Handler: bei Navigation zu /dashboard neu starten
    if (typeof Router !== 'undefined' && Router.resolve && !Router._waUnreadHooked) {
        Router._waUnreadHooked = true;
        var origResolve = Router.resolve;
        Router.resolve = function () {
            var r = origResolve.apply(this, arguments);
            var path = location.pathname;
            if (path === '/dashboard' || path.startsWith('/messages')) {
                setTimeout(function () {
                    injectCSS();
                    if (!_pollTimer) startPolling();
                    else fetchUnread();
                }, 300);
            } else {
                // Beim Verlassen weiter pollen aber langsamer? Nein, einfach pausieren.
                // Badge bleibt sichtbar, wird beim Zurueckkehren aktualisiert.
            }
            return r;
        };
    }
})();
