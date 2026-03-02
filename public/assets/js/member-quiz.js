/**
 * glulando SPA — Member Quiz Flow v1.0
 * 02.03.2026: Quiz-Durchfuehrung, Ergebnis-Anzeige, Gate-Status
 */

// ═══════════════════════════════════════════════════
// QUIZ-WIDGET in Kurs-Detail einbetten
// ═══════════════════════════════════════════════════
async function loadCourseQuizzes(courseId, containerEl) {
    const data = await API.get(`/quizzes/course/${courseId}`);
    const quizzes = data?.quizzes || [];
    if (!quizzes.length) return;

    containerEl.innerHTML += `
    <div class="card mt-4" id="course-quizzes-card">
        <div class="card-header"><h3>🧩 Wissenstests</h3></div>
        <div class="card-body" style="padding:0;">
            ${quizzes.map(q => `
                <div class="quiz-list-item flex justify-between items-center" style="padding:12px 16px;border-bottom:1px solid var(--border);cursor:pointer;" data-quiz-id="${q.id}">
                    <div style="flex:1;min-width:0;">
                        <div class="font-semibold text-sm">${H.esc(q.title)}</div>
                        <div class="flex gap-2 mt-1">
                            <span class="badge badge-neutral" style="font-size:11px;">${q.question_count || 0} Fragen</span>
                            ${q.is_gate ? '<span class="badge badge-warning" style="font-size:11px;">🔒 Gate</span>' : ''}
                            ${q.time_limit_minutes ? `<span class="badge badge-neutral" style="font-size:11px;">⏱ ${q.time_limit_minutes} Min</span>` : ''}
                            ${q.pass_percentage ? `<span class="badge badge-neutral" style="font-size:11px;">≥${q.pass_percentage}%</span>` : ''}
                        </div>
                    </div>
                    <div class="flex items-center gap-2" style="flex-shrink:0;">
                        ${q.best_passed ? `<span class="badge badge-success">✅ ${q.best_score}%</span>` :
                          q.my_attempts > 0 ? `<span class="badge badge-danger">❌ ${q.best_score}%</span>` :
                          '<span class="badge badge-info">Noch offen</span>'}
                        <span class="text-muted" style="font-size:18px;">›</span>
                    </div>
                </div>
            `).join('')}
        </div>
    </div>`;

    containerEl.querySelectorAll('.quiz-list-item').forEach(item => {
        item.addEventListener('click', () => {
            Router.navigate(`/quiz/${item.dataset.quizId}`);
        });
    });
}

// ═══════════════════════════════════════════════════
// QUIZ-GATE Status pruefen
// ═══════════════════════════════════════════════════
async function checkQuizGate(courseId, videoId) {
    if (!videoId) return { unlocked: true };
    try {
        // Alle Quizze des Kurses laden und pruefen ob Gate existiert
        const data = await API.get(`/quizzes/course/${courseId}`);
        const quizzes = data?.quizzes || [];
        const gateQuiz = quizzes.find(q => q.is_gate && !q.best_passed);
        if (gateQuiz) {
            return { unlocked: false, quiz: gateQuiz };
        }
        return { unlocked: true };
    } catch {
        return { unlocked: true };
    }
}

