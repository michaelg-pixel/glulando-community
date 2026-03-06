/**
 * glulando SPA — Admin Quiz-Management v1.1
 * v1.1: Action-Cards (KI/manuell) im Header
 */

// ═══════════════════════════════════════════════════
// ADMIN: QUIZZE VERWALTEN
// ═══════════════════════════════════════════════════
async function PageAdminQuizzes(_, el) {
    Layout.setTitle('Quiz-Verwaltung');
    el.innerHTML = `
    <div class="flex justify-between items-center mb-4" style="flex-wrap:wrap;gap:12px;">
        <h1 class="page-title" style="margin:0">🧩 Quiz-Verwaltung</h1>
        <div style="display:flex;gap:12px;">
            <button id="qz-btn-ki" class="course-create-card course-create-card--green">
                <span class="course-create-card__icon">🤖</span>
                <span class="course-create-card__label">Quiz erstellen<br><strong>mit KI</strong></span>
            </button>
            <button id="qz-btn-manual" class="course-create-card course-create-card--blue">
                <span class="course-create-card__icon">✏️</span>
                <span class="course-create-card__label">Quiz erstellen<br><strong>ohne KI</strong></span>
            </button>
        </div>
    </div>
    <div id="quiz-filter" class="mb-4">
        <select class="form-select" id="quiz-course-filter" style="width:auto;max-width:300px;">
            <option value="">Alle Kurse</option>
        </select>
    </div>
    <div id="admin-quizzes"><div class="skeleton" style="height:300px"></div></div>`;

    const coursesData = await API.get('/admin/courses');
    const courses = coursesData?.courses || [];
    const filterSel = document.getElementById('quiz-course-filter');
    courses.forEach(c => { filterSel.innerHTML += `<option value="${c.id}">${H.esc(c.title)}</option>`; });

    async function loadQuizzes() {
        const courseId = document.getElementById('quiz-course-filter')?.value;
        const url = courseId ? `/admin/quizzes?course_id=${courseId}` : '/admin/quizzes';
        const data = await API.get(url);
        const area = document.getElementById('admin-quizzes');
        const quizzes = data?.quizzes || [];
        if (!quizzes.length) { area.innerHTML = `<div class="empty-state"><div class="icon">🧩</div><h3>Noch keine Quizze</h3><p class="text-muted">Erstelle dein erstes Quiz fuer einen Videokurs.</p></div>`; return; }
        area.innerHTML = quizzes.map(q => `
            <div class="card mb-3" style="border-left:3px solid ${q.status === 'published' ? 'var(--success)' : 'var(--border)'};">
                <div class="card-body"><div class="flex justify-between items-center">
                    <div style="flex:1;min-width:0;">
                        <div class="font-semibold" style="font-size:16px;">${H.esc(q.title)}</div>
                        <div class="text-sm text-muted mb-2">${q.course_title ? H.esc(q.course_title) + ' — ' : ''}${q.video_id ? 'Kapitel: ' + H.esc(q.video_id) : 'Gesamt-Quiz'}</div>
                        <div class="flex gap-2 flex-wrap">
                            <span class="badge badge-${q.status === 'published' ? 'success' : 'neutral'}">${q.status === 'published' ? '✅ Live' : '📝 Entwurf'}</span>
                            <span class="badge badge-neutral">${q.question_count_live || q.question_count || 0} Fragen</span>
                            <span class="badge badge-${q.generated_by === 'ai' ? 'info' : q.generated_by === 'mixed' ? 'warning' : 'neutral'}">${q.generated_by === 'ai' ? '🤖 KI' : q.generated_by === 'mixed' ? '🔄 Hybrid' : '✏️ Manuell'}</span>
                            ${q.is_gate ? '<span class="badge badge-warning">🔒 Gate</span>' : ''}
                        </div>
                    </div>
                    <div class="flex gap-2" style="flex-shrink:0;">
                        <button class="btn btn-secondary btn-sm edit-quiz" data-id="${q.id}">✏️</button>
                        <button class="btn btn-ghost btn-sm stats-quiz" data-id="${q.id}">📊</button>
                        <button class="btn btn-ghost btn-sm toggle-quiz" data-id="${q.id}" data-status="${q.status}">${q.status === 'published' ? '📴' : '📡'}</button>
                        <button class="btn btn-danger btn-sm del-quiz" data-id="${q.id}">✕</button>
                    </div>
                </div></div>
            </div>`).join('');

        area.querySelectorAll('.edit-quiz').forEach(b => { b.addEventListener('click', () => openQuizEditor(b.dataset.id, loadQuizzes)); });
        area.querySelectorAll('.stats-quiz').forEach(b => { b.addEventListener('click', () => openQuizStats(b.dataset.id)); });
        area.querySelectorAll('.toggle-quiz').forEach(b => { b.addEventListener('click', async () => { const ns = b.dataset.status === 'published' ? 'draft' : 'published'; const res = await API.patch(`/admin/quizzes/${b.dataset.id}/publish`, { status: ns }); if (res) { Toast.success(ns === 'published' ? 'Quiz live!' : 'Deaktiviert'); loadQuizzes(); } }); });
        area.querySelectorAll('.del-quiz').forEach(b => { b.addEventListener('click', async () => { if (!confirm('Quiz loeschen?')) return; await API.del(`/admin/quizzes/${b.dataset.id}`); Toast.success('Geloescht!'); loadQuizzes(); }); });
    }

    filterSel.addEventListener('change', loadQuizzes);

    // KI-Button: Quiz erstellen + direkt KI-Tab oeffnen
    document.getElementById('qz-btn-ki').addEventListener('click', () => {
        openQuizCreateDialog(courses, loadQuizzes, true);
    });
    // Manueller Button: normales Quiz erstellen
    document.getElementById('qz-btn-manual').addEventListener('click', () => {
        openQuizCreateDialog(courses, loadQuizzes, false);
    });

    loadQuizzes();
}

