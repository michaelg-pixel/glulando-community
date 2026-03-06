/**
 * glulando — Course Quiz Sidebar Patch v2.0
 * Zeigt Quizze in der Kurs-Detail-Sidebar nach den Lektionen
 * Nutzt MutationObserver statt Router-Patch
 */
(function() {
    'use strict';

    let lastCourseId = null;
    let quizzesLoaded = false;

    // Prüfe regelmäßig ob wir auf einer Kurs-Seite sind
    function checkAndLoad() {
        const match = location.hash?.match(/^#?\/courses\/(\d+)/) || location.pathname?.match(/\/courses\/(\d+)/);
        if (!match) { lastCourseId = null; quizzesLoaded = false; return; }

        const courseId = match[1];
        if (courseId === lastCourseId && quizzesLoaded) return;

        const sidebar = document.querySelector('.gl-player-sidebar');
        const footer = sidebar?.querySelector('.gl-sidebar-footer');
        if (!sidebar || !footer) return;

        // Bereits eingefügt?
        if (sidebar.querySelector('.gl-quiz-section')) return;

        lastCourseId = courseId;
        quizzesLoaded = true;
        loadQuizzes(courseId, sidebar, footer);
    }

    async function loadQuizzes(courseId, sidebar, footer) {
        try {
            const token = localStorage.getItem('gl_token');
            const res = await fetch(`/api/v1/quizzes/course/${courseId}`, {
                headers: { 'Authorization': 'Bearer ' + token, 'Content-Type': 'application/json' }
            });
            const data = await res.json();
            const quizzes = (data?.data?.quizzes || data?.quizzes || []).filter(q => (q.question_count || 0) > 0);
            if (!quizzes.length) return;

            const section = document.createElement('div');
            section.className = 'gl-quiz-section';
            section.innerHTML = `
                <div style="padding:12px 16px 4px;font-size:10px;color:rgba(255,255,255,.28);text-transform:uppercase;letter-spacing:.9px;border-top:1px solid rgba(255,255,255,.08);">
                    🧩 Wissenstests
                </div>
                ${quizzes.map(q => `
                    <div class="gl-sidebar-item gl-quiz-link" data-quiz-id="${q.id}" style="cursor:pointer;">
                        <span style="flex:1;display:flex;align-items:center;gap:6px;">
                            <span style="font-size:12px;">🧩</span>
                            <span style="font-size:12px;">${escHtml(q.title)}</span>
                        </span>
                        <span style="font-size:10px;color:rgba(255,255,255,.35);">${q.question_count} Fr.</span>
                        ${q.best_passed ? '<span style="font-size:10px;color:#22c55e;">✓</span>' : ''}
                    </div>
                `).join('')}
            `;

            sidebar.insertBefore(section, footer);

            section.querySelectorAll('.gl-quiz-link').forEach(el => {
                el.addEventListener('click', () => {
                    document.body.classList.remove('gl-immersive');
                    if (typeof Layout !== 'undefined' && Layout.showShell) Layout.showShell();
                    if (typeof Router !== 'undefined') {
                        Router.navigate('/quiz/' + el.dataset.quizId);
                    } else {
                        location.hash = '/quiz/' + el.dataset.quizId;
                    }
                });
            });
        } catch (e) {
            console.warn('Quiz sidebar:', e);
        }
    }

    function escHtml(s) {
        const d = document.createElement('div');
        d.textContent = s || '';
        return d.innerHTML;
    }

    // Poll alle 500ms bis Sidebar da ist, dann stoppen
    const iv = setInterval(() => {
        checkAndLoad();
    }, 500);

    // Auch auf Hash-Änderungen reagieren
    window.addEventListener('hashchange', () => { quizzesLoaded = false; lastCourseId = null; });
    window.addEventListener('popstate', () => { quizzesLoaded = false; lastCourseId = null; });
})();
