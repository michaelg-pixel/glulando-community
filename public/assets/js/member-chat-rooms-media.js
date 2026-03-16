/**
 * glulando — Chat Rooms Media Patch v2.0
 * v2.0: Speech-to-Text (Web Speech API), WhatsApp Emojis, Bild-Komprimierung
 */

(function() {
    // ── msgHtml Override ──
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
            body = `<audio src="${H.esc(m.media_url)}" controls preload="metadata" style="max-width:220px;height:36px"></audio>`;
        } else { body = H.esc(m.content || '') + edited; }
        return `<div class="cr-msg ${cls}">${name}<div class="cr-msg-bubble">${body}</div><div class="cr-msg-time">${time}</div></div>`;
    };

    // ── WhatsApp-Style Emojis ──
    const EM = {
        'Smileys': '\uD83D\uDE00 \uD83D\uDE03 \uD83D\uDE04 \uD83D\uDE01 \uD83D\uDE06 \uD83D\uDE05 \uD83D\uDE02 \uD83E\uDD23 \uD83D\uDE0A \uD83D\uDE07 \uD83D\uDE42 \uD83D\uDE43 \uD83D\uDE09 \uD83D\uDE0C \uD83D\uDE0D \uD83E\uDD70 \uD83D\uDE18 \uD83D\uDE17 \uD83D\uDE19 \uD83D\uDE1A \uD83D\uDE0B \uD83D\uDE1B \uD83D\uDE1C \uD83E\uDD2A \uD83D\uDE1D \uD83E\uDD11 \uD83E\uDD17 \uD83E\uDD2D \uD83E\uDD2B \uD83E\uDD14 \uD83E\uDD10 \uD83E\uDD28 \uD83D\uDE10 \uD83D\uDE11 \uD83D\uDE36 \uD83D\uDE0F \uD83D\uDE12 \uD83D\uDE44 \uD83D\uDE2C \uD83E\uDD25 \uD83D\uDE0C \uD83D\uDE14 \uD83D\uDE2A \uD83E\uDD24 \uD83D\uDE34 \uD83D\uDE37 \uD83E\uDD12 \uD83E\uDD15 \uD83E\uDD22 \uD83E\uDD2E \uD83E\uDD27 \uD83E\uDD75 \uD83E\uDD76 \uD83E\uDD74 \uD83D\uDE35 \uD83E\uDD2F \uD83E\uDD20 \uD83E\uDD29 \uD83D\uDE15 \uD83D\uDE1F \uD83D\uDE41 \uD83D\uDE2E \uD83D\uDE2F \uD83D\uDE32 \uD83D\uDE33 \uD83E\uDD7A \uD83D\uDE26 \uD83D\uDE27 \uD83D\uDE28 \uD83D\uDE30 \uD83D\uDE25 \uD83D\uDE22 \uD83D\uDE2D \uD83D\uDE31 \uD83D\uDE16 \uD83D\uDE23 \uD83D\uDE1E \uD83D\uDE13 \uD83D\uDE29 \uD83D\uDE24 \uD83D\uDE21 \uD83D\uDE20 \uD83E\uDD2C \uD83D\uDE08 \uD83D\uDC7F \uD83D\uDC80 \uD83D\uDCA9 \uD83E\uDD21 \uD83D\uDC7B \uD83D\uDC7D \uD83E\uDD16 \uD83D\uDE3A \uD83D\uDE38 \uD83D\uDE39 \uD83D\uDE3B',
        'Gesten': '\uD83D\uDC4D \uD83D\uDC4E \uD83D\uDC4A \u270A \uD83E\uDD1B \uD83E\uDD1C \uD83D\uDC4F \uD83D\uDE4C \uD83D\uDC4C \uD83E\uDD0C \uD83E\uDD0F \u270C\uFE0F \uD83E\uDD1E \uD83E\uDD1F \uD83E\uDD18 \uD83E\uDD19 \uD83D\uDC48 \uD83D\uDC49 \uD83D\uDC46 \uD83D\uDC47 \u261D\uFE0F \u270B \uD83E\uDD1A \uD83D\uDD90\uFE0F \uD83D\uDCAA \uD83D\uDE4F \u270D\uFE0F \uD83E\uDDB5 \uD83E\uDDB6 \uD83D\uDC42 \uD83D\uDC40 \uD83D\uDC41\uFE0F \uD83D\uDC45 \uD83D\uDC44',
        'Herzen': '\u2764\uFE0F \uD83E\uDDE1 \uD83D\uDC9B \uD83D\uDC9A \uD83D\uDC99 \uD83D\uDC9C \uD83D\uDDA4 \uD83E\uDD0D \uD83E\uDD0E \uD83D\uDC94 \u2763\uFE0F \uD83D\uDC95 \uD83D\uDC9E \uD83D\uDC93 \uD83D\uDC97 \uD83D\uDC96 \uD83D\uDC98 \uD83D\uDC9D \uD83D\uDC8B',
        'Objekte': '\uD83D\uDD25 \u2B50 \uD83C\uDF1F \u2728 \uD83C\uDF89 \uD83C\uDF8A \uD83C\uDFAF \uD83D\uDE80 \uD83D\uDCA1 \uD83D\uDCAF \u2705 \u274C \u2757 \u2753 \uD83D\uDCAA \uD83D\uDC8E \uD83C\uDFC6 \uD83C\uDF97\uFE0F \uD83C\uDF96\uFE0F \uD83D\uDCB0 \uD83D\uDCB8 \uD83D\uDCBC \uD83D\uDCDA \uD83D\uDCDD \u270F\uFE0F \uD83D\uDD12 \uD83D\uDD13 \u23F0 \uD83D\uDCC5 \uD83D\uDCF1 \uD83D\uDCBB \uD83C\uDFA4 \uD83C\uDFB5 \uD83C\uDFB6 \u2615 \uD83C\uDF7A \uD83C\uDF55 \uD83C\uDF54 \uD83C\uDF70',
        'Natur': '\uD83D\uDE3A \uD83D\uDC36 \uD83D\uDC31 \uD83E\uDD81 \uD83D\uDC2F \uD83E\uDD8A \uD83D\uDC3B \uD83D\uDC28 \uD83D\uDC37 \uD83D\uDC3D \uD83D\uDC35 \uD83D\uDC12 \uD83D\uDC14 \uD83E\uDD86 \uD83E\uDD85 \uD83C\uDF3B \uD83C\uDF39 \uD83C\uDF37 \uD83C\uDF3A \uD83C\uDF31 \uD83C\uDF42 \uD83C\uDF43 \uD83C\uDF33 \uD83C\uDF34 \uD83C\uDF35 \u2600\uFE0F \uD83C\uDF24\uFE0F \u26C5 \uD83C\uDF27\uFE0F \u26A1 \u2744\uFE0F \uD83C\uDF08 \uD83C\uDF0A'
    };

    // ── Speech Recognition ──
    const SR = window.SpeechRecognition || window.webkitSpeechRecognition;
    let recognition = null, isListening = false, silenceTimer = null;
    const SILENCE_TIMEOUT = 3500;

    function startSpeech(inp, btn) {
        if (!SR) { Toast.error('Browser unterstuetzt keine Spracheingabe'); return; }
        if (isListening) { stopSpeech(btn); return; }

        recognition = new SR();
        recognition.lang = 'de-DE';
        recognition.continuous = true;
        recognition.interimResults = true;
        recognition.maxAlternatives = 1;
        isListening = true;

        btn.classList.add('cr-recording');
        btn.innerHTML = '<span style="font-size:18px">&#9724;&#65039;</span>';
        inp.style.borderColor = '#ef4444';
        Toast.info('\uD83C\uDF99\uFE0F Sprich jetzt...');

        let finalText = inp.value || '';
        if (finalText && !finalText.endsWith(' ')) finalText += ' ';

        function resetTimer() {
            clearTimeout(silenceTimer);
            silenceTimer = setTimeout(() => stopSpeech(btn), SILENCE_TIMEOUT);
        }

        recognition.onresult = (e) => {
            let interim = '';
            for (let i = e.resultIndex; i < e.results.length; i++) {
                const t = e.results[i][0].transcript;
                if (e.results[i].isFinal) finalText += t;
                else interim = t;
            }
            inp.value = finalText + (interim ? interim : '');
            inp.dispatchEvent(new Event('input', { bubbles: true }));
            resetTimer();
        };

        recognition.onerror = (e) => {
            if (e.error === 'no-speech') { resetTimer(); return; }
            if (e.error !== 'aborted') Toast.error('Spracheingabe-Fehler: ' + e.error);
            stopSpeech(btn);
        };

        recognition.onend = () => {
            if (isListening) try { recognition.start(); } catch(_) { stopSpeech(btn); }
        };

        try { recognition.start(); resetTimer(); }
        catch(e) { Toast.error('Mikrofon nicht verfuegbar'); stopSpeech(btn); }
    }

    function stopSpeech(btn) {
        isListening = false;
        clearTimeout(silenceTimer);
        try { recognition?.stop(); } catch(_) {}
        recognition = null;
        if (btn) {
            btn.classList.remove('cr-recording');
            btn.innerHTML = '<span>&#127908;</span>';
        }
        const inp = document.getElementById('cr-input');
        if (inp) inp.style.borderColor = '';
    }

    // ── Bild-Komprimierung (Canvas) ──
    function compressImage(file, maxW, maxH, quality) {
        return new Promise((resolve) => {
            const img = new Image();
            img.onload = () => {
                let w = img.width, h = img.height;
                if (w > maxW || h > maxH) {
                    const ratio = Math.min(maxW / w, maxH / h);
                    w = Math.round(w * ratio);
                    h = Math.round(h * ratio);
                }
                const canvas = document.createElement('canvas');
                canvas.width = w; canvas.height = h;
                canvas.getContext('2d').drawImage(img, 0, 0, w, h);
                canvas.toBlob((blob) => resolve(blob), 'image/jpeg', quality);
            };
            img.src = URL.createObjectURL(file);
        });
    }

    // ── Inject UI ──
    const _obs = new MutationObserver(() => {
        const bar = document.querySelector('.cr-input-bar');
        if (!bar || bar.dataset.mp2) return;
        bar.dataset.mp2 = '1';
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
            <button class="cr-media-btn" id="cr-voice-btn" title="Spracheingabe"><span>&#127908;</span></button>
            <button class="cr-media-btn" id="cr-emoji-btn" title="Emoji"><span>&#128522;</span></button>`;
        bar.insertBefore(left, inp);

        // ── Emoji Picker ──
        let emojiPanel = null;
        left.querySelector('#cr-emoji-btn').addEventListener('click', (e) => {
            e.stopPropagation();
            if (emojiPanel) { emojiPanel.remove(); emojiPanel = null; return; }
            emojiPanel = document.createElement('div');
            emojiPanel.className = 'cr-emoji-panel';
            // Tabs
            const cats = Object.keys(EM);
            let activeTab = cats[0];
            function renderPanel() {
                emojiPanel.innerHTML = `<div class="cr-emoji-tabs">${cats.map(c =>
                    `<button class="cr-emoji-tab${c === activeTab ? ' active' : ''}" data-cat="${c}">${c}</button>`
                ).join('')}</div><div class="cr-emoji-grid">${EM[activeTab].split(' ').map(e =>
                    `<button class="cr-emoji-item">${e}</button>`
                ).join('')}</div>`;
            }
            renderPanel();
            bar.parentElement.style.position = 'relative';
            bar.parentElement.appendChild(emojiPanel);
            emojiPanel.addEventListener('click', (ev) => {
                const tab = ev.target.closest('.cr-emoji-tab');
                if (tab) { activeTab = tab.dataset.cat; renderPanel(); return; }
                const item = ev.target.closest('.cr-emoji-item');
                if (!item) return;
                const pos = inp.selectionStart || inp.value.length;
                inp.value = inp.value.slice(0, pos) + item.textContent + inp.value.slice(pos);
                inp.focus();
            });
        });
        document.addEventListener('click', (e) => {
            if (emojiPanel && !e.target.closest('.cr-emoji-panel') && !e.target.closest('#cr-emoji-btn')) {
                emojiPanel.remove(); emojiPanel = null;
            }
        });

        // ── Bild Upload (komprimiert) ──
        left.querySelector('#cr-img-input').addEventListener('change', async (e) => {
            const file = e.target.files[0];
            if (!file) return;
            Toast.info('Bild wird komprimiert...');
            try {
                // Komprimiere auf max 800x800, JPEG 60% Qualitaet
                const compressed = await compressImage(file, 800, 800, 0.6);
                const fd = new FormData();
                fd.append('file', compressed, 'chat_img.jpg');
                const res = await fetch(API.base + '/chat/upload-image', {
                    method: 'POST',
                    headers: { 'Authorization': 'Bearer ' + State.token },
                    credentials: 'include', body: fd
                });
                const d = await res.json();
                if (res.ok && d.data?.url) {
                    const roomId = getRoomId(); if (!roomId) return;
                    appendMsg({ content: '', media_url: d.data.url, is_mine: true, message_type: 'image', sender: { name: H.userName(State.user) }, created_at: new Date().toISOString() });
                    await API.post('/chat-rooms/' + roomId + '/messages', { content: '', message_type: 'image', media_url: d.data.url });
                } else Toast.error(d?.message || 'Upload fehlgeschlagen');
            } catch(err) { Toast.error('Upload-Fehler'); console.error(err); }
            e.target.value = '';
        });

        // ── Voice (Speech-to-Text) ──
        left.querySelector('#cr-voice-btn').addEventListener('click', () => {
            startSpeech(inp, left.querySelector('#cr-voice-btn'));
        });
    }

    function getRoomId() { const m = location.pathname.match(/\/messages\/(\d+)/); return m ? m[1] : null; }

    // ── Delegation: Lightbox ──
    document.addEventListener('click', (e) => {
        const img = e.target.closest('.cr-img-preview');
        if (img) {
            const ov = document.createElement('div');
            ov.style.cssText = 'position:fixed;inset:0;background:rgba(0,0,0,.85);display:flex;align-items:center;justify-content:center;z-index:9999;cursor:zoom-out;padding:16px';
            ov.innerHTML = `<img src="${img.src}" style="max-width:95%;max-height:90vh;border-radius:8px;object-fit:contain">`;
            ov.onclick = () => ov.remove();
            document.body.appendChild(ov);
        }
    });

    // ── CSS ──
    const st = document.createElement('style'); st.textContent = `
.cr-media-btn{display:flex;align-items:center;justify-content:center;width:36px;height:36px;flex-shrink:0;cursor:pointer;border:none;background:none;border-radius:50%;transition:background .15s;padding:0}
.cr-media-btn span{font-size:18px;line-height:1}
.cr-media-btn:hover{background:var(--bg-hover,rgba(255,255,255,.08))}
.cr-media-btn.cr-recording{background:rgba(239,68,68,.15);animation:cr-pulse 1.5s infinite}
@keyframes cr-pulse{0%,100%{box-shadow:0 0 0 0 rgba(239,68,68,.3)}50%{box-shadow:0 0 0 8px rgba(239,68,68,0)}}
.cr-emoji-panel{position:absolute;bottom:100%;left:0;right:0;max-height:280px;overflow-y:auto;background:var(--bg-card,#1e293b);border:1px solid var(--border);border-radius:12px 12px 0 0;padding:0;z-index:100;box-shadow:0 -4px 20px rgba(0,0,0,.3)}
.cr-emoji-tabs{display:flex;overflow-x:auto;gap:0;border-bottom:1px solid var(--border);padding:0 4px;flex-shrink:0;position:sticky;top:0;background:var(--bg-card,#1e293b);z-index:1}
.cr-emoji-tab{background:none;border:none;padding:8px 10px;font-size:12px;color:var(--text-muted);cursor:pointer;white-space:nowrap;border-bottom:2px solid transparent;transition:all .15s}
.cr-emoji-tab.active{color:var(--primary);border-bottom-color:var(--primary);font-weight:600}
.cr-emoji-tab:hover{color:var(--text)}
.cr-emoji-grid{display:flex;flex-wrap:wrap;gap:2px;padding:8px}
.cr-emoji-item{font-size:24px;width:40px;height:40px;display:inline-flex;align-items:center;justify-content:center;background:none;border:none;cursor:pointer;border-radius:8px;transition:background .1s;padding:0}
.cr-emoji-item:hover{background:var(--bg-hover,rgba(255,255,255,.1))}
.cr-input-bar{flex-wrap:nowrap!important}
.cr-msg-bubble audio{border-radius:8px}
.cr-msg-mine .cr-msg-bubble audio{filter:brightness(1.1)}
@media(max-width:768px){.cr-media-btn{width:32px!important;height:32px!important}.cr-media-btn span{font-size:16px!important}.cr-emoji-item{width:34px;height:34px;font-size:20px}.cr-emoji-panel{max-height:220px}}`;
    document.head.appendChild(st);
})();
