/**
 * glulando — KI-Chat v2.2
 * v2.2: Mobile-Optimierung, Willkommens-Strategie, proaktiver Nudge
 * v2.1: Custom Agent-Avatar
 * v2.0: Bild-Upload, Agent-Auswahl, Markdown, Pro-Modus
 */

async function PageChatV2(_, el) {
    Layout.setTitle('KI-Coach');

    let currentAgent = 'coach';
    let currentImageUrl = null;
    let usePro = false;
    let agentAvatarUrl = null;
    let nudgeTimer = null;
    let nudgeSent = false;
    const NUDGE_DELAY = 45000; // 45 Sekunden Inaktivität

    try {
        const avatarRes = await API.get('/avatar/agent');
        agentAvatarUrl = avatarRes?.agent_avatar_url || null;
    } catch (e) {}

    function agentAvatarHtml(size = 28) {
        if (agentAvatarUrl) return `<img src="${H.esc(agentAvatarUrl)}" style="width:${size}px;height:${size}px;border-radius:50%;object-fit:cover;flex-shrink:0;">`;
        return `<span style="font-size:${Math.round(size * 0.7)}px;">🤖</span>`;
    }

    // Mobile-optimiertes Layout
    el.innerHTML = `
        <style>
            .chat-wrap{display:flex;flex-direction:column;height:calc(100dvh - 60px);overflow:hidden;}
            .chat-agents{display:flex;gap:6px;overflow-x:auto;padding:10px 12px 8px;flex-shrink:0;-webkit-overflow-scrolling:touch;scrollbar-width:none;}
            .chat-agents::-webkit-scrollbar{display:none;}
            .chat-agents .agent-btn{white-space:nowrap;padding:6px 14px;border-radius:20px;font-size:13px;border:1px solid var(--border);background:transparent;color:var(--text-muted);cursor:pointer;display:flex;align-items:center;gap:5px;transition:all .15s;flex-shrink:0;}
            .chat-agents .agent-btn.active{background:var(--primary);color:#fff;border-color:var(--primary);}
            .chat-top-bar{display:flex;justify-content:flex-end;align-items:center;gap:8px;padding:0 12px 6px;flex-shrink:0;}
            .chat-top-bar label{font-size:12px;display:flex;align-items:center;gap:4px;cursor:pointer;color:var(--text-muted);}
            #chat-messages{flex:1;overflow-y:auto;padding:8px 12px 12px;display:flex;flex-direction:column;gap:10px;-webkit-overflow-scrolling:touch;}
            .chat-bubble{max-width:85%;padding:10px 14px;border-radius:14px;font-size:14px;line-height:1.55;word-break:break-word;}
            .chat-bubble.user{align-self:flex-end;background:var(--primary);color:#fff;border-radius:14px 14px 4px 14px;}
            .chat-bubble.ai{align-self:flex-start;background:var(--bg-secondary,rgba(255,255,255,.07));border-radius:4px 14px 14px 14px;}
            .chat-bubble .agent-name{display:flex;align-items:center;gap:5px;font-size:12px;color:var(--text-muted);margin-bottom:6px;}
            .chat-bubble .chat-text{font-size:14px;line-height:1.6;}
            .chat-bubble .chat-text strong{color:var(--primary);}
            .chat-typing{padding:4px 12px;color:var(--text-muted);font-size:13px;flex-shrink:0;}
            #chat-image-preview{padding:4px 12px;flex-shrink:0;}
            .chat-input-wrap{flex-shrink:0;padding:8px 10px;padding-bottom:calc(8px + env(safe-area-inset-bottom,0px));border-top:1px solid var(--border);display:flex;gap:8px;align-items:flex-end;background:var(--bg-card,var(--bg-secondary));}
            .chat-input-wrap textarea{flex:1;resize:none;max-height:100px;min-height:40px;font-size:15px;padding:9px 12px;border-radius:20px;border:1px solid var(--border);background:var(--bg-primary,transparent);color:var(--text);font-family:inherit;outline:none;}
            .chat-input-wrap textarea:focus{border-color:var(--primary);}
            .chat-input-wrap .btn-send{width:40px;height:40px;border-radius:50%;background:var(--primary);color:#fff;border:none;cursor:pointer;font-size:16px;display:flex;align-items:center;justify-content:center;flex-shrink:0;transition:opacity .15s;}
            .chat-input-wrap .btn-send:disabled{opacity:.4;}
            .chat-input-wrap .btn-img{width:40px;height:40px;border-radius:50%;border:1px solid var(--border);background:transparent;color:var(--text-muted);cursor:pointer;font-size:16px;display:flex;align-items:center;justify-content:center;flex-shrink:0;}
            .chat-welcome{text-align:center;padding:40px 20px;color:var(--text-muted);font-size:14px;line-height:1.6;}
            .chat-welcome .avatar{margin:0 auto 12px;}
            .chat-strategy-cards{display:flex;flex-wrap:wrap;gap:8px;margin-top:12px;justify-content:center;}
            .chat-strategy-cards button{padding:8px 16px;border-radius:20px;border:1px solid var(--primary);background:transparent;color:var(--primary);cursor:pointer;font-size:13px;transition:all .15s;}
            .chat-strategy-cards button:hover{background:var(--primary);color:#fff;}
            @media(max-width:640px){
                .chat-wrap{height:calc(100dvh - 52px);}
                .chat-bubble{max-width:90%;}
            }
        </style>
        <div class="chat-wrap">
            <div class="chat-agents" id="agent-selector"></div>
            <div class="chat-top-bar">
                <label title="Pro-Modell (mehr Credits)"><input type="checkbox" id="pro-toggle" style="accent-color:var(--primary);"> Pro</label>
                <button class="btn btn-ghost btn-sm" id="clear-chat" title="Chat loeschen" style="font-size:14px;">🗑️</button>
            </div>
            <div id="chat-messages"></div>
            <div class="chat-typing hidden" id="chat-typing"><span class="typing-dots">●●●</span> schreibt...</div>
            <div id="chat-image-preview" style="display:none;"><div style="position:relative;display:inline-block;"><img id="chat-preview-img" style="max-height:60px;border-radius:8px;border:2px solid var(--primary);"><button id="remove-chat-image" style="position:absolute;top:-6px;right:-6px;background:var(--danger);color:#fff;border-radius:50%;width:20px;height:20px;border:none;font-size:10px;cursor:pointer;">✕</button></div></div>
            <div class="chat-input-wrap">
                <label class="btn-img" title="Bild">🖼️<input type="file" id="chat-image-input" accept="image/*" style="display:none;"></label>
                <textarea id="chat-input" placeholder="Nachricht..." rows="1"></textarea>
                <button class="btn-send" id="chat-send">➤</button>
            </div>
        </div>
    `;

    const chatInput = document.getElementById('chat-input');
    const msgsEl = document.getElementById('chat-messages');

    chatInput.addEventListener('input', () => {
        chatInput.style.height = 'auto';
        chatInput.style.height = Math.min(chatInput.scrollHeight, 100) + 'px';
        resetNudgeTimer();
    });

    const agentsData = await API.get('/chat/agents');
    const agentSelector = document.getElementById('agent-selector');
    if (agentsData?.agents) {
        agentSelector.innerHTML = agentsData.agents.map(a => `
            <button class="agent-btn ${a.key === currentAgent ? 'active' : ''}" data-key="${a.key}">
                ${a.key === 'coach' ? agentAvatarHtml(16) : a.key === 'support' ? '💬' : '💼'} ${H.esc(a.name)}
            </button>
        `).join('');
        agentSelector.querySelectorAll('.agent-btn').forEach(b => {
            b.addEventListener('click', () => {
                currentAgent = b.dataset.key;
                agentSelector.querySelectorAll('.agent-btn').forEach(x => x.classList.remove('active'));
                b.classList.add('active');
                loadHistory();
            });
        });
    }

    document.getElementById('pro-toggle').addEventListener('change', e => { usePro = e.target.checked; });
    document.getElementById('clear-chat').addEventListener('click', async () => {
        if (!confirm('Chat-Verlauf wirklich loeschen?')) return;
        await API.del(`/chat/history?agent=${currentAgent}`);
        Toast.success('Chat geloescht');
        nudgeSent = false;
        loadHistory();
    });

    // Bild-Upload
    document.getElementById('chat-image-input').addEventListener('change', async (e) => {
        const file = e.target.files[0]; if (!file) return;
        if (file.size > 5 * 1024 * 1024) { Toast.error('Max 5 MB'); return; }
        Toast.info('Bild wird hochgeladen...');
        const fd = new FormData(); fd.append('file', file);
        try {
            const res = await fetch(API.base + '/chat/upload-image', { method:'POST', headers:{'Authorization':`Bearer ${State.token}`}, credentials:'include', body:fd });
            const data = await res.json();
            if (res.ok && data.data?.url) {
                currentImageUrl = data.data.url;
                document.getElementById('chat-preview-img').src = currentImageUrl;
                document.getElementById('chat-image-preview').style.display = 'block';
            } else Toast.error(data.message || 'Upload fehlgeschlagen');
        } catch { Toast.error('Upload-Fehler'); }
        e.target.value = '';
    });
    document.getElementById('remove-chat-image').addEventListener('click', () => {
        currentImageUrl = null;
        document.getElementById('chat-image-preview').style.display = 'none';
    });

    // Drag & Drop
    const wrap = el.querySelector('.chat-wrap');
    wrap.addEventListener('dragover', e => { e.preventDefault(); wrap.style.outline = '2px dashed var(--primary)'; });
    wrap.addEventListener('dragleave', () => { wrap.style.outline = ''; });
    wrap.addEventListener('drop', e => {
        e.preventDefault(); wrap.style.outline = '';
        const file = e.dataTransfer.files[0];
        if (file?.type.startsWith('image/')) {
            const input = document.getElementById('chat-image-input');
            const dt = new DataTransfer(); dt.items.add(file); input.files = dt.files;
            input.dispatchEvent(new Event('change'));
        }
    });

    // === SEND MESSAGE ===
    const sendMsg = async (text) => {
        const msg = text || chatInput.value.trim();
        if (!text) chatInput.value = '';
        chatInput.style.height = 'auto';
        if (!msg && !currentImageUrl) return;

        let userHtml = '';
        if (currentImageUrl) userHtml += `<div style="margin-bottom:6px;"><img src="${currentImageUrl}" style="max-height:120px;border-radius:8px;"></div>`;
        if (msg) userHtml += H.esc(msg);
        msgsEl.innerHTML += `<div class="chat-bubble user">${userHtml}</div>`;
        msgsEl.scrollTop = msgsEl.scrollHeight;

        document.getElementById('chat-typing').classList.remove('hidden');
        document.getElementById('chat-send').disabled = true;
        clearNudgeTimer();

        const body = { message: msg, agent: currentAgent };
        if (usePro) body.use_pro = true;
        if (currentImageUrl) body.image_url = currentImageUrl;
        currentImageUrl = null;
        document.getElementById('chat-image-preview').style.display = 'none';

        const res = await API.post('/chat/message', body);
        document.getElementById('chat-typing').classList.add('hidden');
        document.getElementById('chat-send').disabled = false;

        if (res?.message) {
            const agentName = agentsData?.agents?.find(a => a.key === currentAgent)?.name || 'KI-Coach';
            appendAiMsg(agentName, res.message, res.model, res.credits?.used);
        }
        resetNudgeTimer();
    };

    function appendAiMsg(name, content, model, credits) {
        msgsEl.innerHTML += `<div class="chat-bubble ai"><div class="agent-name">${agentAvatarHtml(18)} ${H.esc(name)}</div><div class="chat-text">${renderMarkdown(content)}</div>${model ? `<div style="font-size:11px;color:var(--text-muted);margin-top:4px;">${model}${credits ? ' · ' + credits + ' Cr' : ''}</div>` : ''}</div>`;
        msgsEl.scrollTop = msgsEl.scrollHeight;
    }

    document.getElementById('chat-send').addEventListener('click', () => sendMsg());
    chatInput.addEventListener('keydown', e => {
        if (e.key === 'Enter' && !e.shiftKey) { e.preventDefault(); sendMsg(); }
    });

    // === PROAKTIVER NUDGE ===
    function resetNudgeTimer() {
        clearNudgeTimer();
        if (nudgeSent) return;
        nudgeTimer = setTimeout(sendNudge, NUDGE_DELAY);
    }
    function clearNudgeTimer() { if (nudgeTimer) { clearTimeout(nudgeTimer); nudgeTimer = null; } }

    async function sendNudge() {
        if (nudgeSent) return;
        nudgeSent = true;
        document.getElementById('chat-typing').classList.remove('hidden');
        const res = await API.post('/chat/message', {
            message: '[SYSTEM-NUDGE] Der Member ist seit 45 Sekunden inaktiv. Greife proaktiv ein: Frage was er gerade braucht, schlage den naechsten Schritt vor, oder motiviere ihn basierend auf seinem Profil. Sei kurz und direkt.',
            agent: currentAgent
        });
        document.getElementById('chat-typing').classList.add('hidden');
        if (res?.message) {
            const agentName = agentsData?.agents?.find(a => a.key === currentAgent)?.name || 'KI-Coach';
            appendAiMsg(agentName, res.message, res.model, res.credits?.used);
        }
    }

    // === WILLKOMMENS-STRATEGIE ===
    function showWelcome(agentName) {
        msgsEl.innerHTML = `
            <div class="chat-welcome">
                <div class="avatar">${agentAvatarUrl ? `<img src="${H.esc(agentAvatarUrl)}" style="width:56px;height:56px;border-radius:50%;object-fit:cover;">` : '<div style="font-size:40px;">🤖</div>'}</div>
                <div style="font-size:16px;font-weight:600;color:var(--text);margin-bottom:4px;">${H.esc(agentName)}</div>
                <div>Ich bin bereit, deine persoenliche Strategie zu erstellen!</div>
                <div class="chat-strategy-cards">
                    <button data-msg="Erstelle mir eine Strategie fuer mein Online-Business">📋 Strategie erstellen</button>
                    <button data-msg="Was sollte ich als Erstes tun?">🚀 Erster Schritt</button>
                    <button data-msg="Zeig mir meine Moeglichkeiten">💡 Moeglichkeiten</button>
                </div>
            </div>`;
        msgsEl.querySelectorAll('.chat-strategy-cards button').forEach(btn => {
            btn.addEventListener('click', () => sendMsg(btn.dataset.msg));
        });
        resetNudgeTimer();
    }

    // === LOAD HISTORY ===
    async function loadHistory() {
        nudgeSent = false;
        clearNudgeTimer();
        const history = await API.get(`/chat/history?agent=${currentAgent}&limit=50`);
        const agentName = agentsData?.agents?.find(a => a.key === currentAgent)?.name || 'KI-Coach';

        if (!history?.messages?.length) {
            showWelcome(agentName);
            return;
        }

        msgsEl.innerHTML = history.messages.map(m => {
            if (m.role === 'user') {
                // System-Nudges nicht anzeigen
                if (m.content?.startsWith('[SYSTEM-NUDGE]')) return '';
                let c = '';
                if (m.image_url) c += `<div style="margin-bottom:6px;"><img src="${H.esc(m.image_url)}" style="max-height:120px;border-radius:8px;"></div>`;
                c += H.esc(m.content);
                return `<div class="chat-bubble user">${c}</div>`;
            }
            return `<div class="chat-bubble ai"><div class="agent-name">${agentAvatarHtml(18)} ${H.esc(agentName)}</div><div class="chat-text">${renderMarkdown(m.content)}</div></div>`;
        }).join('');
        msgsEl.scrollTop = msgsEl.scrollHeight;
        resetNudgeTimer();
    }

    await loadHistory();
}

