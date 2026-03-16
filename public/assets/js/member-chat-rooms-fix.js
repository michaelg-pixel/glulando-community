/**
 * glulando — Chat Rooms Fix v2.1
 * v2.1: finally-Block verhindert _sending-Deadlock nach Fehler
 *       SPA-Navigation reset: _sending wird bei Route-Change zurueckgesetzt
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
            '@media(max-width:768px){#cr-input{font-size:16px!important}}';
        document.head.appendChild(s);
    }

    // ── Emoji-Panel Click-Dedup ──────────────────────────────────────
    if (!window.__crDocClickBound) {
        window.__crDocClickBound = true;
        document.addEventListener('click', function(e) {
            if (e.target.closest && (e.target.closest('.cr-emoji-toggle') || e.target.closest('.cr-emoji-panel'))) return;
            var p = document.querySelector('.cr-emoji-panel');
            if (p) p.remove();
        });
    }

    // ── Send State ───────────────────────────────────────────────────
    var _sending = false;

    // Bei SPA-Navigation: _sending zuruecksetzen
    var _lastPath = location.pathname;
    setInterval(function() {
        if (location.pathname !== _lastPath) {
            _lastPath = location.pathname;
            _sending = false;
        }
    }, 300);

    // ── Hilfsfunktionen ──────────────────────────────────────────────
    function getRoomId() {
        var m = location.pathname.match(/\/messages\/(\d+)/);
        return m ? m[1] : null;
    }

    function getToken() {
        try { if (window.State && State.token) return State.token; } catch(e) {}
        return localStorage.getItem('gl_token') || '';
    }

    function showError(msg) {
        var el = document.getElementById('cr-msgs');
        if (!el) { console.error('[cr-fix]', msg); return; }
        var d = document.createElement('div');
        d.style.cssText = 'color:#ef4444;font-size:12px;padding:4px 0;text-align:center;';
        d.textContent = '\u26A0\uFE0F ' + msg;
        el.appendChild(d);
        el.scrollTop = el.scrollHeight;
        setTimeout(function() { if (d.parentNode) d.remove(); }, 4000);
    }

    function addOwnMsg(text) {
        var el = document.getElementById('cr-msgs');
        if (!el) return;
        var time = new Date().toLocaleTimeString('de-DE', {hour:'2-digit', minute:'2-digit'});
        var d = document.createElement('div');
        d.className = 'cr-msg cr-msg-mine';
        d.innerHTML = '<div class="cr-msg-bubble">' + text.replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;') + '</div>'
            + '<div class="cr-msg-time">' + time + '</div>';
        el.appendChild(d);
        el.scrollTop = el.scrollHeight;
    }

    function removeLastOwnMsg() {
        var el = document.getElementById('cr-msgs');
        if (!el) return;
        var mine = el.querySelectorAll('.cr-msg-mine');
        if (mine.length) mine[mine.length - 1].remove();
    }

    // ── Send ─────────────────────────────────────────────────────────
    async function doSend() {
        if (_sending) return;
        var rid = getRoomId();
        if (!rid) return;
        var inp = document.getElementById('cr-input');
        if (!inp) return;
        var text = inp.value.trim();
        if (!text) return;

        _sending = true;
        inp.value = '';
        inp.style.height = 'auto';
        var btn = document.getElementById('cr-send');
        if (btn) { btn.disabled = true; btn.style.opacity = '0.4'; }

        addOwnMsg(text);

        try {
            var res = await fetch('/api/v1/chat-rooms/' + rid + '/messages', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Authorization': 'Bearer ' + getToken()
                },
                credentials: 'include',
                body: JSON.stringify({ content: text })
            });
            var data = await res.json();
            if (!res.ok) {
                removeLastOwnMsg();
                showError((data && data.message) || 'Fehler ' + res.status);
                inp.value = text;
            }
        } catch(err) {
            removeLastOwnMsg();
            showError('Netzwerkfehler');
            inp.value = text;
            console.error('[cr-fix] send:', err);
        } finally {
            // IMMER: Flag + Button zuruecksetzen
            _sending = false;
            if (btn) { btn.disabled = false; btn.style.opacity = ''; }
            if (inp) inp.focus();
        }
    }

    // ── Capture-Phase Delegation ─────────────────────────────────────
    document.addEventListener('click', function(e) {
        if (!e.target.closest('#cr-send')) return;
        if (!getRoomId()) return;
        e.stopImmediatePropagation();
        doSend();
    }, true);

    document.addEventListener('keydown', function(e) {
        if (e.key !== 'Enter' || e.shiftKey) return;
        if (!e.target || e.target.id !== 'cr-input') return;
        if (!getRoomId()) return;
        e.preventDefault();
        e.stopImmediatePropagation();
        doSend();
    }, true);

})();
