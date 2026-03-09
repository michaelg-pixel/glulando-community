/**
 * glulando.de — Admin VSL Wizard v1.0
 * KI-gesteuerter VSL Creator (gleiche UX wie WebinarWizard)
 * Phasen: topic → audience → style → script → voice → confirm
 */

window.VslWizard = {
    state: {},
    phase: 'topic',
    isLoading: false,
    _recognition: null,
    _isListening: false,

    open() {
        this.state = {};
        this.phase = 'topic';
        this._renderOverlay();
        this._initSpeech();
        this._send('', null);
    },

    _initSpeech() {
        const SR = window.SpeechRecognition || window.webkitSpeechRecognition;
        if (!SR) { document.getElementById('vw-mic')?.remove(); return; }
        const rec = new SR();
        rec.lang = 'de-DE'; rec.continuous = false; rec.interimResults = true;
        this._recognition = rec;
        rec.onresult = (e) => {
            const inp = document.getElementById('vw-input');
            if (!inp) return;
            let final = '';
            for (let i = e.resultIndex; i < e.results.length; i++) {
                if (e.results[i].isFinal) final += e.results[i][0].transcript;
            }
            if (final) inp.value = (inp.value + ' ' + final).trim();
        };
        rec.onend = () => {
            this._isListening = false;
            this._updateMicUI();
            const inp = document.getElementById('vw-input');
            if (inp) inp.placeholder = 'Schreib oder sprich deine Antwort...';
            if (inp?.value?.trim()) this._onSend();
        };
        rec.onerror = () => { this._isListening = false; this._updateMicUI(); };
    },

    _toggleMic() {
        if (!this._recognition) return;
        if (this._isListening) { this._recognition.stop(); }
        else {
            this._isListening = true; this._updateMicUI();
            document.getElementById('vw-input').placeholder = '🎤 Ich hoere zu...';
            this._recognition.start();
        }
    },

    _updateMicUI() {
        const btn = document.getElementById('vw-mic');
        if (!btn) return;
        btn.classList.toggle('ww-mic-active', this._isListening);
        btn.innerHTML = this._isListening
            ? '<svg width="18" height="18" fill="currentColor" viewBox="0 0 24 24"><rect x="9" y="2" width="6" height="12" rx="3"/><path d="M5 10a7 7 0 0014 0" fill="none" stroke="currentColor" stroke-width="2"/><line x1="12" y1="19" x2="12" y2="23" stroke="currentColor" stroke-width="2"/></svg>'
            : '<svg width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><rect x="9" y="2" width="6" height="12" rx="3"/><path d="M5 10a7 7 0 0014 0"/><line x1="12" y1="19" x2="12" y2="23"/></svg>';
    },

    _renderOverlay() {
        document.getElementById('vw-overlay')?.remove();
        const o = document.createElement('div');
        o.id = 'vw-overlay';
        o.innerHTML = `
        <div class="cw-panel">
            <div class="cw-header">
                <div class="cw-header-left"><span class="cw-icon">🎬</span><span>KI VSL-Creator</span></div>
                <button class="cw-close" onclick="VslWizard.close()">&times;</button>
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
        const chat = document.getElementById('vw-chat');
        if (!chat) return;
        const m = document.createElement('div');
        m.className = 'cw-msg cw-msg-' + role;
        m.innerHTML = `<div class="cw-bubble cw-bubble-${role}">${html}</div>`;
        chat.appendChild(m);
        requestAnimationFrame(() => { m.classList.add('cw-msg-visible'); chat.scrollTop = chat.scrollHeight; });
    },

    _typing(show) {
        if (!show) { document.getElementById('vw-typing')?.remove(); return; }
        const chat = document.getElementById('vw-chat');
        if (!chat) return;
        const t = document.createElement('div');
        t.id = 'vw-typing'; t.className = 'cw-msg cw-msg-ai cw-msg-visible';
        t.innerHTML = '<div class="cw-bubble cw-bubble-ai"><span class="cw-dots"><i></i><i></i><i></i></span></div>';
        chat.appendChild(t); chat.scrollTop = chat.scrollHeight;
    },

    _renderButtons(data) {
        const wrap = document.getElementById('vw-buttons');
        if (!wrap) return;
        wrap.innerHTML = '';
        if (data.buttons?.length) {
            data.buttons.forEach(b => {
                const btn = document.createElement('button');
                btn.className = 'cw-btn' + (b.primary ? ' cw-btn-primary' : '');
                btn.textContent = b.label;
                btn.onclick = () => this._send('', b.action);
                wrap.appendChild(btn);
            });
        }
        if (data.options?.length) {
            data.options.forEach(opt => {
                const btn = document.createElement('button');
                btn.className = 'cw-btn cw-btn-option';
                btn.textContent = opt;
                btn.onclick = () => { this._msg('user', opt); this._send('', 'select:' + opt); };
                wrap.appendChild(btn);
            });
        }
    },

    _renderScriptPreview(script) {
        if (!script) return '';
        const short = script.length > 600 ? script.substring(0, 600) + '...' : script;
        const escaped = short.replace(/</g, '&lt;').replace(/\n/g, '<br>');
        return `<div class="cw-script-preview" style="background:rgba(255,255,255,.05);border-radius:8px;padding:12px;margin-top:8px;font-size:13px;line-height:1.6;max-height:200px;overflow-y:auto;border:1px solid rgba(255,255,255,.1);">${escaped}</div>`;
    },

    _onSend() {
        const input = document.getElementById('vw-input');
        const msg = input?.value?.trim();
        if (!msg || this.isLoading) return;
        input.value = '';
        this._msg('user', msg);
        this._send(msg, null);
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
            this._typing(false);

            let html = (d.reply || '').replace(/\*\*(.*?)\*\*/g, '<strong>$1</strong>').replace(/\n/g, '<br>');
            if (d.script_preview) html += this._renderScriptPreview(d.script_preview);
            this._msg('ai', html);
            this._renderButtons(d);

            if (d.auto_action) { setTimeout(() => this._send('', d.auto_action), 500); return; }
            if (d.trigger_create) { this._createVsl(); return; }
        } catch (e) {
            this._typing(false);
            this._msg('ai', '❌ ' + e.message);
        } finally {
            this.isLoading = false;
            if (sendBtn) sendBtn.disabled = false;
            document.getElementById('vw-input')?.focus();
        }
    },

    async _createVsl() {
        const token = localStorage.getItem('gl_token');
        document.getElementById('vw-input-area').style.display = 'none';
        this._msg('ai', `
            <div class="cw-progress">
                <div class="cw-progress-bar"><div class="cw-progress-fill" style="width:50%"></div></div>
                <div class="cw-progress-text">VSL wird erstellt...</div>
            </div>`);

        try {
            const resp = await fetch('/api/v1/admin/vsl-wizard/create', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'Authorization': 'Bearer ' + token },
                body: JSON.stringify({ state: this.state })
            });
            const json = await resp.json();
            if (!json.success) throw new Error(json.message || 'Fehler');

            const credits = json.data?.credits_used ?? '?';
            this._msg('ai', `
                <div style="text-align:center">
                    <div style="font-size:48px;margin-bottom:8px">🎉</div>
                    <strong>Dein VSL ist fertig!</strong><br>
                    <span style="opacity:.7">${credits} Credits verwendet</span>
                </div>`);

            const wrap = document.getElementById('vw-buttons');
            if (wrap) {
                wrap.innerHTML = '';
                const btn = document.createElement('button');
                btn.className = 'cw-btn cw-btn-primary';
                btn.textContent = '🎬 Zu meinen VSLs';
                btn.onclick = () => { this.close(); Router.navigate('/admin/vsls'); };
                wrap.appendChild(btn);
            }
        } catch (e) {
            this._msg('ai', '❌ ' + e.message);
        }
        document.getElementById('vw-input-area').style.display = '';
    }
};
