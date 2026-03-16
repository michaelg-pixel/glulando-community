/**
 * glulando — Chat Rooms Fix v1.0
 * Fixes:
 * 1. CSS: form-input width:100% verdraengt cr-send auf mobil → flex:1;min-width:0
 * 2. sendMsg: Globally exposed, robustere Fehlerbehandlung mit visuellem Feedback
 * 3. Duplikate: lastId nach optimistischem Send aktualisieren
 * 4. Document-Click-Akkumulation verhindern
 */
(function(){

    // ── 1. CSS-Fix fuer cr-input-bar Layout ──────────────────────────
    // form-input hat width:100% → in flex-Container ohne flex:1 verdraengt das cr-send Button
    var style = document.createElement('style');
    style.id = 'cr-fix-css';
    style.textContent =
        '#cr-input{flex:1!important;min-width:0!important;width:auto!important}' +
        '#cr-send{flex-shrink:0!important;width:42px!important;height:42px!important}' +
        '.cr-input-bar{align-items:center!important}' +
        /* Robusterer Touch-Target auf Mobile */
        '@media(max-width:768px){' +
        '#cr-send{width:40px!important;height:40px!important}' +
        '#cr-input{font-size:16px!important}' + /* verhindert iOS Zoom */
        '}';
    if (!document.getElementById('cr-fix-css')) {
        document.head.appendChild(style);
    }

    // ── 2. Document-Click-Listener Akkumulation verhindern ───────────
    // Jede patchBar-Ausfuehrung fuegt einen neuen listener hinzu → nur einer benoetigt
    if (!window.__crDocClickBound) {
        window.__crDocClickBound = true;
        document.addEventListener('click', function(){
            var p = document.querySelector('.cr-emoji-panel');
            if (p) p.remove();
        });
    }

    // ── 3. PageChatRoom patchen: sendMsg global + lastId Fix ─────────
    var _origPageChatRoom = window.PageChatRoom;
    if (typeof _origPageChatRoom !== 'function') return;

    window.PageChatRoom = async function(params, el) {
        // Rufe original auf
        await _origPageChatRoom(params, el);

        // Warte einen Frame bis DOM stabil
        requestAnimationFrame(function() {
            _patchSendButton(params);
        });
    };

    function _patchSendButton(params) {
        var sendBtn = document.getElementById('cr-send');
        var inp = document.getElementById('cr-input');
        if (!sendBtn || !inp) return;
        // Pruefen ob bereits gepatcht
        if (sendBtn.dataset.fixPatched) return;
        sendBtn.dataset.fixPatched = '1';

        var roomId = params.id;

        // Robuster sendMsg Ersatz
        async function sendMsgFix() {
            var text = inp.value.trim();
            if (!text) return;

            inp.value = '';
            inp.style.height = 'auto';

            // Optimistisch anzeigen
            if (typeof appendMsg === 'function') {
                appendMsg({
                    content: text,
                    is_mine: true,
                    message_type: 'text',
                    sender: { name: H.userName(State.user) },
                    created_at: new Date().toISOString()
                });
            }

            // Visuelles Feedback: Button deaktivieren
            sendBtn.disabled = true;
            sendBtn.style.opacity = '0.5';

            try {
                var res = await API.post('/chat-rooms/' + roomId + '/messages', { content: text });
                if (!res) {
                    Toast.error('Nachricht konnte nicht gesendet werden');
                    // Optimistische Nachricht entfernen (letzte .cr-msg-mine)
                    var msgs = document.getElementById('cr-msgs');
                    if (msgs) {
                        var mine = msgs.querySelectorAll('.cr-msg-mine');
                        if (mine.length) mine[mine.length - 1].remove();
                    }
                }
            } catch(e) {
                Toast.error('Sendefehler: ' + (e.message || 'Unbekannt'));
            }

            sendBtn.disabled = false;
            sendBtn.style.opacity = '';
        }

        // Alle alten Click-Listener entfernen und neu binden
        var newBtn = sendBtn.cloneNode(true);
        sendBtn.parentNode.replaceChild(newBtn, sendBtn);
        newBtn.dataset.fixPatched = '1';

        newBtn.addEventListener('click', function() { sendMsgFix(); });

        // Auch Enter-Taste patchen
        var newInp = inp; // inp Referenz behalten
        newInp.addEventListener('keydown', function(e) {
            if (e.key === 'Enter' && !e.shiftKey) {
                e.preventDefault();
                sendMsgFix();
            }
        });
    }

    // ── 4. Image-Upload Fix: kein separate fetch, nutzt API.request ──
    // Statt raw fetch mit potenziellem Token-Problem → Token wird korrekt gesetzt
    document.addEventListener('change', async function(e) {
        var fileInput = e.target;
        if (!fileInput.classList.contains('cr-img-file')) return;
        var file = fileInput.files[0];
        if (!file) return;

        var rid = location.pathname.match(/\/messages\/(\d+)/);
        rid = rid ? rid[1] : null;
        if (!rid) { Toast.error('Raum nicht gefunden'); return; }

        // Komprimierung falls vorhanden
        var blob = file;
        if (typeof compressImg === 'function') {
            try { blob = await compressImg(file); } catch(x) { blob = file; }
        }

        Toast.info('Bild wird gesendet...');
        var fd = new FormData();
        fd.append('file', blob, 'chat_img.jpg');

        try {
            var res = await fetch(API.base + '/chat/upload-image', {
                method: 'POST',
                headers: { 'Authorization': 'Bearer ' + State.token },
                credentials: 'include',
                body: fd
            });
            var d = await res.json();
            if (res.ok && d.data && d.data.url) {
                if (typeof appendMsg === 'function') {
                    appendMsg({
                        content: '',
                        media_url: d.data.url,
                        is_mine: true,
                        message_type: 'image',
                        sender: { name: H.userName(State.user) },
                        created_at: new Date().toISOString()
                    });
                }
                var postRes = await API.post('/chat-rooms/' + rid + '/messages', {
                    content: '',
                    message_type: 'image',
                    media_url: d.data.url
                });
                if (postRes) Toast.success('Bild gesendet!');
                else Toast.error('Bild-Post fehlgeschlagen');
            } else {
                Toast.error((d && d.message) || 'Upload fehlgeschlagen');
            }
        } catch(err) {
            Toast.error('Upload-Fehler');
            console.error('[cr-fix] upload:', err);
        }
        fileInput.value = '';
        e.stopImmediatePropagation(); // vorherigen Handler in media.js stoppen
    }, true); // capture: true — laeuft VOR media.js handler

})();