// ═══════════════════════════════════════════════════
// QUIZ ERSTELLEN — Dialog (aiMode flag)
// ═══════════════════════════════════════════════════
function openQuizCreateDialog(courses, onDone, aiMode) {
    const overlay = document.createElement('div');
    overlay.className = 'modal-overlay';
    overlay.innerHTML = `
    <div class="modal" style="max-width:480px;">
        <div class="modal-header"><h3>🧩 Neues Quiz ${aiMode ? '(KI-generiert)' : ''}</h3><button class="btn btn-ghost btn-sm modal-close">✕</button></div>
        <div class="modal-body">
            <div class="form-group">
                <label class="form-label">Kurs *</label>
                <select class="form-select" id="nq-course">
                    <option value="">Kurs waehlen...</option>
                    ${courses.map(c => `<option value="${c.id}">${H.esc(c.title)}</option>`).join('')}
                </select>
            </div>
            <div class="form-group">
                <label class="form-label">Kapitel / Video-ID <span class="text-muted">(optional)</span></label>
                <select class="form-select" id="nq-video"><option value="">Gesamt-Quiz (alle Videos)</option></select>
            </div>
            <div class="form-group">
                <label class="form-label">Quiz-Titel *</label>
                <input class="form-input" id="nq-title" placeholder="z.B. Wissenscheck Kapitel 3">
            </div>
            <div class="form-group">
                <label class="form-label">Bestehensgrenze</label>
                <div class="flex items-center gap-2">
                    <input class="form-input" type="number" id="nq-pass" value="70" min="0" max="100" style="width:80px;">
                    <span class="text-muted">%</span>
                </div>
            </div>
            <div class="flex gap-4">
                <label style="display:flex;align-items:center;gap:6px;cursor:pointer;font-size:14px;">
                    <input type="checkbox" id="nq-gate"> 🔒 Fortschritts-Gate
                </label>
                <label style="display:flex;align-items:center;gap:6px;cursor:pointer;font-size:14px;">
                    <input type="checkbox" id="nq-shuffle"> 🔀 Fragen mischen
                </label>
            </div>
        </div>
        <div class="modal-footer">
            <button class="btn btn-secondary modal-close">Abbrechen</button>
            <button class="btn btn-primary" id="nq-save">${aiMode ? '🤖 Erstellen & KI-Fragen generieren' : 'Erstellen'}</button>
        </div>
    </div>`;
    document.body.appendChild(overlay);

    const courseSelect = overlay.querySelector('#nq-course');
    courseSelect.addEventListener('change', async () => {
        const cid = courseSelect.value;
        const videoSel = overlay.querySelector('#nq-video');
        videoSel.innerHTML = '<option value="">Gesamt-Quiz (alle Videos)</option>';
        if (!cid) return;
        const cData = await API.get(`/courses/${cid}`);
        (cData?.videos || []).forEach(v => { videoSel.innerHTML += `<option value="${H.esc(v.id)}">${H.esc(v.title || v.id)}</option>`; });
    });

    overlay.querySelectorAll('.modal-close').forEach(b => b.addEventListener('click', () => overlay.remove()));
    overlay.addEventListener('click', e => { if (e.target === overlay) overlay.remove(); });

    overlay.querySelector('#nq-save').addEventListener('click', async () => {
        const courseId = courseSelect.value;
        const title = overlay.querySelector('#nq-title').value.trim();
        if (!courseId) { Toast.error('Bitte Kurs waehlen'); return; }
        if (!title) { Toast.error('Titel erforderlich'); return; }
        const res = await API.post('/admin/quizzes', {
            course_id: parseInt(courseId),
            video_id: overlay.querySelector('#nq-video').value || null,
            title,
            pass_percentage: parseInt(overlay.querySelector('#nq-pass').value) || 70,
            is_gate: overlay.querySelector('#nq-gate').checked,
            shuffle_questions: overlay.querySelector('#nq-shuffle').checked,
        });
        if (res?.id) {
            Toast.success('Quiz erstellt!');
            overlay.remove();
            // Editor oeffnen — bei aiMode direkt KI-Tab
            openQuizEditor(res.id, onDone, aiMode);
        }
    });
}

