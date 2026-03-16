/**
 * glulando — Chat Rooms Fix v3.2
 *
 * Root Cause (alle Vorgaenger-Versionen):
 * MutationObserver klont #cr-send BEVOR PageChatRoom seinen sendMsg-Listener bindet
 * (PageChatRoom hat ein "await API.get" dazwischen).
 * Nach dem await bindet PageChatRoom seinen Handler auf den geklonten Button → Doppel-Send.
 *
 * Fix: PageChatRoom monkey-patchen. Nach dem vollstaendigen await klonen
 * → alle Listener sind gebunden → clone entfernt sie alle → nur unser Handler bleibt.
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

        // Optimistisch anzeigen
        if (typeof appendMsg === 'function') {
            try { appendMsg({ content: text, is_mine: true, message_type: 'text', sender: { name: '' }, created_at: new Date().toISOString() }); }
            catch(x) {}
        }

        try {
            var res = await API.post('/chat-rooms/' + rid + '/messages', { content: text });
            if (!res) inp.value = text; // Fehlermeldung kommt von API.post
        } catch(err) {
            inp.value = text;
            console.error('[cr-fix]', err);
        } finally {
            _sending = false;
            btn.disabled = false;
            btn.style.opacity = '';
            inp.focus();
        }
    }

    // ── Monkey-Patch PageChatRoom ─────────────────────────────────────
    // Warten bis PageChatRoom geladen ist (async Scripts-JSON Load)
    function patchPageChatRoom() {
        if (typeof PageChatRoom === 'undefined') {
            setTimeout(patchPageChatRoom, 50);
            return;
        }
        if (window.__crPageChatRoomPatched) return;
        window.__crPageChatRoomPatched = true;

        var _orig = PageChatRoom;
        window.PageChatRoom = async function(params, el) {
            _sending = false; // Reset bei jedem Raumwechsel

            // Original vollstaendig ausführen (inkl. aller awaits + Listener-Bindings)
            await _orig(params, el);

            // JETZT sind ALLE Listener gebunden (inkl. PageChatRoom sendMsg)
            // Klonen entfernt sie physisch
            var btn = document.getElementById('cr-send');
            var inp = document.getElementById('cr-input');
            if (!btn || !inp) return;

            var newBtn = btn.cloneNode(true);
            btn.parentNode.replaceChild(newBtn, btn);

            var newInp = inp.cloneNode(true);
            inp.parentNode.replaceChild(newInp, inp);

            // Nur unser Handler
            newBtn.addEventListener('click', function() {
                doSend(newBtn, newInp, params.id);
            });
            newInp.addEventListener('keydown', function(e) {
                if (e.key === 'Enter' && !e.shiftKey) {
                    e.preventDefault();
                    doSend(newBtn, newInp, params.id);
                }
            });

            newInp.focus();
        };
    }

    patchPageChatRoom();

})();
