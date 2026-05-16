/**
 * member-wa-chats-improve.js v1.0 (16.05.2026)
 * Verbessert Chats-Tab im /dashboard:
 *  - DM-Namen aus partner.name (statt Fallback "Raum")
 *  - Gruppen mit Emoji-Prefix
 *  - Avatare aus partner.avatar fuer DMs
 *  - Unread-Count Feldname mappen (unread → unread_count)
 *  - System-Messages ("hat verlassen") italic+muted darstellen
 *  - Priority-Badge (⭐) bei Punkte-Einloesung
 *  - Verwaiste 1-Personen-Raeume markieren
 */
(function () {
    'use strict';

    // ── CSS einmalig injizieren ──────────────────────────────────────────
    function injectCSS() {
        if (document.getElementById('wa-chats-improve-css')) return;
        var s = document.createElement('style');
        s.id = 'wa-chats-improve-css';
        s.textContent = ''
            + '.wa-it[data-system="1"] .wa-it-msg{font-style:italic;opacity:.4}'
            + '.wa-it[data-priority="1"] .wa-it-av{position:relative}'
            + '.wa-it[data-priority="1"] .wa-it-av::after{content:"\u2B50";position:absolute;bottom:-2px;right:-2px;font-size:14px;background:#fff;border-radius:50%;width:18px;height:18px;display:flex;align-items:center;justify-content:center;box-shadow:0 1px 3px rgba(0,0,0,.15)}'
            + '.wa-it[data-orphan="1"]{opacity:.55}'
            + '.wa-it[data-orphan="1"] .wa-it-name::after{content:" \u00B7 leer";font-weight:400;opacity:.5;font-size:12px}'
            + '.wa-it-name-row{display:flex;align-items:center;gap:4px;min-width:0;flex:1}'
            + '.wa-pin-ico{font-size:11px;opacity:.5;flex-shrink:0}';
        document.head.appendChild(s);
    }

    // ── Daten-Patch fuer einen Room ──────────────────────────────────────
    function patchRoom(r) {
        if (!r || typeof r !== 'object') return r;

        // DM: Partner-Name + Avatar ergaenzen wenn nicht gesetzt
        if (r.type === 'dm') {
            if (!r.name && r.partner && r.partner.name) {
                r.name = r.partner.name;
            }
            if (!r.avatar_url && r.partner && r.partner.avatar) {
                r.avatar_url = r.partner.avatar;
            }
        }

        // Gruppe: Emoji als Prefix wenn vorhanden und nicht schon enthalten
        if (r.type === 'group') {
            var emoji = r.emoji || r.avatar_emoji;
            if (emoji && r.name && r.name.indexOf(emoji) !== 0) {
                r.name = emoji + ' ' + r.name;
            } else if (!r.name) {
                r.name = (emoji || '\uD83D\uDC65') + ' Gruppe';
            }
        }

        // Feldnamen-Kompatibilitaet
        if (r.unread !== undefined && r.unread_count === undefined) {
            r.unread_count = r.unread;
        }

        // System-Message-Detection (Letzte Nachricht ist eine System-Info)
        if (r.last_message && typeof r.last_message === 'string') {
            var msg = r.last_message.toLowerCase();
            var isSystem = /hat (den raum|die gruppe|den chat) verlassen|wurde erstellt|gruppe erstellt|ist (der gruppe|dem raum) beigetreten/.test(msg);
            if (isSystem) {
                r._is_system_msg = true;
            }
            // Priority-DM aus Punkte-Einloesung erkennen
            if (r.last_message.indexOf('Priority-DM') !== -1 || r.last_message.indexOf('Punkte-Einloesung') !== -1 || r.last_message.indexOf('Punkte-Einlösung') !== -1) {
                r._is_priority = true;
            }
        }

        // Verwaister Raum: nur 1 Mitglied (du selbst)
        if (r.member_count !== undefined && parseInt(r.member_count, 10) <= 1) {
            r._is_orphan = true;
        }

        return r;
    }

    // ── Fetch-Hook fuer /chat-rooms ──────────────────────────────────────
    if (!window._waChatsFetchHooked) {
        window._waChatsFetchHooked = true;
        var origFetch = window.fetch;
        window.fetch = function () {
            var args = arguments;
            var url = '';
            try {
                url = typeof args[0] === 'string' ? args[0] : (args[0] && args[0].url) || '';
            } catch (e) { url = ''; }

            var p = origFetch.apply(this, args);

            // Nur GET /chat-rooms (Liste) abfangen, NICHT Detail-Endpoints
            if (!/\/chat-rooms(\/?(\?|$))/.test(url)) return p;

            return p.then(function (resp) {
                if (!resp || !resp.ok) return resp;
                var ct = resp.headers && resp.headers.get && resp.headers.get('content-type') || '';
                if (ct.indexOf('json') === -1) return resp;

                return resp.clone().json().then(function (data) {
                    try {
                        var rooms = (data && data.data && data.data.rooms) || (data && data.rooms);
                        if (Array.isArray(rooms)) {
                            rooms.forEach(patchRoom);
                            return new Response(JSON.stringify(data), {
                                status: resp.status,
                                statusText: resp.statusText,
                                headers: resp.headers
                            });
                        }
                    } catch (e) { /* fallthrough */ }
                    return resp;
                }).catch(function () { return resp; });
            });
        };
    }

    // ── DOM-Observer fuer System-Msg-Styling ─────────────────────────────
    function applyDomMarkers() {
        var box = document.getElementById('wa-items');
        if (!box) return;

        // Nur im Chats-Tab aktiv werden
        var activeNav = document.querySelector('.wa-rb.active[data-s], .wa-mob-tabs button.active[data-s]');
        var sec = activeNav && activeNav.dataset.s;
        if (sec !== 'chats') return;

        var items = box.querySelectorAll('.wa-it[data-id]');
        items.forEach(function (el) {
            var id = el.dataset.id || '';
            if (id.indexOf('rm-') !== 0 && id.indexOf('ch-') !== 0) return;

            var msgEl = el.querySelector('.wa-it-msg');
            if (!msgEl) return;
            var txt = (msgEl.textContent || '').toLowerCase();

            // System-Message
            if (/hat (den raum|die gruppe|den chat) verlassen|wurde erstellt|gruppe erstellt|ist beigetreten/.test(txt)) {
                el.setAttribute('data-system', '1');
            }
            // Priority
            if (txt.indexOf('priority-dm') !== -1 || txt.indexOf('punkte-einloesung') !== -1 || txt.indexOf('punkte-einlösung') !== -1) {
                el.setAttribute('data-priority', '1');
            }
        });
    }

    function watch() {
        injectCSS();
        var target = document.getElementById('wa-items');
        if (!target) return false;
        if (target._chatsImproveObserved) return true;
        target._chatsImproveObserved = true;

        var mo = new MutationObserver(function () {
            // Debounce: einmal pro Frame reicht
            if (target._chatsImproveTick) return;
            target._chatsImproveTick = true;
            requestAnimationFrame(function () {
                target._chatsImproveTick = false;
                applyDomMarkers();
            });
        });
        mo.observe(target, { childList: true, subtree: false });
        applyDomMarkers();
        return true;
    }

    // Warten bis Dashboard gemountet (max. 10s, polling)
    var tries = 0;
    var poll = setInterval(function () {
        if (location.pathname !== '/dashboard') return; // skip wenn nicht relevant
        if (watch() || ++tries > 50) clearInterval(poll);
    }, 200);

    // Auch bei Route-Changes reagieren (SPA-Navigation)
    if (typeof Router !== 'undefined' && Router.resolve && !Router._chatsImproveHooked) {
        Router._chatsImproveHooked = true;
        var origResolve = Router.resolve;
        Router.resolve = function () {
            var r = origResolve.apply(this, arguments);
            if (location.pathname === '/dashboard') {
                setTimeout(function () { watch(); }, 300);
            }
            return r;
        };
    }
})();