// ═══════════════════════════════════════════════════
// QUIZ-EDITOR — Fragen + Einstellungen + KI
// ═══════════════════════════════════════════════════
async function openQuizEditor(quizId, onDone, autoAi) {
    const data = await API.get(`/admin/quizzes/${quizId}`);
    if (!data?.quiz) { Toast.error('Quiz nicht gefunden'); return; }
    const quiz = data.quiz;
    const questions = data.questions || [];

    const overlay = document.createElement('div');
    overlay.className = 'modal-overlay';
    overlay.style.alignItems = 'flex-start';
    overlay.style.paddingTop = '24px';
    overlay.innerHTML = `
    <div class="modal" style="max-width:800px;max-height:90vh;overflow-y:auto;">
        <div class="modal-header"><h3>🧩 ${H.esc(quiz.title)}</h3><button class="btn btn-ghost btn-sm modal-close">✕</button></div>
        <div class="modal-body">
            <div class="tabs mb-4" id="qe-tabs">
                <button class="tab ${autoAi ? '' : 'active'}" data-tab="questions">📝 Fragen (${questions.length})</button>
                <button class="tab ${autoAi ? 'active' : ''}" data-tab="ai">🤖 KI-Generierung</button>
                <button class="tab" data-tab="settings">⚙️ Einstellungen</button>
            </div>
            <div id="qe-tab-questions" class="${autoAi ? 'hidden' : ''}">
                <div class="flex justify-end mb-3"><button class="btn btn-primary btn-sm" id="qe-add-question">${icon('plus')} Frage hinzufuegen</button></div>
                <div id="qe-questions-list">${questions.length ? questions.map((q, i) => renderQuestionCard(q, i)).join('') : '<div class="empty-state" style="padding:32px;"><div class="icon">📝</div><h3>Noch keine Fragen</h3><p class="text-muted">Fuege manuell Fragen hinzu oder nutze die KI-Generierung.</p></div>'}</div>
            </div>
            <div id="qe-tab-ai" class="${autoAi ? '' : 'hidden'}">
                <div class="card" style="border:2px dashed var(--primary);"><div class="card-body">
                    <h3 class="mb-3">🤖 Fragen per KI generieren</h3>
                    <p class="text-sm text-muted mb-4">Gemini analysiert den Kurs-Inhalt und erstellt Fragen. Kosten: <strong>1 Credit</strong>.</p>
                    <div class="flex gap-4 mb-4">
                        <div class="form-group" style="flex:1;"><label class="form-label">Anzahl Fragen</label><select class="form-select" id="qe-ai-count"><option value="5">5</option><option value="8" selected>8</option><option value="10">10</option><option value="15">15</option></select></div>
                        <div class="form-group" style="flex:1;"><label class="form-label">Schwierigkeit</label><select class="form-select" id="qe-ai-difficulty"><option value="easy">Leicht</option><option value="medium" selected>Mittel</option><option value="hard">Schwer</option></select></div>
                    </div>
                    <button class="btn btn-primary btn-block" id="qe-ai-generate">🤖 Fragen generieren (1 Credit)</button>
                </div></div>
                <div id="qe-ai-results" class="hidden mt-4"></div>
            </div>
            <div id="qe-tab-settings" class="hidden">
                <div class="form-group"><label class="form-label">Quiz-Titel</label><input class="form-input" id="qe-title" value="${H.esc(quiz.title)}"></div>
                <div class="form-group"><label class="form-label">Beschreibung</label><textarea class="form-textarea" id="qe-desc" rows="2">${H.esc(quiz.description || '')}</textarea></div>
                <div class="grid-2 gap-4">
                    <div class="form-group"><label class="form-label">Bestehensgrenze (%)</label><input class="form-input" type="number" id="qe-pass" value="${quiz.pass_percentage || 70}" min="0" max="100"></div>
                    <div class="form-group"><label class="form-label">Max. Versuche (0=unbegrenzt)</label><input class="form-input" type="number" id="qe-attempts" value="${quiz.max_attempts || 0}" min="0"></div>
                    <div class="form-group"><label class="form-label">Zeitlimit Min. (0=aus)</label><input class="form-input" type="number" id="qe-time" value="${quiz.time_limit_minutes || 0}" min="0"></div>
                </div>
                <div class="flex flex-col gap-3 mt-4">
                    <label style="display:flex;align-items:center;gap:8px;cursor:pointer;"><input type="checkbox" id="qe-gate" ${quiz.is_gate ? 'checked' : ''}> 🔒 Fortschritts-Gate</label>
                    <label style="display:flex;align-items:center;gap:8px;cursor:pointer;"><input type="checkbox" id="qe-shuffle-q" ${quiz.shuffle_questions ? 'checked' : ''}> 🔀 Fragen mischen</label>
                    <label style="display:flex;align-items:center;gap:8px;cursor:pointer;"><input type="checkbox" id="qe-shuffle-a" ${quiz.shuffle_answers ? 'checked' : ''}> 🔀 Antworten mischen</label>
                    <label style="display:flex;align-items:center;gap:8px;cursor:pointer;"><input type="checkbox" id="qe-show-correct" ${quiz.show_correct_answers ? 'checked' : ''}> ✅ Korrekte Antworten zeigen</label>
                </div>
                <button class="btn btn-primary btn-block mt-4" id="qe-save-settings">Einstellungen speichern</button>
            </div>
        </div>
    </div>`;
    document.body.appendChild(overlay);

    overlay.querySelector('#qe-tabs').addEventListener('click', e => {
        const tab = e.target.dataset?.tab; if (!tab) return;
        overlay.querySelectorAll('#qe-tabs .tab').forEach(t => t.classList.remove('active')); e.target.classList.add('active');
        ['questions', 'ai', 'settings'].forEach(t => { const el = overlay.querySelector(`#qe-tab-${t}`); if (el) el.classList.toggle('hidden', t !== tab); });
    });

    overlay.querySelectorAll('.modal-close').forEach(b => b.addEventListener('click', () => { overlay.remove(); if (onDone) onDone(); }));
    overlay.addEventListener('click', e => { if (e.target === overlay) { overlay.remove(); if (onDone) onDone(); } });
    overlay.querySelector('#qe-add-question')?.addEventListener('click', () => { openQuestionEditor(quizId, null, () => refreshQuestions(overlay, quizId)); });
    bindQuestionActions(overlay, quizId);

    overlay.querySelector('#qe-ai-generate')?.addEventListener('click', async () => {
        const btn = overlay.querySelector('#qe-ai-generate'); btn.disabled = true; btn.innerHTML = '<span class="spinner-sm"></span> KI generiert...';
        const res = await API.post(`/admin/quizzes/${quizId}/generate`, { count: parseInt(overlay.querySelector('#qe-ai-count').value), difficulty: overlay.querySelector('#qe-ai-difficulty').value });
        btn.disabled = false; btn.innerHTML = '🤖 Fragen generieren (1 Credit)';
        if (!res?.generated_questions?.length) { Toast.error('KI konnte keine Fragen generieren.'); return; }
        Toast.success(`${res.count} Fragen generiert!`);
        renderAiResults(overlay, quizId, res.generated_questions);
    });

    overlay.querySelector('#qe-save-settings')?.addEventListener('click', async () => {
        const res = await API.patch(`/admin/quizzes/${quizId}`, {
            title: overlay.querySelector('#qe-title').value.trim(), description: overlay.querySelector('#qe-desc').value.trim(),
            pass_percentage: parseInt(overlay.querySelector('#qe-pass').value), max_attempts: parseInt(overlay.querySelector('#qe-attempts').value),
            time_limit_minutes: parseInt(overlay.querySelector('#qe-time').value), is_gate: overlay.querySelector('#qe-gate').checked,
            shuffle_questions: overlay.querySelector('#qe-shuffle-q').checked, shuffle_answers: overlay.querySelector('#qe-shuffle-a').checked,
            show_correct_answers: overlay.querySelector('#qe-show-correct').checked,
        });
        if (res) Toast.success('Gespeichert!');
    });
}

