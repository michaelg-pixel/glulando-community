/**
 * glulando — Chat Rooms Media Patch v1.1
 * v1.1: Member-Upload-Routen, Emoji-Picker, Voice-Visualisierung, besseres UI
 */

(function() {
    // ── Override msgHtml fuer Bild/Voice ──
    window.msgHtml = msgHtml = function(m) {
        if (m.message_type === 'system') return `<div class="cr-msg-system">${H.esc(m.content)}</div>`;
        const cls = m.is_mine ? 'cr-msg-mine' : 'cr-msg-other';
        const name = !m.is_mine ? `<div class="cr-msg-name">${H.esc(m.sender?.name || '')}</div>` : '';
        const edited = m.is_edited ? ' <span style="opacity:.4;font-size:11px">(bearbeitet)</span>' : '';
        const time = m.created_at ? new Date(m.created_at).toLocaleTimeString('de-DE', { hour: '2-digit', minute: '2-digit' }) : '';

        let body = '';
        if (m.message_type === 'image' && m.media_url) {
            body = `<img src="${H.esc(m.media_url)}" style="max-width:240px;max-height:240px;border-radius:12px;cursor:pointer;display:block" class="cr-img-preview" loading="lazy">`;
            if (m.content) body += `<div style="margin-top:6px">${H.esc(m.content)}</div>`;
        } else if (m.message_type === 'voice' && m.media_url) {
            body = `<div class="cr-voice-msg flex items-center gap-2">
                <button class="cr-voice-play" data-src="${H.esc(m.media_url)}" style="background:none;border:none;cursor:pointer;font-size:18px;padding:4px;line-height:1;border-radius:50%;width:32px;height:32px;display:flex;align-items:center;justify-content:center;transition:background .15s">&#9654;&#65039;</button>
                <div style="flex:1;height:6px;background:rgba(255,255,255,.15);border-radius:3px;overflow:hidden;min-width:80px"><div class="cr-wave-fill" style="height:100%;width:0%;background:rgba(255,255,255,.4);border-radius:3px;transition:width .1s"></div></div>
                <span class="cr-voice-dur text-sm" style="opacity:.6;font-size:11px;min-width:30px">0:00</span>
            </div>`;
        } else {
            body = H.esc(m.content || '') + edited;
        }
        return `<div class="cr-msg ${cls}">${name}<div class="cr-msg-bubble">${body}</div><div class="cr-msg-time">${time}</div></div>`;
    };

    // ── Emoji-Daten ──
    const EMOJI_SETS = [
        ['Smileys', ['\uD83D\uDE00','\uD83D\uDE02','\uD83D\uDE05','\uD83D\uDE0D','\uD83E\uDD70','\uD83D\uDE18','\uD83D\uDE09','\uD83D\uDE0A','\uD83E\uDD23','\uD83D\uDE01','\uD83D\uDE42','\uD83E\uDD29','\uD83D\uDE07','\uD83E\uDD14','\uD83D\uDE44','\uD83D\uDE0F','\uD83D\uDE22','\uD83D\uDE2D','\uD83D\uDE21','\uD83E\uDD2F']],
        ['Gesten', ['\uD83D\uDC4D','\uD83D\uDC4E','\uD83D\uDC4C','\u270C\uFE0F','\uD83E\uDD1E','\uD83D\uDC4F','\uD83D\uDE4F','\uD83D\uDCAA','\u2764\uFE0F','\uD83D\uDD25','\uD83C\uDF89','\uD83D\uDCA1','\u2B50','\uD83C\uDFAF','\uD83D\uDE80','\u2705','\u274C','\uD83D\uDCAF','\uD83D\uDC40','\uD83E\uDD16']],
        ['Natur', ['\uD83C\uDF1E','\uD83C\uDF19','\u2600\uFE0F','\u26C5','\uD83C\uDF27\uFE0F','\u2744\uFE0F','\uD83C\uDF3B','\uD83C\uDF31','\uD83C\uDF42','\uD83C\uDF33']]
    ];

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

        // Container fuer Buttons links
        const leftBtns = document.createElement('div');
        leftBtns.style.cssText = 'display:flex;align-items:center;gap:2px;flex-shrink:0';
        leftBtns.innerHTML = `
            <label class="cr-media-btn" title="Bild senden"><span>&#128247;</span><input type="file" accept="image/*" style="display:none" id="cr-img-input"></label>
            <button class="cr-media-btn" id="cr-voice-btn" title="Sprachnachricht"><span>&#127908;</span></button>
            <button class="cr-media-btn" id="cr-emoji-btn" title="Emoji"><span>&#128522;</span></button>`;
        bar.insertBefore(leftBtns, inp);

        // ── Emoji-Picker ──
        const emojiBtn = leftBtns.querySelector('#cr-emoji-btn');
        let emojiPanel = null;

        emojiBtn.addEventListener('click', (e) => {
            e.stopPropagation();
            if (emojiPanel) { emojiPanel.remove(); emojiPanel = null; return; }
            emojiPanel = document.createElement('div');
            emojiPanel.className = 'cr-emoji-panel';
            emojiPanel.innerHTML = EMOJI_SETS.map(([label, emojis]) =>
                `<div style="margin-bottom:8px"><div style="font-size:11px;font-weight:600;color:var(--text-muted);margin-bottom:4px">${label}</div><div style="display:flex;flex-wrap:wrap;gap:2px">${emojis.map(e => `<button class="cr-emoji-item">${e}</button>`).join('')}</div></div>`
            ).join('');
            bar.parentElement.style.position = 'relative';
            bar.parentElement.appendChild(emojiPanel);

            emojiPanel.addEventListener('click', (ev) => {
                const item = ev.target.closest('.cr-emoji-item');
                if (!item) return;
                const pos = inp.selectionStart || inp.value.length;
                inp.value = inp.value.slice(0, pos) + item.textContent + inp.value.slice(pos);
                inp.focus();
                inp.setSelectionRange(pos + item.textContent.length, pos + item.textContent.length);
            });
        });
        document.addEventListener('click', () => { if (emojiPanel) { emojiPanel.remove(); emojiPanel = null; } });

        // ── Bild Upload (Member-Route!) ──
        const imgInput = leftBtns.querySelector('#cr-img-input');
        imgInput.addEventListener('change', async (e) => {
            const file = e.target.files[0];
            if (!file) return;
            if (file.size > 5 * 1024 * 1024) { Toast.error('Max 5 MB'); return; }
            Toast.info('Bild wird hochgeladen...');
            const fd = new FormData();
            fd.append('file', file);
            fd.append('purpose', 'chat');
            try {
                const res = await fetch(API.base + '/upload/image', {
                    method: 'POST', headers: { 'Authorization': 'Bearer ' + State.token }, credentials: 'include', body: fd
                });
                const d = await res.json();
                if (res.ok && d.data?.url) {
                    const roomId = getRoomIdFromUrl();
                    if (!roomId) return;
                    appendMsg({ content: '', media_url: d.data.url, is_mine: true, message_type: 'image', sender: { name: H.userName(State.user) }, created_at: new Date().toISOString() });
                    await API.post('/chat-rooms/' + roomId + '/messages', { content: '', message_type: 'image', media_url: d.data.url });
                } else Toast.error(d?.message || 'Upload fehlgeschlagen');
            } catch { Toast.error('Upload-Fehler'); }
            imgInput.value = '';
        });

        // ── Voice Recording ──
        const voiceBtn = leftBtns.querySelector('#cr-voice-btn');
        let mediaRecorder = null, audioChunks = [], recordStart = 0, timerInt = null, analyser = null;

        voiceBtn.addEventListener('click', async () => {
            if (mediaRecorder && mediaRecorder.state === 'recording') { stopRec(); return; }
            try {
                const stream = await navigator.mediaDevices.getUserMedia({ audio: true });
                startRec(stream);
            } catch { Toast.error('Mikrofon-Zugriff verweigert'); }
        });

        function startRec(stream) {
            audioChunks = [];
            mediaRecorder = new MediaRecorder(stream, { mimeType: getSupportedMime() });
            mediaRecorder.ondataavailable = (e) => { if (e.data.size > 0) audioChunks.push(e.data); };
            mediaRecorder.onstop = () => {
                stream.getTracks().forEach(t => t.stop());
                clearInterval(timerInt);
                if (analyser) { analyser._raf && cancelAnimationFrame(analyser._raf); analyser = null; }
                const blob = new Blob(audioChunks, { type: mediaRecorder.mimeType });
                if (blob.size < 1000) { resetVoiceUI(); return; }
                uploadVoice(blob);
                resetVoiceUI();
            };
            mediaRecorder.start();
            recordStart = Date.now();

            // UI: Aufnahme-Modus
            voiceBtn.innerHTML = '<span style="font-size:18px">&#9724;&#65039;</span>';
            voiceBtn.classList.add('cr-recording');
            inp.disabled = true;
            inp.dataset.origPh = inp.placeholder;
            inp.placeholder = '\u23FA 0:00';
            inp.style.borderColor = '#ef4444';

            // Waveform-Visualisierung im Input
            try {
                const ctx = new AudioContext();
                const src = ctx.createMediaStreamSource(stream);
                const an = ctx.createAnalyser();
                an.fftSize = 256;
                src.connect(an);
                analyser = an;
                drawWave();
            } catch {}

            timerInt = setInterval(() => {
                const s = Math.floor((Date.now() - recordStart) / 1000);
                inp.placeholder = '\u23FA ' + Math.floor(s / 60) + ':' + String(s % 60).padStart(2, '0');
            }, 500);

            setTimeout(() => { if (mediaRecorder?.state === 'recording') stopRec(); }, 120000);
        }

        function drawWave() {
            if (!analyser) return;
            const data = new Uint8Array(analyser.frequencyBinCount);
            const draw = () => {
                if (!analyser) return;
                analyser.getByteFrequencyData(data);
                const avg = data.reduce((a, b) => a + b, 0) / data.length;
                const pct = Math.min(avg / 128 * 100, 100);
                inp.style.background = `linear-gradient(90deg, rgba(239,68,68,.15) ${pct}%, transparent ${pct}%)`;
                analyser._raf = requestAnimationFrame(draw);
            };
            draw();
        }

        function stopRec() { if (mediaRecorder?.state === 'recording') mediaRecorder.stop(); }

        function resetVoiceUI() {
            voiceBtn.innerHTML = '<span>&#127908;</span>';
            voiceBtn.classList.remove('cr-recording');
            inp.disabled = false;
            inp.placeholder = inp.dataset.origPh || 'Nachricht...';
            inp.style.borderColor = '';
            inp.style.background = '';
        }

        async function uploadVoice(blob) {
            Toast.info('Sprachnachricht wird gesendet...');
            const fd = new FormData();
            const ext = blob.type.includes('webm') ? 'webm' : blob.type.includes('mp4') ? 'mp4' : 'ogg';
            fd.append('file', blob, 'voice.' + ext);
            fd.append('purpose', 'chat_voice');
            try {
                const res = await fetch(API.base + '/upload/media', {
                    method: 'POST', headers: { 'Authorization': 'Bearer ' + State.token }, credentials: 'include', body: fd
                });
                const d = await res.json();
                if (res.ok && d.data?.url) {
                    const roomId = getRoomIdFromUrl();
                    if (!roomId) return;
                    appendMsg({ content: '', media_url: d.data.url, is_mine: true, message_type: 'voice', sender: { name: H.userName(State.user) }, created_at: new Date().toISOString() });
                    const r = await API.post('/chat-rooms/' + roomId + '/messages', { content: '', message_type: 'voice', media_url: d.data.url });
                    if (r) Toast.success('Gesendet!');
                    else Toast.error('Senden fehlgeschlagen');
                } else Toast.error(d?.message || 'Upload fehlgeschlagen');
            } catch { Toast.error('Upload-Fehler'); }
        }
    }

    function getRoomIdFromUrl() { const m = location.pathname.match(/\/messages\/(\d+)/); return m ? m[1] : null; }
    function getSupportedMime() {
        for (const t of ['audio/webm;codecs=opus', 'audio/webm', 'audio/mp4', 'audio/ogg;codecs=opus']) { if (MediaRecorder.isTypeSupported(t)) return t; }
        return '';
    }

    // ── Delegation: Lightbox + Voice Playback ──
    document.addEventListener('click', (e) => {
        const img = e.target.closest('.cr-img-preview');
        if (img) { const ov = document.createElement('div'); ov.style.cssText = 'position:fixed;inset:0;background:rgba(0,0,0,.85);display:flex;align-items:center;justify-content:center;z-index:9999;cursor:zoom-out;padding:16px'; ov.innerHTML = `<img src="${img.src}" style="max-width:95%;max-height:90vh;border-radius:8px;object-fit:contain">`; ov.onclick = () => ov.remove(); document.body.appendChild(ov); return; }

        const playBtn = e.target.closest('.cr-voice-play');
        if (playBtn) {
            e.preventDefault();
            const src = playBtn.dataset.src; if (!src) return;
            const wrapper = playBtn.closest('.cr-voice-msg');
            const fill = wrapper?.querySelector('.cr-wave-fill');
            const dur = wrapper?.querySelector('.cr-voice-dur');
            if (playBtn._audio && !playBtn._audio.paused) { playBtn._audio.pause(); playBtn.innerHTML = '&#9654;&#65039;'; return; }
            const audio = new Audio(src);
            playBtn._audio = audio;
            playBtn.innerHTML = '&#9208;&#65039;';
            audio.addEventListener('timeupdate', () => { if (audio.duration) { if (fill) fill.style.width = (audio.currentTime / audio.duration * 100) + '%'; if (dur) { const r = Math.floor(audio.duration - audio.currentTime); dur.textContent = Math.floor(r / 60) + ':' + String(r % 60).padStart(2, '0'); } } });
            audio.addEventListener('ended', () => { playBtn.innerHTML = '&#9654;&#65039;'; if (fill) fill.style.width = '0%'; if (dur) dur.textContent = '0:00'; });
            audio.addEventListener('loadedmetadata', () => { if (dur) { const s = Math.floor(audio.duration); dur.textContent = Math.floor(s / 60) + ':' + String(s % 60).padStart(2, '0'); } });
            audio.play().catch(() => Toast.error('Wiedergabe fehlgeschlagen'));
        }
    });

    // ── CSS ──
    const st = document.createElement('style');
    st.textContent = `
.cr-media-btn{display:flex;align-items:center;justify-content:center;width:36px;height:36px;flex-shrink:0;cursor:pointer;border:none;background:none;border-radius:50%;transition:background .15s;padding:0}
.cr-media-btn span{font-size:18px;line-height:1}
.cr-media-btn:hover{background:var(--bg-hover,rgba(255,255,255,.08))}
.cr-media-btn.cr-recording{background:rgba(239,68,68,.15);animation:cr-pulse 1.5s infinite}
@keyframes cr-pulse{0%,100%{box-shadow:0 0 0 0 rgba(239,68,68,.3)}50%{box-shadow:0 0 0 8px rgba(239,68,68,0)}}
.cr-emoji-panel{position:absolute;bottom:100%;left:0;right:0;max-height:220px;overflow-y:auto;background:var(--bg-card,#1e293b);border:1px solid var(--border);border-radius:12px 12px 0 0;padding:12px;z-index:100;box-shadow:0 -4px 20px rgba(0,0,0,.3)}
.cr-emoji-item{font-size:22px;width:36px;height:36px;display:inline-flex;align-items:center;justify-content:center;background:none;border:none;cursor:pointer;border-radius:8px;transition:background .1s;padding:0}
.cr-emoji-item:hover{background:var(--bg-hover,rgba(255,255,255,.08))}
.cr-input-bar{flex-wrap:nowrap!important}
.cr-voice-msg{min-width:140px}
.cr-voice-play:hover{background:rgba(255,255,255,.1)}
.cr-msg-mine .cr-voice-msg .cr-wave-fill{background:rgba(255,255,255,.4)}
.cr-msg-other .cr-voice-msg .cr-wave-fill{background:var(--primary);opacity:.4}
@media(max-width:768px){.cr-media-btn{width:32px!important;height:32px!important}.cr-media-btn span{font-size:16px!important}.cr-emoji-item{width:32px;height:32px;font-size:20px}}`;
    document.head.appendChild(st);
})();
