/**
 * glulando.de — Admin Landing Page Wizard v1.0
 * KI-Chat-Wizard fuer Landing Pages (Opt-in & Salespage)
 * Nutzt gleiche CSS-Klassen wie CourseWizard/WebinarWizard (cw-*)
 */

window.LandingPageWizard = {
    state: {},
    phase: 'type',
    isLoading: false,
    _recognition: null,
    _isListening: false,

    open() {
        this.state = {};
        this.phase = 'type';
        this._renderOverlay();
        this._initSpeech();
        this._send('', null);
    },

    _initSpeech() {
        const SR = window.SpeechRecognition || window.webkitSpeechRecognition;
        if (!SR) { document.getElementById('lpw-mic')?.remove(); return; }
        const rec = new SR();
        rec.lang = 'de-DE'; rec.continuous = false; rec.interimResults = true;
        this._recognition = rec;
        rec.onresult = (e) => {
            const input = document.getElementById('lpw-input');
            if (!input) return;
            let final = '';
            for (let i = e.resultIndex; i < e.results.length; i++) {
                if (e.results[i].isFinal) final += e.results[i][0].transcript;
            }
            if (final) input.value = (input.value + ' ' + final).trim();
        };
        rec.onend = () => {
            this._isListening = false;
            this._updateMicUI();
            const input = document.getElementById('lpw-input');
            if (input) input.placeholder = 'Schreib oder sprich deine Antwort...';
            if (input?.value?.trim()) this._onSend();
        };
        rec.onerror = () => { this._isListening = false; this._updateMicUI(); };
    },

    _toggleMic() {
        if (!this._recognition) return;
        if (this._isListening) { this._recognition.stop(); }
        else {
            this._isListening = true; this._updateMicUI();
            document.getElementById('lpw-input').placeholder = '🎤 Ich hoere zu...';
            this._recognition.start();
        }
    },

    _updateMicUI() {
        const btn = document.getElementById('lpw-mic');
        if (!btn) return;
        btn.classList.toggle('ww-mic-active', this._isListening);
        btn.innerHTML = this._isListening
            ? '<svg width="18" height="18" fill="currentColor" viewBox="0 0 24 24"><rect x="9" y="2" width="6" height="12" rx="3"/><path d="M5 10a7 7 0 0014 0" fill="none" stroke="currentColor" stroke-width="2"/><line x1="12" y1="19" x2="12" y2="23" stroke="currentColor" stroke-width="2"/></svg>'
            : '<svg width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><rect x="9" y="2" width="6" height="12" rx="3"/><path d="M5 10a7 7 0 0014 0"/><line x1="12" y1="19" x2="12" y2="23"/></svg>';
    },

    _renderOverlay() {
        document.getElementById('lpw-overlay')?.remove();
        const o = document.createElement('div');
        o.id = 'lpw-overlay';
        o.innerHTML = `
        <div class="cw-panel">
            <div class="cw-header">
                <div class="cw-header-left"><span class="cw-icon">🎨</span><span>KI Landing Page Creator</span></div>
                <button class="cw-close" onclick="LandingPageWizard.close()">&times;</button>
            </div>
            <div class="cw-chat" id="lpw-chat"></div>
            <div class="cw-input-area" id="lpw-input-area">
                <div class="cw-buttons" id="lpw-buttons"></div>
                <div class="cw-input-row">
                    <input type="text" id="lpw-input" placeholder="Schreib oder sprich deine Antwort..." autocomplete="off">
                    <button id="lpw-mic" class="ww-mic-btn" onclick="LandingPageWizard._toggleMic()" title="Spracheingabe">
                        <svg width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><rect x="9" y="2" width="6" height="12" rx="3"/><path d="M5 10a7 7 0 0014 0"/><line x1="12" y1="19" x2="12" y2="23"/></svg>
                    </button>
                    <button id="lpw-send" onclick="LandingPageWizard._onSend()">
                        <svg width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M22 2L11 13M22 2l-7 20-4-9-9-4 20-7z"/></svg>
                    </button>
                </div>
            </div>
        </div>`;
        document.body.appendChild(o);
        requestAnimationFrame(() => o.classList.add('cw-visible'));
        document.getElementById('lpw-input').addEventListener('keydown', e => {
            if (e.key === 'Enter' && !e.shiftKey) { e.preventDefault(); this._onSend(); }
        });
    },

    close() {
        if (this._recognition && this._isListening) this._recognition.stop();
        const o = document.getElementById('lpw-overlay');
        if (o) { o.classList.remove('cw-visible'); setTimeout(() => o.remove(), 300); }
    },

    _msg(role, html) {
        const chat = document.getElementById('lpw-chat');
        if (!chat) return;
        const m = document.createElement('div');
        m.className = 'cw-msg cw-msg-' + role;
        m.innerHTML = `<div class="cw-bubble cw-bubble-${role}">${html}</div>`;
        chat.appendChild(m);
        requestAnimationFrame(() => { m.classList.add('cw-msg-visible'); chat.scrollTop = chat.scrollHeight; });
    },

    _typing(show) {
        if (!show) { document.getElementById('lpw-typing')?.remove(); return; }
        const chat = document.getElementById('lpw-chat');
        if (!chat) return;
        const t = document.createElement('div');
        t.id = 'lpw-typing'; t.className = 'cw-msg cw-msg-ai cw-msg-visible';
        t.innerHTML = '<div class="cw-bubble cw-bubble-ai"><span class="cw-dots"><i></i><i></i><i></i></span></div>';
        chat.appendChild(t); chat.scrollTop = chat.scrollHeight;
    },

    _renderButtons(data) {
        const wrap = document.getElementById('lpw-buttons');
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

    _onSend() {
        const input = document.getElementById('lpw-input');
        const msg = input?.value?.trim();
        if (!msg || this.isLoading) return;
        input.value = '';
        this._msg('user', msg);
        this._send(msg, null);
    },

    async _send(message, action) {
        this.isLoading = true;
        document.getElementById('lpw-buttons').innerHTML = '';
        this._typing(true);
        const sendBtn = document.getElementById('lpw-send');
        if (sendBtn) sendBtn.disabled = true;

        try {
            const token = localStorage.getItem('gl_token');
            const resp = await fetch('/api/v1/admin/landing-wizard/chat', {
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
            this._msg('ai', html);
            this._renderButtons(d);

            if (d.trigger_create) { this._createPage(); return; }
        } catch (e) {
            this._typing(false);
            this._msg('ai', '❌ ' + e.message);
        } finally {
            this.isLoading = false;
            if (sendBtn) sendBtn.disabled = false;
            document.getElementById('lpw-input')?.focus();
        }
    },

    async _createPage() {
        const token = localStorage.getItem('gl_token');
        document.getElementById('lpw-input-area').style.display = 'none';
        this._msg('ai', `
            <div class="cw-progress">
                <div class="cw-progress-bar"><div class="cw-progress-fill" style="width:30%"></div></div>
                <div class="cw-progress-text">KI generiert deine Landing Page...</div>
            </div>`);

        // Progress-Animation
        const fill = document.querySelector('#lpw-overlay .cw-progress-fill');
        const text = document.querySelector('#lpw-overlay .cw-progress-text');
        let pct = 30;
        const iv = setInterval(() => {
            pct = Math.min(pct + 5, 90);
            if (fill) fill.style.width = pct + '%';
            if (text && pct > 60) text.textContent = 'HTML & CSS werden erstellt...';
            if (text && pct > 80) text.textContent = 'Fast fertig...';
        }, 800);

        try {
            const resp = await fetch('/api/v1/admin/landing-wizard/create', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'Authorization': 'Bearer ' + token },
                body: JSON.stringify({ state: this.state })
            });
            const json = await resp.json();
            clearInterval(iv);
            if (!json.success) throw new Error(json.message || 'Fehler');

            const d = json.data;
            const host = window.location.origin;
            let successHtml = `
                <div style="text-align:center">
                    <div style="font-size:48px;margin-bottom:8px">🎉</div>
                    <strong>Deine Landing Page ist live!</strong><br>
                    <a href="${host}/p/${d.slug}" target="_blank" style="color:var(--primary);word-break:break-all;">${host}/p/${d.slug}</a>
                </div>`;
            if (d.thankyou_slug) {
                successHtml += `<div style="text-align:center;margin-top:12px;"><span style="opacity:.7;">Dankeseite:</span> <a href="${host}/p/${d.thankyou_slug}" target="_blank" style="color:var(--primary);">${host}/p/${d.thankyou_slug}</a></div>`;
            }
            this._msg('ai', successHtml);

            const wrap = document.getElementById('lpw-buttons');
            if (wrap) {
                wrap.innerHTML = '';
                const btn = document.createElement('button');
                btn.className = 'cw-btn cw-btn-primary';
                btn.textContent = '📄 Zu meinen Landing Pages';
                btn.onclick = () => { this.close(); Router.navigate('/admin/landing-pages'); };
                wrap.appendChild(btn);

                const btn2 = document.createElement('button');
                btn2.className = 'cw-btn';
                btn2.textContent = '👁 Seite ansehen';
                btn2.onclick = () => window.open('/p/' + d.slug, '_blank');
                wrap.appendChild(btn2);
            }
        } catch (e) {
            clearInterval(iv);
            this._msg('ai', '❌ ' + e.message);
        }
        document.getElementById('lpw-input-area').style.display = '';
    }
};