// ═══════════════════════════════════════════════════
// QUIZ-SEITE (/quiz/:id)
// ═══════════════════════════════════════════════════
async function PageQuiz({ id }, el) {
    Layout.setTitle('Quiz');
    el.innerHTML = '<div id="quiz-area"><div class="skeleton" style="height:400px"></div></div>';

    const data = await API.get(`/quizzes/${id}`);
    const area = document.getElementById('quiz-area');

    if (!data?.quiz) {
        area.innerHTML = '<div class="empty-state"><div class="icon">🧩</div><h3>Quiz nicht gefunden</h3><a href="/courses" data-link class="btn btn-secondary mt-4">Zurueck zu Kursen</a></div>';
        return;
    }

    const quiz = data.quiz;
    const questions = data.questions || [];

    // Start-Bildschirm
    area.innerHTML = `
    <div style="max-width:640px;margin:0 auto;">
        <a href="/courses/${quiz.course_id}" data-link class="btn btn-ghost btn-sm mb-4">← Zurueck zum Kurs</a>

        <div class="card" style="text-align:center;padding:40px 24px;">
            <div style="font-size:48px;margin-bottom:16px;">🧩</div>
            <h1 style="font-size:24px;margin-bottom:8px;">${H.esc(quiz.title)}</h1>
            ${quiz.description ? `<p class="text-muted mb-4">${H.esc(quiz.description)}</p>` : ''}

            <div class="flex justify-center gap-4 mb-6 flex-wrap">
                <div class="text-center">
                    <div class="font-semibold" style="font-size:24px;">${questions.length}</div>
                    <div class="text-sm text-muted">Fragen</div>
                </div>
                <div class="text-center">
                    <div class="font-semibold" style="font-size:24px;">${quiz.pass_percentage || 70}%</div>
                    <div class="text-sm text-muted">zum Bestehen</div>
                </div>
                ${quiz.time_limit_minutes ? `
                <div class="text-center">
                    <div class="font-semibold" style="font-size:24px;">${quiz.time_limit_minutes}</div>
                    <div class="text-sm text-muted">Minuten</div>
                </div>` : ''}
                ${quiz.max_attempts ? `
                <div class="text-center">
                    <div class="font-semibold" style="font-size:24px;">${quiz.max_attempts}</div>
                    <div class="text-sm text-muted">Versuche max.</div>
                </div>` : ''}
            </div>

            <button class="btn btn-primary btn-lg" id="quiz-start-btn">🚀 Quiz starten</button>

            ${data.my_attempts > 0 ? `
            <div class="mt-4">
                <button class="btn btn-ghost btn-sm" id="quiz-history-btn">📋 Bisherige Versuche (${data.my_attempts})</button>
            </div>` : ''}
        </div>
    </div>`;

    document.getElementById('quiz-start-btn')?.addEventListener('click', async () => {
        const res = await API.post(`/quizzes/${id}/start`);
        if (res?.attempt_id) {
            startQuizFlow(el, quiz, questions, res.attempt_id, res.attempt_number);
        }
    });

    document.getElementById('quiz-history-btn')?.addEventListener('click', async () => {
        const histData = await API.get(`/quizzes/${id}/attempts`);
        showQuizHistory(el, quiz, histData?.attempts || []);
    });
}

