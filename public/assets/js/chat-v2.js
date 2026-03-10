/**
 * glulando — KI-Chat v2.1
 * v2.1: Custom Agent-Avatar (aus webapps.agent_avatar_url)
 * v2.0: Bild-Upload, Agent-Auswahl, Markdown, Pro-Modus
 */

// ═══════════════════════════════════════════════════
// CHAT PAGE v2.1
// ═══════════════════════════════════════════════════

async function PageChatV2(_, el) {
    Layout.setTitle('KI-Coach');

    let currentAgent = 'coach';
    let currentImageUrl = null;
    let usePro = false;
    let agentAvatarUrl = null;

    // Agent-Avatar laden
    try {
        const avatarRes = await API.get('/avatar/agent');
        agentAvatarUrl = avatarRes?.agent_avatar_url || null;
    } catch (e) {}

    function agentAvatarHtml(size = 28) {
        if (agentAvatarUrl) {
            return `<img src="${H.esc(agentAvatarUrl)}" style="width:${size}px;height:${size}px;border-radius:50%;object-fit:cover;flex-shrink:0;">`;
        }
        return `<span style="font-size:${Math.round(size * 0.7)}px;">🤖</span>`;
    }

    el.innerHTML = `
        <div class="chat-container" style="display:flex;flex-direction:column;height:calc(100vh - 120px);max-height:800px;">
            <div class="chat-header flex justify-between items-center mb-3" style="flex-shrink:0;">
                <div class="flex items-center gap-3">
                    <div id="agent-selector" class="flex gap-1"></div>
                </div>
                <div class="flex gap-2">
                    <label class="flex items-center gap-1 text-sm" style="cursor:pointer;" title="Claude Sonnet (Pro-Modell, mehr Credits)">
                        <input type="checkbox" id="pro-toggle" style="accent-color:var(--primary);">
                        <span>Pro</span>
                    </label>
                    <button class="btn btn-ghost btn-sm" id="clear-chat" title="Chat loeschen">🗑️</button>
                </div>
            </div>

            <div class="chat-messages" id="chat-messages" style="flex:1;overflow-y:auto;padding:16px 0;">
                <div class="text-center text-muted text-sm" style="padding:32px 0;">
                    <div style="margin-bottom:8px;">${agentAvatarUrl ? `<img src="${H.esc(agentAvatarUrl)}" style="width:48px;height:48px;border-radius:50%;object-fit:cover;margin:0 auto;">` : '<div style="font-size:32px;">🤖</div>'}</div>
                    Hallo! Ich bin dein persoenlicher KI-Coach.<br>Wie kann ich dir helfen?
                </div>
            </div>

            <div class="chat-typing hidden" id="chat-typing" style="padding:8px 0;color:var(--text-muted);font-size:13px;flex-shrink:0;">
                <span class="typing-dots">●●●</span> KI-Coach schreibt...
            </div>

            <div id="chat-image-preview" style="display:none;padding:8px 0;flex-shrink:0;">
                <div style="position:relative;display:inline-block;">
                    <img id="chat-preview-img" style="max-height:80px;border-radius:8px;border:2px solid var(--primary);">
                    <button class="btn btn-ghost btn-sm" id="remove-chat-image" style="position:absolute;top:-8px;right:-8px;background:var(--danger);color:#fff;border-radius:50%;width:24px;height:24px;padding:0;font-size:12px;">✕</button>
                </div>
            </div>

            <div class="chat-input-bar flex gap-2 items-end" style="flex-shrink:0;padding-top:12px;border-top:1px solid var(--border);">
                <label class="btn btn-ghost" style="cursor:pointer;padding:8px;flex-shrink:0;" title="Bild anhaengen">
                    🖼️
                    <input type="file" id="chat-image-input" accept="image/*" style="display:none;">
                </label>
                <textarea class="form-input" id="chat-input" placeholder="Nachricht eingeben..." rows="1" style="flex:1;resize:none;max-height:120px;min-height:40px;"></textarea>
                <button class="btn btn-primary" id="chat-send" style="flex-shrink:0;height:40px;">${typeof icon === 'function' ? icon('send') : '➤'}</button>
            </div>
        </div>
    `;

    const chatInput = document.getElementById('chat-input');
    chatInput.addEventListener('input', () => {
        chatInput.style.height = 'auto';
        chatInput.style.height = Math.min(chatInput.scrollHeight, 120) + 'px';
    });

    const agentsData = await API.get('/chat/agents');
    const agentSelector = document.getElementById('agent-selector');
    if (agentsData?.agents) {
        agentSelector.innerHTML = agentsData.agents.map(a => `
            <button class="btn btn-sm ${a.key === currentAgent ? 'btn-primary' : 'btn-ghost'} agent-btn" data-key="${a.key}">
                ${a.key === 'coach' ? agentAvatarHtml(16) : a.key === 'support' ? '💬' : '💼'} ${H.esc(a.name)}
            </button>
        `).join('');

        agentSelector.querySelectorAll('.agent-btn').forEach(b => {
            b.addEventListener('click', () => {
                currentAgent = b.dataset.key;
                agentSelector.querySelectorAll('.agent-btn').forEach(x => x.className = 'btn btn-sm btn-ghost agent-btn');
                b.className = 'btn btn-sm btn-primary agent-btn';
                loadHistory();
            });
        });
    }

    document.getElementById('pro-toggle').addEventListener('change', (e) => { usePro = e.target.checked; });

    document.getElementById('clear-chat').addEventListener('click', async () => {
        if (!confirm('Chat-Verlauf wirklich loeschen?')) return;
        await API.del(`/chat/history?agent=${currentAgent}`);
        Toast.success('Chat geloescht');
        loadHistory();
    });

    document.getElementById('chat-image-input').addEventListener('change', async (e) => {
        const file = e.target.files[0];
        if (!file) return;
        if (file.size > 5 * 1024 * 1024) { Toast.error('Max 5 MB'); return; }
        Toast.info('Bild wird hochgeladen...');
        const formData = new FormData();
        formData.append('file', file);
        try {
            const res = await fetch(API.base + '/chat/upload-image', {
                method: 'POST', headers: { 'Authorization': `Bearer ${State.token}` }, credentials: 'include', body: formData,
            });
            const data = await res.json();
            if (res.ok && data.data?.url) {
                currentImageUrl = data.data.url;
                document.getElementById('chat-preview-img').src = currentImageUrl;
                document.getElementById('chat-image-preview').style.display = 'block';
                Toast.success('Bild bereit!');
            } else { Toast.error(data.message || 'Upload fehlgeschlagen'); }
        } catch (err) { Toast.error('Upload-Fehler'); }
        e.target.value = '';
    });

    document.getElementById('remove-chat-image').addEventListener('click', () => {
        currentImageUrl = null;
        document.getElementById('chat-image-preview').style.display = 'none';
    });

    const chatContainer = el.querySelector('.chat-container');
    chatContainer.addEventListener('dragover', (e) => { e.preventDefault(); chatContainer.style.outline = '2px dashed var(--primary)'; });
    chatContainer.addEventListener('dragleave', () => { chatContainer.style.outline = ''; });
    chatContainer.addEventListener('drop', (e) => {
        e.preventDefault(); chatContainer.style.outline = '';
        const file = e.dataTransfer.files[0];
        if (file && file.type.startsWith('image/')) {
            const input = document.getElementById('chat-image-input');
            const dt = new DataTransfer(); dt.items.add(file); input.files = dt.files;
            input.dispatchEvent(new Event('change'));
        }
    });

    const sendMsg = async () => {
        const input = document.getElementById('chat-input');
        const msg = input.value.trim();
        if (!msg && !currentImageUrl) return;
        input.value = ''; input.style.height = 'auto';
        const msgs = document.getElementById('chat-messages');

        let userHtml = '';
        if (currentImageUrl) { userHtml += `<div style="margin-bottom:8px;"><img src="${currentImageUrl}" style="max-height:150px;border-radius:8px;"></div>`; }
        if (msg) userHtml += H.esc(msg);
        msgs.innerHTML += `<div class="chat-bubble user">${userHtml}</div>`;
        msgs.scrollTop = msgs.scrollHeight;

        document.getElementById('chat-typing').classList.remove('hidden');
        document.getElementById('chat-send').disabled = true;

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
            msgs.innerHTML += `<div class="chat-bubble ai"><div class="agent-name" style="display:flex;align-items:center;gap:6px;">${agentAvatarHtml(20)} ${H.esc(agentName)}</div><div class="chat-text">${renderMarkdown(res.message)}</div><div class="text-sm text-muted" style="margin-top:6px;">${res.model || ''} · ${res.credits?.used || 0} Credits</div></div>`;
            msgs.scrollTop = msgs.scrollHeight;
        }
    };

    document.getElementById('chat-send').addEventListener('click', sendMsg);
    chatInput.addEventListener('keydown', (e) => {
        if (e.key === 'Enter' && !e.shiftKey) { e.preventDefault(); sendMsg(); }
    });

    async function loadHistory() {
        const msgs = document.getElementById('chat-messages');
        const history = await API.get(`/chat/history?agent=${currentAgent}&limit=50`);

        if (!history?.messages?.length) {
            const agentName = agentsData?.agents?.find(a => a.key === currentAgent)?.name || 'KI-Coach';
            msgs.innerHTML = `<div class="text-center text-muted text-sm" style="padding:32px 0;"><div style="margin-bottom:8px;">${agentAvatarUrl ? `<img src="${H.esc(agentAvatarUrl)}" style="width:48px;height:48px;border-radius:50%;object-fit:cover;margin:0 auto;">` : '<div style="font-size:32px;">🤖</div>'}</div>Hallo! Ich bin ${H.esc(agentName)}.<br>Wie kann ich dir helfen?</div>`;
            return;
        }

        msgs.innerHTML = history.messages.map(m => {
            if (m.role === 'user') {
                let content = '';
                if (m.image_url) { content += `<div style="margin-bottom:8px;"><img src="${H.esc(m.image_url)}" style="max-height:150px;border-radius:8px;"></div>`; }
                content += H.esc(m.content);
                return `<div class="chat-bubble user">${content}</div>`;
            } else {
                const agentName = agentsData?.agents?.find(a => a.key === currentAgent)?.name || 'KI-Coach';
                return `<div class="chat-bubble ai"><div class="agent-name" style="display:flex;align-items:center;gap:6px;">${agentAvatarHtml(20)} ${H.esc(agentName)}</div><div class="chat-text">${renderMarkdown(m.content)}</div></div>`;
            }
        }).join('');

        msgs.scrollTop = msgs.scrollHeight;
    }

    await loadHistory();
}