function renderQuestionCard(q, idx) {
    const tl = { single_choice: '🔘 Single', multiple_choice: '☑️ Multiple', true_false: '✓✗ W/F', freetext: '📝 Freitext' };
    return `<div class="card mb-3 qe-question-card" data-qid="${q.id}" style="border-left:3px solid ${q.is_active ? 'var(--primary)' : 'var(--border)'};">
        <div class="card-body"><div class="flex justify-between items-center mb-2"><div class="flex items-center gap-2"><span class="text-muted text-sm font-semibold">#${idx + 1}</span><span class="badge badge-info" style="font-size:11px;">${tl[q.type] || q.type}</span><span class="badge badge-neutral" style="font-size:11px;">${q.points || 1} Pkt</span></div><div class="flex gap-1"><button class="btn btn-ghost btn-sm qe-edit-q" data-qid="${q.id}">✏️</button><button class="btn btn-ghost btn-sm qe-del-q" data-qid="${q.id}">✕</button></div></div>
        <div class="font-semibold mb-2">${H.esc(q.question_text)}</div>
        ${(q.answers || []).length ? `<div class="flex flex-col gap-1">${(q.answers || []).map(a => `<div class="text-sm flex items-center gap-2" style="padding:4px 8px;border-radius:4px;background:${a.is_correct ? 'rgba(16,185,129,0.1)' : 'transparent'};"><span>${a.is_correct ? '✅' : '⬜'}</span><span>${H.esc(a.answer_text)}</span></div>`).join('')}</div>` : ''}
        ${q.explanation ? `<div class="text-sm text-muted mt-2" style="font-style:italic;">💡 ${H.esc(q.explanation)}</div>` : ''}
        </div></div>`;
}

