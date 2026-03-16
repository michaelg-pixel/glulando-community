/**
 * glulando — Chat Rooms Media Patch v2.1
 * v2.1: Mehr Emojis (WhatsApp-komplett), robuster Bild-Upload, Speech-to-Text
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

    // ── WhatsApp-komplett Emojis ──
    const EM = {
'Oft benutzt': '😀 😂 🤣 😍 🥰 😘 😊 🤔 😢 😭 😡 🤯 🥳 😎 🤩 👍 👎 👏 🙏 💪 🔥 ❤️ 💯 ✅ ❌ ⭐ 🚀 💡 🎯 🎉',
'Smileys': '😀 😃 😄 😁 😆 😅 😂 🤣 😊 😇 🙂 🙃 😉 😌 😍 🥰 😘 😗 😙 😚 😋 😛 😜 🤪 😝 🤑 🤗 🤭 🤫 🤔 🤐 🤨 😐 😑 😶 😏 😒 🙄 😬 🤥 😌 😔 😪 🤤 😴 😷 🤒 🤕 🤢 🤮 🤧 🥵 🥶 🥴 😵 🤯 🤠 🥳 🤩 😎 🤓 🧐 😕 😟 🙁 😮 😯 😲 😳 🥺 😦 😧 😨 😰 😥 😢 😭 😱 😖 😣 😞 😓 😩 😤 😡 😠 🤬 😈 👿 💀 💩 🤡 👹 👺 👻 👽 🤖',
'Gesten': '👍 👎 👊 ✊ 🤛 🤜 👏 🙌 👌 🤌 🤏 ✌️ 🤞 🤟 🤘 🤙 👈 👉 👆 👇 ☝️ ✋ 🤚 🖐️ 🖖 👋 🤝 💪 🙏 ✍️ 🦵 🦶 👂 👃 👀 👁️ 👅 👄 🫶 🫰 🫵 🫱 🫲 🫳 🫴',
'Herzen': '❤️ 🧡 💛 💚 💙 💜 🖤 🤍 🤎 💔 ❣️ 💕 💞 💓 💗 💖 💘 💝 💋 🫀 ❤️‍🔥 ❤️‍🩹',
'Partner': '👫 👬 👭 💑 👩‍❤️‍👨 👨‍❤️‍👨 👩‍❤️‍👩 💏 👩‍❤️‍💋‍👨 👨‍❤️‍💋‍👨 👩‍❤️‍💋‍👩 👪 👨‍👩‍👦 👨‍👩‍👧 👨‍👩‍👧‍👦 🤵 👰 💍 🫂 👶 🧑‍🤝‍🧑',
'Business': '💰 💵 💸 💳 💎 📈 📉 📊 🏆 🥇 🥈 🥉 🎖️ 🏅 🎓 💼 📋 📝 📌 📍 🗓️ 📅 ⏰ ⏱️ 💻 📱 🖥️ ⌨️ 📧 📨 📩 ✉️ 📤 📥 🗂️ 📁 📂 🗃️ 🗑️ 🔑 🔐 🔒 🔓',
'Marketing': '🔥 ⭐ ✨ 🌟 💫 🎯 🚀 💡 💣 🎪 🎭 📢 📣 🔔 🔊 📡 🎬 🎥 📸 📹 🎤 🎧 🎵 🎶 📺 🖼️ 🎨 🖌️ ✏️ 📰 🗞️ 📖 📚',
'Natur': '🐶 🐱 🦁 🐯 🦊 🐻 🐼 🐨 🐵 🐔 🦅 🦋 🐝 🌻 🌹 🌷 🌺 🌸 🌼 🌲 🌴 🌵 ☀️ 🌤️ ⛅ 🌧️ ⚡ ❄️ 🌈 🌊 🍀 🌿 🌱 🍁 🍂',
'Essen': '☕ 🍵 🥤 🍺 🍷 🥂 🍾 🍕 🍔 🌭 🍟 🌮 🍣 🍱 🎂 🍰 🍩 🍪 🍫 🍬 🍎 🍊 🍋 🍌 🍇 🍓 🥑 🥕 🥦 🍳 🥩'
    };

    // ── Speech Recognition ──
    const SR = window.SpeechRecognition || window.webkitSpeechRecognition;
    let recognition = null, isListening = false, silenceTimer = null;
    const SILENCE_TIMEOUT = 4000;

    function startSpeech(inp, btn) {
        if (!SR) { Toast.error('Browser unterstuetzt keine Spracheingabe'); return; }
        if (isListening) { stopSpeech(btn, inp); return; }
        recognition = new SR();
        recognition.lang = 'de-DE';
        recognition.continuous = true;
        recognition.interimResults = true;
        recognition.maxAlternatives = 1;
        isListening = true;
        btn.classList.add('cr-recording');
        btn.innerHTML = '<span style="font-size:18px">\u23F9\uFE0F</span>';
        inp.style.borderColor = '#ef4444';
        inp.style.background = 'linear-gradient(90deg, rgba(239,68,68,.08) 0%, transparent 100%)';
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
            inp.dispatchEvent(new Event('input', { bubbles: true }));
            resetTimer();
        };
        recognition.onerror = (e) => { if (e.error === 'no-speech') { resetTimer(); return; } if (e.error !== 'aborted') Toast.error('Fehler: ' + e.error); stopSpeech(btn, inp); };
        recognition.onend = () => { if (isListening) try { recognition.start(); } catch(_) { stopSpeech(btn, inp); } };
        try { recognition.start(); resetTimer(); } catch(e) { Toast.error('Mikrofon nicht verfuegbar'); stopSpeech(btn, inp); }
    }

    function stopSpeech(btn, inp) {
        isListening = false; clearTimeout(silenceTimer);
        try { recognition?.stop(); } catch(_) {}
        recognition = null;
        if (btn) { btn.classList.remove('cr-recording'); btn.innerHTML = '<span>\uD83C\uDF99\uFE0F</span>'; }
        if (inp) { inp.style.borderColor = ''; inp.style.background = ''; }
    }

    // ── Bild-Komprimierung ──
    function compressImage(file, maxW, maxH, quality) {
        return new Promise((resolve, reject) => {
            const img = new Image();
            img.onload = () => {
                let w = img.width, h = img.height;
                if (w > maxW || h > maxH) { const r = Math.min(maxW / w, maxH / h); w = Math.round(w * r); h = Math.round(h * r); }
                const c = document.createElement('canvas'); c.width = w; c.height = h;
                c.getContext('2d').drawImage(img, 0, 0, w, h);
                c.toBlob((blob) => { if (blob) resolve(blob); else reject(new Error('Komprimierung fehlgeschlagen')); }, 'image/jpeg', quality);
                URL.revokeObjectURL(img.src);
            };
            img.onerror = () => reject(new Error('Bild konnte nicht geladen werden'));
            img.src = URL.createObjectURL(file);
        });
    }

    // ── Inject UI ──
    const _obs = new MutationObserver(() => {
        const bar = document.querySelector('.cr-input-bar');
        if (!bar || bar.dataset.mp3) return;
        bar.dataset.mp3 = '1';
        patchBar(bar);
    });
    _obs.observe(document.body, { childList: true, subtree: true });

    function patchBar(bar) {
        const inp = bar.querySelector('#cr-input');
        if (!inp) return;
        const left = document.createElement('div');
        left.style.cssText = 'display:flex;align-items:center;gap:2px;flex-shrink:0';
        left.innerHTML = `
            <label class="cr-media-btn" title="Bild senden"><span>\uD83D\uDCF7</span><input type="file" accept="image/*" style="display:none" id="cr-img-input"></label>
            <button class="cr-media-btn" id="cr-voice-btn" title="Spracheingabe"><span>\uD83C\uDF99\uFE0F</span></button>
            <button class="cr-media-btn" id="cr-emoji-btn" title="Emoji"><span>\uD83D\uDE0A</span></button>`;
        bar.insertBefore(left, inp);

        // ── Emoji Picker ──
        let emojiPanel = null;
        left.querySelector('#cr-emoji-btn').addEventListener('click', (e) => {
            e.stopPropagation();
            if (emojiPanel) { emojiPanel.remove(); emojiPanel = null; return; }
            emojiPanel = document.createElement('div');
            emojiPanel.className = 'cr-emoji-panel';
            const cats = Object.keys(EM);
            let activeTab = cats[0];
            function render() {
                emojiPanel.innerHTML = `<div class="cr-emoji-tabs">${cats.map(c =>
                    `<button class="cr-emoji-tab${c === activeTab ? ' active' : ''}" data-cat="${c}">${c}</button>`
                ).join('')}</div><div class="cr-emoji-grid">${EM[activeTab].split(' ').filter(Boolean).map(e =>
                    `<button class="cr-emoji-item">${e}</button>`
                ).join('')}</div>`;
            }
            render();
            bar.parentElement.style.position = 'relative';
            bar.parentElement.appendChild(emojiPanel);
            emojiPanel.addEventListener('click', (ev) => {
                const tab = ev.target.closest('.cr-emoji-tab');
                if (tab) { activeTab = tab.dataset.cat; render(); return; }
                const item = ev.target.closest('.cr-emoji-item');
                if (!item) return;
                const pos = inp.selectionStart || inp.value.length;
                inp.value = inp.value.slice(0, pos) + item.textContent + inp.value.slice(pos);
                inp.focus();
            });
        });
        document.addEventListener('click', (e) => { if (emojiPanel && !e.target.closest('.cr-emoji-panel') && !e.target.closest('#cr-emoji-btn')) { emojiPanel.remove(); emojiPanel = null; } });

        // ── Bild Upload ──
        left.querySelector('#cr-img-input').addEventListener('change', async (e) => {
            const file = e.target.files[0]; if (!file) return;
            Toast.info('Bild wird komprimiert...');
            try {
                const compressed = await compressImage(file, 800, 800, 0.55);
                const sizeKB = Math.round(compressed.size / 1024);
                Toast.info('Wird hochgeladen (' + sizeKB + ' KB)...');
                const fd = new FormData();
                fd.append('file', compressed, 'chat_img.jpg');
                const res = await fetch(API.base + '/chat/upload-image', {
                    method: 'POST', headers: { 'Authorization': 'Bearer ' + State.token }, credentials: 'include', body: fd
                });
                const d = await res.json();
                if (res.ok && d.data?.url) {
                    const roomId = getRoomId(); if (!roomId) return;
                    appendMsg({ content: '', media_url: d.data.url, is_mine: true, message_type: 'image', sender: { name: H.userName(State.user) }, created_at: new Date().toISOString() });
                    const r2 = await API.post('/chat-rooms/' + roomId + '/messages', { content: '', message_type: 'image', media_url: d.data.url });
                    if (r2) Toast.success('Bild gesendet!');
                    else Toast.error('Nachricht konnte nicht gespeichert werden');
                } else { Toast.error(d?.message || 'Upload fehlgeschlagen (Status ' + res.status + ')'); console.error('Upload response:', d); }
            } catch(err) { Toast.error('Bild-Fehler: ' + err.message); console.error(err); }
            e.target.value = '';
        });

        // ── Voice (Speech-to-Text) ──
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
.cr-emoji-panel{position:absolute;bottom:100%;left:0;right:0;max-height:300px;overflow-y:auto;background:var(--bg-card,#1e293b);border:1px solid var(--border);border-radius:12px 12px 0 0;padding:0;z-index:100;box-shadow:0 -4px 24px rgba(0,0,0,.4)}
.cr-emoji-tabs{display:flex;overflow-x:auto;gap:0;border-bottom:1px solid var(--border);padding:0 4px;flex-shrink:0;position:sticky;top:0;background:var(--bg-card,#1e293b);z-index:1;-webkit-overflow-scrolling:touch}
.cr-emoji-tabs::-webkit-scrollbar{height:0}
.cr-emoji-tab{background:none;border:none;padding:8px 10px;font-size:11px;color:var(--text-muted);cursor:pointer;white-space:nowrap;border-bottom:2px solid transparent;transition:all .15s}
.cr-emoji-tab.active{color:var(--primary);border-bottom-color:var(--primary);font-weight:600}
.cr-emoji-tab:hover{color:var(--text)}
.cr-emoji-grid{display:flex;flex-wrap:wrap;gap:1px;padding:8px}
.cr-emoji-item{font-size:24px;width:40px;height:40px;display:inline-flex;align-items:center;justify-content:center;background:none;border:none;cursor:pointer;border-radius:8px;transition:background .1s;padding:0}
.cr-emoji-item:hover{background:var(--bg-hover,rgba(255,255,255,.1));transform:scale(1.15)}
.cr-input-bar{flex-wrap:nowrap!important}
.cr-msg-bubble audio{border-radius:8px}
@media(max-width:768px){.cr-media-btn{width:32px!important;height:32px!important}.cr-media-btn span{font-size:16px!important}.cr-emoji-item{width:36px;height:36px;font-size:22px}.cr-emoji-panel{max-height:240px}.cr-emoji-tab{font-size:10px;padding:6px 8px}}`;
    document.head.appendChild(st);
})();
