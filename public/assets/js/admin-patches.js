/**
 * glulando SPA — Admin Button Patches
 * Ersetzt die simplen prompt()-Aufrufe durch vollstaendige Editor-Modals.
 * Muss NACH admin-pages.js und admin-editors.js geladen werden.
 *
 * KURZ HALTEN! Nur Event-Handler-Overrides, keine neuen Pages.
 */

// Warte bis DOM ready, dann Buttons patchen
document.addEventListener('DOMContentLoaded', () => {
    // Nichts zu tun beim Laden — die Patches greifen wenn die Seiten gerendert werden
});

// ═══════════════════════════════════════════════════
// PATCH: PageAdminCourses — "Neuer Kurs" Button
// ═══════════════════════════════════════════════════
const _origPageAdminCourses = window.PageAdminCourses || null;

window.PageAdminCourses = async function(params, el) {
    // Original rendern
    if (_origPageAdminCourses) await _origPageAdminCourses(params, el);

    // Button-Handler ueberschreiben
    setTimeout(() => {
        const addBtn = document.getElementById('add-course-btn');
        if (addBtn) {
            // Alten Handler entfernen (durch Clone ersetzen)
            const newBtn = addBtn.cloneNode(true);
            addBtn.parentNode.replaceChild(newBtn, addBtn);

            newBtn.addEventListener('click', () => {
                openCourseEditor(null, {}, () => {
                    // Seite neu laden nach Speichern
                    Router.navigate('/admin/courses');
                });
            });
        }

        // Edit-Buttons zu bestehenden Kursen hinzufuegen
        document.querySelectorAll('.toggle-publish').forEach(btn => {
            const row = btn.closest('tr');
            if (!row || row.querySelector('.edit-course')) return;

            const editBtn = document.createElement('button');
            editBtn.className = 'btn btn-ghost btn-sm edit-course';
            editBtn.textContent = '✏️';
            editBtn.title = 'Bearbeiten';
            editBtn.addEventListener('click', async () => {
                const courseId = btn.dataset.id;
                const data = await API.get(`/courses/${courseId}`);
                if (data?.course) {
                    openCourseEditor(courseId, {
                        ...data.course,
                        video_ids: data.videos || [],
                    }, () => Router.navigate('/admin/courses'));
                }
            });
            btn.parentNode.insertBefore(editBtn, btn);
        });
    }, 100);
};

// Route neu registrieren
if (typeof Router !== 'undefined' && Router.add) {
    Router.add('/admin/courses', window.PageAdminCourses, { auth: true, admin: true });
}

// ═══════════════════════════════════════════════════
// PATCH: PageAdminWebinars — "Neues Webinar" Button
// ═══════════════════════════════════════════════════
const _origPageAdminWebinars = window.PageAdminWebinars || null;

window.PageAdminWebinars = async function(params, el) {
    if (_origPageAdminWebinars) await _origPageAdminWebinars(params, el);

    setTimeout(() => {
        const addBtn = document.getElementById('add-webinar-btn');
        if (addBtn) {
            const newBtn = addBtn.cloneNode(true);
            addBtn.parentNode.replaceChild(newBtn, addBtn);
            newBtn.addEventListener('click', () => {
                openWebinarEditor(null, {}, () => Router.navigate('/admin/webinars'));
            });
        }
    }, 100);
};

if (typeof Router !== 'undefined' && Router.add) {
    Router.add('/admin/webinars', window.PageAdminWebinars, { auth: true, admin: true });
}

// ═══════════════════════════════════════════════════
// PATCH: PageAdminVSLs — "Neue VSL" Button
// ═══════════════════════════════════════════════════
const _origPageAdminVSLs = window.PageAdminVSLs || null;

window.PageAdminVSLs = async function(params, el) {
    if (_origPageAdminVSLs) await _origPageAdminVSLs(params, el);

    setTimeout(() => {
        const addBtn = document.getElementById('add-vsl-btn');
        if (addBtn) {
            const newBtn = addBtn.cloneNode(true);
            addBtn.parentNode.replaceChild(newBtn, addBtn);
            newBtn.addEventListener('click', () => {
                openVslEditor(null, {}, () => Router.navigate('/admin/vsls'));
            });
        }
    }, 100);
};

if (typeof Router !== 'undefined' && Router.add) {
    Router.add('/admin/vsls', window.PageAdminVSLs, { auth: true, admin: true });
}
