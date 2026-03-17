/**
 * chat-v3.js — KI-Chat v3.0 Enhanced
 * Quick-Replies, Voice-Input, iOS-Fix, Smart-Nudge (kostenlos), Personalisierung
 * Laedt NACH chat-v2.js — ueberschreibt /chat Route
 */

async function PageChatV3(_, el) {
    Layout.setTitle('KI-Coach');

    let agent = 'coach', imgUrl = null, usePro = false, avUrl = null;
    let agents = null, nudgeT = null, nudged = false;
    const NUDGE_MS = 60000;

    try { avUrl = (await API.get('/avatar/agent'))?.agent_avatar_url || null; } catch(e){}

    const av = (s=28) => avUrl
        ? `<img src="${H.esc(avUrl)}" style="width:${s}px;height:${s}px;border-radius:50%;object-fit:cover;flex-shrink:0">`
        : `<span style="font-size:${Math.round(s*.7)}px">&#129302;</span>`;

    const hasMic = !!(window.SpeechRecognition || window.webkitSpeechRecognition);

    el.innerHTML = `<style>
.cv3{display:flex;flex-direction:column;height:calc(100dvh - 60px);overflow:hidden}
.cv3-ag{display:flex;gap:6px;overflow-x:auto;padding:10px 12px 8px;flex-shrink:0;scrollbar-width:none}
.cv3-ag::-webkit-scrollbar{display:none}
.cv3-ag .ab{white-space:nowrap;padding:6px 14px;border-radius:20px;font-size:13px;border:1px solid var(--border);background:0;color:var(--text-muted);cursor:pointer;display:flex;align-items:center;gap:5px;flex-shrink:0;transition:.15s}
.cv3-ag .ab.on{background:var(--primary);color:#fff;border-color:var(--primary)}
.cv3-bar{display:flex;justify-content:flex-end;align-items:center;gap:8px;padding:0 12px 6px;flex-shrink:0}
.cv3-bar label{font-size:12px;display:flex;align-items:center;gap:4px;cursor:pointer;color:var(--text-muted)}
#cv3m{flex:1;overflow-y:auto;padding:8px 12px 12px;display:flex;flex-direction:column;gap:10px;-webkit-overflow-scrolling:touch}
.cb{max-width:85%;padding:10px 14px;border-radius:14px;font-size:14px;line-height:1.55;word-break:break-word}
.cb.u{align-self:flex-end;background:var(--primary);color:#fff;border-radius:14px 14px 4px 14px}
.cb.a{align-self:flex-start;background:var(--bg-secondary,rgba(255,255,255,.07));border-radius:4px 14px 14px 14px}
.cb .an{display:flex;align-items:center;gap:5px;font-size:12px;color:var(--text-muted);margin-bottom:6px}
.cb .ct{font-size:14px;line-height:1.6}
.cb .ct strong{color:var(--primary)}
.cv3-qr{display:flex;flex-wrap:wrap;gap:6px;margin-top:8px}
.cv3-qr button{padding:6px 14px;border-radius:16px;border:1px solid var(--primary);background:0;color:var(--primary);cursor:pointer;font-size:13px;transition:.15s}
.cv3-qr button:hover{background:var(--primary);color:#fff}
.cv3-typ{padding:4px 12px;color:var(--text-muted);font-size:13px;flex-shrink:0}
.cv3-in{flex-shrink:0;padding:8px 10px;padding-bottom:calc(8px + env(safe-area-inset-bottom,0px));border-top:1px solid var(--border);display:flex;gap:8px;align-items:flex-end;background:var(--bg-card,var(--bg-secondary))}
.cv3-in textarea{flex:1;resize:none;max-height:100px;min-height:40px;font-size:15px;padding:9px 12px;border-radius:20px;border:1px solid var(--border);background:var(--bg-primary,transparent);color:var(--text);font-family:inherit;outline:0}
.cv3-in textarea:focus{border-color:var(--primary)}
.cv3-in .bs{width:40px;height:40px;border-radius:50%;background:var(--primary);color:#fff;border:0;cursor:pointer;font-size:16px;display:flex;align-items:center;justify-content:center;flex-shrink:0;transition:.15s}
.cv3-in .bs:disabled{opacity:.4}
.cv3-in .bi{width:40px;height:40px;border-radius:50%;border:1px solid var(--border);background:0;color:var(--text-muted);cursor:pointer;font-size:16px;display:flex;align-items:center;justify-content:center;flex-shrink:0}
.cv3-in .bi.rec{border-color:var(--danger);color:var(--danger);animation:cv3p 1s infinite}
@keyframes cv3p{50%{opacity:.5}}
.cv3-wel{text-align:center;padding:40px 20px;color:var(--text-muted);font-size:14px;line-height:1.6}
#cv3ip{padding:4px 12px;flex-shrink:0}
@media(max-width:640px){.cv3{height:calc(100dvh - 52px)}.cb{max-width:90%}}
</style>
<div class="cv3">
    <div class="cv3-ag" id="cv3ag"></div>
    <div class="cv3-bar">
        <label><input type="checkbox" id="cv3pro" style="accent-color:var(--primary)"> Pro</label>
        <button class="btn btn-ghost btn-sm" id="cv3cl" style="font-size:14px">&#128465;&#65039;</button>
    </div>
    <div id="cv3m"></div>
    <div class="cv3-typ hidden" id="cv3t"><span class="typing-dots">&#9679;&#9679;&#9679;</span> schreibt...</div>
    <div id="cv3ip" style="display:none"><div style="position:relative;display:inline-block"><img id="cv3pi" style="max-height:60px;border-radius:8px;border:2px solid var(--primary)"><button id="cv3ri" style="position:absolute;top:-6px;right:-6px;background:var(--danger);color:#fff;border-radius:50%;width:20px;height:20px;border:0;font-size:10px;cursor:pointer">&#10005;</button></div></div>
    <div class="cv3-in">
        <label class="bi" title="Bild">&#128444;&#65039;<input type="file" id="cv3fi" accept="image/*" style="display:none"></label>
        ${hasMic ? '<button class="bi" id="cv3mic" title="Spracheingabe">&#127908;</button>' : ''}
        <textarea id="cv3i" placeholder="Nachricht..." rows="1"></textarea>
        <button class="bs" id="cv3s">&#10148;</button>
    </div>
</div>`;

    const M = document.getElementById('cv3m'), I = document.getElementById('cv3i');
    const T = document.getElementById('cv3t'), S = document.getElementById('cv3s');

    // iOS Viewport Fix — verhindert Keyboard-Overlap
    if (window.visualViewport) {
        const w = el.querySelector('.cv3');
        const fn = () => { w.style.height = window.visualViewport.height + 'px'; };
        window.visualViewport.addEventListener('resize', fn);
        window.visualViewport.addEventListener('scroll', fn);
    }

    I.addEventListener('input', () => {
        I.style.height = 'auto';
        I.style.height = Math.min(I.scrollHeight, 100) + 'px';
        resetN();
    });

    // === AGENTS ===
    agents = await API.get('/chat/agents');
    const agEl = document.getElementById('cv3ag');
    if (agents?.agents) {
        agEl.innerHTML = agents.agents.map(a =>
            `<button class="ab ${a.key===agent?'on':''}" data-k="${a.key}">${a.key==='coach'?av(16):a.key==='support'?'&#128172;':'&#128188;'} ${H.esc(a.name)}</button>`
        ).join('');
        agEl.addEventListener('click', e => {
            const b = e.target.closest('.ab'); if (!b) return;
            agent = b.dataset.k;
            agEl.querySelectorAll('.ab').forEach(x => x.classList.toggle('on', x===b));
            loadH();
        });
    }
    document.getElementById('cv3pro').addEventListener('change', e => usePro = e.target.checked);
    document.getElementById('cv3cl').addEventListener('click', async () => {
        if (!confirm('Chat-Verlauf wirklich loeschen?')) return;
        await API.del(`/chat/history?agent=${agent}`);
        Toast.success('Chat geloescht'); nudged = false; loadH();
    });

    // === IMAGE UPLOAD ===
    document.getElementById('cv3fi').addEventListener('change', async e => {
        const f = e.target.files[0]; if (!f) return;
        if (f.size > 5*1024*1024) { Toast.error('Max 5 MB'); return; }
        Toast.info('Bild wird hochgeladen...');
        const fd = new FormData(); fd.append('file', f);
        try {
            const r = await fetch(API.base+'/chat/upload-image', { method:'POST', headers:{'Authorization':'Bearer '+State.token}, body:fd });
            const d = await r.json();
            if (r.ok && d.data?.url) { imgUrl = d.data.url; document.getElementById('cv3pi').src = imgUrl; document.getElementById('cv3ip').style.display = 'block'; }
            else Toast.error(d.message || 'Upload fehlgeschlagen');
        } catch { Toast.error('Upload-Fehler'); }
        e.target.value = '';
    });
    document.getElementById('cv3ri').addEventListener('click', () => { imgUrl = null; document.getElementById('cv3ip').style.display = 'none'; });

    // === VOICE INPUT (Web Speech API — kostenlos) ===
    if (hasMic) {
        const SR = window.SpeechRecognition || window.webkitSpeechRecognition;
        const rc = new SR(); rc.lang = 'de-DE'; rc.continuous = false; rc.interimResults = true;
        let rec = false; const mb = document.getElementById('cv3mic');
        mb.addEventListener('click', () => { if (rec) { rc.stop(); return; } rc.start(); rec = true; mb.classList.add('rec'); });
        rc.onresult = e => { I.value = Array.from(e.results).map(r => r[0].transcript).join(''); I.dispatchEvent(new Event('input')); };
        rc.onend = () => { rec = false; mb.classList.remove('rec'); };
        rc.onerror = () => { rec = false; mb.classList.remove('rec'); Toast.error('Mikrofon-Fehler. Berechtigung erteilt?'); };
    }

    // === QUICK-REPLY PARSER — erkennt [Button] [Button] am Ende ===
    function qr(text) {
        const m = text.match(/(\[([^\]]{2,50})\]\s*){2,}$/);
        if (!m) return { text, replies: [] };
        const clean = text.slice(0, text.length - m[0].length).trim();
        const replies = [...m[0].matchAll(/\[([^\]]{2,50})\]/g)].map(x => x[1]);
        return { text: clean || text, replies };
    }

    function bindQr(container) {
        container.querySelectorAll('.cv3-qr button[data-r]').forEach(b => {
            if (b._b) return; b._b = true;
            b.addEventListener('click', () => send(b.dataset.r));
        });
    }

    // === APPEND AI MSG MIT QUICK-REPLIES ===
    function addAi(name, content, model, cr) {
        const { text, replies } = qr(content);
        let h = `<div class="cb a"><div class="an">${av(18)} ${H.esc(name)}</div><div class="ct">${renderMarkdown(text)}</div>`;
        if (model) h += `<div style="font-size:11px;color:var(--text-muted);margin-top:4px">${model}${cr?' &middot; '+cr+' Cr':''}</div>`;
        if (replies.length) h += `<div class="cv3-qr">${replies.map(r => `<button data-r="${H.esc(r)}">${H.esc(r)}</button>`).join('')}</div>`;
        h += '</div>';
        M.innerHTML += h;
        M.scrollTop = M.scrollHeight;
        bindQr(M);
    }

    // === SEND ===
    async function send(text) {
        const msg = text || I.value.trim();
        if (!text) I.value = '';
        I.style.height = 'auto';
        if (!msg && !imgUrl) return;
        let uh = '';
        if (imgUrl) uh += `<div style="margin-bottom:6px"><img src="${imgUrl}" style="max-height:120px;border-radius:8px"></div>`;
        if (msg) uh += H.esc(msg);
        M.innerHTML += `<div class="cb u">${uh}</div>`;
        M.scrollTop = M.scrollHeight;
        T.classList.remove('hidden'); S.disabled = true; clearN();
        const body = { message: msg, agent: agent };
        if (usePro) body.use_pro = true;
        if (imgUrl) body.image_url = imgUrl;
        imgUrl = null; document.getElementById('cv3ip').style.display = 'none';
        const res = await API.post('/chat/message', body);
        T.classList.add('hidden'); S.disabled = false;
        if (res?.message) { addAi(agName(), res.message, res.model, res.credits?.used); }
        resetN();
    }
    S.addEventListener('click', () => send());
    I.addEventListener('keydown', e => { if (e.key==='Enter' && !e.shiftKey) { e.preventDefault(); send(); } });

    function agName() { return agents?.agents?.find(a => a.key === agent)?.name || 'KI-Coach'; }

    // === NUDGE — kostenlos, nicht gespeichert ===
    function resetN() { clearN(); if (nudged) return; nudgeT = setTimeout(doN, NUDGE_MS); }
    function clearN() { if (nudgeT) { clearTimeout(nudgeT); nudgeT = null; } }
    async function doN() {
        if (nudged) return; nudged = true;
        T.classList.remove('hidden');
        const res = await API.post('/chat/message', {
            message: '[SYSTEM-NUDGE] Member ist inaktiv. Frage kurz was er gerade braucht oder schlage den naechsten konkreten Schritt vor. Max 2 Saetze.',
            agent: agent, no_save: true
        });
        T.classList.add('hidden');
        if (res?.message) addAi(agName(), res.message, res.model);
    }

    // === PERSONALISIERTER WELCOME ===
    function showWel(name) {
        M.innerHTML = `<div class="cv3-wel">
            <div style="margin-bottom:12px">${avUrl ? `<img src="${H.esc(avUrl)}" style="width:56px;height:56px;border-radius:50%;object-fit:cover">` : '<div style="font-size:40px">&#129302;</div>'}</div>
            <div style="font-size:16px;font-weight:600;color:var(--text);margin-bottom:4px">${H.esc(name)}</div>
            <div>Ich bin dein persoenlicher KI-Coach. Womit kann ich dir helfen?</div>
            <div class="cv3-qr" style="margin-top:14px;justify-content:center">
                <button data-r="Erstelle mir eine Strategie fuer mein Online-Business">&#128203; Strategie</button>
                <button data-r="Was sollte ich als Erstes tun?">&#128640; Erster Schritt</button>
                <button data-r="Zeig mir meine Moeglichkeiten">&#128161; Moeglichkeiten</button>
            </div>
        </div>`;
        bindQr(M);
        resetN();
    }

    // === LOAD HISTORY ===
    async function loadH() {
        nudged = false; clearN();
        const h = await API.get(`/chat/history?agent=${agent}&limit=50`);
        if (!h?.messages?.length) { showWel(agName()); return; }
        M.innerHTML = h.messages.map(m => {
            if (m.role === 'user') {
                if (m.content?.startsWith('[SYSTEM-NUDGE]')) return '';
                let c = '';
                if (m.image_url) c += `<div style="margin-bottom:6px"><img src="${H.esc(m.image_url)}" style="max-height:120px;border-radius:8px"></div>`;
                c += H.esc(m.content);
                return `<div class="cb u">${c}</div>`;
            }
            return `<div class="cb a"><div class="an">${av(18)} ${H.esc(agName())}</div><div class="ct">${renderMarkdown(m.content)}</div></div>`;
        }).join('');
        M.scrollTop = M.scrollHeight;
        resetN();
    }

    // === DRAG & DROP ===
    const W = el.querySelector('.cv3');
    W.addEventListener('dragover', e => { e.preventDefault(); W.style.outline = '2px dashed var(--primary)'; });
    W.addEventListener('dragleave', () => W.style.outline = '');
    W.addEventListener('drop', e => {
        e.preventDefault(); W.style.outline = '';
        const f = e.dataTransfer.files[0];
        if (f?.type.startsWith('image/')) {
            const i = document.getElementById('cv3fi');
            const dt = new DataTransfer(); dt.items.add(f); i.files = dt.files;
            i.dispatchEvent(new Event('change'));
        }
    });

    await loadH();
}

// Route ueberschreiben — laedt nach chat-v2.js
Router.add('/chat', PageChatV3, { auth: true });
