/**
 * glulando — Course Quiz Sidebar Patch v1.0
 * Lädt Quizze für den aktuellen Kurs und zeigt sie in der Sidebar
 */
(function() {
    'use strict';

    // Original PageCourseDetail patchen — nach Render Quizze laden
    const origRoute = Router.routes?.find(r => r.path === '/courses/:id');
    if (!origRoute) return;

    const origHandler = origRoute.handler;
    origRoute.handler = async function(params, el) {
        await origHandler(params, el);
        // Sidebar existiert jetzt — Quizze laden
        const courseId = params.id;
        loadSidebarQuizzes(courseId, el);
    };

    async function loadSidebarQuizzes(courseId, el) {
        try {
            const data = await API.get(`/quizzes/course/${courseId}`);
            const quizzes = (data?.quizzes || []).filter(q => q.question_count > 0);
            if (!quizzes.length) return;

            const sidebar = el.querySelector('.gl-player-sidebar');
            const footer = sidebar?.querySelector('.gl-sidebar-footer');
            if (!sidebar || !footer) return;

            // Quiz-Abschnitt HTML
            const section = document.createElement('div');
            section.innerHTML = `
                <div style="padding:8px 16px 4px;font-size:10px;color:rgba(255,255,255,.28);text-transform:uppercase;letter-spacing:.9px;margin-top:8px;border-top:1px solid rgba(255,255,255,.08);padding-top:12px;">
                    🧩 Wissenstests
                </div>
                ${quizzes.map(q => `
                    <div class="gl-sidebar-item gl-quiz-item" data-quiz-id="${q.id}" style="cursor:pointer;">
                        <span style="flex:1;display:flex;align-items:center;gap:6px;">
                            <span style="font-size:12px;">🧩</span>
                            ${H.esc(q.title)}
                        </span>
                        <span style="font-size:10px;color:rgba(255,255,255,.35);">${q.question_count} Fr.</span>
                        ${q.best_passed ? '<span style="font-size:10px;color:#22c55e">✓</span>' : ''}
                    </div>
                `).join('')}
            `;

            // Vor Footer einfügen
            sidebar.insertBefore(section, footer);

            // Klick-Handler: Quiz starten
            section.querySelectorAll('.gl-quiz-item').forEach(item => {
                item.addEventListener('click', () => {
                    document.body.classList.remove('gl-immersive');
                    Router.navigate(`/quiz/${item.dataset.quizId}`);
                });
            });
        } catch (e) {
            console.warn('Quiz sidebar load failed:', e);
        }
    }
})();
