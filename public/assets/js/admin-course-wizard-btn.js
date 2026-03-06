/**
 * glulando.de — Course Wizard Button Patch v1.0
 * Fuegt den "KI Kurs erstellen"-Button zur Kursseite hinzu
 * Laeuft nach admin-pages.js und admin-course-wizard.js
 */

(function() {
    const origPageAdminCourses = window.PageAdminCourses;
    if (!origPageAdminCourses) return;

    window.PageAdminCourses = async function(params, el) {
        await origPageAdminCourses(params, el);

        // KI-Wizard-Button einfuegen (neben "Neuer Kurs")
        const addBtn = document.getElementById('add-course-btn');
        if (!addBtn || document.getElementById('ai-course-wizard-btn')) return;

        const wizBtn = document.createElement('button');
        wizBtn.id = 'ai-course-wizard-btn';
        wizBtn.className = 'btn';
        wizBtn.style.cssText = 'background:linear-gradient(135deg,#10b981,#3b82f6);color:#fff;border:none;font-weight:600;margin-right:8px;';
        wizBtn.innerHTML = '🎬 KI-Kurs erstellen';
        wizBtn.addEventListener('click', () => {
            if (window.CourseWizard) CourseWizard.open();
            else if (window.AdminVideoKurs) AdminVideoKurs.generate(() => { if (typeof loadPage === 'function') loadPage('courses'); });
        });

        addBtn.parentNode.insertBefore(wizBtn, addBtn);
    };

    // Route neu registrieren
    if (window.Router?.add) {
        Router.add('/admin/courses', window.PageAdminCourses, { auth: true, admin: true });
    }
})();
