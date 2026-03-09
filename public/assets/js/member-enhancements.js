/**
 * glulando — Member Boot Enhancements v1.0
 * - Auto-Redirect zu /onboarding wenn nicht completed (via Router.resolve hook)
 * - Enhanced Chat mit Quick-Action Chips + Spracheingabe
 */

// ═══════════════════════════════════════════════════
// AUTO-ONBOARDING REDIRECT (via Router.resolve hook)
// ═══════════════════════════════════════════════════
(function() {
    let onboardingChecked = false;
    const skipPaths = ['/onboarding','/login','/register','/signup','/forgot-password','/reset-password','/guest'];
    const origResolve2 = Router.resolve.bind(Router);

    Router.resolve = async function() {
        await origResolve2();
        const path = location.pathname;
        if (!onboardingChecked && State.token && State.user?.role === 'member' && !skipPaths.includes(path)) {
            onboardingChecked = true;
            try {
                const status = await API.get('/onboarding/status');
                if (status && !status.completed && path !== '/onboarding') {
                    Router.navigate('/onboarding', true);
                }
            } catch(e) {}
        }
    };
})();

// ═══════════════════════════════════════════════════
// ENHANCED CHAT — Quick Action Chips + Credit-Anzeige + Spracheingabe
// ═══════════════════════════════════════════════════
Router.add('/chat', async function PageChatV2(_, el) {
    Layout.setTitle('KI-Coach');

    el.innerHTML = `
    <div class="chat-container">
        <div id="chat-chips" class="gl-bubble-actions" style="border-radius:12px 12px 0 0;margin:0;border-bottom:1px solid var(--border)">
            <button class="gl-quick-chip" data-msg="Erstelle mir einen Instagram-Post für meine Nische">📸 Instagram Post</button>
            <button class="gl-quick-chip" data-msg="Gib mir 10 Content-Ideen für diese Woche">💡 10 Ideen</button>
            <button class="gl-quick-chip" data-msg="Schreibe mir eine Marketing-E-Mail">📧 E-Mail</button>
            <button class="gl-quick-chip" data-msg="Erstelle mir einen Blog-Outline">📝 Blog</button>
            <button class="gl-quick-chip" data-msg="Analysiere mein Business und gib mir 3 konkrete Tipps">🎯 Analyse</button>
            <button class="gl-quick-chip" data-msg="Erstelle mir einen Wochenplan für mein Marketing">📅 Wochenplan</button>
        </div>
        <div class="chat-messages" id="chat-messages">
            <div class="chat-bubble ai">
                <div class="agent-name">🤖 KI-Coach</div>
                Hey ${H.esc(H.userName(State.user))}! Was möchtest du heute umsetzen? Wähle eine Schnellaktion oder schreib mir. 💪
            </div>
        </div>
        <div class="chat-typing hidden" id="chat-typing">KI-Coach schreibt...</div>
        <div class="chat-input-bar">
            <button class="btn btn-ghost" id="chat-mic-btn" title="Spracheingabe" style="font-size:18px;padding:8px;">🎤</button>
            <input class="form-input" id="chat-input" placeholder="Was möchtest du erstellen?" autocomplete="off" />
            <button class="btn btn-primary" id="chat-send">${icon('send')}</button>
        </div>
    </div>`;

    // Chat-History laden
    const history = await API.get('/chat/history');
    if (history?.messages?.length) {
        const msgs = document.getElementById('chat-messages');
        msgs.innerHTML = '';
        history.messages.forEach(m => {
            const html = m.role !== 'user' && typeof renderMarkdown === 'function'
                ? renderMarkdown(m.content) : H.esc(m.content);
            msgs.innerHTML += `<div class="chat-bubble ${m.role === 'user' ? 'user' : 'ai'}">
                ${m.role !== 'user' ? '<div class="agent-name">🤖 KI-Coach</div>' : ''}${html}</div>`;
        });
        msgs.scrollTop = msgs.scrollHeight;
    }

    const sendMsg = async () => {
        const input = document.getElementById('chat-input');
        const msg = input.value.trim();
        if (!msg) return;
        input.value = '';
        input.disabled = true;
        const msgs = document.getElementById('chat-messages');
        msgs.innerHTML += `<div class="chat-bubble user">${H.esc(msg)}</div>`;
        msgs.scrollTop = msgs.scrollHeight;
        document.getElementById('chat-typing').classList.remove('hidden');

        const res = await API.post('/chat/message', { message: msg, agent: 'coach' });
        document.getElementById('chat-typing').classList.add('hidden');
        input.disabled = false;
        input.focus();

        if (res?.message) {
            const html = typeof renderMarkdown === 'function' ? renderMarkdown(res.message) : H.esc(res.message);
            msgs.innerHTML += `<div class="chat-bubble ai"><div class="agent-name">🤖 KI-Coach</div>${html}
                ${res.credits ? `<div style="margin-top:8px;font-size:11px;opacity:.5">💎 ${res.credits.used} Credit · Guthaben: ${res.credits.balance}</div>` : ''}
            </div>`;
        }
        msgs.scrollTop = msgs.scrollHeight;
    };

    document.getElementById('chat-send')?.addEventListener('click', sendMsg);
    document.getElementById('chat-input')?.addEventListener('keydown', e => { if (e.key === 'Enter') sendMsg(); });

    // Quick Action Chips
    document.getElementById('chat-chips')?.addEventListener('click', (e) => {
        const chip = e.target.closest('.gl-quick-chip');
        if (chip) { document.getElementById('chat-input').value = chip.dataset.msg; sendMsg(); }
    });

    // Spracheingabe
    const micBtn = document.getElementById('chat-mic-btn');
    if (micBtn && ('webkitSpeechRecognition' in window || 'SpeechRecognition' in window)) {
        let rec = null, recording = false;
        micBtn.addEventListener('click', () => {
            if (recording) { rec?.stop(); return; }
            const SR = window.SpeechRecognition || window.webkitSpeechRecognition;
            rec = new SR(); rec.lang = 'de-DE'; rec.interimResults = false;
            rec.onstart = () => { recording = true; micBtn.style.color = '#ef4444'; micBtn.textContent = '⏹'; };
            rec.onresult = (e) => { document.getElementById('chat-input').value = e.results[0][0].transcript; sendMsg(); };
            rec.onerror = () => {};
            rec.onend = () => { recording = false; micBtn.style.color = ''; micBtn.textContent = '🎤'; };
            rec.start();
        });
    } else if (micBtn) { micBtn.style.opacity = '.3'; }

}, { auth: true });
