/**
 * glulando — Chat Rooms Voice Patch v1.1
 * v1.1: __crUpdateLastId nach Voice-POST (verhindert Doppel-Anzeige durch Polling)
 * v1.0: Ersetzt SpeechRecognition durch echte Audio-Aufnahme (MediaRecorder API)
 * iOS-kompatibel (audio/mp4), max 60s, Upload via /api/v1/upload/voice (Base64)
 */
(function () {
    'use strict';

    var MAX_SEC = 60;
    var recState = { recorder: null, chunks: [], timer: null, running: false, sec: 0 };

    function safeToast(type, msg) {
        try { if (window.Toast) Toast[type](msg); } catch (e) {}
    }

    function getMimeType() {
        var types = ['audio/webm;codecs=opus', 'audio/webm', 'audio/mp4', 'audio/ogg'];
        for (var i = 0; i < types.length; i++) {
            if (MediaRecorder.isTypeSupported && MediaRecorder.isTypeSupported(types[i])) return types[i];
        }
        return '';
    }

    function getRoomId() {
        var m = location.pathname.match(/\/messages\/(\d+)/);
        return m ? m[1] : null;
    }

    function blobToBase64(blob) {
        return new Promise(function (resolve, reject) {
            var r = new FileReader();
            r.onload = function () { resolve(r.result); };
            r.onerror = function () { reject(new Error('Base64-Fehler')); };
            r.readAsDataURL(blob);
        });
    }

    async function uploadAndSend(blob, btn) {
        try {
            safeToast('info', 'Wird gesendet...');
            var base64 = await blobToBase64(blob);
            var token = (window.State && State.token) ? State.token : localStorage.getItem('gl_token');
            var res = await fetch('/api/v1/upload/voice', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'Authorization': 'Bearer ' + token },
                credentials: 'include',
                body: JSON.stringify({ audio_base64: base64, purpose: 'chat' })
            });
            var d = await res.json();
            if (!res.ok || !d.data || !d.data.url) {
                safeToast('error', (d && d.message) || 'Upload fehlgeschlagen');
                return;
            }
            var rid = getRoomId();
            if (!rid) { safeToast('error', 'Kein aktiver Chat'); return; }

            // Optimistisch anzeigen
            if (typeof appendMsg === 'function') {
                appendMsg({ content: '', media_url: d.data.url, is_mine: true, message_type: 'voice', sender: { name: H.userName(State.user) }, created_at: new Date().toISOString() });
            }

            var postRes = await fetch('/api/v1/chat-rooms/' + rid + '/messages', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'Authorization': 'Bearer ' + token },
                credentials: 'include',
                body: JSON.stringify({ content: '', message_type: 'voice', media_url: d.data.url })
            });
            if (postRes.ok) {
                safeToast('success', 'Sprachnachricht gesendet!');
                // v1.1: lastId updaten damit Polling diese Nachricht nicht nochmal anhaengt
                try {
                    var postData = await postRes.json();
                    var newId = postData && postData.message && postData.message.id;
                    if (newId && typeof window.__crUpdateLastId === 'function') window.__crUpdateLastId(newId);
                } catch (e) {}
            } else {
                safeToast('error', 'Senden fehlgeschlagen');
            }
        } catch (err) {
            console.error('[voice] upload error:', err);
            safeToast('error', 'Fehler beim Senden');
        } finally {
            resetBtn(btn);
        }
    }

    function stopRecording(btn, send) {
        clearInterval(recState.timer);
        recState.running = false;
        try { if (recState.recorder && recState.recorder.state !== 'inactive') recState.recorder.stop(); } catch (e) {}
        if (!send) {
            recState.chunks = [];
            resetBtn(btn);
        }
    }

    function resetBtn(btn) {
        if (!btn) return;
        btn.textContent = '\uD83C\uDF99\uFE0F';
        btn.title = 'Sprachnachricht';
        btn.classList.remove('cr-recording');
        btn.dataset.vrState = '';
    }

    function updateBtnTimer(btn) {
        var remaining = MAX_SEC - recState.sec;
        btn.textContent = '\u23F9\uFE0F ' + remaining + 's';
    }

    async function startRecording(btn) {
        if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
            safeToast('error', 'Mikrofon wird in diesem Browser nicht unterstuetzt');
            return;
        }
        try {
            var stream = await navigator.mediaDevices.getUserMedia({ audio: true });
            var mime = getMimeType();
            var options = mime ? { mimeType: mime } : {};
            recState.recorder = new MediaRecorder(stream, options);
            recState.chunks = [];
            recState.sec = 0;
            recState.running = true;

            recState.recorder.ondataavailable = function (e) {
                if (e.data && e.data.size > 0) recState.chunks.push(e.data);
            };

            recState.recorder.onstop = function () {
                stream.getTracks().forEach(function (t) { t.stop(); });
                if (!recState.chunks.length) { resetBtn(btn); return; }
                var finalMime = mime || 'audio/webm';
                var blob = new Blob(recState.chunks, { type: finalMime });
                if (blob.size < 500) { safeToast('error', 'Aufnahme zu kurz'); resetBtn(btn); return; }
                uploadAndSend(blob, btn);
            };

            recState.recorder.start(200);
            btn.classList.add('cr-recording');
            btn.dataset.vrState = 'recording';
            updateBtnTimer(btn);
            safeToast('info', '\uD83C\uDF99\uFE0F Aufnahme... Nochmal tippen zum Senden');

            recState.timer = setInterval(function () {
                recState.sec++;
                updateBtnTimer(btn);
                if (recState.sec >= MAX_SEC) stopRecording(btn, true);
            }, 1000);
        } catch (err) {
            console.error('[voice] getUserMedia error:', err);
            if (err.name === 'NotAllowedError' || err.name === 'PermissionDeniedError') {
                safeToast('error', 'Mikrofon-Zugriff verweigert. Bitte Einstellung anpassen.');
            } else {
                safeToast('error', 'Mikrofon nicht verfuegbar');
            }
        }
    }

    // ── MutationObserver: ersetzt Voice-Button sobald cr-input-bar erscheint ──
    new MutationObserver(function () {
        var bar = document.querySelector('.cr-input-bar');
        if (!bar || bar.dataset.vrPatched) return;
        bar.dataset.vrPatched = '1';
        patchVoiceBtn(bar);
    }).observe(document.body, { childList: true, subtree: true });

    function patchVoiceBtn(bar) {
        var existing = bar.querySelector('.cr-voice-btn');
        if (!existing) return;

        existing.onclick = null;

        existing.addEventListener('click', function (e) {
            e.stopPropagation();
            if (!window.MediaRecorder) {
                return;
            }
            var state = existing.dataset.vrState;
            if (state === 'recording') {
                stopRecording(existing, true);
            } else {
                startRecording(existing);
            }
        });

        var pressTimer = null;
        existing.addEventListener('touchstart', function () {
            pressTimer = setTimeout(function () {
                if (recState.running) {
                    stopRecording(existing, false);
                    safeToast('info', 'Aufnahme abgebrochen');
                }
            }, 600);
        }, { passive: true });
        existing.addEventListener('touchend', function () { clearTimeout(pressTimer); }, { passive: true });
    }

    document.addEventListener('click', function (e) {
        if (e.target.closest('a[data-link]') && recState.running) {
            stopRecording(null, false);
        }
    });

    var s = document.createElement('style');
    s.textContent =
        '.cr-voice-btn[data-vr-state="recording"]{background:rgba(239,68,68,.2)!important;animation:cr-pulse 1.2s infinite!important}'
        + '.cr-voice-btn[data-vr-state="recording"]:after{content:"";display:block;width:8px;height:8px;background:#ef4444;border-radius:50%;position:absolute;top:6px;right:6px}'
        + '.cr-voice-btn{position:relative}';
    document.head.appendChild(s);
})();
