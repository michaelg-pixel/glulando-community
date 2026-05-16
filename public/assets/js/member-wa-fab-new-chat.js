/**
 * member-wa-fab-new-chat.js v1.0 (16.05.2026)
 * FAB im /dashboard oeffnet ein Modal mit Member-Suche fuer schnellen Chat-Start.
 * Ersetzt den vorherigen Workaround (FAB klickt 3-Punkte-Menue oben rechts),
 * der besonders auf Mobile verwirrend war.
 *
 * Features:
 *  - Bottom-Sheet auf Mobile, zentriertes Modal auf Desktop
 *  - Live-Suche in Member-Liste (Name, Vorname, Email)
 *  - Avatar + Name + Email pro Eintrag
 *  - Click auf Member → POST /chat-rooms/dm/{id} → Navigation /messages/{room_id}
 *  - Sekundaer-Action: "Neue Gruppe" oeffnet bestehenden showCreateGroupModal()
 *  - Fake-Members (ID >= 900000) werden ausgeblendet (Memory-Regel)
 */
(function () {
    'use strict';

    function injectCSS() {
        if (document.getElementById('wa-fab-chat-css')) return;
        var s = document.createElement('style');
        s.id = 'wa-fab-chat-css';
        s.textContent = ''
            + '.wfn-overlay{position:fixed;inset:0;background:rgba(0,0,0,.45);z-index:9998;display:flex;align-items:center;justify-content:center;animation:wfnFade .15s}'
            + '@keyframes wfnFade{from{opacity:0}to{opacity:1}}'
            + '.wfn-modal{background:#fff;border-radius:14px;width:min(440px,calc(100vw - 24px));max-height:80vh;display:flex;flex-direction:column;overflow:hidden;box-shadow:0 16px 48px rgba(0,0,0,.25);animation:wfnSlide .18s}'
            + '@keyframes wfnSlide{from{transform:translateY(10px);opacity:.7}to{transform:translateY(0);opacity:1}}'
            + '.wfn-head{padding:14px 16px;display:flex;align-items:center;justify-content:space-between;border-bottom:1px solid #eee}'
            + '.wfn-head h3{margin:0;font-size:17px;font-weight:600}'
            + '.wfn-close{background:none;border:none;font-size:22px;line-height:1;cursor:pointer;color:#666;padding:4px 8px;border-radius:6px}'
            + '.wfn-close:hover{background:#f0f0f0}'
            + '.wfn-search{padding:10px 14px;border-bottom:1px solid #eee}'
            + '.wfn-search input{width:100%;padding:9px 12px;border:1px solid #ddd;border-radius:10px;font-size:14px;outline:none;box-sizing:border-box}'
            + '.wfn-search input:focus{border-color:#00a884}'
            + '.wfn-list{flex:1;overflow-y:auto;-webkit-overflow-scrolling:touch}'
            + '.wfn-item{display:flex;align-items:center;gap:12px;padding:10px 16px;cursor:pointer;border-bottom:1px solid #f5f5f5;transition:background .1s}'
            + '.wfn-item:hover,.wfn-item:active{background:#f0f2f5}'
            + '.wfn-item:last-child{border-bottom:none}'
            + '.wfn-av{width:40px;height:40px;border-radius:50%;background:#dfe5e7;color:#54656f;display:flex;align-items:center;justify-content:center;font-weight:600;font-size:14px;flex-shrink:0;overflow:hidden}'
            + '.wfn-av img{width:100%;height:100%;object-fit:cover}'
            + '.wfn-info{flex:1;min-width:0}'
            + '.wfn-name{font-size:14px;font-weight:600;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;color:#111}'
            + '.wfn-mail{font-size:12px;opacity:.55;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}'
            + '.wfn-empty{padding:32px 16px;text-align:center;opacity:.5;font-size:13px}'
            + '.wfn-foot{padding:10px 14px;border-top:1px solid #eee;display:flex;gap:8px}'
            + '.wfn-btn-group{flex:1;background:#00a884;color:#fff;border:none;padding:10px;border-radius:10px;font-size:14px;font-weight:600;cursor:pointer}'
            + '.wfn-btn-group:hover{background:#008f73}'
            + '@media(max-width:768px){'
            + '.wfn-overlay{align-items:flex-end}'
            + '.wfn-modal{width:100%;max-height:85vh;border-radius:16px 16px 0 0;padding-bottom:env(safe-area-inset-bottom,0)}'
            + '.wfn-head{padding:14px 16px 10px}'
            + '.wfn-head::before{content:"";position:absolute;top:6px;left:50%;transform:translateX(-50%);width:36px;height:4px;border-radius:2px;background:#ddd}'
            + '.wfn-head{position:relative}'
            + '}';
        document.head.appendChild(s);
    }

    function avatarHtml(u) {
        if (u.avatar_url) {
            return '<div class="wfn-av"><img src="' + escAttr(u.avatar_url) + '" alt=""></div>';
        }
        var ini = ((u.first_name || u.name || u.email || '?')[0] || '?').toUpperCase();
        return '<div class="wfn-av">' + esc(ini) + '</div>';
    }

    function esc(s) {
        return String(s == null ? '' : s).replace(/[&<>"]/g, function (c) {
            return ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' })[c];
        });
    }
    function escAttr(s) { return esc(s).replace(/'/g, '&#39;'); }

    async function loadMembers() {
        // Versuche /admin/members zuerst, dann /users (je nach Rolle)
        var endpoints = ['/admin/members?limit=100', '/users?limit=100'];
        for (var i = 0; i < endpoints.length; i++) {
            try {
                var res = await API.get(endpoints[i]);
                if (!res) continue;
                var list = res.members || res.users || res.data || [];
                if (Array.isArray(list) && list.length) return list;
            } catch (e) { /* try next */ }
        }
        return [];
    }

    function openModal() {
        injectCSS();
        // Doppel-Open verhindern
        if (document.getElementById('wfn-overlay')) return;

        var meId = (typeof State !== 'undefined' && State.user && State.user.id) || 0;

        var overlay = document.createElement('div');
        overlay.id = 'wfn-overlay';
        overlay.className = 'wfn-overlay';
        overlay.innerHTML = ''
            + '<div class="wfn-modal" role="dialog" aria-modal="true">'
            +   '<div class="wfn-head"><h3>Neuer Chat</h3>'
            +     '<button class="wfn-close" aria-label="Schliessen">&times;</button></div>'
            +   '<div class="wfn-search"><input type="text" placeholder="Mitglied suchen..." autocomplete="off"></div>'
            +   '<div class="wfn-list" id="wfn-list"><div class="wfn-empty">Lade Mitglieder...</div></div>'
            +   '<div class="wfn-foot"><button class="wfn-btn-group">+ Neue Gruppe</button></div>'
            + '</div>';
        document.body.appendChild(overlay);

        function close() { overlay.remove(); }
        overlay.addEventListener('click', function (e) { if (e.target === overlay) close(); });
        overlay.querySelector('.wfn-close').addEventListener('click', close);

        // Esc-Key
        var onKey = function (e) {
            if (e.key === 'Escape') { close(); document.removeEventListener('keydown', onKey); }
        };
        document.addEventListener('keydown', onKey);

        // Gruppe-Button
        overlay.querySelector('.wfn-btn-group').addEventListener('click', function () {
            close();
            if (typeof showCreateGroupModal === 'function') {
                showCreateGroupModal();
            } else if (typeof Toast !== 'undefined') {
                Toast.info('Gruppen-Modal nicht verfuegbar');
            }
        });

        // Members laden + rendern
        loadMembers().then(function (members) {
            var list = overlay.querySelector('#wfn-list');
            if (!list) return;

            // Self + Fake-Members ausblenden
            var filtered = (members || []).filter(function (m) {
                var id = parseInt(m.id, 10);
                return id && id !== meId && id < 900000;
            });

            if (!filtered.length) {
                list.innerHTML = '<div class="wfn-empty">Noch keine anderen Mitglieder.</div>';
                return;
            }

            function render(query) {
                var q = (query || '').toLowerCase().trim();
                var matched = !q ? filtered : filtered.filter(function (m) {
                    var hay = ((m.first_name || '') + ' ' + (m.name || '') + ' ' + (m.email || '')).toLowerCase();
                    return hay.indexOf(q) !== -1;
                });
                if (!matched.length) {
                    list.innerHTML = '<div class="wfn-empty">Keine Treffer.</div>';
                    return;
                }
                list.innerHTML = matched.map(function (m) {
                    var displayName = (m.first_name && m.name && m.first_name !== m.name)
                        ? (m.first_name + ' ' + m.name)
                        : (m.first_name || m.name || m.email || 'Mitglied');
                    return '<div class="wfn-item" data-uid="' + parseInt(m.id, 10) + '">'
                        + avatarHtml(m)
                        + '<div class="wfn-info">'
                        +   '<div class="wfn-name">' + esc(displayName) + '</div>'
                        +   '<div class="wfn-mail">' + esc(m.email || '') + '</div>'
                        + '</div></div>';
                }).join('');

                list.querySelectorAll('.wfn-item').forEach(function (el) {
                    el.addEventListener('click', function () { startDm(parseInt(el.dataset.uid, 10), close); });
                });
            }

            render('');

            var input = overlay.querySelector('.wfn-search input');
            if (input) {
                input.addEventListener('input', function (e) { render(e.target.value); });
                // Auto-focus auf Desktop (auf Mobile triggert das Keyboard-Popup, kann stoeren)
                if (window.matchMedia && !window.matchMedia('(max-width: 768px)').matches) {
                    setTimeout(function () { input.focus(); }, 100);
                }
            }
        });
    }

    function startDm(userId, closeFn) {
        if (!userId) return;
        API.post('/chat-rooms/dm/' + userId).then(function (res) {
            if (res && res.room_id) {
                if (typeof closeFn === 'function') closeFn();
                if (typeof Router !== 'undefined') {
                    Router.navigate('/messages/' + res.room_id);
                }
            } else if (typeof Toast !== 'undefined') {
                Toast.error('Chat konnte nicht gestartet werden');
            }
        }).catch(function () {
            if (typeof Toast !== 'undefined') Toast.error('Verbindungsfehler');
        });
    }

    // FAB-Handler ueberschreiben (replaceNode trick)
    function rebindFab() {
        var fab = document.getElementById('wa-fab');
        if (!fab || fab._wfnBound) return;
        // Bestehende Listener neutralisieren durch Klonen
        var clone = fab.cloneNode(true);
        clone._wfnBound = true;
        fab.parentNode.replaceChild(clone, fab);
        clone.addEventListener('click', function (e) {
            e.preventDefault();
            e.stopPropagation();
            openModal();
        });
    }

    // Wait fuer Dashboard-Mount, dann FAB rebinden
    var tries = 0;
    var poll = setInterval(function () {
        if (location.pathname !== '/dashboard') return;
        if (document.getElementById('wa-fab')) {
            rebindFab();
            // Nicht clearen — FAB kann bei Navigation neu erstellt werden
        }
        if (++tries > 200) clearInterval(poll); // max ~40 sec
    }, 200);

    // Bei Route-Wechsel zurueck auf /dashboard erneut binden
    if (typeof Router !== 'undefined' && Router.resolve && !Router._wfnHooked) {
        Router._wfnHooked = true;
        var origResolve = Router.resolve;
        Router.resolve = function () {
            var r = origResolve.apply(this, arguments);
            if (location.pathname === '/dashboard') {
                setTimeout(rebindFab, 300);
            }
            return r;
        };
    }
})();