// ═══════════════════════════════════════════════════
// MARKDOWN RENDERER
// ═══════════════════════════════════════════════════
function renderMarkdown(text) {
    if (!text) return '';
    let html = H.esc(text);
    html = html.replace(/\*\*(.+?)\*\*/g, '<strong>$1</strong>');
    html = html.replace(/\*(.+?)\*/g, '<em>$1</em>');
    html = html.replace(/```(\w*)\n?([\s\S]*?)```/g, '<pre style="background:var(--bg-secondary);padding:10px;border-radius:6px;overflow-x:auto;font-size:13px;"><code>$2</code></pre>');
    html = html.replace(/`([^`]+)`/g, '<code style="background:var(--bg-secondary);padding:2px 5px;border-radius:4px;font-size:13px;">$1</code>');
    html = html.replace(/^### (.+)$/gm, '<h4 style="margin:10px 0 4px;">$1</h4>');
    html = html.replace(/^## (.+)$/gm, '<h3 style="margin:10px 0 4px;">$1</h3>');
    html = html.replace(/^- (.+)$/gm, '<div style="padding-left:14px;">• $1</div>');
    html = html.replace(/^\d+\. (.+)$/gm, '<div style="padding-left:14px;">$&</div>');
    html = html.replace(/\n/g, '<br>');
    return html;
}

Router.add('/chat', PageChatV2, { auth: true });
