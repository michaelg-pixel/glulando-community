/**
 * glulando — Chat Rooms Fix v3.1
 * v3.1: doppelter rAF verhindert Race Condition mit PageChatRoom Listener-Binding
 *
 * Root Cause v3.0:
 * MutationObserver feuert SOFORT wenn #cr-send im DOM erscheint.
 * PageChatRoom bindet sendMsg-Listener erst DANACH (nach await API.get).
 * → sendMsg landet auf dem bereits geklonten Button → Doppel-Send.
 *
 * Fix: Nach DOM-Erscheinen 2x requestAnimationFrame warten.
 * Dann sind alle synchronen Listener gebunden → sicheres Klonen.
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

    // ── Emoji-Panel: nur ein Listener ────────────────────────────────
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
        btn.disabled = true;
        btn.style.opacity = '0.4';

        if (typeof appendMsg === 'function') {
            try {
                appendMsg({
                    content: text, is_mine: true, message_type: 'text',
                    sender: { name: '' }, created_at: new Date().toISOString()
                });
            } catch(x) {}
        }

        try {
            // API.post nutzen (hat Token-Handling, Refresh, korrekte Headers)
            var res = await API.post('/chat-rooms/' + rid + '/messages', { content: text });
            if (!res) {
                showError('Senden fehlgeschlagen');
                inp.value = text;
            }
        } catch(err) {
            showError('Fehler beim Senden');
            inp.value = text;
            console.error('[cr-fix]', err);
        } finally {
            _sending = false;
            btn.disabled = false;
            btn.style.opacity = '';
            inp.focus();
        }
    }

    // ── MutationObserver + doppelter rAF ─────────────────────────────
    // rAF 1: Browser hat Layout berechnet
    // rAF 2: PageChatRoom hat synchrone Listener gebunden
    // → JETZT klonen → alte Listener weg → nur unser Handler
    var _observer = new MutationObserver(function() {
        var btn = document.getElementById('cr-send');
        if (!btn || btn.dataset.crOwned) return;
        var rid = getRoomId();
        if (!rid) return;

        // Sofort markieren damit Observer nicht doppelt feuert
        btn.dataset.crOwned = 'pending';

        requestAnimationFrame(function() {
            requestAnimationFrame(function() {
                var btn2 = document.getElementById('cr-send');
                var inp2 = document.getElementById('cr-input');
                if (!btn2 || !inp2) return;

                // Klonen entfernt ALLE addEventListener-Listener (inkl. PageChatRoom sendMsg)
                var newBtn = btn2.cloneNode(true);
                newBtn.dataset.crOwned = '1';
                btn2.parentNode.replaceChild(newBtn, btn2);

                var newInp = inp2.cloneNode(true);
                inp2.parentNode.replaceChild(newInp, inp2);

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
        });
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
