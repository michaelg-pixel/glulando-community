/**
 * glulando.de — Admin Quiz Wizard v1.0
 * KI-Chat-Wizard fuer Quiz-Erstellung mit Multi-Kurs-Zuordnung
 * Gleiche UX wie Course/Webinar Wizard + Spracheingabe
 */

window.QuizWizard = {
    state: {},
    phase: 'start',
    isLoading: false,
    _recognition: null,
    _isListening: false,

    open() {
        this.state = {};
        this.phase = 'start';
        this._renderOverlay();
        this._initSpeech();
        this._send('', null);
    },

    _initSpeech() {
        const SR = window.SpeechRecognition || window.webkitSpeechRecognition;
        if (!SR) { document.getElementById('qw-mic')?.remove(); return; }
        const rec = new SR();
        rec.lang = 'de-DE'; rec.continuous = false; rec.interimResults = true;
        this._recognition = rec;
        rec.onresult = (e) => {
            const input = document.getElementById('qw-input');
            if (!input) return;
            let final = '';
            for (let i = e.resultIndex; i < e.results.length; i++) {
                if (e.results[i].isFinal) final += e.results[i][0].transcript;
                else input.placeholder = e.results[i][0].transcript;
            }
            if (final) input.value = (input.value + ' ' + final).trim();
        };
        rec.onend = () => {
            this._isListening = false;
            this._updateMicUI();
            const input = document.getElementById('qw-input');
            if (input) input.placeholder = 'Schreib oder sprich deine Antwort...';
            if (input?.value?.trim()) this._onSend();
        };
        rec.onerror = () => { this._isListening = false; this._updateMicUI(); };
    },

    _toggleMic() {
        if (!this._recognition) return;
        if (this._isListening) { this._recognition.stop(); }
        else { this._isListening = true; this._updateMicUI(); document.getElementById('qw-input').placeholder = '🎤 Ich hoere zu...'; this._recognition.start(); }
    },

    _updateMicUI() {
        const btn = document.getElementById('qw-mic');
        if (!btn) return;
        btn.classList.toggle('ww-mic-active', this._isListening);
    },

    _renderOverlay() {
        document.getElementById('qw-overlay')?.remove();
        const o = document.createElement('div');
        o.id = 'qw-overlay';
        o.innerHTML = `
        <div class="cw-panel">
            <div class="cw-header">
                <div class="cw-header-left"><span class="cw-icon">🧩</span><span>KI Quiz-Creator</span></div>
                <button class="cw-close" onclick="QuizWizard.close()">&times;</button>
            </div>
            <div class="cw-chat" id="qw-chat"></div>
            <div class="cw-input-area" id="qw-input-area">
                <div class="cw-buttons" id="qw-buttons"></div>
                <div id="qw-course-select" class="hidden" style="padding:0 8px 8px;"></div>
                <div class="cw-input-row">
                    <input type="text" id="qw-input" placeholder="Schreib oder sprich deine Antwort..." autocomplete="off">
                    <button id="qw-mic" class="ww-mic-btn" onclick="QuizWizard._toggleMic()" title="Spracheingabe">
                        <svg width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><rect x="9" y="2" width="6" height="12" rx="3"/><path d="M5 10a7 7 0 0014 0"/><line x1="12" y1="19" x2="12" y2="23"/></svg>
                    </button>
                    <button id="qw-send" onclick="QuizWizard._onSend()">
                        <svg width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M22 2L11 13M22 2l-7 20-4-9-9-4 20-7z"/></svg>
                    </button>
                </div>
            </div>
        </div>`;
        document.body.appendChild(o);
        requestAnimationFrame(() => o.classList.add('cw-visible'));
        document.getElementById('qw-input').addEventListener('keydown', e => {
            if (e.key === 'Enter' && !e.shiftKey) { e.preventDefault(); this._onSend(); }
        });
    },

    close() {
        if (this._recognition && this._isListening) this._recognition.stop();
        const o = document.getElementById('qw-overlay');
        if (o) { o.classList.remove('cw-visible'); setTimeout(() => o.remove(), 300); }
    },

    _msg(role, html) {
        const chat = document.getElementById('qw-chat');
        if (!chat) return;
        const m = document.createElement('div');
        m.className = 'cw-msg cw-msg-' + role;
        m.innerHTML = `<div class="cw-bubble cw-bubble-${role}">${html}</div>`;
        chat.appendChild(m);
        requestAnimationFrame(() => { m.classList.add('cw-msg-visible'); chat.scrollTop = chat.scrollHeight; });
    },

    _typing(show) {
        if (!show) { document.getElementById('qw-typing')?.remove(); return; }
        const chat = document.getElementById('qw-chat');
        if (!chat) return;
        const t = document.createElement('div');
        t.id = 'qw-typing'; t.className = 'cw-msg cw-msg-ai cw-msg-visible';
        t.innerHTML = '<div class="cw-bubble cw-bubble-ai"><span class="cw-dots"><i></i><i></i><i></i></span></div>';
        chat.appendChild(t); chat.scrollTop = chat.scrollHeight;
    },

    _renderButtons(data) {
        const wrap = document.getElementById('qw-buttons');
        if (!wrap) return;
        wrap.innerHTML = '';
        (data.buttons || []).forEach(b => {
            const btn = document.createElement('button');
            btn.className = 'cw-btn' + (b.primary ? ' cw-btn-primary' : '');
            btn.textContent = b.label;
            btn.onclick = () => this._send('', b.action);
            wrap.appendChild(btn);
        });
        (data.options || []).forEach(opt => {
            const btn = document.createElement('button');
            btn.className = 'cw-btn cw-btn-option';
            btn.textContent = opt;
            btn.onclick = () => { this._msg('user', opt); this._send('', 'select:' + opt); };
            wrap.appendChild(btn);
        });
    },

    _renderCourseSelect(courses) {
        const area = document.getElementById('qw-course-select');
        if (!area || !courses?.length) { area?.classList.add('hidden'); return; }
        area.classList.remove('hidden');
        area.innerHTML = `<div style="font-size:13px;color:var(--text-muted);margin-bottom:6px;">Kurse waehlen (Mehrfachauswahl):</div>
            ${courses.map(c => `<label style="display:flex;align-items:center;gap:8px;padding:6px 8px;border-radius:6px;cursor:pointer;font-size:14px;background:var(--bg-secondary);margin-bottom:4px;">
                <input type="checkbox" class="qw-course-cb" value="${c.id}"> ${H.esc(c.title)}
            </label>`).join('')}
            <button class="cw-btn cw-btn-primary" style="margin-top:8px;width:100%;" id="qw-courses-confirm">✅ Kurse zuordnen</button>`;
        area.querySelector('#qw-courses-confirm').addEventListener('click', () => {
            const selected = [...area.querySelectorAll('.qw-course-cb:checked')].map(c => parseInt(c.value));
            if (!selected.length) { Toast.error('Bitte mindestens einen Kurs waehlen'); return; }
            this.state.selected_courses = selected;
            area.classList.add('hidden');
            area.innerHTML = '';
            const names = courses.filter(c => selected.includes(c.id)).map(c => c.title).join(', ');
            this._msg('user', names);
            this._send('', 'courses_selected');
        });
    },

    _renderGeneratedQuestions(questions) {
        if (!questions?.length) return;
        const tl = { single_choice: '🔘', multiple_choice: '☑️', true_false: '✓✗' };
        let html = `<div style="margin-top:12px;font-size:13px;">`;
        questions.forEach((q, i) => {
            html += `<div style="background:var(--bg-secondary);border-radius:8px;padding:10px 12px;margin-bottom:6px;border-left:3px solid var(--primary);">
                <div style="font-size:12px;color:var(--text-muted);margin-bottom:4px;">${tl[q.type] || '❓'} Frage ${i+1}</div>
                <div style="font-weight:600;margin-bottom:6px;">${H.esc(q.question_text)}</div>
                ${(q.answers || []).map(a => `<div style="font-size:13px;padding:2px 0;">${a.is_correct ? '✅' : '⬜'} ${H.esc(a.text)}</div>`).join('')}
                ${q.explanation ? `<div style="font-size:12px;color:var(--text-muted);font-style:italic;margin-top:4px;">💡 ${H.esc(q.explanation)}</div>` : ''}
            </div>`;
        });
        html += `</div>`;
        this._msg('ai', html);
    },

    _onSend() {
        const input = document.getElementById('qw-input');
        const msg = input?.value?.trim();
        if (!msg || this.isLoading) return;
        input.value = '';
        this._msg('user', msg);
        this._send(msg, null);
    },

    async _send(message, action) {
        this.isLoading = true;
        document.getElementById('qw-buttons').innerHTML = '';
        document.getElementById('qw-course-select')?.classList.add('hidden');
        this._typing(true);
        const sendBtn = document.getElementById('qw-send');
        if (sendBtn) sendBtn.disabled = true;

        try {
            const token = localStorage.getItem('gl_token');
            const body = { message, action, phase: this.phase, state: this.state };
            if (action === 'courses_selected') body.selected_courses = this.state.selected_courses;

            const resp = await fetch('/api/v1/admin/quiz-wizard/chat', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'Authorization': 'Bearer ' + token },
                body: JSON.stringify(body)
            });
            const json = await resp.json();
            if (!json.success) throw new Error(json.message || 'Fehler');

            const d = json.data;
            this.phase = d.phase || this.phase;
            this.state = d.state || this.state;
            this._typing(false);

            if (d.navigate) { this.close(); Router.navigate(d.navigate); return; }

            let html = (d.reply || '').replace(/\*\*(.*?)\*\*/g, '<strong>$1</strong>').replace(/\n/g, '<br>');
            this._msg('ai', html);
            this._renderButtons(d);

            if (d.course_select) this._renderCourseSelect(d.course_select);
            if (d.generated_questions) this._renderGeneratedQuestions(d.generated_questions);

            if (d.trigger_create) { this._createQuiz(); return; }
        } catch (e) {
            this._typing(false);
            this._msg('ai', '❌ ' + e.message);
        } finally {
            this.isLoading = false;
            if (sendBtn) sendBtn.disabled = false;
            document.getElementById('qw-input')?.focus();
        }
    },

    async _createQuiz() {
        const token = localStorage.getItem('gl_token');
        document.getElementById('qw-input-area').style.display = 'none';
        this._msg('ai', '<div class="cw-progress"><div class="cw-progress-bar"><div class="cw-progress-fill" style="width:60%"></div></div><div class="cw-progress-text">Quiz wird erstellt...</div></div>');

        try {
            const resp = await fetch('/api/v1/admin/quiz-wizard/create', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'Authorization': 'Bearer ' + token },
                body: JSON.stringify({ state: this.state })
            });
            const json = await resp.json();
            if (!json.success) throw new Error(json.message || 'Fehler');

            const qCount = json.data?.questions_imported || 0;
            this._msg('ai', `<div style="text-align:center"><div style="font-size:48px;margin-bottom:8px">🎉</div><strong>Dein Quiz ist fertig!</strong><br><span style="opacity:.7">${qCount} Fragen erstellt</span></div>`);

            const wrap = document.getElementById('qw-buttons');
            if (wrap) {
                wrap.innerHTML = '';
                const btn = document.createElement('button');
                btn.className = 'cw-btn cw-btn-primary';
                btn.textContent = '🧩 Zu meinen Quizzen';
                btn.onclick = () => { this.close(); Router.navigate('/admin/quizzes'); };
                wrap.appendChild(btn);
            }
        } catch (e) {
            this._msg('ai', '❌ ' + e.message);
        }
        document.getElementById('qw-input-area').style.display = '';
    }
};
