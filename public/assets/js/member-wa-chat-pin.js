/**
 * member-wa-chat-pin.js v1.1 (16.05.2026)
 * v1.1: Ghost-Click-Suppression nach Long-Press
 *       MutationObserver fuer robustes markPinnedItems
 * v1.0: Long-Press / Rechts-Klick → Pin/Unpin Action-Sheet
 *
 * Long-Press (Mobile) / Rechts-Klick (Desktop) auf Chat-Items oeffnet
 * Action-Sheet mit Pin/Unpin-Option. Gepinnte Chats stehen oben (Backend ORDER BY).
 *
 * - Backend: POST /chat-rooms/{id}/pin (toggle)
 * - Pin-Indikator: 📌 Icon im Item-Namen wenn is_pinned=true
 * - Nach Pin-Toggle: ~600ms Verzoegerung, dann WaDash.switchSection('chats') zur Reorder
 *
 * Erkennt is_pinned aus dem API-Response (member-wa-chats-improve.js leitet es schon weiter).
 */
(function () {
    'use strict';

    var LONG_PRESS_MS = 500;
    var _roomCache = {}; // roomId -> { is_pinned, type, name }

    function injectCSS() {
        if (document.getElementById('wa-pin-css')) return;
        var s = document.createElement('style');
        s.id = 'wa-pin-css';
        s.textContent = ''
            + '.wa-it[data-pinned="1"] .wa-it-name::before{content:"\uD83D\uDCCC ";font-size:11px;margin-right:2px;opacity:.85}'
            + '.wa-pin-sheet-overlay{position:fixed;inset:0;background:rgba(0,0,0,.4);z-index:10000;display:flex;align-items:flex-end;justify-content:center;animation:wapFade .15s}'
            + '@keyframes wapFade{from{opacity:0}to{opacity:1}}'
            + '.wa-pin-sheet{background:#fff;width:100%;max-width:480px;border-radius:14px 14px 0 0;padding:8px 0 calc(8px + env(safe-area-inset-bottom,0));box-shadow:0 -4px 20px rgba(0,0,0,.15);animation:wapSlide .2s ease-out}'
            + '@keyframes wapSlide{from{transform:translateY(100%)}to{transform:translateY(0)}}'
            + '.wa-pin-sheet-handle{width:36px;height:4px;background:#ddd;border-radius:2px;margin:0 auto 8px}'
            + '.wa-pin-sheet-title{padding:8px 18px;font-size:13px;color:#888;border-bottom:1px solid #f0f0f0;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}'
            + '.wa-pin-sheet-item{display:flex;align-items:center;gap:14px;padding:14px 18px;cursor:pointer;font-size:15px;color:#111;border:none;background:transparent;width:100%;text-align:left;transition:background .1s}'
            + '.wa-pin-sheet-item:hover,.wa-pin-sheet-item:active{background:#f0f2f5}'
            + '.wa-pin-sheet-ico{font-size:20px;width:24px;text-align:center}'
            + '.wa-pin-sheet-cancel{color:#888;font-weight:500;border-top:1px solid #f0f0f0;margin-top:4px}'
            + '@media(min-width:769px){.wa-pin-sheet-overlay{align-items:center}.wa-pin-sheet{max-width:320px;border-radius:14px;padding-bottom:8px}.wa-pin-sheet-handle{display:none}}';
        document.head.appendChild(s);
    }

    function markPinnedItems() {
        var items = document.querySelectorAll('#wa-items .wa-it[data-id^="rm-"]');
        items.forEach(function (el) {
            var id = el.dataset.id.replace('rm-', '');
            var info = _roomCache[id];
            if (info && info.is_pinned) {
                el.setAttribute('data-pinned', '1');
            } else {
                el.removeAttribute('data-pinned');
            }
        });
    }

    function showActionSheet(roomId, info) {
        injectCSS();
        var existing = document.getElementById('wa-pin-sheet');
        if (existing) existing.remove();

        var isPinned = !!(info && info.is_pinned);
        var roomName = (info && info.name) || 'Chat';

        var overlay = document.createElement('div');
        overlay.id = 'wa-pin-sheet';
        overlay.className = 'wa-pin-sheet-overlay';
        overlay.innerHTML = ''
            + '<div class="wa-pin-sheet" role="dialog" aria-modal="true">'
            +   '<div class="wa-pin-sheet-handle"></div>'
            +   '<div class="wa-pin-sheet-title">' + esc(roomName) + '</div>'
            +   '<button class="wa-pin-sheet-item" data-act="pin">'
            +     '<span class="wa-pin-sheet-ico">' + (isPinned ? '\u2716' : '\uD83D\uDCCC') + '</span>'
            +     '<span>' + (isPinned ? 'L\u00f6sen' : 'Anpinnen') + '</span>'
            +   '</button>'
            +   '<button class="wa-pin-sheet-item wa-pin-sheet-cancel" data-act="cancel">'
            +     '<span class="wa-pin-sheet-ico">\u2715</span><span>Abbrechen</span>'
            +   '</button>'
            + '</div>';
        document.body.appendChild(overlay);

        function close() { overlay.remove(); }
        overlay.addEventListener('click', function (e) { if (e.target === overlay) close(); });
        overlay.querySelector('[data-act="cancel"]').addEventListener('click', close);

        overlay.querySelector('[data-act="pin"]').addEventListener('click', function () {
            close();
            togglePin(roomId, !isPinned);
        });

        document.addEventListener('keydown', function onKey(e) {
            if (e.key === 'Escape') { close(); document.removeEventListener('keydown', onKey); }
        });
    }

    function togglePin(roomId) {
        if (typeof API === 'undefined' || !API.post) return;
        API.post('/chat-rooms/' + roomId + '/pin').then(function (res) {
            if (!res) {
                if (typeof Toast !== 'undefined') Toast.error('Fehler beim Pin');
                return;
            }
            if (typeof Toast !== 'undefined') {
                Toast.success(res.is_pinned ? 'Angepinnt' : 'L\u00f6sgepinnt');
            }
            if (_roomCache[roomId]) _roomCache[roomId].is_pinned = !!res.is_pinned;
            setTimeout(function () {
                if (window.WaDash && typeof WaDash.switchSection === 'function') {
                    WaDash.switchSection('chats');
                }
            }, 200);
        }).catch(function () {
            if (typeof Toast !== 'undefined') Toast.error('Verbindungsfehler');
        });
    }

    function esc(s) {
        return String(s == null ? '' : s).replace(/[&<>"]/g, function (c) {
            return ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' })[c];
        });
    }

    // ── Fetch-Hook fuer /chat-rooms → Cache ──
    if (!window._waPinFetchHooked) {
        window._waPinFetchHooked = true;
        var origFetch = window.fetch;
        window.fetch = function () {
            var args = arguments;
            var url = '';
            try { url = typeof args[0] === 'string' ? args[0] : (args[0] && args[0].url) || ''; } catch (e) { url = ''; }
            var p = origFetch.apply(this, args);
            if (!/\/chat-rooms(\?|$)/.test(url)) return p;

            return p.then(function (resp) {
                if (!resp || !resp.ok) return resp;
                var ct = resp.headers && resp.headers.get && resp.headers.get('content-type') || '';
                if (ct.indexOf('json') === -1) return resp;
                resp.clone().json().then(function (data) {
                    try {
                        var rooms = (data && data.data && data.data.rooms) || (data && data.rooms);
                        if (Array.isArray(rooms)) {
                            rooms.forEach(function (r) {
                                if (r && r.id != null) {
                                    _roomCache[r.id] = {
                                        is_pinned: !!r.is_pinned,
                                        type: r.type,
                                        name: r.type === 'dm'
                                            ? (r.partner && r.partner.name) || r.name || 'DM'
                                            : r.name || 'Gruppe'
                                    };
                                }
                            });
                            requestAnimationFrame(markPinnedItems);
                        }
                    } catch (e) { /* silent */ }
                }).catch(function () { /* silent */ });
                return resp;
            });
        };
    }

    // ── Long-Press & Context-Menu Handler (delegated) ──
    var _pressTimer = null;
    var _pressTarget = null;
    var _moved = false;
    var _startX = 0, _startY = 0;
    var _suppressClickUntil = 0; // v1.1: Ghost-Click-Suppression

    function getRoomItem(target) {
        var el = target && target.closest && target.closest('.wa-it[data-id^="rm-"]');
        return el || null;
    }

    document.addEventListener('touchstart', function (e) {
        var item = getRoomItem(e.target);
        if (!item) return;
        var t = e.touches && e.touches[0];
        _startX = t ? t.clientX : 0;
        _startY = t ? t.clientY : 0;
        _moved = false;
        _pressTarget = item;
        clearTimeout(_pressTimer);
        _pressTimer = setTimeout(function () {
            if (_moved || !_pressTarget) return;
            if (navigator.vibrate) try { navigator.vibrate(20); } catch (e2) {}
            var id = _pressTarget.dataset.id.replace('rm-', '');
            showActionSheet(id, _roomCache[id]);
            // v1.1: Click in den naechsten 700ms unterdruecken (Ghost-Click)
            _suppressClickUntil = Date.now() + 700;
            _pressTarget = null;
        }, LONG_PRESS_MS);
    }, { passive: true });

    document.addEventListener('touchmove', function (e) {
        if (!_pressTarget) return;
        var t = e.touches && e.touches[0];
        if (!t) return;
        var dx = Math.abs(t.clientX - _startX);
        var dy = Math.abs(t.clientY - _startY);
        if (dx > 8 || dy > 8) {
            _moved = true;
            clearTimeout(_pressTimer);
        }
    }, { passive: true });

    function cancelPress() {
        clearTimeout(_pressTimer);
        _pressTarget = null;
    }
    document.addEventListener('touchend', cancelPress, { passive: true });
    document.addEventListener('touchcancel', cancelPress, { passive: true });

    // v1.1: Capture-Phase Click-Blocker fuer Ghost-Clicks nach Long-Press
    document.addEventListener('click', function (e) {
        if (Date.now() < _suppressClickUntil && getRoomItem(e.target)) {
            e.stopPropagation();
            e.preventDefault();
        }
    }, true);

    // Rechts-Klick auf Desktop
    document.addEventListener('contextmenu', function (e) {
        var item = getRoomItem(e.target);
        if (!item) return;
        e.preventDefault();
        var id = item.dataset.id.replace('rm-', '');
        showActionSheet(id, _roomCache[id]);
    });

    // v1.1: MutationObserver fuer robustes markPinnedItems beim Re-Render
    function watchItems() {
        var box = document.getElementById('wa-items');
        if (!box || box._pinObserved) return false;
        box._pinObserved = true;
        var mo = new MutationObserver(function () {
            if (box._pinTick) return;
            box._pinTick = true;
            requestAnimationFrame(function () {
                box._pinTick = false;
                markPinnedItems();
            });
        });
        mo.observe(box, { childList: true, subtree: false });
        markPinnedItems();
        return true;
    }

    var bootTries = 0;
    var bootPoll = setInterval(function () {
        if (location.pathname !== '/dashboard') return;
        if (!document.getElementById('wa-items')) {
            if (++bootTries > 100) clearInterval(bootPoll);
            return;
        }
        injectCSS();
        watchItems();
    }, 300);
})();
