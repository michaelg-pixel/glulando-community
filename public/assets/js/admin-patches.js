/**
 * glulando SPA — Admin Button Patches v2
 * FIX: Alle Admin-CRUD-Calls verwenden /admin/ Prefix
 * Ersetzt prompt()-Aufrufe durch Editor-Modals
 * Fixt toggle/delete Buttons mit korrekten Endpoints
 *
 * Laedt NACH admin-pages.js und admin-editors.js
 * REGEL: < 200 Zeilen!
 */

// ═══════════════════════════════════════════════════
// HELPER: Buttons in Tabellen fixen (nach Seiten-Render)
// ═══════════════════════════════════════════════════
function fixAdminButtons(selector, fixFn) {
    setTimeout(() => {
        document.querySelectorAll(selector).forEach(btn => {
            if (btn.dataset.fixed) return;
            btn.dataset.fixed = '1';
            const newBtn = btn.cloneNode(true);
            newBtn.dataset.fixed = '1';
            btn.parentNode.replaceChild(newBtn, btn);
            fixFn(newBtn);
        });
    }, 150);
}

// ═══════════════════════════════════════════════════
// PATCH: PageAdminCourses
// ═══════════════════════════════════════════════════
const _origCourses = window.PageAdminCourses;
window.PageAdminCourses = async function(p, el) {
    if (_origCourses) await _origCourses(p, el);
    setTimeout(() => {
        // "Neuer Kurs" → Editor Modal
        const addBtn = document.getElementById('add-course-btn');
        if (addBtn && !addBtn.dataset.fixed) {
            addBtn.dataset.fixed = '1';
            const nb = addBtn.cloneNode(true); nb.dataset.fixed = '1';
            addBtn.parentNode.replaceChild(nb, addBtn);
            nb.addEventListener('click', () => openCourseEditor(null, {}, () => Router.navigate('/admin/courses')));
        }

        // Toggle Publish → /admin/courses/{id}/publish
        fixAdminButtons('.toggle-publish', (btn) => {
            btn.addEventListener('click', async () => {
                const newStatus = btn.dataset.pub === '1' ? 'draft' : 'published';
                await API.patch(`/admin/courses/${btn.dataset.id}/publish`, { status: newStatus });
                Toast.success('Status geaendert!'); Router.navigate('/admin/courses');
            });
        });

        // Delete → /admin/courses/{id}
        fixAdminButtons('.del-course', (btn) => {
            btn.addEventListener('click', async () => {
                if (!confirm('Kurs wirklich loeschen?')) return;
                await API.del(`/admin/courses/${btn.dataset.id}`);
                Toast.success('Geloescht!'); Router.navigate('/admin/courses');
            });
        });

        // Edit-Buttons hinzufuegen
        document.querySelectorAll('.toggle-publish').forEach(btn => {
            const row = btn.closest('tr');
            if (!row || row.querySelector('.edit-course')) return;
            const editBtn = document.createElement('button');
            editBtn.className = 'btn btn-ghost btn-sm edit-course';
            editBtn.textContent = '✏️'; editBtn.title = 'Bearbeiten';
            editBtn.addEventListener('click', async () => {
                const data = await API.get(`/courses/${btn.dataset.id}`);
                if (data?.course) openCourseEditor(btn.dataset.id, { ...data.course, video_ids: data.videos || [] }, () => Router.navigate('/admin/courses'));
            });
            btn.parentNode.insertBefore(editBtn, btn);
        });
    }, 150);
};
if (typeof Router !== 'undefined') Router.add('/admin/courses', window.PageAdminCourses, { auth: true, admin: true });

// ═══════════════════════════════════════════════════
// PATCH: PageAdminWebinars
// ═══════════════════════════════════════════════════
const _origWebinars = window.PageAdminWebinars;
window.PageAdminWebinars = async function(p, el) {
    if (_origWebinars) await _origWebinars(p, el);
    setTimeout(() => {
        const addBtn = document.getElementById('add-webinar-btn');
        if (addBtn && !addBtn.dataset.fixed) {
            addBtn.dataset.fixed = '1';
            const nb = addBtn.cloneNode(true); nb.dataset.fixed = '1';
            addBtn.parentNode.replaceChild(nb, addBtn);
            nb.addEventListener('click', () => openWebinarEditor(null, {}, () => Router.navigate('/admin/webinars')));
        }
        fixAdminButtons('.del-webinar', (btn) => {
            btn.addEventListener('click', async () => {
                if (!confirm('Webinar loeschen?')) return;
                await API.del(`/admin/webinars/${btn.dataset.id}`);
                Toast.success('Geloescht!'); Router.navigate('/admin/webinars');
            });
        });
    }, 150);
};
if (typeof Router !== 'undefined') Router.add('/admin/webinars', window.PageAdminWebinars, { auth: true, admin: true });

// ═══════════════════════════════════════════════════
// PATCH: PageAdminVSLs
// ═══════════════════════════════════════════════════
const _origVSLs = window.PageAdminVSLs;
window.PageAdminVSLs = async function(p, el) {
    if (_origVSLs) await _origVSLs(p, el);
    setTimeout(() => {
        const addBtn = document.getElementById('add-vsl-btn');
        if (addBtn && !addBtn.dataset.fixed) {
            addBtn.dataset.fixed = '1';
            const nb = addBtn.cloneNode(true); nb.dataset.fixed = '1';
            addBtn.parentNode.replaceChild(nb, addBtn);
            nb.addEventListener('click', () => openVslEditor(null, {}, () => Router.navigate('/admin/vsls')));
        }
        fixAdminButtons('.del-vsl', (btn) => {
            btn.addEventListener('click', async () => {
                if (!confirm('VSL loeschen?')) return;
                await API.del(`/admin/vsls/${btn.dataset.id}`);
                Toast.success('Geloescht!'); Router.navigate('/admin/vsls');
            });
        });
    }, 150);
};
if (typeof Router !== 'undefined') Router.add('/admin/vsls', window.PageAdminVSLs, { auth: true, admin: true });