function bindQuestionActions(overlay, quizId) {
    overlay.querySelectorAll('.qe-edit-q').forEach(b => { b.addEventListener('click', () => { openQuestionEditor(quizId, b.dataset.qid, () => refreshQuestions(overlay, quizId)); }); });
    overlay.querySelectorAll('.qe-del-q').forEach(b => { b.addEventListener('click', async () => { if (!confirm('Frage loeschen?')) return; await API.del(`/admin/questions/${b.dataset.qid}`); Toast.success('Geloescht'); refreshQuestions(overlay, quizId); }); });
}

async function refreshQuestions(overlay, quizId) {
    const data = await API.get(`/admin/quizzes/${quizId}`); const questions = data?.questions || [];
    const list = overlay.querySelector('#qe-questions-list'); const tabBtn = overlay.querySelector('#qe-tabs .tab[data-tab="questions"]');
    if (tabBtn) tabBtn.textContent = `📝 Fragen (${questions.length})`;
    if (!questions.length) { list.innerHTML = '<div class="empty-state" style="padding:32px;"><div class="icon">📝</div><h3>Noch keine Fragen</h3></div>'; return; }
    list.innerHTML = questions.map((q, i) => renderQuestionCard(q, i)).join('');
    bindQuestionActions(overlay, quizId);
}

