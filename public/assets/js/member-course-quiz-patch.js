/**
 * glulando — Course Inline Quiz v3.1
 * FIX v3.1: "Weiter im Kurs" Button funktioniert jetzt korrekt
 * Quiz im Kurs-Player: Sidebar-Integration + Inline-Durchführung
 * video_id = null → am Kursende, video_id = Index → nach dem Video
 */
(function() {
    'use strict';

    let loaded = false, courseId = null;

    function check() {
        const m = (location.hash || location.pathname).match(/\/courses\/(\d+)/);
        if (!m) { loaded = false; courseId = null; return; }
        if (m[1] === courseId && loaded) return;
        const sidebar = document.querySelector('.gl-player-sidebar');
        const footer = sidebar?.querySelector('.gl-sidebar-footer');
        if (!sidebar || !footer || sidebar.querySelector('.gl-quiz-section')) return;
        courseId = m[1];
        loaded = true;
        injectQuizzes(courseId, sidebar, footer);
    }

    async function injectQuizzes(cid, sidebar, footer) {
        try {
            const tk = localStorage.getItem('gl_token');
            const r = await fetch('/api/v1/quizzes/course/' + cid, {
                headers: { Authorization: 'Bearer ' + tk }
            });
            const d = await r.json();
            const quizzes = (d?.data?.quizzes || d?.quizzes || []).filter(q => (q.question_count || 0) > 0);
            if (!quizzes.length) return;

            const items = sidebar.querySelectorAll('.gl-sidebar-item');
            const endQuizzes = [];
            const afterVideoQuizzes = {};

            quizzes.forEach(q => {
                if (q.video_id != null && q.video_id !== '') {
                    const idx = parseInt(q.video_id);
                    if (!isNaN(idx)) {
                        if (!afterVideoQuizzes[idx]) afterVideoQuizzes[idx] = [];
                        afterVideoQuizzes[idx].push(q);
                    } else { endQuizzes.push(q); }
                } else { endQuizzes.push(q); }
            });

            items.forEach((item, i) => {
                if (afterVideoQuizzes[i]) {
                    afterVideoQuizzes[i].forEach(q => item.after(buildQuizItem(q)));
                }
            });

            if (endQuizzes.length) {
                const sec = document.createElement('div');
                sec.className = 'gl-quiz-section';
                sec.innerHTML = '<div style="padding:12px 16px 4px;font-size:10px;color:rgba(255,255,255,.28);text-transform:uppercase;letter-spacing:.9px;border-top:1px solid rgba(255,255,255,.08);">🧩 Wissenstests</div>';
                endQuizzes.forEach(q => sec.appendChild(buildQuizItem(q)));
                sidebar.insertBefore(sec, footer);
            }
        } catch (e) { console.warn('Quiz inject:', e); }
    }

    function buildQuizItem(q) {
        const el = document.createElement('div');
        el.className = 'gl-sidebar-item gl-quiz-link';
        el.dataset.quizId = q.id;
        el.style.cssText = 'cursor:pointer;border-left:3px solid #a855f7;';
        el.innerHTML = `
            <span style="flex:1;display:flex;align-items:center;gap:6px;">
                <span style="font-size:14px;">🧩</span>
                <span style="font-size:12px;">${esc(q.title)}</span>
            </span>
            <span style="font-size:9px;padding:2px 6px;border-radius:4px;background:rgba(168,85,247,.2);color:#c084fc;">${q.question_count} Fragen</span>
            ${q.best_passed ? '<span style="font-size:10px;color:#22c55e;">✓</span>' : ''}
        `;
        el.addEventListener('click', () => {
            document.querySelectorAll('.gl-sidebar-item').forEach(s => s.classList.remove('active'));
            el.classList.add('active');
            startInlineQuiz(q.id);
        });
        return el;
    }

    // ═══════════════════════════════════════════════════════════
    //  INLINE QUIZ
    // ═══════════════════════════════════════════════════════════
    async function startInlineQuiz(quizId) {
        const main = document.querySelector('.gl-player-main');
        if (!main) return;
        main.innerHTML = '<div style="display:flex;align-items:center;justify-content:center;height:60vh;color:#aaa;"><div class="spinner"></div></div>';

        const tk = localStorage.getItem('gl_token');
        const r = await fetch('/api/v1/quizzes/' + quizId, { headers: { Authorization: 'Bearer ' + tk } });
        const d = await r.json();
        const quiz = d?.data?.quiz || d?.quiz;
        const questions = d?.data?.questions || d?.questions || [];

        if (!quiz || !questions.length) {
            main.innerHTML = '<div style="text-align:center;padding:60px;color:#aaa;">Quiz nicht verfügbar.</div>';
            return;
        }

        main.innerHTML = `
        <div style="max-width:600px;margin:40px auto;padding:20px;">
            <div style="text-align:center;padding:40px 20px;background:rgba(168,85,247,.08);border:1px solid rgba(168,85,247,.2);border-radius:16px;">
                <div style="font-size:48px;margin-bottom:16px;">🧩</div>
                <h2 style="font-size:22px;margin-bottom:8px;color:#e2e8f0;">${esc(quiz.title)}</h2>
                ${quiz.description ? '<p style="color:#94a3b8;font-size:14px;margin-bottom:20px;">' + esc(quiz.description) + '</p>' : ''}
                <div style="display:flex;justify-content:center;gap:24px;margin-bottom:24px;">
                    <div style="text-align:center;"><div style="font-size:24px;font-weight:700;color:#c084fc;">${questions.length}</div><div style="font-size:12px;color:#64748b;">Fragen</div></div>
                    <div style="text-align:center;"><div style="font-size:24px;font-weight:700;color:#c084fc;">${quiz.pass_percentage || 70}%</div><div style="font-size:12px;color:#64748b;">zum Bestehen</div></div>
                </div>
                <button id="iq-start" style="padding:12px 32px;border-radius:12px;border:none;background:linear-gradient(135deg,#a855f7,#6366f1);color:#fff;font-size:16px;font-weight:600;cursor:pointer;">🚀 Quiz starten</button>
            </div>
        </div>`;

        document.getElementById('iq-start')?.addEventListener('click', () => {
            fetch('/api/v1/quizzes/' + quizId + '/start', { method: 'POST', headers: { Authorization: 'Bearer ' + tk } });
            runQuiz(main, quiz, questions, tk);
        });
    }

    function runQuiz(main, quiz, questions, tk) {
        let idx = 0;
        const answers = {};
        const startTime = Date.now();

        function render() {
            const q = questions[idx];
            const pct = Math.round(((idx + 1) / questions.length) * 100);
            const isLast = idx === questions.length - 1;
            const ans = q.answers || [];

            main.innerHTML = `
            <div style="max-width:600px;margin:20px auto;padding:20px;">
                <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:12px;">
                    <span style="font-size:13px;color:#64748b;">Frage ${idx + 1} / ${questions.length}</span>
                </div>
                <div style="background:#334155;height:6px;border-radius:3px;overflow:hidden;margin-bottom:20px;">
                    <div style="background:linear-gradient(90deg,#a855f7,#6366f1);height:100%;width:${pct}%;border-radius:3px;transition:width .3s;"></div>
                </div>
                <div style="background:#1e293b;border:1px solid #334155;border-radius:12px;padding:24px;">
                    <h3 style="font-size:16px;margin-bottom:20px;color:#e2e8f0;line-height:1.5;">${esc(q.question_text)}</h3>
                    <div id="iq-opts" style="display:flex;flex-direction:column;gap:10px;">
                        ${ans.map(a => `
                            <label data-aid="${a.id}" style="display:flex;align-items:center;gap:12px;padding:12px 16px;border:2px solid #334155;border-radius:10px;cursor:pointer;transition:all .15s;color:#e2e8f0;">
                                <input type="${q.type === 'multiple_choice' ? 'checkbox' : 'radio'}" name="iq-a" value="${a.id}" style="width:18px;height:18px;accent-color:#a855f7;" ${(answers[q.id] || []).includes(String(a.id)) ? 'checked' : ''}>
                                <span style="flex:1;font-size:14px;">${esc(a.answer_text)}</span>
                            </label>
                        `).join('')}
                    </div>
                </div>
                <div style="display:flex;justify-content:space-between;margin-top:16px;">
                    ${idx > 0 ? '<button class="iq-nav" data-dir="prev" style="padding:10px 20px;border-radius:10px;border:1px solid #475569;background:transparent;color:#e2e8f0;cursor:pointer;">← Zurück</button>' : '<div></div>'}
                    <button class="iq-nav" data-dir="next" style="padding:10px 20px;border-radius:10px;border:none;background:linear-gradient(135deg,#a855f7,#6366f1);color:#fff;font-weight:600;cursor:pointer;">${isLast ? '✓ Abgeben' : 'Weiter →'}</button>
                </div>
            </div>`;

            main.querySelectorAll('#iq-opts label').forEach(lbl => {
                const inp = lbl.querySelector('input');
                const update = () => {
                    main.querySelectorAll('#iq-opts label').forEach(l => {
                        const c = l.querySelector('input').checked;
                        l.style.borderColor = c ? '#a855f7' : '#334155';
                        l.style.background = c ? 'rgba(168,85,247,.1)' : 'transparent';
                    });
                };
                inp.addEventListener('change', update);
                lbl.addEventListener('click', e => {
                    if (e.target.tagName !== 'INPUT') {
                        if (inp.type === 'radio') { main.querySelectorAll('#iq-opts input').forEach(i => i.checked = false); }
                        inp.checked = !inp.checked;
                        inp.dispatchEvent(new Event('change'));
                    }
                });
                update();
            });

            main.querySelectorAll('.iq-nav').forEach(btn => {
                btn.addEventListener('click', () => {
                    const checked = main.querySelectorAll('#iq-opts input:checked');
                    answers[q.id] = [...checked].map(c => String(c.value));
                    if (btn.dataset.dir === 'prev') { idx--; render(); }
                    else if (isLast) { submitQuiz(main, quiz, answers, tk, startTime); }
                    else { idx++; render(); }
                });
            });
        }
        render();
    }

    async function submitQuiz(main, quiz, answers, tk, startTime) {
        main.innerHTML = '<div style="display:flex;align-items:center;justify-content:center;height:40vh;color:#aaa;flex-direction:column;gap:12px;"><div class="spinner"></div><p>Quiz wird ausgewertet...</p></div>';

        const timeSpent = Math.round((Date.now() - startTime) / 1000);
        const r = await fetch('/api/v1/quizzes/' + quiz.id + '/submit', {
            method: 'POST',
            headers: { Authorization: 'Bearer ' + tk, 'Content-Type': 'application/json' },
            body: JSON.stringify({ answers, time_spent_seconds: timeSpent })
        });
        const d = await r.json();
        const res = d?.data || d;
        const passed = res.passed;
        const pct = res.percentage || 0;

        main.innerHTML = `
        <div style="max-width:600px;margin:40px auto;padding:20px;">
            <div style="text-align:center;padding:40px 20px;background:${passed ? 'rgba(34,197,94,.08)' : 'rgba(239,68,68,.08)'};border:1px solid ${passed ? 'rgba(34,197,94,.2)' : 'rgba(239,68,68,.2)'};border-radius:16px;">
                <div style="font-size:56px;margin-bottom:16px;">${passed ? '🎉' : '😔'}</div>
                <h2 style="font-size:24px;margin-bottom:8px;color:#e2e8f0;">${passed ? 'Bestanden!' : 'Nicht bestanden'}</h2>
                <p style="color:#94a3b8;margin-bottom:24px;">${passed ? 'Großartig, weiter gehts!' : 'Versuch es nochmal!'}</p>
                <div style="font-size:48px;font-weight:800;color:${passed ? '#22c55e' : '#ef4444'};margin-bottom:24px;">${pct}%</div>
                <div style="display:flex;justify-content:center;gap:12px;flex-wrap:wrap;">
                    <button id="iq-back" style="padding:10px 24px;border-radius:10px;border:1px solid #475569;background:transparent;color:#e2e8f0;cursor:pointer;">← Weiter im Kurs</button>
                    ${!passed ? '<button id="iq-retry" style="padding:10px 24px;border-radius:10px;border:none;background:linear-gradient(135deg,#a855f7,#6366f1);color:#fff;font-weight:600;cursor:pointer;">🔄 Nochmal</button>' : ''}
                </div>
            </div>
        </div>`;

        if (passed) {
            const link = document.querySelector('.gl-quiz-link[data-quiz-id="' + quiz.id + '"]');
            if (link && !link.querySelector('.gl-quiz-pass')) {
                link.insertAdjacentHTML('beforeend', '<span class="gl-quiz-pass" style="font-size:10px;color:#22c55e;">✓</span>');
            }
        }

        document.getElementById('iq-back')?.addEventListener('click', () => {
            goBackToCourse();
        });
        document.getElementById('iq-retry')?.addEventListener('click', () => startInlineQuiz(quiz.id));
    }

    function goBackToCourse() {
        // Strategie 1: Aktive Lektion in Sidebar finden (nicht Quiz-Link)
        const sidebar = document.querySelector('.gl-player-sidebar');
        if (!sidebar) return;

        // Alle Sidebar-Items die KEINE Quiz-Links sind = Lektionen
        const lessons = sidebar.querySelectorAll('.gl-sidebar-item:not(.gl-quiz-link)');
        if (!lessons.length) return;

        // Aktive Lektion deselektieren, erste Lektion auswählen
        document.querySelectorAll('.gl-sidebar-item').forEach(s => s.classList.remove('active'));

        // Erste Lektion anklicken — simuliere echten MouseEvent
        const target = lessons[0];
        target.classList.add('active');

        // Echten Click dispatchen (für Event-Listener der App)
        const clickEvent = new MouseEvent('click', {
            bubbles: true, cancelable: true, view: window
        });
        target.dispatchEvent(clickEvent);

        // Fallback: Wenn click nicht funktioniert hat, Seite neu laden
        setTimeout(() => {
            const main = document.querySelector('.gl-player-main');
            // Prüfe ob noch das Quiz-Ergebnis angezeigt wird
            if (main && main.querySelector('#iq-back')) {
                // Click hat nicht funktioniert — Seite neu laden
                window.location.reload();
            }
        }, 500);
    }

    function esc(s) { const d = document.createElement('div'); d.textContent = s || ''; return d.innerHTML; }

    setInterval(check, 500);
    window.addEventListener('hashchange', () => { loaded = false; courseId = null; });
    window.addEventListener('popstate', () => { loaded = false; courseId = null; });
})();
