/**
 * admin-course-quiz-patch.js v1.0
 * Haengt Quiz-Sektion in den Kurs-Editor ein (Module-Tab)
 * Laedt NACH admin-course-editor-v2.js + admin-course-quiz-assign.js
 */
(function() {
    if (!window.CourseQuizAssign) return;

    // Original openCourseEditor speichern
    const _origOpen = window.openCourseEditor;
    if (!_origOpen) return;

    window.openCourseEditor = function(courseId, courseData, onSave) {
        // Original aufrufen
        _origOpen(courseId, courseData, onSave);

        if (!courseId) return; // Nur bei Edit, nicht bei Neu

        // Warte auf Tab-Wechsel zu "Module" und injiziere Quiz-Sektion
        const observer = new MutationObserver(() => {
            const modList = document.getElementById('ce2-mod-list');
            if (!modList) return;
            // Schon injiziert?
            if (modList.parentNode.querySelector('#cqa-section')) return;

            // Quizzes laden und anhaengen
            CourseQuizAssign.loadQuizzes(courseId).then(() => {
                injectQuizSection(modList, courseId);
            });
        });

        // Beobachte Tab-Content Aenderungen
        setTimeout(() => {
            const tc = document.getElementById('ce2-tab-content');
            if (tc) observer.observe(tc, { childList: true, subtree: true });
        }, 100);
    };

    function injectQuizSection(modList, courseId) {
        const container = modList.parentNode;
        // Bestehende Section entfernen falls vorhanden
        container.querySelector('#cqa-section')?.remove();

        const section = document.createElement('div');
        section.id = 'cqa-section';
        section.innerHTML = CourseQuizAssign.renderSection(courseId);
        container.appendChild(section);

        CourseQuizAssign.bindEvents(section, courseId, () => {
            // Refresh: Quizzes neu laden und Section neu rendern
            CourseQuizAssign.loadQuizzes(courseId).then(() => {
                injectQuizSection(modList, courseId);
            });
        });
    }
})();
