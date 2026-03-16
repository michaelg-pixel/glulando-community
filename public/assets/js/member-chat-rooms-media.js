/**
 * glulando — Chat Rooms Media Patch v1.2
 * v1.2: Nutzt existierende Member-Routen /chat/upload-image + /upload/voice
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
                <button class="cr-voice-play" data-src="${H.esc(m.media_url)}" style="background:none;border:none;cursor:pointer;font-size:18px;padding:4px;line-height:1;border-radius:50%;width:32px;height:32px;display:flex;align-items:center;justify-content:center">&#9654;&#65039;</button>
                <div style="flex:1;height:6px;background:rgba(255,255,255,.15);border-radius:3px;overflow:hidden;min-width:80px"><div class="cr-wave-fill" style="height:100%;width:0%;background:rgba(255,255,255,.4);border-radius:3px;transition:width .1s"></div></div>
                <span class="cr-voice-dur text-sm" style="opacity:.6;font-size:11px;min-width:30px">0:00</span>
            </div>`;
        } else {
            body = H.esc(m.content || '') + edited;
        }
        return `<div class="cr-msg ${cls}">${name}<div class="cr-msg-bubble">${body}</div><div class="cr-msg-time">${time}</div></div>`;
    };

    // ── Emoji-Daten ──
    const EMOJIS = [
        ['Smileys', '\uD83D\uDE00 \uD83D\uDE02 \uD83D\uDE05 \uD83D\uDE0D \uD83E\uDD70 \uD83D\uDE18 \uD83D\uDE09 \uD83D\uDE0A \uD83E\uDD23 \uD83D\uDE01 \uD83D\uDE42 \uD83E\uDD29 \uD83D\uDE07 \uD83E\uDD14 \uD83D\uDE44 \uD83D\uDE0F \uD83D\uDE22 \uD83D\uDE2D \uD83D\uDE21 \uD83E\uDD2F'],
        ['Gesten', '\uD83D\uDC4D \uD83D\uDC4E \uD83D\uDC4C \u270C\uFE0F \uD83E\uDD1E \uD83D\uDC4F \uD83D\uDE4F \uD83D\uDCAA \u2764\uFE0F \uD83D\uDD25 \uD83C\uDF89 \uD83D\uDCA1 \u2B50 \uD83C\uDFAF \uD83D\uDE80 \u2705 \u274C \uD83D\uDCAF \uD83D\uDC40 \uD83E\uDD16']
    ];

    // ── Inject bei Chat-Ansicht ──
    const _obs = new MutationObserver(() => {
        const bar = document.querySelector('.cr-input-bar');
        if (!bar || bar.dataset.mp) return;
        bar.dataset.mp = '1';
        patchBar(bar);
    });
    _obs.observe(document.body, { childList: true, subtree: true });

    function patchBar(bar) {
        const inp = bar.querySelector('#cr-input');
        if (!inp) return;

        const left = document.createElement('div');
        left.style.cssText = 'display:flex;align-items:center;gap:2px;flex-shrink:0';
        left.innerHTML = `
            <label class="cr-media-btn" title="Bild senden"><span>&#128247;</span><input type="file" accept="image/*" style="display:none" id="cr-img-input"></label>
            <button class="cr-media-btn" id="cr-voice-btn" title="Sprachnachricht"><span>&#127908;</span></button>
            <button class="cr-media-btn" id="cr-emoji-btn" title="Emoji"><span>&#128522;</span></button>`;
        bar.insertBefore(left, inp);

        // ── Emoji-Picker ──
        let emojiPanel = null;
        left.querySelector('#cr-emoji-btn').addEventListener('click', (e) => {
            e.stopPropagation();
            if (emojiPanel) { emojiPanel.remove(); emojiPanel = null; return; }
            emojiPanel = document.createElement('div');
            emojiPanel.className = 'cr-emoji-panel';
            emojiPanel.innerHTML = EMOJIS.map(([label, str]) =>
                `<div style="margin-bottom:8px"><div style="font-size:11px;font-weight:600;color:var(--text-muted);margin-bottom:4px">${label}</div><div style="display:flex;flex-wrap:wrap;gap:2px">${str.split(' ').map(e => `<button class="cr-emoji-item">${e}</button>`).join('')}</div></div>`
            ).join('');
            bar.parentElement.style.position = 'relative';
            bar.parentElement.appendChild(emojiPanel);
            emojiPanel.addEventListener('click', (ev) => {
                const item = ev.target.closest('.cr-emoji-item');
                if (!item) return;
                const pos = inp.selectionStart || inp.value.length;
                inp.value = inp.value.slice(0, pos) + item.textContent + inp.value.slice(pos);
                inp.focus();
            });
        });
        document.addEventListener('click', () => { if (emojiPanel) { emojiPanel.remove(); emojiPanel = null; } });

        // ── Bild Upload via /chat/upload-image ──
        left.querySelector('#cr-img-input').addEventListener('change', async (e) => {
            const file = e.target.files[0];
            if (!file) return;
            if (file.size > 5 * 1024 * 1024) { Toast.error('Max 5 MB'); return; }
            Toast.info('Bild wird hochgeladen...');
            const fd = new FormData();
            fd.append('file', file);
            try {
                const res = await fetch(API.base + '/chat/upload-image', {
                    method: 'POST',
                    headers: { 'Authorization': 'Bearer ' + State.token },
                    credentials: 'include',
                    body: fd
                });
                const d = await res.json();
                if (res.ok && d.data?.url) {
                    const roomId = getRoomId();
                    if (!roomId) return;
                    appendMsg({ content: '', media_url: d.data.url, is_mine: true, message_type: 'image', sender: { name: H.userName(State.user) }, created_at: new Date().toISOString() });
                    await API.post('/chat-rooms/' + roomId + '/messages', { content: '', message_type: 'image', media_url: d.data.url });
                } else Toast.error(d?.message || 'Upload fehlgeschlagen');
            } catch { Toast.error('Upload-Fehler'); }
            e.target.value = '';
        });

        // ── Voice Recording ──
        const voiceBtn = left.querySelector('#cr-voice-btn');
        let recorder = null, chunks = [], startTime = 0, timerInt = null, analyser = null;

        voiceBtn.addEventListener('click', async () => {
            if (recorder && recorder.state === 'recording') { recorder.stop(); return; }
            try {
                const stream = await navigator.mediaDevices.getUserMedia({ audio: true });
                chunks = [];
                recorder = new MediaRecorder(stream, { mimeType: getMime() });
                recorder.ondataavailable = (e) => { if (e.data.size > 0) chunks.push(e.data); };
                recorder.onstop = () => {
                    stream.getTracks().forEach(t => t.stop());
                    clearInterval(timerInt);
                    if (analyser) { cancelAnimationFrame(analyser._raf); analyser = null; }
                    const blob = new Blob(chunks, { type: recorder.mimeType });
                    if (blob.size < 1000) { resetUI(); return; }
                    sendVoice(blob);
                    resetUI();
                };
                recorder.start();
                startTime = Date.now();

                voiceBtn.innerHTML = '<span style="font-size:18px">&#9724;&#65039;</span>';
                voiceBtn.classList.add('cr-recording');
                inp.disabled = true;
                inp.dataset.origPh = inp.placeholder;
                inp.placeholder = '\u23FA 0:00';
                inp.style.borderColor = '#ef4444';

                try {
                    const ctx = new AudioContext();
                    const src = ctx.createMediaStreamSource(stream);
                    const an = ctx.createAnalyser(); an.fftSize = 256;
                    src.connect(an); analyser = an;
                    (function draw() {
                        if (!analyser) return;
                        const d = new Uint8Array(analyser.frequencyBinCount);
                        analyser.getByteFrequencyData(d);
                        const avg = d.reduce((a,b)=>a+b,0)/d.length;
                        inp.style.background = `linear-gradient(90deg, rgba(239,68,68,.15) ${Math.min(avg/128*100,100)}%, transparent ${Math.min(avg/128*100,100)}%)`;
                        analyser._raf = requestAnimationFrame(draw);
                    })();
                } catch {}

                timerInt = setInterval(() => {
                    const s = Math.floor((Date.now() - startTime) / 1000);
                    inp.placeholder = '\u23FA ' + Math.floor(s/60) + ':' + String(s%60).padStart(2,'0');
                }, 500);

                setTimeout(() => { if (recorder?.state === 'recording') recorder.stop(); }, 120000);
            } catch { Toast.error('Mikrofon-Zugriff verweigert'); }
        });

        function resetUI() {
            voiceBtn.innerHTML = '<span>&#127908;</span>';
            voiceBtn.classList.remove('cr-recording');
            inp.disabled = false;
            inp.placeholder = inp.dataset.origPh || 'Nachricht...';
            inp.style.borderColor = '';
            inp.style.background = '';
        }

        // Voice senden via /upload/voice (Base64)
        async function sendVoice(blob) {
            Toast.info('Sprachnachricht wird gesendet...');
            try {
                const reader = new FileReader();
                const base64 = await new Promise((res, rej) => {
                    reader.onload = () => res(reader.result);
                    reader.onerror = rej;
                    reader.readAsDataURL(blob);
                });
                const r = await fetch(API.base + '/upload/voice', {
                    method: 'POST',
                    headers: { 'Authorization': 'Bearer ' + State.token, 'Content-Type': 'application/json' },
                    credentials: 'include',
                    body: JSON.stringify({ audio_base64: base64, purpose: 'chat' })
                });
                const d = await r.json();
                if (r.ok && d.data?.url) {
                    const roomId = getRoomId();
                    if (!roomId) return;
                    appendMsg({ content: '', media_url: d.data.url, is_mine: true, message_type: 'voice', sender: { name: H.userName(State.user) }, created_at: new Date().toISOString() });
                    const res2 = await API.post('/chat-rooms/' + roomId + '/messages', { content: '', message_type: 'voice', media_url: d.data.url });
                    if (res2) Toast.success('Gesendet!');
                    else Toast.error('Senden fehlgeschlagen');
                } else Toast.error(d?.message || 'Upload fehlgeschlagen');
            } catch { Toast.error('Upload-Fehler'); }
        }
    }

    function getRoomId() { const m = location.pathname.match(/\/messages\/(\d+)/); return m ? m[1] : null; }
    function getMime() {
        for (const t of ['audio/webm;codecs=opus','audio/webm','audio/mp4','audio/ogg;codecs=opus']) { if (MediaRecorder.isTypeSupported(t)) return t; }
        return '';
    }

    // ── Delegation: Lightbox + Voice Playback ──
    document.addEventListener('click', (e) => {
        const img = e.target.closest('.cr-img-preview');
        if (img) { const ov = document.createElement('div'); ov.style.cssText = 'position:fixed;inset:0;background:rgba(0,0,0,.85);display:flex;align-items:center;justify-content:center;z-index:9999;cursor:zoom-out;padding:16px'; ov.innerHTML = `<img src="${img.src}" style="max-width:95%;max-height:90vh;border-radius:8px;object-fit:contain">`; ov.onclick = () => ov.remove(); document.body.appendChild(ov); return; }
        const pb = e.target.closest('.cr-voice-play');
        if (pb) {
            e.preventDefault();
            const src = pb.dataset.src; if (!src) return;
            const w = pb.closest('.cr-voice-msg'), fill = w?.querySelector('.cr-wave-fill'), dur = w?.querySelector('.cr-voice-dur');
            if (pb._audio && !pb._audio.paused) { pb._audio.pause(); pb.innerHTML = '&#9654;&#65039;'; return; }
            const a = new Audio(src); pb._audio = a; pb.innerHTML = '&#9208;&#65039;';
            a.ontimeupdate = () => { if (a.duration) { if (fill) fill.style.width = (a.currentTime/a.duration*100)+'%'; if (dur) { const r=Math.floor(a.duration-a.currentTime); dur.textContent=Math.floor(r/60)+':'+String(r%60).padStart(2,'0'); } } };
            a.onended = () => { pb.innerHTML='&#9654;&#65039;'; if(fill)fill.style.width='0%'; if(dur)dur.textContent='0:00'; };
            a.onloadedmetadata = () => { if(dur){const s=Math.floor(a.duration);dur.textContent=Math.floor(s/60)+':'+String(s%60).padStart(2,'0');} };
            a.play().catch(() => Toast.error('Wiedergabe fehlgeschlagen'));
        }
    });

    // ── CSS ──
    const st = document.createElement('style'); st.textContent = `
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
.cr-msg-mine .cr-wave-fill{background:rgba(255,255,255,.4)!important}
.cr-msg-other .cr-wave-fill{background:var(--primary)!important;opacity:.4}
@media(max-width:768px){.cr-media-btn{width:32px!important;height:32px!important}.cr-media-btn span{font-size:16px!important}.cr-emoji-item{width:32px;height:32px;font-size:20px}}`;
    document.head.appendChild(st);
})();
