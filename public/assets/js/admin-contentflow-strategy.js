/**
 * glulando SPA — ContentFlow Strategy Wizard v1.0
 * Empathischer KI-Berater als Chat-Interface
 * Fragt nach, versteht, schlägt Strategie vor, empfiehlt Kurse/Coaching
 * REGEL: < 300 Zeilen!
 */

window.ContentFlowStrategyWizard = {
    history: [],
    phase: 'discovery',
    strategy: null,

    open() {
        this.history = [];
        this.phase = 'discovery';
        this.strategy = null;

        const ov = document.createElement('div'); ov.className = 'modal-overlay'; ov.id = 'cfsw-overlay';
        ov.innerHTML = `
        <div class="modal" style="max-width:520px;width:calc(100% - 24px);margin:12px auto;max-height:92vh;display:flex;flex-direction:column;">
            <div class="modal-header flex justify-between items-center" style="flex-shrink:0;">
                <div class="flex items-center gap-2">
                    <div style="width:36px;height:36px;border-radius:50%;background:linear-gradient(135deg,#8B5CF6,#EC4899);display:flex;align-items:center;justify-content:center;font-size:18px;">🧠</div>
                    <div><div class="font-semibold" style="font-size:15px;">Content-Stratege</div><div class="text-xs text-muted" id="cfsw-phase">Phase: Kennenlernen</div></div>
                </div>
                <button class="btn btn-ghost" onclick="document.getElementById('cfsw-overlay').remove()">✕</button>
            </div>
            <div id="cfsw-messages" style="flex:1;overflow-y:auto;padding:12px;display:flex;flex-direction:column;gap:8px;min-height:200px;"></div>
            <div id="cfsw-suggestions" style="padding:8px 12px;display:flex;gap:6px;flex-wrap:wrap;flex-shrink:0;"></div>
            <div style="padding:8px 12px;border-top:1px solid var(--border);display:flex;gap-8px;flex-shrink:0;" class="flex gap-2">
                <input class="form-input" id="cfsw-input" placeholder="Schreib etwas..." style="flex:1;" autocomplete="off">
                <button class="btn btn-primary btn-sm" id="cfsw-send">↑</button>
            </div>
        </div>`;
        document.body.appendChild(ov);
        ov.addEventListener('click', e => { if (e.target === ov) ov.remove(); });

        document.getElementById('cfsw-send').addEventListener('click', () => this.send());
        document.getElementById('cfsw-input').addEventListener('keydown', e => { if (e.key === 'Enter' && !e.shiftKey) { e.preventDefault(); this.send(); } });

        // Erste Nachricht vom Bot
        this.sendToAI('');
    },

    async send(text) {
        const input = document.getElementById('cfsw-input');
        const msg = text || input.value.trim();
        if (!msg) return;
        input.value = '';

        this.addMessage('user', msg);
        this.history.push({ role: 'user', content: msg });
        await this.sendToAI(msg);
    },

    async sendToAI(message) {
        const msgs = document.getElementById('cfsw-messages');
        const suggestions = document.getElementById('cfsw-suggestions');
        suggestions.innerHTML = '';

        // Typing indicator
        const typing = document.createElement('div');
        typing.className = 'cfsw-msg cfsw-bot';
        typing.innerHTML = '<div class="cfsw-bubble cfsw-bubble-bot"><span class="spinner-sm"></span> Denkt nach...</div>';
        msgs.appendChild(typing);
        msgs.scrollTop = msgs.scrollHeight;

        const res = await API.post('/content-calendar/strategy/chat', {
            message, history: this.history, phase: this.phase
        });

        typing.remove();

        if (!res?.message) {
            this.addMessage('bot', 'Hmm, da ist etwas schiefgelaufen. Versuch es nochmal! 😊');
            return;
        }

        this.phase = res.phase || this.phase;
        this.addMessage('bot', res.message);
        this.history.push({ role: 'assistant', content: res.message });

        // Phase-Label updaten
        const phaseLabels = { discovery: '🔍 Kennenlernen', deepdive: '🎯 Vertiefung', strategy: '📊 Strategie', action: '🚀 Umsetzung' };
        document.getElementById('cfsw-phase').textContent = phaseLabels[this.phase] || this.phase;

        // Quick-Reply Suggestions
        if (res.suggestions?.length) {
            res.suggestions.forEach(s => {
                const btn = document.createElement('button');
                btn.className = 'btn btn-ghost btn-sm';
                btn.style.cssText = 'font-size:12px;border:1px solid var(--border);border-radius:16px;padding:4px 12px;';
                btn.textContent = s;
                btn.addEventListener('click', () => this.send(s));
                suggestions.appendChild(btn);
            });
        }

        // Strategie bereit → Action-Buttons
        if (res.strategy) {
            this.strategy = res.strategy;
            setTimeout(() => this.showStrategyActions(res.strategy), 500);
        }

        // Kurs/Coaching Empfehlung
        if (res.recommendation) {
            setTimeout(() => this.showRecommendation(res.recommendation), 800);
        }
    },

    addMessage(role, text) {
        const msgs = document.getElementById('cfsw-messages');
        const div = document.createElement('div');
        div.className = `cfsw-msg ${role === 'user' ? 'cfsw-user' : 'cfsw-bot'}`;

        // Einfaches Markdown
        let html = H.esc(text)
            .replace(/\*\*(.*?)\*\*/g, '<strong>$1</strong>')
            .replace(/\n/g, '<br>');

        const align = role === 'user' ? 'margin-left:auto;background:var(--primary);color:#fff;' : 'margin-right:auto;background:var(--bg-secondary);';
        div.innerHTML = `<div style="max-width:85%;padding:10px 14px;border-radius:16px;font-size:14px;line-height:1.5;${align}">${html}</div>`;
        msgs.appendChild(div);
        msgs.scrollTop = msgs.scrollHeight;
    },

    showStrategyActions(strategy) {
        const msgs = document.getElementById('cfsw-messages');
        const div = document.createElement('div');
        div.className = 'cfsw-msg cfsw-bot';
        div.innerHTML = `
        <div style="max-width:90%;margin-right:auto;padding:12px;border-radius:12px;background:linear-gradient(135deg,rgba(139,92,246,0.08),rgba(236,72,153,0.08));border:1px solid rgba(139,92,246,0.2);">
            <div class="font-semibold mb-2">📊 Deine Strategie auf einen Blick</div>
            <div style="font-size:13px;display:grid;grid-template-columns:1fr 1fr;gap:4px;">
                <div>📱 ${strategy.platforms?.join(', ') || '-'}</div>
                <div>📅 ${strategy.posts_per_week || 5}x pro Woche</div>
                <div>🎯 ${strategy.goals || '-'}</div>
                <div>🗓️ ${strategy.days || 14} Tage Plan</div>
            </div>
            ${strategy.topic_ideas?.length ? `<div class="mt-2" style="font-size:12px;"><strong>Themen-Ideen:</strong><br>${strategy.topic_ideas.slice(0,5).map(t => `• ${H.esc(t)}`).join('<br>')}</div>` : ''}
            <div class="flex gap-2 mt-3 flex-wrap">
                <button class="btn btn-sm" id="cfsw-start-autopilot" style="background:linear-gradient(135deg,#8B5CF6,#EC4899);color:#fff;border:0;">🚀 Auto-Pilot starten</button>
                <button class="btn btn-ghost btn-sm" id="cfsw-adjust">✏️ Anpassen</button>
            </div>
        </div>`;
        msgs.appendChild(div);
        msgs.scrollTop = msgs.scrollHeight;

        document.getElementById('cfsw-start-autopilot').addEventListener('click', () => {
            document.getElementById('cfsw-overlay')?.remove();
            // Auto-Pilot mit vorausgefüllten Werten starten
            ContentFlowAutoPilot.open();
            setTimeout(() => {
                if (strategy.platforms?.length) {
                    document.querySelectorAll('#ap-platforms input').forEach(cb => {
                        cb.checked = strategy.platforms.includes(cb.value);
                    });
                }
                const niche = document.getElementById('ap-niche');
                if (niche && strategy.goals) niche.value = niche.value || State.webapp?.niche || '';
                const days = document.getElementById('ap-days');
                if (days && strategy.days) days.value = strategy.days;
                const ppw = document.getElementById('ap-ppw');
                if (ppw && strategy.posts_per_week) ppw.value = strategy.posts_per_week;
                const tone = document.getElementById('ap-tone');
                if (tone && strategy.tone) {
                    [...tone.options].forEach(o => { if (o.text.toLowerCase().includes(strategy.tone.toLowerCase().slice(0,8))) tone.value = o.value; });
                }
            }, 300);
        });

        document.getElementById('cfsw-adjust').addEventListener('click', () => {
            this.send('Ich möchte die Strategie noch etwas anpassen.');
        });
    },

    showRecommendation(rec) {
        const msgs = document.getElementById('cfsw-messages');
        const div = document.createElement('div');
        div.className = 'cfsw-msg cfsw-bot';
        const icon = rec.type === 'coaching' ? '🎯' : '📚';
        const action = rec.type === 'coaching' ? 'Coaching ansehen' : 'Kurs ansehen';
        const link = rec.type === 'coaching' ? '/coaching' : '/courses';

        div.innerHTML = `
        <div style="max-width:85%;margin-right:auto;padding:10px 14px;border-radius:12px;background:var(--bg-secondary);border:1px solid var(--border);">
            <div class="flex gap-2 items-start">
                <span style="font-size:24px;">${icon}</span>
                <div>
                    <div class="font-semibold" style="font-size:13px;">${H.esc(rec.title || 'Empfehlung')}</div>
                    <div class="text-xs text-muted mt-1">${H.esc(rec.reason || '')}</div>
                    <button class="btn btn-ghost btn-sm mt-2" style="font-size:12px;" onclick="Router.navigate('${link}')">${action} →</button>
                </div>
            </div>
        </div>`;
        msgs.appendChild(div);
        msgs.scrollTop = msgs.scrollHeight;
    },
};
