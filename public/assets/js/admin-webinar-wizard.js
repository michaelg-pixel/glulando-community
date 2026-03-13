/**
 * glulando.de — Admin Webinar Wizard v1.3
 * v1.3: Nach Erstellung → Webinar-Editor öffnen statt nur Liste
 * v1.2: Spracheingabe via Web Speech API (Mikrofon-Button)
 */

window.WebinarWizard = {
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
        if (!SR) { document.getElementById('ww-mic')?.remove(); return; }
        const rec = new SR();
        rec.lang = 'de-DE';
        rec.continuous = false;
        rec.interimResults = true;
        this._recognition = rec;

        rec.onresult = (e) => {
            const input = document.getElementById('ww-input');
            if (!input) return;
            let final = '', interim = '';
            for (let i = e.resultIndex; i < e.results.length; i++) {
                if (e.results[i].isFinal) final += e.results[i][0].transcript;
                else interim += e.results[i][0].transcript;
            }
            if (final) { input.value = (input.value + ' ' + final).trim(); }
            else if (interim) { input.placeholder = interim; }
        };
        rec.onend = () => {
            this._isListening = false;
            this._updateMicUI();
            const input = document.getElementById('ww-input');
            if (input) input.placeholder = 'Schreib oder sprich deine Antwort...';
            if (input?.value?.trim()) this._onSend();
        };
        rec.onerror = (e) => {
            this._isListening = false;
            this._updateMicUI();
            if (e.error === 'not-allowed') Toast.error('Mikrofon-Zugriff verweigert. Bitte in den Browser-Einstellungen erlauben.');
        };
    },

    _toggleMic() {
        if (!this._recognition) return;
        if (this._isListening) {
            this._recognition.stop();
        } else {
            this._isListening = true;
            this._updateMicUI();
            document.getElementById('ww-input').placeholder = '🎤 Ich hoere zu...';
            this._recognition.start();
        }
    },

    _updateMicUI() {
        const btn = document.getElementById('ww-mic');
        if (!btn) return;
        if (this._isListening) {
            btn.classList.add('ww-mic-active');
            btn.innerHTML = '<svg width="18" height="18" fill="currentColor" viewBox="0 0 24 24"><rect x="9" y="2" width="6" height="12" rx="3"/><path d="M5 10a7 7 0 0014 0" fill="none" stroke="currentColor" stroke-width="2"/><line x1="12" y1="19" x2="12" y2="23" stroke="currentColor" stroke-width="2"/></svg>';
        } else {
            btn.classList.remove('ww-mic-active');
            btn.innerHTML = '<svg width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><rect x="9" y="2" width="6" height="12" rx="3"/><path d="M5 10a7 7 0 0014 0"/><line x1="12" y1="19" x2="12" y2="23"/></svg>';
        }
    },

    _renderOverlay() {
        document.getElementById('ww-overlay')?.remove();
        const o = document.createElement('div');
        o.id = 'ww-overlay';
        o.innerHTML = `
        <div class="cw-panel">
            <div class="cw-header">
                <div class="cw-header-left"><span class="cw-icon">🎙️</span><span>KI Webinar-Creator</span></div>
                <button class="cw-close" onclick="WebinarWizard.close()">&times;</button>
            </div>
            <div class="cw-chat" id="ww-chat"></div>
            <div class="cw-input-area" id="ww-input-area">
                <div class="cw-buttons" id="ww-buttons"></div>
                <div class="cw-input-row">
                    <input type="text" id="ww-input" placeholder="Schreib oder sprich deine Antwort..." autocomplete="off">
                    <button id="ww-mic" class="ww-mic-btn" onclick="WebinarWizard._toggleMic()" title="Spracheingabe">
                        <svg width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><rect x="9" y="2" width="6" height="12" rx="3"/><path d="M5 10a7 7 0 0014 0"/><line x1="12" y1="19" x2="12" y2="23"/></svg>
                    </button>
                    <button id="ww-send" onclick="WebinarWizard._onSend()">
                        <svg width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M22 2L11 13M22 2l-7 20-4-9-9-4 20-7z"/></svg>
                    </button>
                </div>
            </div>
        </div>`;
        document.body.appendChild(o);
        requestAnimationFrame(() => o.classList.add('cw-visible'));
        document.getElementById('ww-input').addEventListener('keydown', e => {
            if (e.key === 'Enter' && !e.shiftKey) { e.preventDefault(); this._onSend(); }
        });
    },

    close() {
        if (this._recognition && this._isListening) this._recognition.stop();
        const o = document.getElementById('ww-overlay');
        if (o) { o.classList.remove('cw-visible'); setTimeout(() => o.remove(), 300); }
    },

    _msg(role, html) {
        const chat = document.getElementById('ww-chat');
        if (!chat) return;
        const m = document.createElement('div');
        m.className = 'cw-msg cw-msg-' + role;
        m.innerHTML = `<div class="cw-bubble cw-bubble-${role}">${html}</div>`;
        chat.appendChild(m);
        requestAnimationFrame(() => { m.classList.add('cw-msg-visible'); chat.scrollTop = chat.scrollHeight; });
    },

    _typing(show) {
        if (!show) { document.getElementById('ww-typing')?.remove(); return; }
        const chat = document.getElementById('ww-chat');
        if (!chat) return;
        const t = document.createElement('div');
        t.id = 'ww-typing';
        t.className = 'cw-msg cw-msg-ai cw-msg-visible';
        t.innerHTML = '<div class="cw-bubble cw-bubble-ai"><span class="cw-dots"><i></i><i></i><i></i></span></div>';
        chat.appendChild(t);
        chat.scrollTop = chat.scrollHeight;
    },

    _renderButtons(data) {
        const wrap = document.getElementById('ww-buttons');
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

    _renderOutline(outline) {
        if (!outline?.length) return '';
        return '<div class="cw-outline">' + outline.map((s, i) =>
            `<div class="cw-outline-item" onclick="WebinarWizard._editSection(${i})">
                <span class="cw-outline-num">${i + 1}</span>
                <div class="cw-outline-content">
                    <div class="cw-outline-title">${s.title}</div>
                    <div class="cw-outline-desc">${s.description || ''}</div>
                    ${s.minutes ? `<div style="font-size:11px;color:#64748b;margin-top:2px">⏱ ${s.minutes} Min</div>` : ''}
                </div>
                <span class="cw-outline-edit">✏️</span>
            </div>`
        ).join('') + '</div>';
    },

    _editSection(idx) {
        const input = document.getElementById('ww-input');
        if (!input) return;
        input.placeholder = `Neuer Titel fuer Abschnitt ${idx + 1}...`;
        input.focus();
        input.dataset.editIdx = idx;
    },

    _onSend() {
        const input = document.getElementById('ww-input');
        const msg = input?.value?.trim();
        if (!msg || this.isLoading) return;
        input.value = '';
        const editIdx = input.dataset.editIdx;
        if (editIdx !== undefined) {
            this._msg('user', msg);
            delete input.dataset.editIdx;
            input.placeholder = 'Schreib oder sprich deine Antwort...';
            this._send(msg, 'edit_chapter:' + editIdx);
            return;
        }
        this._msg('user', msg);
        this._send(msg, null);
    },

    async _send(message, action) {
        this.isLoading = true;
        document.getElementById('ww-buttons').innerHTML = '';
        this._typing(true);
        const sendBtn = document.getElementById('ww-send');
        if (sendBtn) sendBtn.disabled = true;

        try {
            const token = localStorage.getItem('gl_token');
            const resp = await fetch('/api/v1/admin/webinar-wizard/chat', {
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
            if (d.outline) html += this._renderOutline(d.outline);
            this._msg('ai', html);
            this._renderButtons(d);

            if (d.auto_action) { setTimeout(() => this._send('', d.auto_action), 500); return; }
            if (d.trigger_create) { this._createWebinar(); return; }
        } catch (e) {
            this._typing(false);
            this._msg('ai', '❌ ' + e.message);
        } finally {
            this.isLoading = false;
            if (sendBtn) sendBtn.disabled = false;
            document.getElementById('ww-input')?.focus();
        }
    },

    async _createWebinar() {
        const token = localStorage.getItem('gl_token');
        document.getElementById('ww-input-area').style.display = 'none';
        this._msg('ai', `
            <div class="cw-progress">
                <div class="cw-progress-bar"><div class="cw-progress-fill" style="width:50%"></div></div>
                <div class="cw-progress-text">Webinar wird erstellt...</div>
            </div>`);

        try {
            const resp = await fetch('/api/v1/admin/webinar-wizard/create', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'Authorization': 'Bearer ' + token },
                body: JSON.stringify({ state: this.state })
            });
            const json = await resp.json();
            if (!json.success) throw new Error(json.message || 'Fehler');

            const webinarId = json.data?.webinar_id;

            this._msg('ai', `
                <div style="text-align:center">
                    <div style="font-size:48px;margin-bottom:8px">🎉</div>
                    <strong>Dein Webinar ist fertig!</strong><br>
                    <span style="opacity:.7">Inkl. CTA, Fake-Chat, Scarcity & Termine</span>
                </div>`);

            const wrap = document.getElementById('ww-buttons');
            if (wrap) {
                wrap.innerHTML = '';

                // Button 1: Webinar bearbeiten (öffnet Editor)
                const btnEdit = document.createElement('button');
                btnEdit.className = 'cw-btn cw-btn-primary';
                btnEdit.textContent = '✏️ Webinar bearbeiten';
                btnEdit.onclick = async () => {
                    btnEdit.disabled = true;
                    btnEdit.textContent = '⏳ Lade...';
                    try {
                        const r = await fetch('/api/v1/admin/webinars/' + webinarId, {
                            headers: { 'Authorization': 'Bearer ' + token }
                        });
                        const d = await r.json();
                        if (!d.success) throw new Error(d.message || 'Fehler');
                        this.close();
                        if (typeof openWebinarEditor === 'function') {
                            openWebinarEditor(webinarId, d.data, () => {
                                if (typeof Router !== 'undefined') Router.navigate('/admin/webinars');
                            });
                        } else {
                            Router.navigate('/admin/webinars');
                        }
                    } catch (err) {
                        btnEdit.disabled = false;
                        btnEdit.textContent = '✏️ Webinar bearbeiten';
                        Toast.error('Editor konnte nicht geladen werden: ' + err.message);
                    }
                };
                wrap.appendChild(btnEdit);

                // Button 2: Zur Liste
                const btnList = document.createElement('button');
                btnList.className = 'cw-btn';
                btnList.textContent = '📋 Zu meinen Webinaren';
                btnList.onclick = () => { this.close(); Router.navigate('/admin/webinars'); };
                wrap.appendChild(btnList);
            }
        } catch (e) {
            this._msg('ai', '❌ ' + e.message);
        }
        document.getElementById('ww-input-area').style.display = '';
    }
};