async function openQuestionEditor(quizId, questionId, onDone) {
    let question = null;
    if (questionId) { const qData = await API.get(`/admin/quizzes/${quizId}`); question = (qData?.questions || []).find(q => q.id == questionId); }
    const isEdit = !!question; const answers = question?.answers || [];
    const modal = document.createElement('div'); modal.className = 'modal-overlay'; modal.style.zIndex = '1010';
    modal.innerHTML = `<div class="modal" style="max-width:600px;max-height:85vh;overflow-y:auto;">
        <div class="modal-header"><h3>${isEdit ? '✏️ Frage bearbeiten' : '➕ Neue Frage'}</h3><button class="btn btn-ghost btn-sm modal-close">✕</button></div>
        <div class="modal-body">
            <div class="form-group"><label class="form-label">Fragetyp</label><select class="form-select" id="fq-type"><option value="single_choice" ${question?.type === 'single_choice' ? 'selected' : ''}>🔘 Single Choice</option><option value="multiple_choice" ${question?.type === 'multiple_choice' ? 'selected' : ''}>☑️ Multiple Choice</option><option value="true_false" ${question?.type === 'true_false' ? 'selected' : ''}>✓✗ Wahr/Falsch</option></select></div>
            <div class="form-group"><label class="form-label">Frage *</label><textarea class="form-textarea" id="fq-text" rows="2">${H.esc(question?.question_text || '')}</textarea></div>
            <div class="form-group"><label class="form-label">Erklaerung</label><textarea class="form-textarea" id="fq-explanation" rows="2">${H.esc(question?.explanation || '')}</textarea></div>
            <div class="form-group"><label class="form-label">Antwortoptionen</label><div id="fq-answers">${buildAnswerInputs(question?.type || 'single_choice', answers)}</div><button class="btn btn-ghost btn-sm mt-2" id="fq-add-answer" style="display:${question?.type === 'true_false' ? 'none' : 'inline-flex'};">+ Antwort</button></div>
            <div class="flex gap-4"><div class="form-group" style="flex:1;"><label class="form-label">Timestamp (Sek.)</label><input class="form-input" type="number" id="fq-timestamp" value="${question?.video_timestamp || ''}"></div><div class="form-group" style="flex:1;"><label class="form-label">Punkte</label><input class="form-input" type="number" id="fq-points" value="${question?.points || 1}" min="1"></div></div>
        </div>
        <div class="modal-footer"><button class="btn btn-secondary modal-close">Abbrechen</button><button class="btn btn-primary" id="fq-save">${isEdit ? 'Speichern' : 'Hinzufuegen'}</button></div>
    </div>`;
    document.body.appendChild(modal);
    modal.querySelector('#fq-type').addEventListener('change', () => { const type = modal.querySelector('#fq-type').value; modal.querySelector('#fq-answers').innerHTML = buildAnswerInputs(type, []); modal.querySelector('#fq-add-answer').style.display = type === 'true_false' ? 'none' : 'inline-flex'; });
    modal.querySelector('#fq-add-answer').addEventListener('click', () => { const c = modal.querySelector('#fq-answers'); const idx = c.querySelectorAll('.fq-answer-row').length; const it = modal.querySelector('#fq-type').value === 'single_choice' ? 'radio' : 'checkbox'; c.innerHTML += `<div class="fq-answer-row flex items-center gap-2 mb-2"><input type="${it}" name="fq-correct" class="fq-correct"><input class="form-input fq-answer-text" placeholder="Antwort ${idx + 1}" style="flex:1;"><button class="btn btn-ghost btn-sm fq-remove-answer">✕</button></div>`; bindRemoveAnswer(modal); });
    bindRemoveAnswer(modal);
    modal.querySelectorAll('.modal-close').forEach(b => b.addEventListener('click', () => modal.remove()));
    modal.addEventListener('click', e => { if (e.target === modal) modal.remove(); });
    modal.querySelector('#fq-save').addEventListener('click', async () => {
        const text = modal.querySelector('#fq-text').value.trim(); if (!text) { Toast.error('Fragetext erforderlich'); return; }
        const ap = []; modal.querySelectorAll('.fq-answer-row').forEach(row => { const t = row.querySelector('.fq-answer-text')?.value?.trim(); const c = row.querySelector('.fq-correct')?.checked || false; if (t) ap.push({ text: t, is_correct: c }); });
        const payload = { type: modal.querySelector('#fq-type').value, question_text: text, explanation: modal.querySelector('#fq-explanation').value.trim() || null, video_timestamp: parseInt(modal.querySelector('#fq-timestamp').value) || null, points: parseInt(modal.querySelector('#fq-points').value) || 1, answers: ap };
        const res = isEdit ? await API.patch(`/admin/questions/${questionId}`, payload) : await API.post(`/admin/quizzes/${quizId}/questions`, payload);
        if (res) { Toast.success(isEdit ? 'Aktualisiert' : 'Hinzugefuegt'); modal.remove(); if (onDone) onDone(); }
    });
}

