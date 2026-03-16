/**
 * glulando — Chat Rooms Fix v1.1
 * v1.1: Upload-Handler entfernt (Konflikt mit media.js), nur CSS + Send-Fix
 * Fixes:
 * 1. CSS: form-input width:100% verdraengt cr-send auf Mobile → flex:1;min-width:0
 * 2. Click-Listener Akkumulation aus media.js verhindern
 * 3. Toast-Absicherung beim Send
 */
(function(){

    // ── 1. CSS-Fix: Input-Bar Layout ────────────────────────────────
    var style = document.createElement('style');
    style.id = 'cr-fix-css';
    style.textContent =
        '#cr-input{flex:1!important;min-width:0!important;width:auto!important}' +
        '#cr-send{flex-shrink:0!important;width:42px!important;height:42px!important}' +
        '.cr-input-bar{align-items:center!important;flex-wrap:nowrap!important}' +
        '@media(max-width:768px){' +
        '#cr-send{width:40px!important;height:40px!important}' +
        '#cr-input{font-size:16px!important}' +
        '}';
    if (!document.getElementById('cr-fix-css')) {
        document.head.appendChild(style);
    }

    // ── 2. Click-Listener-Dedup: Emoji-Panel ────────────────────────
    // media.js fuegt bei jedem patchBar-Aufruf einen neuen document-click-Listener hinzu
    // Guard verhindert Stapeln
    if (!window.__crDocClickBound) {
        window.__crDocClickBound = true;
        document.addEventListener('click', function(e){
            if (e.target.closest('.cr-emoji-toggle') || e.target.closest('.cr-emoji-panel')) return;
            var p = document.querySelector('.cr-emoji-panel');
            if (p) p.remove();
        });
    }

    // ── 3. PageChatRoom: robuster sendMsg ────────────────────────────
    var _origPageChatRoom = window.PageChatRoom;
    if (typeof _origPageChatRoom !== 'function') return;

    window.PageChatRoom = async function(params, el) {
        await _origPageChatRoom(params, el);
        // Nach DOM-Aufbau Send-Button absichern
        setTimeout(function(){ _patchSend(params.id); }, 200);
    };

    function _patchSend(roomId) {
        var sendBtn = document.getElementById('cr-send');
        var inp = document.getElementById('cr-input');
        if (!sendBtn || !inp || sendBtn.dataset.crFixed) return;
        sendBtn.dataset.crFixed = '1';

        // Neuen Klone ohne alte Listener
        var newBtn = sendBtn.cloneNode(true);
        sendBtn.parentNode.replaceChild(newBtn, sendBtn);
        newBtn.dataset.crFixed = '1';

        async function doSend() {
            var text = inp.value.trim();
            if (!text) return;
            inp.value = '';
            inp.style.height = 'auto';

            if (typeof appendMsg === 'function') {
                appendMsg({
                    content: text,
                    is_mine: true,
                    message_type: 'text',
                    sender: { name: (State && State.user) ? (H.userName(State.user)) : '' },
                    created_at: new Date().toISOString()
                });
            }

            newBtn.disabled = true;
            newBtn.style.opacity = '0.5';

            try {
                var res = await API.post('/chat-rooms/' + roomId + '/messages', { content: text });
                if (!res) {
                    // Optimistische Nachricht rueckgaengig machen
                    var msgs = document.getElementById('cr-msgs');
                    if (msgs) {
                        var mine = msgs.querySelectorAll('.cr-msg-mine');
                        if (mine.length) mine[mine.length - 1].remove();
                    }
                    try { Toast.error('Senden fehlgeschlagen'); } catch(x){}
                }
            } catch(err) {
                console.error('[cr-fix] send error:', err);
                try { Toast.error('Sendefehler'); } catch(x){}
            }

            newBtn.disabled = false;
            newBtn.style.opacity = '';
            inp.focus();
        }

        newBtn.addEventListener('click', function(){ doSend(); });

        inp.addEventListener('keydown', function(e){
            if (e.key === 'Enter' && !e.shiftKey) {
                e.preventDefault();
                doSend();
            }
        });
    }

})();
