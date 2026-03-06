/**
 * glulando.de — Admin Course Wizard v1.0
 * Interaktiver KI-Chat-Wizard fuer Kurs-Erstellung
 * Ersetzt das statische Modal mit einem Chat-Flow
 */

window.CourseWizard = {
    state: {},
    phase: 'topic',
    messages: [],
    isLoading: false,
    progressInterval: null,

    open() {
        this.state = {};
        this.phase = 'topic';
        this.messages = [];
        this._renderOverlay();
        this._sendToBackend('', null);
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
                    <input type="text" id="cw-input" placeholder="Schreib deine Antwort..." autocomplete="off">
                    <button id="cw-send" onclick="CourseWizard._onSend()">
                        <svg width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M22 2L11 13M22 2l-7 20-4-9-9-4 20-7z"/></svg>
                    </button>
                </div>
            </div>
        </div>`;
        document.body.appendChild(o);
        requestAnimationFrame(() => o.classList.add('cw-visible'));
        document.getElementById('cw-input').addEventListener('keydown', e => { if (e.key === 'Enter' && !e.shiftKey) { e.preventDefault(); this._onSend(); }});
    },

    close() {
        const o = document.getElementById('cw-overlay');
        if (o) { o.classList.remove('cw-visible'); setTimeout(() => o.remove(), 300); }
        if (this.progressInterval) clearInterval(this.progressInterval);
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
            input.placeholder = 'Schreib deine Antwort...';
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

            if (d.auto_action) {
                setTimeout(() => this._sendToBackend('', d.auto_action), 500);
                return;
            }

            if (d.trigger_pipeline) {
                this._startPipeline();
                return;
            }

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

            if (json.success && json.data?.job_id) {
                this._pollProgress(json.data.job_id);
            } else if (json.success) {
                this._onPipelineDone(json.data);
            } else {
                this._addMessage('ai', '❌ ' + (json.message || 'Pipeline-Fehler'));
                document.getElementById('cw-input-area').style.display = '';
            }
        } catch (e) {
            this._addMessage('ai', '❌ Netzwerkfehler: ' + e.message);
            document.getElementById('cw-input-area').style.display = '';
        }
    },

    _pollProgress(jobId) {
        const token = localStorage.getItem('gl_token');
        this.progressInterval = setInterval(async () => {
            try {
                const r = await fetch(`/api/v1/admin/generate/course-progress/${jobId}`, {
                    headers: { 'Authorization': 'Bearer ' + token }
                });
                const j = await r.json();
                if (!j.success) return;
                const d = j.data;
                const fill = document.getElementById('cw-prog-fill');
                const text = document.getElementById('cw-prog-text');
                if (fill) fill.style.width = d.percent + '%';
                if (text) text.textContent = this._stepLabel(d.step) + ` (${d.percent}%)`;
                if (d.status === 'completed') { clearInterval(this.progressInterval); this._onPipelineDone(d); }
                if (d.status === 'failed') { clearInterval(this.progressInterval); this._addMessage('ai', '❌ ' + (d.error || 'Fehler')); }
            } catch(e) { /* retry */ }
        }, 3000);
    },

    _stepLabel(step) {
        if (!step) return 'Verarbeite...';
        if (step.startsWith('structure')) return '📝 Erstelle Kursstruktur & Skripte...';
        if (step.startsWith('tts_')) return '🎤 Generiere Voice-Over...';
        if (step.startsWith('image_')) return '🖼️ Erstelle Bilder...';
        if (step.startsWith('render_')) return '🎬 Rendere Video...';
        if (step.startsWith('upload_')) return '☁️ Upload zu Bunny.net...';
        if (step === 'db_save') return '💾 Speichere Kurs...';
        if (step === 'done') return '✅ Fertig!';
        return step;
    },

    _onPipelineDone(data) {
        this._addMessage('ai', `
            <div style="text-align:center">
                <div style="font-size:48px;margin-bottom:8px">🎉</div>
                <strong>Dein Videokurs ist fertig!</strong><br>
                <span style="opacity:.7">${data?.chapters_created || '?'} Kapitel erstellt</span>
            </div>`);

        const wrap = document.getElementById('cw-buttons');
        if (wrap) {
            wrap.innerHTML = '';
            const btn = document.createElement('button');
            btn.className = 'cw-btn cw-btn-primary';
            btn.textContent = '📚 Zu meinen Kursen';
            btn.onclick = () => { this.close(); if (typeof loadPage === 'function') loadPage('courses'); };
            wrap.appendChild(btn);
        }
        document.getElementById('cw-input-area').style.display = '';
    }
};

/* ── Button-Patch: KI-Wizard-Button auf Kurs-Seite ── */
(function() {
    const orig = window.PageAdminCourses;
    if (!orig) return;
    window.PageAdminCourses = async function(p, el) {
        await orig(p, el);
        const addBtn = document.getElementById('add-course-btn');
        if (!addBtn || document.getElementById('ai-course-wizard-btn')) return;
        const wb = document.createElement('button');
        wb.id = 'ai-course-wizard-btn';
        wb.className = 'btn';
        wb.style.cssText = 'background:linear-gradient(135deg,#10b981,#3b82f6);color:#fff;border:none;font-weight:600;margin-right:8px;';
        wb.innerHTML = '🎬 KI-Kurs erstellen';
        wb.onclick = () => CourseWizard.open();
        addBtn.parentNode.insertBefore(wb, addBtn);
    };
    if (window.Router?.add) Router.add('/admin/courses', window.PageAdminCourses, { auth: true, admin: true });
})();
