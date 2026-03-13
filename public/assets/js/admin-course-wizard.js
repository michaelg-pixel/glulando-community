/**
 * glulando.de — Admin Course Wizard v3.0
 * v3.0: + Sales-Phasen (Preis, Salespage, Dankeseite) + Landing Page Erstellung
 * v2.0: Spracheingabe via Web Speech API
 */

window.CourseWizard = {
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
        this._sendToBackend('', null);
    },

    _initSpeech() {
        const SR = window.SpeechRecognition || window.webkitSpeechRecognition;
        if (!SR) { document.getElementById('cw-mic')?.remove(); return; }
        const rec = new SR();
        rec.lang = 'de-DE';
        rec.continuous = false;
        rec.interimResults = true;
        this._recognition = rec;

        rec.onresult = (e) => {
            const input = document.getElementById('cw-input');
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
            const input = document.getElementById('cw-input');
            if (input) input.placeholder = 'Schreib oder sprich deine Antwort...';
            if (input?.value?.trim()) this._onSend();
        };
        rec.onerror = (e) => {
            this._isListening = false;
            this._updateMicUI();
            if (e.error === 'not-allowed') Toast.error('Mikrofon-Zugriff verweigert.');
        };
    },

    _toggleMic() {
        if (!this._recognition) return;
        if (this._isListening) {
            this._recognition.stop();
        } else {
            this._isListening = true;
            this._updateMicUI();
            document.getElementById('cw-input').placeholder = '🎤 Ich hoere zu...';
            this._recognition.start();
        }
    },

    _updateMicUI() {
        const btn = document.getElementById('cw-mic');
        if (!btn) return;
        btn.classList.toggle('ww-mic-active', this._isListening);
        btn.innerHTML = this._isListening
            ? '<svg width="18" height="18" fill="currentColor" viewBox="0 0 24 24"><rect x="9" y="2" width="6" height="12" rx="3"/><path d="M5 10a7 7 0 0014 0" fill="none" stroke="currentColor" stroke-width="2"/><line x1="12" y1="19" x2="12" y2="23" stroke="currentColor" stroke-width="2"/></svg>'
            : '<svg width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><rect x="9" y="2" width="6" height="12" rx="3"/><path d="M5 10a7 7 0 0014 0"/><line x1="12" y1="19" x2="12" y2="23"/></svg>';
    },

    _renderOverlay() {
        document.getElementById('cw-overlay')?.remove();
        const o = document.createElement('div');
        o.id = 'cw-overlay';
        o.innerHTML = `
        <div class="cw-panel">
            <div class="cw-header">
                <div class="cw-header-left"><span class="cw-icon">🎬</span><span>KI Kurs-Creator</span></div>
                <button class="cw-close" onclick="CourseWizard.close()">&times;</button>
            </div>
            <div class="cw-chat" id="cw-chat"></div>
            <div class="cw-input-area" id="cw-input-area">
                <div class="cw-buttons" id="cw-buttons"></div>
                <div class="cw-input-row">
                    <input type="text" id="cw-input" placeholder="Schreib oder sprich deine Antwort..." autocomplete="off">
                    <button id="cw-mic" class="ww-mic-btn" onclick="CourseWizard._toggleMic()" title="Spracheingabe">
                        <svg width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><rect x="9" y="2" width="6" height="12" rx="3"/><path d="M5 10a7 7 0 0014 0"/><line x1="12" y1="19" x2="12" y2="23"/></svg>
                    </button>
                    <button id="cw-send" onclick="CourseWizard._onSend()">
                        <svg width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M22 2L11 13M22 2l-7 20-4-9-9-4 20-7z"/></svg>
                    </button>
                </div>
            </div>
        </div>`;
        document.body.appendChild(o);
        requestAnimationFrame(() => o.classList.add('cw-visible'));
        document.getElementById('cw-input').addEventListener('keydown', e => {
            if (e.key === 'Enter' && !e.shiftKey) { e.preventDefault(); this._onSend(); }
        });
    },

    close() {
        if (this._recognition && this._isListening) this._recognition.stop();
        const o = document.getElementById('cw-overlay');
        if (o) { o.classList.remove('cw-visible'); setTimeout(() => o.remove(), 300); }
    },

    _addMessage(role, html) {
        const chat = document.getElementById('cw-chat');
        if (!chat) return;
        const m = document.createElement('div');
        m.className = 'cw-msg cw-msg-' + role;
        m.innerHTML = `<div class="cw-bubble cw-bubble-${role}">${html}</div>`;
        chat.appendChild(m);
        requestAnimationFrame(() => { m.classList.add('cw-msg-visible'); chat.scrollTop = chat.scrollHeight; });
    },

    _addTyping() {
        const chat = document.getElementById('cw-chat');
        if (!chat) return;
        const t = document.createElement('div');
        t.id = 'cw-typing';
        t.className = 'cw-msg cw-msg-ai cw-msg-visible';
        t.innerHTML = '<div class="cw-bubble cw-bubble-ai"><span class="cw-dots"><i></i><i></i><i></i></span></div>';
        chat.appendChild(t);
        chat.scrollTop = chat.scrollHeight;
    },

    _removeTyping() { document.getElementById('cw-typing')?.remove(); },

    _renderButtons(data) {
        const wrap = document.getElementById('cw-buttons');
        if (!wrap) return;
        wrap.innerHTML = '';
        if (data.buttons?.length) {
            data.buttons.forEach(b => {
                const btn = document.createElement('button');
                btn.className = 'cw-btn' + (b.primary ? ' cw-btn-primary' : '');
                btn.textContent = b.label;
                btn.onclick = () => this._sendToBackend('', b.action);
                wrap.appendChild(btn);
            });
        }
        if (data.options?.length) {
            data.options.forEach(opt => {
                const btn = document.createElement('button');
                btn.className = 'cw-btn cw-btn-option';
                btn.textContent = opt;
                btn.onclick = () => { this._addMessage('user', opt); this._sendToBackend('', 'select:' + opt); };
                wrap.appendChild(btn);
            });
        }
    },

    _renderOutline(outline) {
        if (!outline?.length) return '';
        return '<div class="cw-outline">' + outline.map((ch, i) =>
            `<div class="cw-outline-item" onclick="CourseWizard._editChapter(${i})">
                <span class="cw-outline-num">${i + 1}</span>
                <div class="cw-outline-content">
                    <div class="cw-outline-title">${ch.title}</div>
                    <div class="cw-outline-desc">${ch.description || ''}</div>
                </div>
                <span class="cw-outline-edit">✏️</span>
            </div>`
        ).join('') + '</div>';
    },

    _editChapter(idx) {
        const input = document.getElementById('cw-input');
        if (!input) return;
        input.placeholder = `Neuer Titel fuer Kapitel ${idx + 1}...`;
        input.focus();
        input.dataset.editIdx = idx;
    },

    _onSend() {
        const input = document.getElementById('cw-input');
        const msg = input?.value?.trim();
        if (!msg || this.isLoading) return;
        input.value = '';
        const editIdx = input.dataset.editIdx;
        if (editIdx !== undefined) {
            this._addMessage('user', msg);
            delete input.dataset.editIdx;
            input.placeholder = 'Schreib oder sprich deine Antwort...';
            this._sendToBackend(msg, 'edit_chapter:' + editIdx);
            return;
        }
        this._addMessage('user', msg);
        this._sendToBackend(msg, null);
    },

    async _sendToBackend(message, action) {
        this.isLoading = true;
        document.getElementById('cw-buttons').innerHTML = '';
        this._addTyping();
        const sendBtn = document.getElementById('cw-send');
        if (sendBtn) sendBtn.disabled = true;
        try {
            const token = localStorage.getItem('gl_token');
            const resp = await fetch('/api/v1/admin/course-wizard/chat', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'Authorization': 'Bearer ' + token },
                body: JSON.stringify({ message, action, phase: this.phase, state: this.state })
            });
            const json = await resp.json();
            if (!json.success) throw new Error(json.message || 'Fehler');
            const d = json.data;
            this.phase = d.phase || this.phase;
            this.state = d.state || this.state;
            this._removeTyping();
            let replyHtml = (d.reply || '').replace(/\*\*(.*?)\*\*/g, '<strong>$1</strong>').replace(/\n/g, '<br>');
            if (d.outline) replyHtml += this._renderOutline(d.outline);
            this._addMessage('ai', replyHtml);
            this._renderButtons(d);
            if (d.auto_action) { setTimeout(() => this._sendToBackend('', d.auto_action), 500); return; }
            if (d.trigger_pipeline) { this._startPipeline(); return; }
        } catch (e) {
            this._removeTyping();
            this._addMessage('ai', '❌ ' + e.message);
        } finally {
            this.isLoading = false;
            if (sendBtn) sendBtn.disabled = false;
            document.getElementById('cw-input')?.focus();
        }
    },

    async _startPipeline() {
        const token = localStorage.getItem('gl_token');
        document.getElementById('cw-input-area').style.display = 'none';
        this._addMessage('ai', `
            <div class="cw-progress">
                <div class="cw-progress-bar"><div id="cw-prog-fill" class="cw-progress-fill"></div></div>
                <div id="cw-prog-text" class="cw-progress-text">Starte Pipeline...</div>
            </div>`);
        try {
            const resp = await fetch('/api/v1/admin/course-wizard/start', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'Authorization': 'Bearer ' + token },
                body: JSON.stringify({ state: this.state })
            });
            const json = await resp.json();
            if (json.success && json.data?.job_id) { this._pollProgress(json.data.job_id); }
            else if (json.success) { this._onPipelineDone(json.data); }
            else { this._addMessage('ai', '❌ ' + (json.message || 'Pipeline-Fehler')); document.getElementById('cw-input-area').style.display = ''; }
        } catch (e) {
            this._addMessage('ai', '❌ Netzwerkfehler: ' + e.message);
            document.getElementById('cw-input-area').style.display = '';
        }
    },

    _pollProgress(jobId) {
        const token = localStorage.getItem('gl_token');
        this.progressInterval = setInterval(async () => {
            try {
                const r = await fetch(`/api/v1/admin/generate/course-progress/${jobId}`, { headers: { 'Authorization': 'Bearer ' + token } });
                const j = await r.json();
                if (!j.success) return;
                const d = j.data;
                const fill = document.getElementById('cw-prog-fill');
                const text = document.getElementById('cw-prog-text');
                if (fill) fill.style.width = d.percent + '%';
                if (text) text.textContent = this._stepLabel(d.step) + ` (${d.percent}%)`;
                if (d.status === 'completed') { clearInterval(this.progressInterval); this._onPipelineDone(d); }
                if (d.status === 'failed') { clearInterval(this.progressInterval); this._addMessage('ai', '❌ ' + (d.error || 'Fehler')); }
            } catch(e) {}
        }, 3000);
    },

    _stepLabel(step) {
        if (!step) return 'Verarbeite...';
        if (step.startsWith('structure')) return '📝 Kursstruktur & Skripte...';
        if (step.startsWith('tts_')) return '🎤 Voice-Over...';
        if (step.startsWith('image_')) return '🖼️ Bilder...';
        if (step.startsWith('render_')) return '🎬 Video rendern...';
        if (step.startsWith('upload_')) return '☁️ Upload...';
        if (step === 'db_save') return '💾 Speichern...';
        if (step === 'sales_pages') return '📄 Verkaufsseite erstellen...';
        if (step === 'done') return '✅ Fertig!';
        return step;
    },

    async _onPipelineDone(data) {
        const courseId = data?.course_id;

        // Salespage + Dankeseite erstellen wenn state sales_content hat
        let salesResult = null;
        if (this.state.sales_content && courseId) {
            try {
                const token = localStorage.getItem('gl_token');
                const r = await fetch('/api/v1/admin/course-wizard/create-pages', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'Authorization': 'Bearer ' + token },
                    body: JSON.stringify({ state: this.state, course_id: courseId })
                });
                const j = await r.json();
                if (j.success) salesResult = j.data;
            } catch (e) { console.error('Sales pages error:', e); }
        }

        let doneHtml = `
            <div style="text-align:center">
                <div style="font-size:48px;margin-bottom:8px">🎉</div>
                <strong>Dein Videokurs ist fertig!</strong><br>
                <span style="opacity:.7">${data?.chapters_created || '?'} Kapitel erstellt</span>`;
        if (salesResult?.salespage_id) {
            doneHtml += `<br><br><span style="font-size:13px;opacity:.8">📄 Verkaufsseite + Dankeseite erstellt!</span>`;
        }
        doneHtml += '</div>';
        this._addMessage('ai', doneHtml);

        const wrap = document.getElementById('cw-buttons');
        if (wrap) {
            wrap.innerHTML = '';
            const btnCourse = document.createElement('button');
            btnCourse.className = 'cw-btn cw-btn-primary';
            btnCourse.textContent = '📚 Zu meinen Kursen';
            btnCourse.onclick = () => { this.close(); Router.navigate('/admin/courses'); };
            wrap.appendChild(btnCourse);

            if (salesResult?.salespage_id) {
                const btnSales = document.createElement('button');
                btnSales.className = 'cw-btn';
                btnSales.textContent = '📄 Verkaufsseite bearbeiten';
                btnSales.onclick = () => { this.close(); Router.navigate('/admin/page-builder/' + salesResult.salespage_id); };
                wrap.appendChild(btnSales);

                const btnPages = document.createElement('button');
                btnPages.className = 'cw-btn';
                btnPages.textContent = '📋 Alle Landing Pages';
                btnPages.onclick = () => { this.close(); Router.navigate('/admin/landing-pages'); };
                wrap.appendChild(btnPages);
            }
        }
        document.getElementById('cw-input-area').style.display = '';
    }
};
