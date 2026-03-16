/**
 * glulando — Chat Rooms Media Patch v1.0
 * Bildupload + Spracheingabe fuer DMs und Gruppen
 * Patcht member-chat-rooms.js (muss danach laden)
 */

(function() {
    // ── Override msgHtml fuer Bild/Voice ──
    const _origMsgHtml = window.msgHtml || msgHtml;
    window.msgHtml = msgHtml = function(m) {
        if (m.message_type === 'system') {
            return `<div class="cr-msg-system">${H.esc(m.content)}</div>`;
        }
        const cls = m.is_mine ? 'cr-msg-mine' : 'cr-msg-other';
        const name = !m.is_mine ? `<div class="cr-msg-name">${H.esc(m.sender?.name || '')}</div>` : '';
        const edited = m.is_edited ? ' <span style="opacity:.4;font-size:11px;">(bearbeitet)</span>' : '';
        const time = m.created_at ? new Date(m.created_at).toLocaleTimeString('de-DE', { hour: '2-digit', minute: '2-digit' }) : '';

        let body = '';
        if (m.message_type === 'image' && m.media_url) {
            body = `<img src="${H.esc(m.media_url)}" style="max-width:240px;max-height:240px;border-radius:12px;cursor:pointer;display:block" class="cr-img-preview" loading="lazy">`;
            if (m.content) body += `<div style="margin-top:6px">${H.esc(m.content)}</div>`;
        } else if (m.message_type === 'voice' && m.media_url) {
            body = `<div class="cr-voice-msg flex items-center gap-2">
                <button class="cr-voice-play" data-src="${H.esc(m.media_url)}" style="background:none;border:none;cursor:pointer;font-size:20px;padding:0;line-height:1">&#9654;&#65039;</button>
                <div class="cr-voice-wave" style="flex:1;height:24px;background:rgba(255,255,255,.1);border-radius:12px;overflow:hidden;min-width:100px">
                    <div class="cr-wave-fill" style="height:100%;width:0%;background:rgba(255,255,255,.25);border-radius:12px;transition:width .1s"></div>
                </div>
                <span class="cr-voice-dur text-sm" style="opacity:.7;min-width:32px">0:00</span>
            </div>`;
        } else {
            body = H.esc(m.content || '') + edited;
        }

        return `<div class="cr-msg ${cls}">
            ${name}<div class="cr-msg-bubble">${body}</div>
            <div class="cr-msg-time">${time}</div>
        </div>`;
    };

    // ── Inject Media Buttons bei Chat-Ansicht ──
    const _observer = new MutationObserver(() => {
        const bar = document.querySelector('.cr-input-bar');
        if (!bar || bar.dataset.mediaPatched) return;
        bar.dataset.mediaPatched = '1';
        patchInputBar(bar);
    });
    _observer.observe(document.body, { childList: true, subtree: true });

    function patchInputBar(bar) {
        const inp = bar.querySelector('#cr-input');
        const sendBtn = bar.querySelector('#cr-send');
        if (!inp || !sendBtn) return;

        // Bild-Upload Button
        const imgBtn = document.createElement('label');
        imgBtn.className = 'cr-media-btn';
        imgBtn.title = 'Bild senden';
        imgBtn.innerHTML = `<span style="font-size:20px;cursor:pointer;line-height:1">&#128247;</span><input type="file" accept="image/*" style="display:none" id="cr-img-input">`;
        imgBtn.style.cssText = 'display:flex;align-items:center;justify-content:center;width:38px;height:38px;flex-shrink:0;cursor:pointer;border-radius:50%;transition:background .15s';

        // Voice Button
        const voiceBtn = document.createElement('button');
        voiceBtn.className = 'cr-media-btn';
        voiceBtn.id = 'cr-voice-btn';
        voiceBtn.title = 'Sprachnachricht';
        voiceBtn.innerHTML = '<span style="font-size:20px;line-height:1">&#127908;</span>';
        voiceBtn.style.cssText = 'display:flex;align-items:center;justify-content:center;width:38px;height:38px;flex-shrink:0;cursor:pointer;border:none;background:none;border-radius:50%;transition:background .15s;padding:0';

        // Vor Input einfuegen
        bar.insertBefore(imgBtn, inp);
        bar.insertBefore(voiceBtn, inp);

        // ── Bild Upload ──
        const imgInput = imgBtn.querySelector('#cr-img-input');
        imgInput.addEventListener('change', async (e) => {
            const file = e.target.files[0];
            if (!file) return;
            if (file.size > 5 * 1024 * 1024) { Toast.error('Max 5 MB'); return; }
            Toast.info('Bild wird hochgeladen...');
            const fd = new FormData();
            fd.append('file', file);
            fd.append('purpose', 'chat');
            try {
                const res = await fetch(API.base + '/admin/upload/image', {
                    method: 'POST',
                    headers: { 'Authorization': 'Bearer ' + State.token },
                    credentials: 'include',
                    body: fd
                });
                const d = await res.json();
                if (res.ok && d.data?.url) {
                    const roomId = getRoomIdFromUrl();
                    if (!roomId) return;
                    // Sofort anzeigen
                    appendMsg({ content: '', media_url: d.data.url, is_mine: true, message_type: 'image', sender: { name: H.userName(State.user) }, created_at: new Date().toISOString() });
                    const r = await API.post('/chat-rooms/' + roomId + '/messages', { content: '', message_type: 'image', media_url: d.data.url });
                    if (!r) Toast.error('Senden fehlgeschlagen');
                } else { Toast.error('Upload fehlgeschlagen'); }
            } catch { Toast.error('Upload-Fehler'); }
            imgInput.value = '';
        });

        // ── Voice Recording ──
        let mediaRecorder = null, audioChunks = [], recordingStart = 0, timerInterval = null;

        voiceBtn.addEventListener('click', async () => {
            if (mediaRecorder && mediaRecorder.state === 'recording') {
                stopRecording();
                return;
            }
            try {
                const stream = await navigator.mediaDevices.getUserMedia({ audio: true });
                startRecording(stream);
            } catch (err) {
                Toast.error('Mikrofon-Zugriff verweigert');
            }
        });

        function startRecording(stream) {
            audioChunks = [];
            mediaRecorder = new MediaRecorder(stream, { mimeType: getSupportedMime() });
            mediaRecorder.ondataavailable = (e) => { if (e.data.size > 0) audioChunks.push(e.data); };
            mediaRecorder.onstop = () => {
                stream.getTracks().forEach(t => t.stop());
                clearInterval(timerInterval);
                const blob = new Blob(audioChunks, { type: mediaRecorder.mimeType });
                if (blob.size < 1000) { resetVoiceUI(); return; } // zu kurz
                uploadVoice(blob);
                resetVoiceUI();
            };
            mediaRecorder.start();
            recordingStart = Date.now();

            // UI: Recording-Indikator
            voiceBtn.innerHTML = '<span style="font-size:20px;line-height:1;color:#ef4444">&#9724;&#65039;</span>';
            voiceBtn.title = 'Aufnahme stoppen';
            inp.disabled = true;
            inp.placeholder = 'Aufnahme laeuft...';
            inp.style.color = '#ef4444';

            timerInterval = setInterval(() => {
                const secs = Math.floor((Date.now() - recordingStart) / 1000);
                inp.placeholder = 'Aufnahme... ' + Math.floor(secs / 60) + ':' + String(secs % 60).padStart(2, '0');
            }, 500);

            // Auto-stop nach 120s
            setTimeout(() => { if (mediaRecorder?.state === 'recording') stopRecording(); }, 120000);
        }

        function stopRecording() {
            if (mediaRecorder?.state === 'recording') mediaRecorder.stop();
        }

        function resetVoiceUI() {
            voiceBtn.innerHTML = '<span style="font-size:20px;line-height:1">&#127908;</span>';
            voiceBtn.title = 'Sprachnachricht';
            const inp2 = document.getElementById('cr-input');
            if (inp2) { inp2.disabled = false; inp2.placeholder = 'Nachricht...'; inp2.style.color = ''; }
        }

        async function uploadVoice(blob) {
            Toast.info('Sprachnachricht wird gesendet...');
            const fd = new FormData();
            const ext = blob.type.includes('webm') ? 'webm' : blob.type.includes('mp4') ? 'mp4' : 'ogg';
            fd.append('file', blob, 'voice.' + ext);
            fd.append('purpose', 'chat_voice');
            try {
                const res = await fetch(API.base + '/admin/upload/media', {
                    method: 'POST',
                    headers: { 'Authorization': 'Bearer ' + State.token },
                    credentials: 'include',
                    body: fd
                });
                const d = await res.json();
                if (res.ok && d.data?.url) {
                    const roomId = getRoomIdFromUrl();
                    if (!roomId) return;
                    appendMsg({ content: '', media_url: d.data.url, is_mine: true, message_type: 'voice', sender: { name: H.userName(State.user) }, created_at: new Date().toISOString() });
                    const r = await API.post('/chat-rooms/' + roomId + '/messages', { content: '', message_type: 'voice', media_url: d.data.url });
                    if (!r) Toast.error('Senden fehlgeschlagen');
                    else Toast.success('Gesendet!');
                } else { Toast.error(d?.message || 'Upload fehlgeschlagen'); }
            } catch { Toast.error('Upload-Fehler'); }
        }
    }

    function getRoomIdFromUrl() {
        const m = location.pathname.match(/\/messages\/(\d+)/);
        return m ? m[1] : null;
    }

    function getSupportedMime() {
        const types = ['audio/webm;codecs=opus', 'audio/webm', 'audio/mp4', 'audio/ogg;codecs=opus'];
        for (const t of types) { if (MediaRecorder.isTypeSupported(t)) return t; }
        return '';
    }

    // ── Image Lightbox + Voice Playback (Delegation) ──
    document.addEventListener('click', (e) => {
        // Image Lightbox
        const img = e.target.closest('.cr-img-preview');
        if (img) {
            const ov = document.createElement('div');
            ov.style.cssText = 'position:fixed;inset:0;background:rgba(0,0,0,.85);display:flex;align-items:center;justify-content:center;z-index:9999;cursor:zoom-out;padding:16px';
            ov.innerHTML = `<img src="${img.src}" style="max-width:95%;max-height:90vh;border-radius:8px;object-fit:contain">`;
            ov.onclick = () => ov.remove();
            document.body.appendChild(ov);
            return;
        }

        // Voice Play
        const playBtn = e.target.closest('.cr-voice-play');
        if (playBtn) {
            e.preventDefault();
            const src = playBtn.dataset.src;
            if (!src) return;
            const wrapper = playBtn.closest('.cr-voice-msg');
            const fill = wrapper?.querySelector('.cr-wave-fill');
            const dur = wrapper?.querySelector('.cr-voice-dur');

            // Toggle play/pause
            if (playBtn._audio && !playBtn._audio.paused) {
                playBtn._audio.pause();
                playBtn.innerHTML = '&#9654;&#65039;';
                return;
            }

            const audio = new Audio(src);
            playBtn._audio = audio;
            playBtn.innerHTML = '&#9208;&#65039;';

            audio.addEventListener('timeupdate', () => {
                if (audio.duration) {
                    const pct = (audio.currentTime / audio.duration) * 100;
                    if (fill) fill.style.width = pct + '%';
                    const rem = Math.floor(audio.duration - audio.currentTime);
                    if (dur) dur.textContent = Math.floor(rem / 60) + ':' + String(rem % 60).padStart(2, '0');
                }
            });
            audio.addEventListener('ended', () => {
                playBtn.innerHTML = '&#9654;&#65039;';
                if (fill) fill.style.width = '0%';
                if (dur) dur.textContent = '0:00';
            });
            audio.addEventListener('loadedmetadata', () => {
                if (dur) { const s = Math.floor(audio.duration); dur.textContent = Math.floor(s / 60) + ':' + String(s % 60).padStart(2, '0'); }
            });
            audio.play().catch(() => Toast.error('Wiedergabe fehlgeschlagen'));
        }
    });

    // ── Extra CSS fuer Media ──
    const st = document.createElement('style');
    st.textContent = `
.cr-media-btn:hover{background:var(--bg-hover,rgba(255,255,255,.08))}
.cr-input-bar{flex-wrap:nowrap!important}
.cr-msg-bubble img.cr-img-preview{transition:opacity .15s}
.cr-msg-bubble img.cr-img-preview:hover{opacity:.85}
.cr-voice-msg{min-width:160px}
.cr-msg-mine .cr-voice-msg .cr-wave-fill{background:rgba(255,255,255,.3)}
.cr-msg-other .cr-voice-msg .cr-wave-fill{background:var(--primary);opacity:.3}
@media(max-width:768px){.cr-media-btn{width:34px!important;height:34px!important}}`;
    document.head.appendChild(st);
})();
