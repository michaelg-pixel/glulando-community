/**
 * glulando — Chat Rooms Media Patch v2.2
 * v2.2: Emoji-Panel fix (ueber Input-Bar), mobile optimiert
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

    // ── Emojis ──
    const EM = {
'Oft benutzt': '\uD83D\uDE00 \uD83D\uDE02 \uD83E\uDD23 \uD83D\uDE0D \uD83E\uDD70 \uD83D\uDE18 \uD83D\uDE0A \uD83E\uDD14 \uD83D\uDE22 \uD83D\uDE2D \uD83D\uDE21 \uD83E\uDD2F \uD83E\uDD73 \uD83D\uDE0E \uD83E\uDD29 \uD83D\uDC4D \uD83D\uDC4E \uD83D\uDC4F \uD83D\uDE4F \uD83D\uDCAA \uD83D\uDD25 \u2764\uFE0F \uD83D\uDCAF \u2705 \u274C \u2B50 \uD83D\uDE80 \uD83D\uDCA1 \uD83C\uDFAF \uD83C\uDF89',
'Smileys': '\uD83D\uDE00 \uD83D\uDE03 \uD83D\uDE04 \uD83D\uDE01 \uD83D\uDE06 \uD83D\uDE05 \uD83D\uDE02 \uD83E\uDD23 \uD83D\uDE0A \uD83D\uDE07 \uD83D\uDE42 \uD83D\uDE43 \uD83D\uDE09 \uD83D\uDE0C \uD83D\uDE0D \uD83E\uDD70 \uD83D\uDE18 \uD83D\uDE17 \uD83D\uDE19 \uD83D\uDE1A \uD83D\uDE0B \uD83D\uDE1B \uD83D\uDE1C \uD83E\uDD2A \uD83D\uDE1D \uD83E\uDD11 \uD83E\uDD17 \uD83E\uDD2D \uD83E\uDD2B \uD83E\uDD14 \uD83E\uDD10 \uD83E\uDD28 \uD83D\uDE10 \uD83D\uDE11 \uD83D\uDE36 \uD83D\uDE0F \uD83D\uDE12 \uD83D\uDE44 \uD83D\uDE2C \uD83D\uDE14 \uD83D\uDE2A \uD83D\uDE34 \uD83D\uDE37 \uD83E\uDD12 \uD83E\uDD15 \uD83E\uDD22 \uD83E\uDD2E \uD83E\uDD27 \uD83E\uDD75 \uD83E\uDD76 \uD83D\uDE35 \uD83E\uDD2F \uD83E\uDD20 \uD83E\uDD29 \uD83D\uDE15 \uD83D\uDE1F \uD83D\uDE41 \uD83D\uDE32 \uD83D\uDE33 \uD83E\uDD7A \uD83D\uDE28 \uD83D\uDE25 \uD83D\uDE22 \uD83D\uDE2D \uD83D\uDE31 \uD83D\uDE16 \uD83D\uDE1E \uD83D\uDE24 \uD83D\uDE21 \uD83D\uDE20 \uD83E\uDD2C \uD83D\uDE08 \uD83D\uDC80 \uD83D\uDCA9 \uD83E\uDD21 \uD83D\uDC7B \uD83D\uDC7D \uD83E\uDD16',
'Gesten': '\uD83D\uDC4D \uD83D\uDC4E \uD83D\uDC4A \u270A \uD83E\uDD1B \uD83E\uDD1C \uD83D\uDC4F \uD83D\uDE4C \uD83D\uDC4C \uD83E\uDD0F \u270C\uFE0F \uD83E\uDD1E \uD83E\uDD1F \uD83E\uDD18 \uD83E\uDD19 \uD83D\uDC48 \uD83D\uDC49 \uD83D\uDC46 \uD83D\uDC47 \u261D\uFE0F \u270B \uD83E\uDD1A \uD83D\uDCAA \uD83D\uDE4F \uD83D\uDC42 \uD83D\uDC40 \uD83D\uDC45 \uD83D\uDC44',
'Herzen': '\u2764\uFE0F \uD83E\uDDE1 \uD83D\uDC9B \uD83D\uDC9A \uD83D\uDC99 \uD83D\uDC9C \uD83D\uDDA4 \uD83E\uDD0D \uD83E\uDD0E \uD83D\uDC94 \u2763\uFE0F \uD83D\uDC95 \uD83D\uDC9E \uD83D\uDC93 \uD83D\uDC97 \uD83D\uDC96 \uD83D\uDC98 \uD83D\uDC9D \uD83D\uDC8B',
'Partner': '\uD83D\uDC6B \uD83D\uDC6C \uD83D\uDC6D \uD83D\uDC91 \uD83D\uDC8F \uD83D\uDC6A \uD83E\uDD35 \uD83D\uDC70 \uD83D\uDC8D \uD83E\uDEC2 \uD83D\uDC76 \uD83E\uDD1D',
'Business': '\uD83D\uDCB0 \uD83D\uDCB5 \uD83D\uDCB8 \uD83D\uDCB3 \uD83D\uDC8E \uD83D\uDCC8 \uD83D\uDCC9 \uD83D\uDCCA \uD83C\uDFC6 \uD83E\uDD47 \uD83E\uDD48 \uD83E\uDD49 \uD83D\uDCBC \uD83D\uDCCB \uD83D\uDCDD \uD83D\uDCCC \uD83D\uDCCD \uD83D\uDCC5 \u23F0 \uD83D\uDCBB \uD83D\uDCF1 \uD83D\uDDA5\uFE0F \u2328\uFE0F \uD83D\uDCE7 \uD83D\uDCE8 \uD83D\uDCE9 \uD83D\uDD11 \uD83D\uDD12 \uD83D\uDD13',
'Marketing': '\uD83D\uDD25 \u2B50 \u2728 \uD83C\uDF1F \uD83D\uDCAB \uD83C\uDFAF \uD83D\uDE80 \uD83D\uDCA1 \uD83D\uDCA3 \uD83D\uDCE2 \uD83D\uDCE3 \uD83D\uDD14 \uD83D\uDD0A \uD83C\uDFAC \uD83C\uDFA5 \uD83D\uDCF8 \uD83C\uDFA4 \uD83C\uDFA7 \uD83C\uDFB5 \uD83C\uDFB6 \uD83D\uDCFA \uD83D\uDDBC\uFE0F \uD83C\uDFA8 \uD83D\uDCF0 \uD83D\uDCDA',
'Natur': '\uD83D\uDC36 \uD83D\uDC31 \uD83E\uDD81 \uD83D\uDC2F \uD83E\uDD8A \uD83D\uDC3B \uD83D\uDC28 \uD83D\uDC35 \uD83E\uDD85 \uD83E\uDD8B \uD83C\uDF3B \uD83C\uDF39 \uD83C\uDF37 \uD83C\uDF3A \uD83C\uDF31 \uD83C\uDF42 \uD83C\uDF33 \uD83C\uDF34 \u2600\uFE0F \u26C5 \uD83C\uDF27\uFE0F \u26A1 \u2744\uFE0F \uD83C\uDF08 \uD83C\uDF0A \uD83C\uDF3F \uD83C\uDF40',
'Essen': '\u2615 \uD83C\uDF75 \uD83E\uDD64 \uD83C\uDF7A \uD83C\uDF77 \uD83E\uDD42 \uD83C\uDF7E \uD83C\uDF55 \uD83C\uDF54 \uD83C\uDF2D \uD83C\uDF5F \uD83C\uDF2E \uD83C\uDF63 \uD83C\uDF70 \uD83C\uDF69 \uD83C\uDF6A \uD83C\uDF6B \uD83C\uDF4E \uD83C\uDF4A \uD83C\uDF4C \uD83C\uDF47 \uD83C\uDF53 \uD83E\uDD51 \uD83E\uDD55 \uD83E\uDD66 \uD83C\uDF73'
    };

    // ── Speech Recognition ──
    const SR = window.SpeechRecognition || window.webkitSpeechRecognition;
    let recognition = null, isListening = false, silenceTimer = null;
    const SILENCE_TIMEOUT = 4000;

    function startSpeech(inp, btn) {
        if (!SR) { Toast.error('Spracheingabe nicht verfuegbar'); return; }
        if (isListening) { stopSpeech(btn, inp); return; }
        recognition = new SR();
        recognition.lang = 'de-DE'; recognition.continuous = true; recognition.interimResults = true;
        isListening = true;
        btn.classList.add('cr-recording');
        btn.innerHTML = '<span style="font-size:18px">\u23F9\uFE0F</span>';
        inp.style.borderColor = '#ef4444';
        inp.style.background = 'linear-gradient(90deg, rgba(239,68,68,.06) 0%, transparent 100%)';
        Toast.info('\uD83C\uDF99\uFE0F Sprich jetzt...');
        let finalText = inp.value || '';
        if (finalText && !finalText.endsWith(' ')) finalText += ' ';
        function resetTimer() { clearTimeout(silenceTimer); silenceTimer = setTimeout(() => stopSpeech(btn, inp), SILENCE_TIMEOUT); }
        recognition.onresult = (e) => {
            let interim = '';
            for (let i = e.resultIndex; i < e.results.length; i++) {
                if (e.results[i].isFinal) finalText += e.results[i][0].transcript;
                else interim = e.results[i][0].transcript;
            }
            inp.value = finalText + interim;
            resetTimer();
        };
        recognition.onerror = (e) => { if (e.error === 'no-speech') { resetTimer(); return; } stopSpeech(btn, inp); };
        recognition.onend = () => { if (isListening) try { recognition.start(); } catch(_) { stopSpeech(btn, inp); } };
        try { recognition.start(); resetTimer(); } catch(_) { Toast.error('Mikrofon nicht verfuegbar'); stopSpeech(btn, inp); }
    }
    function stopSpeech(btn, inp) {
        isListening = false; clearTimeout(silenceTimer);
        try { recognition?.stop(); } catch(_) {} recognition = null;
        if (btn) { btn.classList.remove('cr-recording'); btn.innerHTML = '<span>\uD83C\uDF99\uFE0F</span>'; }
        if (inp) { inp.style.borderColor = ''; inp.style.background = ''; }
    }

    // ── Bild-Komprimierung ──
    function compressImg(file) {
        return new Promise((res, rej) => {
            const img = new Image();
            img.onload = () => {
                let w = img.width, h = img.height;
                const max = 800;
                if (w > max || h > max) { const r = Math.min(max/w, max/h); w = Math.round(w*r); h = Math.round(h*r); }
                const c = document.createElement('canvas'); c.width = w; c.height = h;
                c.getContext('2d').drawImage(img, 0, 0, w, h);
                c.toBlob(b => b ? res(b) : rej('Fehler'), 'image/jpeg', 0.55);
                URL.revokeObjectURL(img.src);
            };
            img.onerror = () => rej('Bild-Fehler');
            img.src = URL.createObjectURL(file);
        });
    }

    // ── Inject ──
    const _obs = new MutationObserver(() => {
        const bar = document.querySelector('.cr-input-bar');
        if (!bar || bar.dataset.mp4) return;
        bar.dataset.mp4 = '1';
        patchBar(bar);
    });
    _obs.observe(document.body, { childList: true, subtree: true });

    function patchBar(bar) {
        const inp = bar.querySelector('#cr-input');
        if (!inp) return;

        // Wrapper um die gesamte Input-Bar fuer relative Positionierung
        const wrap = bar.closest('.cr-chat-wrap') || bar.parentElement;

        const left = document.createElement('div');
        left.style.cssText = 'display:flex;align-items:center;gap:2px;flex-shrink:0';
        left.innerHTML = `
            <label class="cr-media-btn" title="Bild"><span>\uD83D\uDCF7</span><input type="file" accept="image/*" style="display:none" id="cr-img-input"></label>
            <button class="cr-media-btn" id="cr-voice-btn" title="Spracheingabe"><span>\uD83C\uDF99\uFE0F</span></button>
            <button class="cr-media-btn" id="cr-emoji-btn" title="Emoji"><span>\uD83D\uDE0A</span></button>`;
        bar.insertBefore(left, inp);

        // ── Emoji Picker — direkt ueber der Input-Bar ──
        let emojiPanel = null;
        left.querySelector('#cr-emoji-btn').addEventListener('click', (e) => {
            e.stopPropagation();
            if (emojiPanel) { emojiPanel.remove(); emojiPanel = null; return; }
            emojiPanel = document.createElement('div');
            emojiPanel.className = 'cr-emoji-panel';
            emojiPanel.addEventListener('click', e => e.stopPropagation());
            const cats = Object.keys(EM);
            let activeTab = cats[0];
            function render() {
                const emojis = EM[activeTab].split(' ').filter(Boolean);
                emojiPanel.innerHTML = `<div class="cr-emoji-tabs">${cats.map(c =>
                    `<button class="cr-emoji-tab${c === activeTab ? ' active' : ''}" data-cat="${c}">${c}</button>`
                ).join('')}</div><div class="cr-emoji-grid">${emojis.map(e =>
                    `<span class="cr-emoji-item" role="button">${e}</span>`
                ).join('')}</div>`;
                // Tab-Klick
                emojiPanel.querySelectorAll('.cr-emoji-tab').forEach(tab => {
                    tab.addEventListener('click', (ev) => {
                        ev.stopPropagation();
                        activeTab = tab.dataset.cat;
                        render();
                    });
                });
                // Emoji-Klick
                emojiPanel.querySelectorAll('.cr-emoji-item').forEach(item => {
                    item.addEventListener('click', (ev) => {
                        ev.stopPropagation();
                        inp.value += item.textContent;
                        inp.focus();
                    });
                });
            }
            render();
            // Panel direkt vor der Input-Bar einfuegen
            bar.insertAdjacentElement('beforebegin', emojiPanel);
        });

        document.addEventListener('click', () => {
            if (emojiPanel) { emojiPanel.remove(); emojiPanel = null; }
        });

        // ── Bild Upload ──
        left.querySelector('#cr-img-input').addEventListener('change', async (e) => {
            const file = e.target.files[0]; if (!file) return;
            Toast.info('Bild wird komprimiert...');
            try {
                const blob = await compressImg(file);
                Toast.info('Upload (' + Math.round(blob.size/1024) + ' KB)...');
                const fd = new FormData();
                fd.append('file', blob, 'chat_img.jpg');
                const res = await fetch(API.base + '/chat/upload-image', {
                    method: 'POST', headers: { 'Authorization': 'Bearer ' + State.token }, credentials: 'include', body: fd
                });
                const d = await res.json();
                if (res.ok && d.data?.url) {
                    const rid = getRoomId(); if (!rid) return;
                    appendMsg({ content: '', media_url: d.data.url, is_mine: true, message_type: 'image', sender: { name: H.userName(State.user) }, created_at: new Date().toISOString() });
                    const r2 = await API.post('/chat-rooms/' + rid + '/messages', { content: '', message_type: 'image', media_url: d.data.url });
                    if (r2) Toast.success('Bild gesendet!'); else Toast.error('Senden fehlgeschlagen');
                } else { Toast.error(d?.message || 'Upload fehlgeschlagen'); console.error(d); }
            } catch(err) { Toast.error('Fehler: ' + err); console.error(err); }
            e.target.value = '';
        });

        // ── Voice ──
        left.querySelector('#cr-voice-btn').addEventListener('click', () => startSpeech(inp, left.querySelector('#cr-voice-btn')));
    }

    function getRoomId() { const m = location.pathname.match(/\/messages\/(\d+)/); return m ? m[1] : null; }

    // ── Lightbox ──
    document.addEventListener('click', (e) => {
        const img = e.target.closest('.cr-img-preview');
        if (img) {
            const ov = document.createElement('div');
            ov.style.cssText = 'position:fixed;inset:0;background:rgba(0,0,0,.85);display:flex;align-items:center;justify-content:center;z-index:9999;cursor:zoom-out;padding:16px';
            ov.innerHTML = `<img src="${img.src}" style="max-width:95%;max-height:90vh;border-radius:8px;object-fit:contain">`;
            ov.onclick = () => ov.remove(); document.body.appendChild(ov);
        }
    });

    // ── CSS ──
    const st = document.createElement('style'); st.textContent = `
.cr-media-btn{display:flex;align-items:center;justify-content:center;width:36px;height:36px;flex-shrink:0;cursor:pointer;border:none;background:none;border-radius:50%;transition:background .15s;padding:0}
.cr-media-btn span{font-size:18px;line-height:1}
.cr-media-btn:hover{background:var(--bg-hover,rgba(255,255,255,.08))}
.cr-media-btn.cr-recording{background:rgba(239,68,68,.2);animation:cr-pulse 1.5s infinite}
@keyframes cr-pulse{0%,100%{box-shadow:0 0 0 0 rgba(239,68,68,.4)}50%{box-shadow:0 0 0 10px rgba(239,68,68,0)}}
.cr-emoji-panel{max-height:260px;overflow-y:auto;background:var(--bg-card,#1e293b);border:1px solid var(--border);border-radius:12px 12px 0 0;padding:0;z-index:100;box-shadow:0 -4px 24px rgba(0,0,0,.4);flex-shrink:0}
.cr-emoji-tabs{display:flex;overflow-x:auto;gap:0;border-bottom:1px solid var(--border);padding:0 4px;position:sticky;top:0;background:var(--bg-card,#1e293b);z-index:1;-webkit-overflow-scrolling:touch}
.cr-emoji-tabs::-webkit-scrollbar{height:0;display:none}
.cr-emoji-tab{background:none;border:none;padding:8px 10px;font-size:11px;color:var(--text-muted);cursor:pointer;white-space:nowrap;border-bottom:2px solid transparent;transition:all .15s;flex-shrink:0}
.cr-emoji-tab.active{color:var(--primary);border-bottom-color:var(--primary);font-weight:600}
.cr-emoji-grid{display:flex;flex-wrap:wrap;gap:2px;padding:8px}
.cr-emoji-item{font-size:24px;width:40px;height:40px;display:inline-flex;align-items:center;justify-content:center;cursor:pointer;border-radius:8px;transition:background .1s;user-select:none}
.cr-emoji-item:hover{background:var(--bg-hover,rgba(255,255,255,.1));transform:scale(1.15)}
.cr-emoji-item:active{transform:scale(.95)}
.cr-input-bar{flex-wrap:nowrap!important}
.cr-msg-bubble audio{border-radius:8px}
@media(max-width:768px){
    .cr-media-btn{width:32px!important;height:32px!important}
    .cr-media-btn span{font-size:15px!important}
    .cr-emoji-item{width:36px;height:36px;font-size:22px}
    .cr-emoji-panel{max-height:220px}
    .cr-emoji-tab{font-size:10px;padding:6px 7px}
    .cr-input-bar{gap:4px!important;padding:8px 10px!important}
    #cr-input{font-size:14px!important;padding:8px 12px!important}
}`;
    document.head.appendChild(st);
})();
