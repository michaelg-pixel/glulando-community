/**
 * glulando — Chat Rooms Fix v2.0
 * Komplett neuer Ansatz: document capture-phase delegation
 * - Unabhaengig von Script-Load-Order (async Scripts)
 * - Kein PageChatRoom-Patching, kein Button-Cloning
 * - Inline-Fehler statt Toast (kein Toast-Crash-Problem)
 * - Verhindert Doppel-Send via Flag
 */
(function(){

    // ── CSS: Input-Bar Layout Fix ────────────────────────────────────
    if (!document.getElementById('cr-fix-css')) {
        var s = document.createElement('style');
        s.id = 'cr-fix-css';
        s.textContent =
            '#cr-input{flex:1!important;min-width:0!important;width:auto!important}' +
            '#cr-send{flex-shrink:0!important}' +
            '.cr-input-bar{flex-wrap:nowrap!important}' +
            /* iOS kein Zoom */
            '@media(max-width:768px){#cr-input{font-size:16px!important}}';
        document.head.appendChild(s);
    }

    // ── Hilfsfunktionen ──────────────────────────────────────────────
    function getRoomId() {
        var m = location.pathname.match(/\/messages\/(\d+)/);
        return m ? m[1] : null;
    }

    function getToken() {
        return (window.State && State.token) ? State.token : localStorage.getItem('gl_token');
    }

    // Inline-Fehler im Chat anzeigen (kein Toast-Abhaengigkeit)
    function showChatError(msg) {
        var el = document.getElementById('cr-msgs');
        if (!el) { console.error('[cr-fix]', msg); return; }
        var div = document.createElement('div');
        div.className = 'cr-msg-system';
        div.style.cssText = 'color:#ef4444;font-size:12px;padding:4px 0;text-align:center;';
        div.textContent = '⚠️ ' + msg;
        el.appendChild(div);
        el.scrollTop = el.scrollHeight;
        setTimeout(function(){ if (div.parentNode) div.remove(); }, 4000);
    }

    // Optimistische Nachricht entfernen falls Send fehlschlaegt
    function removeLastOwnMsg() {
        var el = document.getElementById('cr-msgs');
        if (!el) return;
        var mine = el.querySelectorAll('.cr-msg-mine');
        if (mine.length) mine[mine.length - 1].remove();
    }

    // Nachricht ins Chat anhaengen (eigene Implementierung, kein appendMsg-Abhaengigkeit)
    function addOwnMsg(text) {
        var el = document.getElementById('cr-msgs');
        if (!el) return;
        var time = new Date().toLocaleTimeString('de-DE', {hour:'2-digit', minute:'2-digit'});
        var div = document.createElement('div');
        div.className = 'cr-msg cr-msg-mine';
        div.innerHTML =
            '<div class="cr-msg-bubble">' + _esc(text) + '</div>' +
            '<div class="cr-msg-time">' + time + '</div>';
        el.appendChild(div);
        el.scrollTop = el.scrollHeight;
    }

    function _esc(str) {
        var d = document.createElement('div');
        d.textContent = str || '';
        return d.innerHTML;
    }

    // ── Send-Logik ───────────────────────────────────────────────────
    var _sending = false;

    async function doSend() {
        var rid = getRoomId();
        if (!rid) return;
        var inp = document.getElementById('cr-input');
        if (!inp) return;
        var text = inp.value.trim();
        if (!text) return;
        if (_sending) return;
        _sending = true;

        // Input sofort leeren (verhindert Doppel-Send vom Original-Handler)
        inp.value = '';
        inp.style.height = 'auto';

        var btn = document.getElementById('cr-send');
        if (btn) { btn.disabled = true; btn.style.opacity = '0.4'; }

        // Optimistisch anzeigen
        addOwnMsg(text);

        try {
            var token = getToken();
            var res = await fetch('/api/v1/chat-rooms/' + rid + '/messages', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'Authorization': 'Bearer ' + token
                },
                credentials: 'include',
                body: JSON.stringify({ content: text })
            });

            var data = await res.json();

            if (!res.ok) {
                removeLastOwnMsg();
                showChatError((data && data.message) ? data.message : 'Fehler ' + res.status);
                inp.value = text; // Text zurueck
            }
        } catch(err) {
            removeLastOwnMsg();
            showChatError('Netzwerkfehler');
            inp.value = text;
            console.error('[cr-fix] send:', err);
        }

        if (btn) { btn.disabled = false; btn.style.opacity = ''; }
        inp.focus();
        _sending = false;
    }

    // ── Capture-Phase Delegation (hoechste Prioritaet) ───────────────
    // capture:true → laeuft VOR jedem anderen Handler auf dem Button

    // Send-Button Click
    document.addEventListener('click', function(e) {
        var btn = e.target.closest('#cr-send');
        if (!btn) return;
        if (!getRoomId()) return;
        e.stopImmediatePropagation(); // Original-Handler deaktivieren
        doSend();
    }, true);

    // Enter in Input
    document.addEventListener('keydown', function(e) {
        if (e.key !== 'Enter' || e.shiftKey) return;
        var inp = e.target;
        if (!inp || inp.id !== 'cr-input') return;
        if (!getRoomId()) return;
        e.preventDefault();
        e.stopImmediatePropagation();
        doSend();
    }, true);

    // Emoji-Panel schliessen (einmaliger Listener)
    if (!window.__crDocClickBound) {
        window.__crDocClickBound = true;
        document.addEventListener('click', function(e) {
            if (e.target.closest && (e.target.closest('.cr-emoji-toggle') || e.target.closest('.cr-emoji-panel'))) return;
            var p = document.querySelector('.cr-emoji-panel');
            if (p) p.remove();
        });
    }

})();
