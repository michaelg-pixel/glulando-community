/**
 * glulando.de — Admin VSL Wizard v2.3
 * v2.3: Voice-Preview client-side intercept
 * Phasen: topic → audience → style → script → voice → cta → preview → confirm
 */

window.VslWizard = {
    state: {}, phase: 'topic', isLoading: false, _recognition: null, _isListening: false, _creditBalance: null,

    open() {
        this.state = {}; this.phase = 'topic';
        this._renderOverlay(); this._initSpeech(); this._loadCredits(); this._send('', null);
    },

    async _loadCredits() {
        try {
            const r = await fetch('/api/v1/credits', { headers: { 'Authorization': 'Bearer ' + localStorage.getItem('gl_token') } });
            const d = await r.json();
            this._creditBalance = d?.data?.balance ?? d?.balance ?? null;
            this._updateCreditBadge();
        } catch (e) {}
    },

    _updateCreditBadge() {
        const el = document.getElementById('vw-credit-badge');
        if (el && this._creditBalance !== null) el.textContent = '💎 ' + this._creditBalance;
    },

    _initSpeech() {
        const SR = window.SpeechRecognition || window.webkitSpeechRecognition;
        if (!SR) { document.getElementById('vw-mic')?.remove(); return; }
        const rec = new SR();
        rec.lang = 'de-DE'; rec.continuous = false; rec.interimResults = true;
        this._recognition = rec;
        rec.onresult = (e) => {
            const inp = document.getElementById('vw-input'); if (!inp) return;
            let f = '';
            for (let i = e.resultIndex; i < e.results.length; i++) { if (e.results[i].isFinal) f += e.results[i][0].transcript; }
            if (f) inp.value = (inp.value + ' ' + f).trim();
        };
        rec.onend = () => { this._isListening = false; this._updateMicUI(); if (document.getElementById('vw-input')?.value?.trim()) this._onSend(); };
        rec.onerror = () => { this._isListening = false; this._updateMicUI(); };
    },

    _toggleMic() {
        if (!this._recognition) return;
        if (this._isListening) this._recognition.stop();
        else { this._isListening = true; this._updateMicUI(); document.getElementById('vw-input').placeholder = '🎤 Ich hoere zu...'; this._recognition.start(); }
    },

    _updateMicUI() {
        const b = document.getElementById('vw-mic'); if (!b) return;
        b.classList.toggle('ww-mic-active', this._isListening);
        b.innerHTML = this._isListening
            ? '<svg width="18" height="18" fill="currentColor" viewBox="0 0 24 24"><rect x="9" y="2" width="6" height="12" rx="3"/><path d="M5 10a7 7 0 0014 0" fill="none" stroke="currentColor" stroke-width="2"/><line x1="12" y1="19" x2="12" y2="23" stroke="currentColor" stroke-width="2"/></svg>'
            : '<svg width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><rect x="9" y="2" width="6" height="12" rx="3"/><path d="M5 10a7 7 0 0014 0"/><line x1="12" y1="19" x2="12" y2="23"/></svg>';
    },

    _renderOverlay() {
        document.getElementById('vw-overlay')?.remove();
        const o = document.createElement('div'); o.id = 'vw-overlay';
        o.innerHTML = `
        <div class="cw-panel">
            <div class="cw-header">
                <div class="cw-header-left"><span class="cw-icon">🎬</span><span>KI VSL-Creator</span></div>
                <div style="display:flex;align-items:center;gap:8px;">
                    <span id="vw-credit-badge" style="font-size:12px;padding:4px 10px;background:rgba(255,255,255,.1);border-radius:20px;opacity:.8;">💎 --</span>
                    <button class="cw-close" onclick="VslWizard.close()">&times;</button>
                </div>
            </div>
            <div class="cw-chat" id="vw-chat"></div>
            <div class="cw-input-area" id="vw-input-area">
                <div class="cw-buttons" id="vw-buttons"></div>
                <div class="cw-input-row">
                    <input type="text" id="vw-input" placeholder="Schreib oder sprich deine Antwort..." autocomplete="off">
                    <button id="vw-mic" class="ww-mic-btn" onclick="VslWizard._toggleMic()" title="Spracheingabe">
                        <svg width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><rect x="9" y="2" width="6" height="12" rx="3"/><path d="M5 10a7 7 0 0014 0"/><line x1="12" y1="19" x2="12" y2="23"/></svg>
                    </button>
                    <button id="vw-send" onclick="VslWizard._onSend()">
                        <svg width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M22 2L11 13M22 2l-7 20-4-9-9-4 20-7z"/></svg>
                    </button>
                </div>
            </div>
        </div>`;
        document.body.appendChild(o);
        requestAnimationFrame(() => o.classList.add('cw-visible'));
        document.getElementById('vw-input').addEventListener('keydown', e => {
            if (e.key === 'Enter' && !e.shiftKey) { e.preventDefault(); this._onSend(); }
        });
    },

    close() {
        if (this._recognition && this._isListening) this._recognition.stop();
        const o = document.getElementById('vw-overlay');
        if (o) { o.classList.remove('cw-visible'); setTimeout(() => o.remove(), 300); }
    },

    _msg(role, html) {
        const chat = document.getElementById('vw-chat'); if (!chat) return;
        const m = document.createElement('div');
        m.className = 'cw-msg cw-msg-' + role;
        m.innerHTML = `<div class="cw-bubble cw-bubble-${role}">${html}</div>`;
        chat.appendChild(m);
        requestAnimationFrame(() => { m.classList.add('cw-msg-visible'); chat.scrollTop = chat.scrollHeight; });
    },

    _typing(show) {
        if (!show) { document.getElementById('vw-typing')?.remove(); return; }
        const chat = document.getElementById('vw-chat'); if (!chat) return;
        const t = document.createElement('div');
        t.id = 'vw-typing'; t.className = 'cw-msg cw-msg-ai cw-msg-visible';
        t.innerHTML = '<div class="cw-bubble cw-bubble-ai"><span class="cw-dots"><i></i><i></i><i></i></span></div>';
        chat.appendChild(t); chat.scrollTop = chat.scrollHeight;
    },

    _renderButtons(data) {
        const wrap = document.getElementById('vw-buttons'); if (!wrap) return;
        wrap.innerHTML = '';
        if (data.buttons?.length) {
            data.buttons.forEach(b => {
                const btn = document.createElement('button');
                btn.className = 'cw-btn' + (b.primary ? ' cw-btn-primary' : '');
                btn.textContent = b.label;
                // Voice-Preview: client-seitig abfangen
                if (b.action && b.action.startsWith('preview:')) {
                    const provider = b.action.substring(8);
                    btn.onclick = () => this._voicePreview(provider);
                } else {
                    btn.onclick = () => this._send('', b.action);
                }
                wrap.appendChild(btn);
            });
        }
        if (data.options?.length) {
            data.options.forEach(opt => {
                const btn = document.createElement('button');
                btn.className = 'cw-btn cw-btn-option'; btn.textContent = opt;
                btn.onclick = () => { this._msg('user', opt); this._send('', 'select:' + opt); };
                wrap.appendChild(btn);
            });
        }
        if (data.style_cards?.length) {
            const grid = document.createElement('div');
            grid.style.cssText = 'display:grid;grid-template-columns:1fr 1fr;gap:8px;width:100%;margin-bottom:8px;';
            data.style_cards.forEach(sc => {
                const card = document.createElement('button');
                card.className = 'cw-btn';
                card.style.cssText = 'display:flex;flex-direction:column;align-items:center;padding:12px 8px;gap:4px;text-align:center;white-space:normal;line-height:1.3;';
                card.innerHTML = `<span style="font-size:24px;">${sc.icon || '🎯'}</span><strong style="font-size:12px;">${sc.title}</strong><span style="font-size:11px;opacity:.7;">${sc.desc || ''}</span>`;
                card.onclick = () => { this._msg('user', sc.title); this._send('', 'style:' + sc.id); };
                grid.appendChild(card);
            });
            wrap.appendChild(grid);
        }
    },

    _renderScriptPreview(script) {
        if (!script) return '';
        const escaped = script.replace(/</g, '&lt;').replace(/\n/g, '<br>');
        const id = 'vw-script-' + Date.now();
        return `<div style="position:relative;margin-top:8px;">
            <div id="${id}" style="background:rgba(255,255,255,.05);border-radius:8px;padding:12px;font-size:13px;line-height:1.6;max-height:160px;overflow-y:auto;border:1px solid rgba(255,255,255,.1);">${escaped}</div>
            <div style="display:flex;gap:6px;margin-top:6px;">
                <button onclick="navigator.clipboard.writeText(VslWizard.state.script||'');this.textContent='✅ Kopiert!';setTimeout(()=>this.textContent='📋 Kopieren',1500)" style="background:rgba(255,255,255,.1);border:none;color:inherit;padding:4px 10px;border-radius:6px;font-size:11px;cursor:pointer;">📋 Kopieren</button>
                <button onclick="const el=document.getElementById('${id}');el.style.maxHeight=el.style.maxHeight==='160px'?'none':'160px';this.textContent=el.style.maxHeight==='160px'?'📖 Alles zeigen':'📕 Einklappen'" style="background:rgba(255,255,255,.1);border:none;color:inherit;padding:4px 10px;border-radius:6px;font-size:11px;cursor:pointer;">📖 Alles zeigen</button>
            </div></div>`;
    },

    _renderVslPreview(data) {
        if (!data) return '';
        const bg = data.bg_color || '#000', fg = data.text_color || '#fff';
        return `<div style="background:${bg};border-radius:10px;padding:16px;margin-top:10px;text-align:center;border:1px solid rgba(255,255,255,.1);">
            <div style="color:${fg};font-size:14px;font-weight:700;margin-bottom:4px;">${(data.headline||'').replace(/</g,'&lt;')}</div>
            ${data.subheadline ? `<div style="color:${fg};opacity:.7;font-size:11px;margin-bottom:10px;">${data.subheadline.replace(/</g,'&lt;')}</div>` : ''}
            <div style="width:100%;height:80px;background:#111;border-radius:6px;display:flex;align-items:center;justify-content:center;margin-bottom:10px;"><span style="color:#555;font-size:28px;">▶</span></div>
            ${data.cta_text ? `<div style="background:${fg};color:${bg};padding:6px 16px;border-radius:6px;font-weight:700;font-size:11px;display:inline-block;">${data.cta_text.replace(/</g,'&lt;')}</div>` : ''}
            <div style="color:${fg};opacity:.4;font-size:10px;margin-top:6px;">~${data.duration||'?'} Min • ${data.voice||'Kein Audio'} • ${data.total_credits||'?'} Credits</div>
        </div>`;
    },

    _onSend() {
        const input = document.getElementById('vw-input');
        const msg = input?.value?.trim();
        if (!msg || this.isLoading) return;
        input.value = ''; this._msg('user', msg); this._send(msg, null);
    },

    async _send(message, action) {
        this.isLoading = true;
        document.getElementById('vw-buttons').innerHTML = '';
        this._typing(true);
        const sendBtn = document.getElementById('vw-send');
        if (sendBtn) sendBtn.disabled = true;

        try {
            const token = localStorage.getItem('gl_token');
            const resp = await fetch('/api/v1/admin/vsl-wizard/chat', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'Authorization': 'Bearer ' + token },
                body: JSON.stringify({ message, action, phase: this.phase, state: this.state })
            });
            const json = await resp.json();
            if (!json.success) throw new Error(json.message || 'Fehler');
            const d = json.data;
            this.phase = d.phase || this.phase;
            this.state = d.state || this.state;
            if (d.credit_balance !== undefined) { this._creditBalance = d.credit_balance; this._updateCreditBadge(); }
            this._typing(false);
            let html = (d.reply || '').replace(/\*\*(.*?)\*\*/g, '<strong>$1</strong>').replace(/\n/g, '<br>');
            if (d.script_preview) html += this._renderScriptPreview(d.script_preview);
            if (d.vsl_preview) html += this._renderVslPreview(d.vsl_preview);
            this._msg('ai', html);
            this._renderButtons(d);
            if (d.auto_action) { setTimeout(() => this._send('', d.auto_action), 500); return; }
            if (d.trigger_create) { this._createVsl(); return; }
        } catch (e) {
            this._typing(false); this._msg('ai', '❌ ' + e.message);
        } finally {
            this.isLoading = false;
            if (sendBtn) sendBtn.disabled = false;
            document.getElementById('vw-input')?.focus();
        }
    },

    async _voicePreview(provider) {
        const token = localStorage.getItem('gl_token');
        this._msg('ai', '🎧 30-Sekunden Vorhoerprobe wird generiert...');
        this._typing(true);
        try {
            const resp = await fetch('/api/v1/admin/vsl-wizard/voice-preview', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'Authorization': 'Bearer ' + token },
                body: JSON.stringify({ provider, script: (this.state.script || '').substring(0, 500) })
            });
            const json = await resp.json();
            this._typing(false);
            if (!json.success) throw new Error(json.message || 'Fehler');
            const url = json.data?.audio_url;
            if (url) this._msg('ai', `<audio controls src="${url}" style="width:100%;max-width:300px;border-radius:8px;"></audio><div style="font-size:11px;opacity:.6;margin-top:4px;">30 Sek. Vorhoerprobe (${provider}) • kostenlos</div>`);
            else throw new Error('Kein Audio');
        } catch (e) { this._typing(false); this._msg('ai', '❌ Vorhoerprobe fehlgeschlagen: ' + e.message); }
    },

    async _createVsl() {
        const token = localStorage.getItem('gl_token');
        document.getElementById('vw-input-area').style.display = 'none';
        this._msg('ai', `<div class="cw-progress"><div class="cw-progress-bar"><div class="cw-progress-fill" id="vw-prog-fill" style="width:10%"></div></div><div class="cw-progress-text" id="vw-prog-text">Skript wird vorbereitet...</div></div>`);
        const steps = ['Skript wird vorbereitet...','Voice-Over wird generiert...','Video wird gerendert...','Upload laeuft...','Fast fertig...'];
        let si = 0;
        const prog = setInterval(() => {
            si++; const fill = document.getElementById('vw-prog-fill'), txt = document.getElementById('vw-prog-text');
            if (fill && si < steps.length) { fill.style.width = (10 + si * 18) + '%'; txt.textContent = steps[si]; }
        }, 3000);

        try {
            const resp = await fetch('/api/v1/admin/vsl-wizard/create', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'Authorization': 'Bearer ' + token },
                body: JSON.stringify({ state: this.state })
            });
            const json = await resp.json(); clearInterval(prog);
            if (!json.success) throw new Error(json.message || 'Fehler');
            const vslId = json.data?.vsl_id, credits = json.data?.credits_used ?? '?', hasVideo = json.data?.has_video;
            this._creditBalance = (this._creditBalance ?? 0) - (typeof credits === 'number' ? credits : 0);
            this._updateCreditBadge();

            this._msg('ai', `<div style="text-align:center"><div style="font-size:48px;margin-bottom:8px">🎉</div><strong>Dein VSL ist fertig!</strong><br><span style="opacity:.7">${credits} Credits verwendet${hasVideo ? ' • Video erstellt' : ''}</span></div>`);
            const wrap = document.getElementById('vw-buttons');
            if (wrap) {
                wrap.innerHTML = '';
                const btnEdit = document.createElement('button'); btnEdit.className = 'cw-btn cw-btn-primary'; btnEdit.textContent = '✏️ VSL bearbeiten';
                btnEdit.onclick = async () => {
                    btnEdit.disabled = true; btnEdit.textContent = '⏳ Lade...';
                    try {
                        const r = await fetch('/api/v1/admin/vsls/' + vslId, { headers: { 'Authorization': 'Bearer ' + token } });
                        const d = await r.json(); this.close();
                        if (typeof openVslEditor === 'function') openVslEditor(vslId, d.data || d, () => Router.navigate('/admin/vsls'));
                        else Router.navigate('/admin/vsls');
                    } catch (err) { btnEdit.disabled = false; btnEdit.textContent = '✏️ VSL bearbeiten'; Toast.error('Editor konnte nicht geladen werden'); }
                };
                wrap.appendChild(btnEdit);
                const btnPage = document.createElement('button'); btnPage.className = 'cw-btn'; btnPage.textContent = '📄 VSL-Salespage (8 Cr.)';
                btnPage.onclick = async () => {
                    btnPage.disabled = true; btnPage.textContent = '⏳ Seite wird erstellt...';
                    try {
                        const r = await fetch('/api/v1/admin/vsl-wizard/create-salespage', {
                            method: 'POST', headers: { 'Content-Type': 'application/json', 'Authorization': 'Bearer ' + token },
                            body: JSON.stringify({ vsl_id: vslId, state: this.state })
                        });
                        const d = await r.json();
                        if (!d.success) throw new Error(d.message || 'Fehler');
                        this._msg('ai', '✅ VSL-Salespage erstellt!');
                        const btnPb = document.createElement('button'); btnPb.className = 'cw-btn cw-btn-primary'; btnPb.textContent = '🎨 Im Page Builder oeffnen';
                        btnPb.onclick = () => { this.close(); Router.navigate('/admin/page-builder/' + d.data?.page_id); };
                        wrap.innerHTML = ''; wrap.appendChild(btnPb);
                        this._loadCredits();
                    } catch (err) { btnPage.disabled = false; btnPage.textContent = '📄 VSL-Salespage (8 Cr.)'; this._msg('ai', '❌ ' + err.message); }
                };
                wrap.appendChild(btnPage);
                const btnList = document.createElement('button'); btnList.className = 'cw-btn'; btnList.textContent = '📋 Zu meinen VSLs';
                btnList.onclick = () => { this.close(); Router.navigate('/admin/vsls'); };
                wrap.appendChild(btnList);
            }
        } catch (e) { clearInterval(prog); this._msg('ai', '❌ ' + e.message); }
        document.getElementById('vw-input-area').style.display = '';
    }
};