// ═══════════════════════════════════════════════════
// BASIC MARKDOWN RENDERER
// ═══════════════════════════════════════════════════

function renderMarkdown(text) {
    if (!text) return '';
    let html = H.esc(text);
    html = html.replace(/\*\*(.+?)\*\*/g, '<strong>$1</strong>');
    html = html.replace(/\*(.+?)\*/g, '<em>$1</em>');
    html = html.replace(/```(\w*)\n?([\s\S]*?)```/g, '<pre style="background:var(--bg-secondary);padding:12px;border-radius:6px;overflow-x:auto;font-size:13px;"><code>$2</code></pre>');
    html = html.replace(/`([^`]+)`/g, '<code style="background:var(--bg-secondary);padding:2px 6px;border-radius:4px;font-size:13px;">$1</code>');
    html = html.replace(/^### (.+)$/gm, '<h4 style="margin:12px 0 4px;">$1</h4>');
    html = html.replace(/^## (.+)$/gm, '<h3 style="margin:12px 0 4px;">$1</h3>');
    html = html.replace(/^- (.+)$/gm, '<div style="padding-left:16px;">• $1</div>');
    html = html.replace(/^\d+\. (.+)$/gm, '<div style="padding-left:16px;">$&</div>');
    html = html.replace(/\n/g, '<br>');
    return html;
}

// ═══════════════════════════════════════════════════
// ROUTE REGISTRATION
// ═══════════════════════════════════════════════════

Router.add('/chat', PageChatV2, { auth: true });
