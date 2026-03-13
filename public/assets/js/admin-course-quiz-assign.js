/**
 * admin-course-quiz-assign.js v1.0
 * Erweitert den Kurs-Editor um Quiz-Zuweisung pro Modul/Lektion
 * Laedt nach admin-course-editor-v2.js
 */

window.CourseQuizAssign = {

    quizzes: [],
    courseId: null,

    /** Quizzes fuer einen Kurs laden */
    async loadQuizzes(courseId) {
        if (!courseId) { this.quizzes = []; return; }
        this.courseId = courseId;
        try {
            const data = await API.get(`/admin/quizzes?course_id=${courseId}`);
            this.quizzes = data?.quizzes || [];
        } catch(e) { this.quizzes = []; }
    },

    /** Quiz-Sektion rendern (wird unter Module-Liste eingefuegt) */
    renderSection(courseId) {
        const q = this.quizzes;
        const statusBadge = s => s === 'published'
            ? '<span class="badge badge-success" style="font-size:11px;">✅ Live</span>'
            : '<span class="badge badge-neutral" style="font-size:11px;">📝 Entwurf</span>';
        const typeBadge = g => g === 'ai'
            ? '<span class="badge badge-info" style="font-size:11px;">🤖 KI</span>'
            : g === 'mixed' ? '<span class="badge badge-warning" style="font-size:11px;">🔄</span>'
            : '<span class="badge badge-neutral" style="font-size:11px;">✏️</span>';

        return `
        <div style="margin-top:20px;padding-top:16px;border-top:2px solid var(--border);">
            <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:12px;">
                <div style="display:flex;align-items:center;gap:8px;">
                    <span style="font-size:18px;">🧩</span>
                    <span style="font-weight:700;font-size:15px;color:var(--text);">Kurs-Quizzes</span>
                    <span class="badge badge-neutral">${q.length}</span>
                </div>
                <div style="display:flex;gap:8px;">
                    <button class="btn btn-secondary btn-sm" id="cqa-link-existing">📎 Vorhandenes</button>
                    <button class="btn btn-primary btn-sm" id="cqa-create-new" style="background:linear-gradient(135deg,#8b5cf6,#3b82f6);border:none;">
                        ${icon('plus')} Neues Quiz
                    </button>
                </div>
            </div>
            ${q.length ? q.map(quiz => `
                <div class="card mb-2" style="border-left:3px solid ${quiz.is_gate ? '#f59e0b' : '#8b5cf6'};">
                    <div style="padding:10px 14px;display:flex;align-items:center;gap:10px;flex-wrap:wrap;">
                        <div style="flex:1;min-width:0;">
                            <div style="font-weight:600;font-size:14px;color:var(--text);">${H.esc(quiz.title)}</div>
                            <div style="font-size:12px;color:var(--text-secondary);margin-top:2px;">
                                ${quiz.question_count || 0} Fragen · ${quiz.pass_percentage || 70}% Bestehensgrenze
                                ${quiz.is_gate ? ' · 🔒 Gate' : ''}
                            </div>
                        </div>
                        <div style="display:flex;gap:6px;align-items:center;">
                            ${statusBadge(quiz.status)}
                            ${typeBadge(quiz.generated_by)}
                            <button class="btn btn-ghost btn-sm cqa-edit" data-qid="${quiz.id}" title="Bearbeiten">✏️</button>
                            <button class="btn btn-ghost btn-sm cqa-unlink" data-qid="${quiz.id}" title="Entfernen" style="color:var(--danger);">✕</button>
                        </div>
                    </div>
                </div>
            `).join('') : `
                <div style="text-align:center;padding:24px 16px;background:var(--bg-input);border-radius:10px;border:2px dashed var(--border);">
                    <div style="font-size:28px;margin-bottom:8px;">🧩</div>
                    <div style="font-size:14px;color:var(--text-secondary);">Noch keine Quizzes zugewiesen</div>
                    <div style="font-size:12px;color:var(--text-secondary);margin-top:4px;">Erstelle ein Quiz oder verknuepfe ein vorhandenes.</div>
                </div>
            `}
        </div>`;
    },

    /** Events binden (nach renderSection) */
    bindEvents(container, courseId, refreshCb) {
        container.querySelector('#cqa-create-new')?.addEventListener('click', () => {
            this._createQuizForCourse(courseId, refreshCb);
        });
        container.querySelector('#cqa-link-existing')?.addEventListener('click', () => {
            this._linkExistingQuiz(courseId, refreshCb);
        });
        container.querySelectorAll('.cqa-edit').forEach(b => {
            b.addEventListener('click', () => {
                if (typeof openQuizEditor === 'function') {
                    openQuizEditor(b.dataset.qid, async () => {
                        await this.loadQuizzes(courseId);
                        refreshCb();
                    });
                }
            });
        });
        container.querySelectorAll('.cqa-unlink').forEach(b => {
            b.addEventListener('click', async () => {
                if (!confirm('Quiz vom Kurs entfernen? (Quiz wird nicht geloescht)')) return;
                await API.del(`/admin/quizzes/${b.dataset.qid}/unlink/${courseId}`);
                Toast.success('Quiz entfernt');
                await this.loadQuizzes(courseId);
                refreshCb();
            });
        });
    },

    /** Schnell-Erstellung: Quiz direkt fuer diesen Kurs */
    _createQuizForCourse(courseId, refreshCb) {
        const modal = document.createElement('div');
        modal.className = 'modal-overlay';
        modal.style.zIndex = '1010';
        modal.innerHTML = `
        <div class="modal" style="max-width:440px;">
            <div class="modal-header"><h3>🧩 Quiz erstellen</h3><button class="btn btn-ghost btn-sm modal-close">✕</button></div>
            <div class="modal-body">
                <div class="form-group">
                    <label class="form-label">Quiz-Titel *</label>
                    <input class="form-input" id="cqa-new-title" placeholder="z.B. Wissenscheck Modul 1">
                </div>
                <div style="display:grid;grid-template-columns:1fr 1fr;gap:12px;">
                    <div class="form-group">
                        <label class="form-label">Bestehensgrenze</label>
                        <div style="display:flex;align-items:center;gap:4px;">
                            <input class="form-input" type="number" id="cqa-new-pass" value="70" min="0" max="100" style="width:70px;">
                            <span class="text-muted">%</span>
                        </div>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Typ</label>
                        <select class="form-select" id="cqa-new-method">
                            <option value="ai">🤖 KI-generiert</option>
                            <option value="manual">✏️ Manuell</option>
                        </select>
                    </div>
                </div>
                <label style="display:flex;align-items:center;gap:8px;cursor:pointer;font-size:14px;margin-top:4px;">
                    <input type="checkbox" id="cqa-new-gate"> 🔒 Fortschritts-Gate (Pflicht zum Weitermachen)
                </label>
            </div>
            <div class="modal-footer">
                <button class="btn btn-secondary modal-close">Abbrechen</button>
                <button class="btn btn-primary" id="cqa-new-save">Erstellen</button>
            </div>
        </div>`;
        document.body.appendChild(modal);
        const close = () => modal.remove();
        modal.querySelectorAll('.modal-close').forEach(b => b.addEventListener('click', close));
        modal.addEventListener('click', e => { if (e.target === modal) close(); });
        setTimeout(() => document.getElementById('cqa-new-title')?.focus(), 100);

        modal.querySelector('#cqa-new-save').addEventListener('click', async () => {
            const title = document.getElementById('cqa-new-title').value.trim();
            if (!title) { Toast.error('Titel erforderlich'); return; }
            const method = document.getElementById('cqa-new-method').value;
            const res = await API.post('/admin/quizzes', {
                course_id: parseInt(courseId),
                title,
                pass_percentage: parseInt(document.getElementById('cqa-new-pass').value) || 70,
                is_gate: document.getElementById('cqa-new-gate').checked,
            });
            if (res?.id) {
                Toast.success('Quiz erstellt!');
                close();
                await this.loadQuizzes(courseId);
                refreshCb();
                // KI-Modus? Quiz-Editor mit AI-Tab oeffnen
                if (method === 'ai' && typeof openQuizEditor === 'function') {
                    openQuizEditor(res.id, async () => {
                        await this.loadQuizzes(courseId);
                        refreshCb();
                    }, true);
                } else if (typeof openQuizEditor === 'function') {
                    openQuizEditor(res.id, async () => {
                        await this.loadQuizzes(courseId);
                        refreshCb();
                    });
                }
            }
        });
    },

    /** Vorhandenes Quiz verknuepfen */
    async _linkExistingQuiz(courseId, refreshCb) {
        const allData = await API.get('/admin/quizzes');
        const all = (allData?.quizzes || []).filter(q => {
            return !this.quizzes.find(existing => existing.id === q.id);
        });
        if (!all.length) { Toast.info('Keine weiteren Quizzes vorhanden.'); return; }

        const modal = document.createElement('div');
        modal.className = 'modal-overlay';
        modal.style.zIndex = '1010';
        modal.innerHTML = `
        <div class="modal" style="max-width:440px;">
            <div class="modal-header"><h3>📎 Quiz verknuepfen</h3><button class="btn btn-ghost btn-sm modal-close">✕</button></div>
            <div class="modal-body">
                <div class="form-group">
                    <label class="form-label">Quiz waehlen</label>
                    <select class="form-select" id="cqa-link-select">
                        ${all.map(q => `<option value="${q.id}">${H.esc(q.title)} (${q.question_count || 0} Fragen)</option>`).join('')}
                    </select>
                </div>
            </div>
            <div class="modal-footer">
                <button class="btn btn-secondary modal-close">Abbrechen</button>
                <button class="btn btn-primary" id="cqa-link-save">Verknuepfen</button>
            </div>
        </div>`;
        document.body.appendChild(modal);
        const close = () => modal.remove();
        modal.querySelectorAll('.modal-close').forEach(b => b.addEventListener('click', close));
        modal.addEventListener('click', e => { if (e.target === modal) close(); });

        modal.querySelector('#cqa-link-save').addEventListener('click', async () => {
            const qid = document.getElementById('cqa-link-select').value;
            if (!qid) return;
            const res = await API.post(`/admin/quizzes/${qid}/link/${courseId}`);
            if (res) {
                Toast.success('Quiz verknuepft!');
                close();
                await this.loadQuizzes(courseId);
                refreshCb();
            }
        });
    }
};
