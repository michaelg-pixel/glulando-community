/**
 * glulando — Chat Rooms Fix v3.0
 * Root Cause: capture:true auf document stoppt NICHT direkte Listener am #cr-send Button.
 * Beide Handler (original + fix) laufen → Doppel-Send + Race Condition.
 * Fix: MutationObserver → Button sofort klonen → alle alten Listener entfernt → neu binden.
 */
(function(){

    // ── CSS ──────────────────────────────────────────────────────────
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

    // ── Emoji-Panel: nur einmal ──────────────────────────────────────
    if (!window.__crDocClickBound) {
        window.__crDocClickBound = true;
        document.addEventListener('click', function(e) {
            if (e.target.closest && (e.target.closest('.cr-emoji-toggle') || e.target.closest('.cr-emoji-panel'))) return;
            var p = document.querySelector('.cr-emoji-panel');
            if (p) p.remove();
        });
    }

    // ── Helpers ──────────────────────────────────────────────────────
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

    // ── Send ─────────────────────────────────────────────────────────
    var _sending = false;

    async function doSend(btn, inp, rid) {
        if (_sending) return;
        var text = inp.value.trim();
        if (!text) return;
        _sending = true;

        inp.value = '';
        inp.style.height = 'auto';
        btn.disabled = true;
        btn.style.opacity = '0.4';

        // Optimistisch anzeigen via original appendMsg
        if (typeof appendMsg === 'function') {
            try {
                appendMsg({
                    content: text, is_mine: true, message_type: 'text',
                    sender: { name: '' }, created_at: new Date().toISOString()
                });
            } catch(x) {}
        }

        try {
            var res = await fetch('/api/v1/chat-rooms/' + rid + '/messages', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'Authorization': 'Bearer ' + getToken() },
                credentials: 'include',
                body: JSON.stringify({ content: text })
            });
            var data = await res.json();
            if (!res.ok) {
                showError((data && data.message) || 'Fehler ' + res.status);
                inp.value = text; // Text zurueck
            }
        } catch(err) {
            showError('Netzwerkfehler');
            inp.value = text;
            console.error('[cr-fix] send:', err);
        } finally {
            _sending = false;
            btn.disabled = false;
            btn.style.opacity = '';
            inp.focus();
        }
    }

    // ── MutationObserver: Button + Input direkt uebernehmen ──────────
    // Sobald #cr-send im DOM erscheint → klonen (alle alten Listener weg) → neu binden.
    // Kein Timing-Problem, kein Doppel-Send.
    var _observer = new MutationObserver(function() {
        var btn = document.getElementById('cr-send');
        var inp = document.getElementById('cr-input');
        var rid = getRoomId();
        if (!btn || !inp || !rid || btn.dataset.crOwned) return;

        // Klonen entfernt alle addEventListener-Listener
        var newBtn = btn.cloneNode(true);
        newBtn.dataset.crOwned = '1';
        btn.parentNode.replaceChild(newBtn, btn);

        // Input klonen (Enter-Handler)
        var newInp = inp.cloneNode(true);
        inp.parentNode.replaceChild(newInp, inp);

        newBtn.addEventListener('click', function() {
            doSend(newBtn, newInp, rid);
        });

        newInp.addEventListener('keydown', function(e) {
            if (e.key === 'Enter' && !e.shiftKey) {
                e.preventDefault();
                doSend(newBtn, newInp, rid);
            }
        });

        newInp.focus();
    });

    _observer.observe(document.body, { childList: true, subtree: true });

    // ── _sending reset bei SPA-Navigation ───────────────────────────
    var _lastPath = location.pathname;
    setInterval(function() {
        if (location.pathname !== _lastPath) {
            _lastPath = location.pathname;
            _sending = false;
        }
    }, 300);

})();
