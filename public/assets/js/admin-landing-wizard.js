/**
 * glulando.de — Admin Landing Page Wizard v3.4
 * v3.4: _createPage navigates to Page Builder instead of showing live URL
 */
window.LandingPageWizard = {
    state: {}, phase: 'type', isLoading: false, _recognition: null, _isListening: false, _silenceTimer: null,

    open() {
        this.state = {}; this.phase = 'type';
        this._renderOverlay(); this._initSpeech(); this._send('', null);
    },

    _initSpeech() {
        const SR = window.SpeechRecognition || window.webkitSpeechRecognition;
        if (!SR) { document.getElementById('lpw-mic')?.remove(); return; }
        const r = new SR(); r.lang = 'de-DE'; r.continuous = true; r.interimResults = true;
        this._recognition = r;
        r.onresult = (e) => {
            const i = document.getElementById('lpw-input'); if (!i) return;
            let final = '', interim = '';
            for (let x = 0; x < e.results.length; x++) {
                if (e.results[x].isFinal) final += e.results[x][0].transcript + ' ';
                else interim += e.results[x][0].transcript;
            }
            i.value = (final + interim).trim();
            this._resetSilenceTimer();
        };
        r.onend = () => {
            if (this._isListening) { try { r.start(); } catch(e) { this._stopListening(); } return; }
            this._stopListening();
        };
        r.onerror = (e) => { if (e.error === 'no-speech' || e.error === 'aborted') return; this._stopListening(); };
    },

    _resetSilenceTimer() { clearTimeout(this._silenceTimer); this._silenceTimer = setTimeout(() => { this._stopListening(); }, 3000); },

    _stopListening() {
        clearTimeout(this._silenceTimer); this._isListening = false;
        try { this._recognition?.stop(); } catch(e) {}
        this._micUI();
        const i = document.getElementById('lpw-input');
        if (i) i.placeholder = 'Schreib oder sprich...';
        if (i?.value?.trim()) this._onSend();
    },

    _toggleMic() { if (!this._recognition) return;
        if (this._isListening) { this._stopListening(); }
        else {
            this._isListening = true; this._micUI();
            document.getElementById('lpw-input').placeholder = '\uD83C\uDFA4 Ich hoere zu...';
            document.getElementById('lpw-input').value = '';
            try { this._recognition.start(); } catch(e) {}
            this._silenceTimer = setTimeout(() => { this._stopListening(); }, 5000);
        }
    },

    _micUI() { const b = document.getElementById('lpw-mic'); if (!b) return;
        b.classList.toggle('ww-mic-active', this._isListening);
        b.innerHTML = '<svg width="18" height="18" fill="'+(this._isListening?'currentColor':'none')+'" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><rect x="9" y="2" width="6" height="12" rx="3"/><path d="M5 10a7 7 0 0014 0"/><line x1="12" y1="19" x2="12" y2="23"/></svg>';
    },

    _renderOverlay() {
        document.getElementById('lpw-overlay')?.remove();
        const o = document.createElement('div'); o.id = 'lpw-overlay';
        o.innerHTML = `<div class="cw-panel">
            <div class="cw-header"><div class="cw-header-left"><span class="cw-icon">\uD83C\uDFA8</span><span>KI Landing Page Creator</span></div>
                <button class="cw-close" onclick="LandingPageWizard.close()">&times;</button></div>
            <div class="cw-chat" id="lpw-chat"></div>
            <div class="cw-input-area" id="lpw-input-area">
                <div class="cw-buttons" id="lpw-buttons"></div>
                <div class="cw-input-row">
                    <input type="text" id="lpw-input" placeholder="Schreib oder sprich deine Antwort..." autocomplete="off">
                    <button id="lpw-mic" class="ww-mic-btn" onclick="LandingPageWizard._toggleMic()" title="Spracheingabe">
                        <svg width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><rect x="9" y="2" width="6" height="12" rx="3"/><path d="M5 10a7 7 0 0014 0"/><line x1="12" y1="19" x2="12" y2="23"/></svg></button>
                    <button id="lpw-send" onclick="LandingPageWizard._onSend()">
                        <svg width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M22 2L11 13M22 2l-7 20-4-9-9-4 20-7z"/></svg></button>
                </div></div></div>`;
        document.body.appendChild(o);
        requestAnimationFrame(() => o.classList.add('cw-visible'));
        document.getElementById('lpw-input').addEventListener('keydown', e => { if (e.key === 'Enter' && !e.shiftKey) { e.preventDefault(); this._onSend(); } });
    },

    close() { clearTimeout(this._silenceTimer); if (this._recognition && this._isListening) { this._isListening = false; this._recognition.stop(); }
        const o = document.getElementById('lpw-overlay'); if (o) { o.classList.remove('cw-visible'); setTimeout(() => o.remove(), 300); } },

    _msg(role, html) { const c = document.getElementById('lpw-chat'); if (!c) return;
        const m = document.createElement('div'); m.className = 'cw-msg cw-msg-' + role;
        m.innerHTML = `<div class="cw-bubble cw-bubble-${role}">${html}</div>`;
        c.appendChild(m); requestAnimationFrame(() => { m.classList.add('cw-msg-visible'); c.scrollTop = c.scrollHeight; }); },

    _typing(show) { document.getElementById('lpw-typing')?.remove(); if (!show) return;
        const c = document.getElementById('lpw-chat'); if (!c) return;
        const t = document.createElement('div'); t.id = 'lpw-typing'; t.className = 'cw-msg cw-msg-ai cw-msg-visible';
        t.innerHTML = '<div class="cw-bubble cw-bubble-ai"><span class="cw-dots"><i></i><i></i><i></i></span></div>';
        c.appendChild(t); c.scrollTop = c.scrollHeight; },

    _optText(opt) {
        if (typeof opt === 'string') return opt;
        if (!opt || typeof opt !== 'object') return String(opt);
        const keys = ['label','text','name','title','zielgruppe','kategorie','option','value'];
        for (const k of keys) { if (opt[k] && typeof opt[k] === 'string') return opt[k]; }
        const vals = Object.values(opt);
        for (const v of vals) { if (typeof v === 'string' && v.length <= 60) return v; }
        for (const v of vals) { if (typeof v === 'string') return v.slice(0, 50) + (v.length > 50 ? '...' : ''); }
        return String(opt);
    },

    _renderButtons(d) { const w = document.getElementById('lpw-buttons'); if (!w) return; w.innerHTML = '';
        (d.buttons || []).forEach(b => { const btn = document.createElement('button');
            btn.className = 'cw-btn' + (b.primary ? ' cw-btn-primary' : ''); btn.textContent = this._optText(b.label || b);
            btn.onclick = () => this._send('', b.action || ('select:' + this._optText(b))); w.appendChild(btn); });
        (d.options || []).forEach(opt => {
            const text = this._optText(opt);
            const btn = document.createElement('button');
            btn.className = 'cw-btn cw-btn-option'; btn.textContent = text;
            btn.onclick = () => { this._msg('user', text); this._send('', 'select:' + text); }; w.appendChild(btn); }); },

    _onSend() { const i = document.getElementById('lpw-input'); const msg = i?.value?.trim();
        if (!msg || this.isLoading) return; i.value = ''; this._msg('user', msg); this._send(msg, null); },

    async _send(message, action) {
        this.isLoading = true; document.getElementById('lpw-buttons').innerHTML = '';
        this._typing(true); const sb = document.getElementById('lpw-send'); if (sb) sb.disabled = true;
        try {
            const r = await fetch('/api/v1/admin/landing-wizard/chat', { method: 'POST',
                headers: { 'Content-Type': 'application/json', 'Authorization': 'Bearer ' + localStorage.getItem('gl_token') },
                body: JSON.stringify({ message, action, phase: this.phase, state: this.state }) });
            const j = await r.json(); if (!j.success) throw new Error(j.message || 'Fehler');
            const d = j.data; this.phase = d.phase || this.phase; this.state = d.state || this.state;
            this._typing(false);
            let html = (d.reply || '').replace(/\*\*(.*?)\*\*/g, '<strong>$1</strong>').replace(/\n/g, '<br>');

            if (d.credits && d.balance !== undefined) {
                const sufficient = d.credits_sufficient !== false;
                const boxBg = sufficient ? 'rgba(16,185,129,.08)' : 'rgba(239,68,68,.08)';
                const boxBorder = sufficient ? '#10b981' : '#ef4444';
                html += `<div style="margin-top:12px;padding:12px 14px;background:${boxBg};border:1px solid ${boxBorder};border-radius:12px;font-size:13px;">
                    <strong>Credits:</strong> ${d.credits} ben\u00f6tigt \u00b7 ${d.balance} vorhanden
                    ${!sufficient ? '<br><span style="color:#ef4444;font-weight:600">Nicht genug Credits!</span>' : ''}
                </div>`;
            }

            if (d.mockup_preview) {
                html += `<div style="margin-top:16px;text-align:center;padding:20px;background:linear-gradient(135deg,#f8fafc,#f1f5f9);border-radius:16px;border:1px solid #e2e8f0;">
                    <img src="${d.mockup_preview}" alt="3D Produktbox" style="max-width:260px;margin:0 auto;border-radius:12px;box-shadow:0 8px 30px rgba(0,0,0,.15);display:block">
                    <div style="margin-top:8px;font-size:12px;color:#64748b">KI-generiertes 3D Mockup</div>
                </div>`;
            }

            this._msg('ai', html); this._renderButtons(d);

            if (d.open_credits_page) {
                setTimeout(() => { if (typeof Router !== 'undefined') Router.navigate('/admin/credits'); }, 500);
            }
            if (d.trigger_create) this._createPage();
        } catch (e) { this._typing(false); this._msg('ai', '\u274C ' + e.message);
        } finally { this.isLoading = false; if (sb) sb.disabled = false; document.getElementById('lpw-input')?.focus(); }
    },

    async _createPage() {
        const token = localStorage.getItem('gl_token');
        document.getElementById('lpw-input-area').style.display = 'none';

        const progId = 'lpw-prog-' + Date.now();
        this._msg('ai', `<div class="cw-progress" id="${progId}">
            <div class="cw-progress-bar"><div class="cw-progress-fill" id="${progId}-fill" style="width:10%"></div></div>
            <div class="cw-progress-text" id="${progId}-text">Sections werden generiert...</div></div>`);

        const steps = [
            [20, 'Sections werden generiert...'],
            [40, 'Elemente werden platziert...'],
            [60, 'Design wird angewendet...'],
            [80, 'Seite wird gespeichert...'],
            [95, 'Editor wird vorbereitet...'],
        ];
        let step = 0;
        const iv = setInterval(() => {
            if (step >= steps.length) return;
            const f = document.getElementById(progId + '-fill');
            const t = document.getElementById(progId + '-text');
            if (f) f.style.width = steps[step][0] + '%';
            if (t) t.textContent = steps[step][1];
            step++;
        }, 800);

        try {
            const resp = await fetch('/api/v1/admin/landing-wizard/create', { method: 'POST',
                headers: { 'Content-Type': 'application/json', 'Authorization': 'Bearer ' + token },
                body: JSON.stringify({ state: this.state }) });
            const json = await resp.json(); clearInterval(iv);
            const f = document.getElementById(progId + '-fill');
            const t = document.getElementById(progId + '-text');
            if (f) f.style.width = '100%';
            if (t) t.textContent = 'Fertig!';

            if (!json.success) {
                if (json.message && json.message.includes('Credits')) {
                    this._msg('ai', `<div style="padding:16px;background:rgba(239,68,68,.08);border:1px solid #ef4444;border-radius:12px;">
                        <strong>${json.message}</strong><br><br>
                        <span style="font-size:13px">Bitte lade Credits auf und versuche es erneut.</span></div>`);
                    const w = document.getElementById('lpw-buttons'); if (w) { w.innerHTML = '';
                        const b = document.createElement('button'); b.className = 'cw-btn cw-btn-primary'; b.textContent = 'Credits aufladen';
                        b.onclick = () => { if (typeof Router !== 'undefined') Router.navigate('/admin/credits'); }; w.appendChild(b); }
                    document.getElementById('lpw-input-area').style.display = ''; return;
                }
                throw new Error(json.message || 'Fehler');
            }

            const d = json.data;

            setTimeout(() => {
                let html = `<div style="text-align:center"><div style="font-size:48px;margin-bottom:8px">\uD83C\uDF89</div>
                    <strong>Deine Seite ist bereit!</strong><br>
                    <span style="font-size:14px;color:#64748b">Du wirst jetzt zum Editor weitergeleitet, wo du alles anpassen kannst.</span></div>`;
                html += `<div style="text-align:center;margin-top:12px;padding:10px 14px;background:rgba(16,185,129,.08);border-radius:10px;font-size:13px;">
                    ${d.credits_used} Credits verbraucht`;
                if (d.balance_after !== undefined) html += ` \u00b7 Guthaben: ${d.balance_after} Credits`;
                html += `</div>`;
                this._msg('ai', html);

                // Navigate to Page Builder after short delay
                if (d.open_builder && d.page_id) {
                    setTimeout(() => {
                        this.close();
                        if (typeof Router !== 'undefined') Router.navigate('/admin/page-builder/' + d.page_id);
                    }, 1500);
                } else {
                    // Fallback: show buttons
                    const w = document.getElementById('lpw-buttons'); if (w) { w.innerHTML = '';
                        if (d.page_id) {
                            const b1 = document.createElement('button'); b1.className = 'cw-btn cw-btn-primary'; b1.textContent = 'Im Editor bearbeiten';
                            b1.onclick = () => { this.close(); Router.navigate('/admin/page-builder/' + d.page_id); }; w.appendChild(b1);
                        }
                        const b2 = document.createElement('button'); b2.className = 'cw-btn'; b2.textContent = 'Zu Landing Pages';
                        b2.onclick = () => { this.close(); Router.navigate('/admin/landing-pages'); }; w.appendChild(b2);
                    }
                }
            }, 600);
        } catch (e) { clearInterval(iv); this._msg('ai', '\u274C ' + e.message); }
        document.getElementById('lpw-input-area').style.display = '';
    }
};