function buildAnswerInputs(type, answers) {
    if (type === 'true_false') { const tc = answers.find(a => a.answer_text === 'Wahr' && a.is_correct) ? 'checked' : (!answers.length ? 'checked' : ''); const fc = answers.find(a => a.answer_text === 'Falsch' && a.is_correct) ? 'checked' : ''; return `<div class="fq-answer-row flex items-center gap-2 mb-2"><input type="radio" name="fq-correct" class="fq-correct" ${tc}><input class="form-input fq-answer-text" value="Wahr" readonly style="flex:1;"></div><div class="fq-answer-row flex items-center gap-2 mb-2"><input type="radio" name="fq-correct" class="fq-correct" ${fc}><input class="form-input fq-answer-text" value="Falsch" readonly style="flex:1;"></div>`; }
    const it = type === 'single_choice' ? 'radio' : 'checkbox';
    if (answers.length) return answers.map((a, i) => `<div class="fq-answer-row flex items-center gap-2 mb-2"><input type="${it}" name="fq-correct" class="fq-correct" ${a.is_correct ? 'checked' : ''}><input class="form-input fq-answer-text" value="${H.esc(a.answer_text)}" style="flex:1;"><button class="btn btn-ghost btn-sm fq-remove-answer">✕</button></div>`).join('');
    return [0,1,2,3].map(i => `<div class="fq-answer-row flex items-center gap-2 mb-2"><input type="${it}" name="fq-correct" class="fq-correct"><input class="form-input fq-answer-text" placeholder="Antwort ${i+1}" style="flex:1;"><button class="btn btn-ghost btn-sm fq-remove-answer">✕</button></div>`).join('');
}

function bindRemoveAnswer(modal) { modal.querySelectorAll('.fq-remove-answer').forEach(b => { b.onclick = () => b.closest('.fq-answer-row')?.remove(); }); }