// ═══════════════════════════════════════════════════
// QUIZ-FLOW — Frage fuer Frage
// ═══════════════════════════════════════════════════
function startQuizFlow(el, quiz, questions, attemptId, attemptNumber) {
    let currentIdx = 0;
    const answers = {};
    let timerInterval = null;
    let secondsLeft = quiz.time_limit_minutes ? quiz.time_limit_minutes * 60 : 0;

    function renderQuestion() {
        const q = questions[currentIdx];
        const isLast = currentIdx === questions.length - 1;
        const progress = Math.round(((currentIdx + 1) / questions.length) * 100);

        const area = document.getElementById('quiz-area') || el;
        area.innerHTML = `
        <div style="max-width:640px;margin:0 auto;">
            <div class="flex justify-between items-center mb-4">
                <div class="text-sm text-muted">Frage ${currentIdx + 1} von ${questions.length}</div>
                ${secondsLeft > 0 ? `<div class="badge badge-warning" id="quiz-timer" style="font-size:14px;padding:6px 12px;">⏱ ${formatTime(secondsLeft)}</div>` : ''}
            </div>

            <div style="background:var(--border);height:6px;border-radius:3px;overflow:hidden;margin-bottom:20px;">
                <div style="background:var(--primary);height:100%;width:${progress}%;border-radius:3px;transition:width 0.3s;"></div>
            </div>

            <div class="card">
                <div class="card-body" style="padding:24px;">
                    <h2 style="font-size:18px;margin-bottom:20px;">${H.esc(q.question_text)}</h2>

                    <div id="quiz-options" class="flex flex-col gap-3">
                        ${(q.answers || []).map((a, i) => `
                            <label class="quiz-option" data-aid="${a.id}" style="display:flex;align-items:center;gap:12px;padding:14px 16px;border:2px solid var(--border);border-radius:10px;cursor:pointer;transition:all 0.15s;">
                                <input type="${q.type === 'multiple_choice' ? 'checkbox' : 'radio'}" name="quiz-answer" value="${a.id}" style="width:18px;height:18px;accent-color:var(--primary);" ${answers[q.id]?.includes(a.id) ? 'checked' : ''}>
                                <span style="flex:1;font-size:15px;">${H.esc(a.answer_text)}</span>
                            </label>
                        `).join('')}
                    </div>
                </div>
                <div style="padding:16px 24px;border-top:1px solid var(--border);display:flex;justify-content:space-between;">
                    ${currentIdx > 0 ? '<button class="btn btn-secondary" id="quiz-prev">← Zurueck</button>' : '<div></div>'}
                    <button class="btn btn-primary" id="quiz-next">${isLast ? '✓ Abgeben' : 'Weiter →'}</button>
                </div>
            </div>
        </div>`;

        // Optionen stylen bei Klick
        area.querySelectorAll('.quiz-option').forEach(opt => {
            opt.addEventListener('click', (e) => {
                if (e.target.tagName === 'INPUT') return; // Input handelt selbst
                const input = opt.querySelector('input');
                if (input.type === 'radio') {
                    area.querySelectorAll('.quiz-option input').forEach(i => i.checked = false);
                    input.checked = true;
                } else {
                    input.checked = !input.checked;
                }
                updateOptionStyles(area);
            });
            opt.querySelector('input').addEventListener('change', () => updateOptionStyles(area));
        });
        updateOptionStyles(area);

        // Navigation
        area.querySelector('#quiz-prev')?.addEventListener('click', () => {
            saveCurrentAnswer(q);
            currentIdx--;
            renderQuestion();
        });

        area.querySelector('#quiz-next')?.addEventListener('click', () => {
            saveCurrentAnswer(q);
            if (isLast) {
                submitQuiz();
            } else {
                currentIdx++;
                renderQuestion();
            }
        });

        // Timer
        if (secondsLeft > 0 && !timerInterval) {
            timerInterval = setInterval(() => {
                secondsLeft--;
                const timerEl = document.getElementById('quiz-timer');
                if (timerEl) timerEl.textContent = '⏱ ' + formatTime(secondsLeft);
                if (secondsLeft <= 0) {
                    clearInterval(timerInterval);
                    Toast.info('Zeit abgelaufen! Quiz wird automatisch abgegeben.');
                    submitQuiz();
                }
                if (secondsLeft <= 60 && timerEl) {
                    timerEl.className = 'badge badge-danger';
                    timerEl.style.fontSize = '14px';
                    timerEl.style.padding = '6px 12px';
                }
            }, 1000);
        }
    }

    function saveCurrentAnswer(q) {
        const area = document.getElementById('quiz-area') || el;
        const checked = area.querySelectorAll('#quiz-options input:checked');
        answers[q.id] = [...checked].map(c => parseInt(c.value));
    }

    function updateOptionStyles(area) {
        area.querySelectorAll('.quiz-option').forEach(opt => {
            const input = opt.querySelector('input');
            if (input.checked) {
                opt.style.borderColor = 'var(--primary)';
                opt.style.background = 'rgba(30,64,175,0.05)';
            } else {
                opt.style.borderColor = 'var(--border)';
                opt.style.background = 'transparent';
            }
        });
    }

    async function submitQuiz() {
        if (timerInterval) clearInterval(timerInterval);

        const area = document.getElementById('quiz-area') || el;
        area.innerHTML = `
        <div style="max-width:640px;margin:0 auto;text-align:center;padding:60px 20px;">
            <div class="spinner" style="width:48px;height:48px;margin:0 auto 16px;"></div>
            <p class="text-muted">Quiz wird ausgewertet...</p>
        </div>`;

        const res = await API.post(`/quizzes/${quiz.id}/submit`, { answers });
        if (res) {
            showQuizResult(el, quiz, res);
        }
    }

    renderQuestion();
}

function formatTime(seconds) {
    const m = Math.floor(seconds / 60);
    const s = seconds % 60;
    return `${m}:${String(s).padStart(2, '0')}`;
}