function renderAiResults(overlay, quizId, questions) {
    const area = overlay.querySelector('#qe-ai-results'); area.classList.remove('hidden');
    const tl = { single_choice: '🔘 Single', multiple_choice: '☑️ Multiple', true_false: '✓✗ W/F' };
    area.innerHTML = `<div class="flex justify-between items-center mb-3"><h3>${questions.length} Fragen generiert</h3><div class="flex gap-2"><button class="btn btn-secondary btn-sm" id="qe-ai-select-all">Alle waehlen</button><button class="btn btn-primary btn-sm" id="qe-ai-import">Ausgewaehlte uebernehmen</button></div></div>${questions.map((q, i) => `<div class="card mb-2" style="border-left:3px solid var(--primary);"><div class="card-body" style="padding:12px 16px;"><div class="flex items-center gap-2 mb-2"><input type="checkbox" class="ai-q-check" data-idx="${i}" checked><span class="badge badge-info" style="font-size:11px;">${tl[q.type] || q.type}</span><span class="font-semibold text-sm">${H.esc(q.question_text)}</span></div><div class="flex flex-col gap-1 ml-4">${(q.answers || []).map(a => `<div class="text-sm">${a.is_correct ? '✅' : '⬜'} ${H.esc(a.text)}</div>`).join('')}</div>${q.explanation ? `<div class="text-sm text-muted mt-1 ml-4" style="font-style:italic;">💡 ${H.esc(q.explanation)}</div>` : ''}</div></div>`).join('')}`;
    area.querySelector('#qe-ai-select-all')?.addEventListener('click', () => { const ch = area.querySelectorAll('.ai-q-check'); const all = [...ch].every(c => c.checked); ch.forEach(c => c.checked = !all); });
    area.querySelector('#qe-ai-import')?.addEventListener('click', async () => {
        const sel = []; area.querySelectorAll('.ai-q-check:checked').forEach(c => { sel.push(questions[parseInt(c.dataset.idx)]); });
        if (!sel.length) { Toast.error('Keine ausgewaehlt'); return; }
        const btn = area.querySelector('#qe-ai-import'); btn.disabled = true; btn.innerHTML = 'Importiere...';
        const res = await API.post(`/admin/quizzes/${quizId}/import`, { questions: sel });
        if (res) { Toast.success(`${res.imported} Fragen uebernommen!`); area.classList.add('hidden'); refreshQuestions(overlay, quizId); }
        btn.disabled = false; btn.innerHTML = 'Ausgewaehlte uebernehmen';
    });
}

async function openQuizStats(quizId) {
    const data = await API.get(`/admin/quizzes/${quizId}/stats`); if (!data) return;
    const overlay = document.createElement('div'); overlay.className = 'modal-overlay';
    overlay.innerHTML = `<div class="modal" style="max-width:600px;"><div class="modal-header"><h3>📊 ${H.esc(data.quiz_title)}</h3><button class="btn btn-ghost btn-sm modal-close">✕</button></div><div class="modal-body"><div class="kpi-grid mb-4"><div class="card kpi-card"><div class="kpi-label">Versuche</div><div class="kpi-value">${data.total_attempts}</div></div><div class="card kpi-card"><div class="kpi-label">⌀ Score</div><div class="kpi-value">${data.avg_score}%</div></div><div class="card kpi-card"><div class="kpi-label">Bestanden</div><div class="kpi-value" style="color:var(--success);">${data.pass_rate}%</div></div><div class="card kpi-card"><div class="kpi-label">⌀ Zeit</div><div class="kpi-value">${Math.round((data.avg_time_seconds || 0) / 60)} Min</div></div></div>${data.hard_questions?.length ? `<h4 class="mb-3">🔥 Haeufig falsche Fragen</h4>${data.hard_questions.map(q => `<div class="card mb-2"><div class="card-body" style="padding:10px 16px;"><div class="flex justify-between items-center"><div class="text-sm" style="flex:1;">${H.esc(H.truncate(q.question_text, 80))}</div><span class="badge badge-danger">${q.error_rate}% falsch</span></div></div></div>`).join('')}` : '<p class="text-muted">Noch keine Statistiken.</p>'}</div></div>`;
    document.body.appendChild(overlay);
    overlay.querySelectorAll('.modal-close').forEach(b => b.addEventListener('click', () => overlay.remove()));
    overlay.addEventListener('click', e => { if (e.target === overlay) overlay.remove(); });
}

Router.add('/admin/quizzes', PageAdminQuizzes, { auth: true, admin: true });