// ═══════════════════════════════════════════════════
// QUIZ-ERGEBNIS anzeigen
// ═══════════════════════════════════════════════════
function showQuizResult(el, quiz, result) {
    const area = document.getElementById('quiz-area') || el;
    const passed = result.passed;
    const pct = result.percentage || 0;
    const details = result.details || [];

    area.innerHTML = `
    <div style="max-width:640px;margin:0 auto;">
        <div class="card" style="text-align:center;padding:40px 24px;border-top:4px solid ${passed ? 'var(--success)' : 'var(--danger)'};">
            <div style="font-size:64px;margin-bottom:16px;">${passed ? '🎉' : '😔'}</div>
            <h1 style="font-size:28px;margin-bottom:8px;">${passed ? 'Bestanden!' : 'Nicht bestanden'}</h1>
            <p class="text-muted mb-4">${passed ? 'Grossartig, du hast den Test bestanden!' : 'Leider nicht genug richtige Antworten. Versuch es nochmal!'}</p>

            <div style="position:relative;width:120px;height:120px;margin:0 auto 24px;">
                <svg viewBox="0 0 36 36" style="width:120px;height:120px;transform:rotate(-90deg);">
                    <path d="M18 2.0845 a 15.9155 15.9155 0 0 1 0 31.831 a 15.9155 15.9155 0 0 1 0 -31.831"
                        fill="none" stroke="var(--border)" stroke-width="2.5"></path>
                    <path d="M18 2.0845 a 15.9155 15.9155 0 0 1 0 31.831 a 15.9155 15.9155 0 0 1 0 -31.831"
                        fill="none" stroke="${passed ? 'var(--success)' : 'var(--danger)'}" stroke-width="2.5"
                        stroke-dasharray="${pct}, 100" stroke-linecap="round"></path>
                </svg>
                <div style="position:absolute;inset:0;display:flex;align-items:center;justify-content:center;font-size:28px;font-weight:700;">${pct}%</div>
            </div>

            <div class="flex justify-center gap-6 mb-6">
                <div><div class="font-semibold">${result.score} / ${result.max_score}</div><div class="text-sm text-muted">Punkte</div></div>
                <div><div class="font-semibold">${quiz.pass_percentage}%</div><div class="text-sm text-muted">Bestehensgrenze</div></div>
                ${result.time_spent_seconds ? `<div><div class="font-semibold">${formatTime(result.time_spent_seconds)}</div><div class="text-sm text-muted">Dauer</div></div>` : ''}
            </div>

            <div class="flex justify-center gap-3">
                <a href="/courses/${quiz.course_id}" data-link class="btn btn-secondary">← Zurueck zum Kurs</a>
                ${!passed ? `<button class="btn btn-primary" id="quiz-retry">🔄 Nochmal versuchen</button>` : ''}
            </div>
        </div>

        ${quiz.show_correct_answers && details.length ? `
        <div class="mt-4">
            <h3 class="mb-3">📋 Detailergebnis</h3>
            ${details.map((d, i) => `
                <div class="card mb-2" style="border-left:3px solid ${d.correct ? 'var(--success)' : 'var(--danger)'};">
                    <div class="card-body" style="padding:12px 16px;">
                        <div class="flex items-center gap-2 mb-1">
                            <span>${d.correct ? '✅' : '❌'}</span>
                            <span class="font-semibold text-sm">${H.esc(d.question_text)}</span>
                        </div>
                        ${!d.correct && d.correct_answer ? `<div class="text-sm text-muted ml-4">Richtig: ${H.esc(d.correct_answer)}</div>` : ''}
                        ${d.explanation ? `<div class="text-sm text-muted ml-4" style="font-style:italic;">💡 ${H.esc(d.explanation)}</div>` : ''}
                    </div>
                </div>
            `).join('')}
        </div>` : ''}
    </div>`;

    document.getElementById('quiz-retry')?.addEventListener('click', () => {
        Router.navigate(`/quiz/${quiz.id}`);
    });
}

// ═══════════════════════════════════════════════════
// VERSUCHS-HISTORIE
// ═══════════════════════════════════════════════════
function showQuizHistory(el, quiz, attempts) {
    const area = document.getElementById('quiz-area') || el;

    if (!attempts.length) {
        Toast.info('Noch keine Versuche.');
        return;
    }

    const overlay = document.createElement('div');
    overlay.className = 'modal-overlay';
    overlay.innerHTML = `
    <div class="modal" style="max-width:500px;">
        <div class="modal-header">
            <h3>📋 Meine Versuche</h3>
            <button class="btn btn-ghost btn-sm modal-close">✕</button>
        </div>
        <div class="modal-body" style="padding:0;">
            ${attempts.map((a, i) => `
                <div style="padding:12px 20px;border-bottom:1px solid var(--border);display:flex;justify-content:space-between;align-items:center;">
                    <div>
                        <div class="font-semibold text-sm">Versuch #${a.attempt_number || i + 1}</div>
                        <div class="text-sm text-muted">${a.completed_at ? new Date(a.completed_at).toLocaleDateString('de-DE', { day: '2-digit', month: '2-digit', year: 'numeric', hour: '2-digit', minute: '2-digit' }) : '-'}</div>
                    </div>
                    <div class="flex items-center gap-2">
                        <span class="font-semibold">${a.percentage}%</span>
                        <span class="badge badge-${a.passed ? 'success' : 'danger'}">${a.passed ? '✅' : '❌'}</span>
                    </div>
                </div>
            `).join('')}
        </div>
    </div>`;
    document.body.appendChild(overlay);
    overlay.querySelectorAll('.modal-close').forEach(b => b.addEventListener('click', () => overlay.remove()));
    overlay.addEventListener('click', e => { if (e.target === overlay) overlay.remove(); });
}

// ═══════════════════════════════════════════════════
// REGISTER ROUTE
// ═══════════════════════════════════════════════════
Router.add('/quiz/:id', PageQuiz, { auth: true });
