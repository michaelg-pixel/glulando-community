/**
 * glulando SPA — Admin Button Patches v3
 * FIX: Alle Admin-CRUD-Calls verwenden /admin/ Prefix
 * NEU: 🎬 Videokurs mit KI Button auf Kursseite
 */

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
// PATCH: PageAdminCourses — + KI-Videokurs Button
// ═══════════════════════════════════════════════════
const _origCourses = window.PageAdminCourses;
window.PageAdminCourses = async function(p, el) {
    if (_origCourses) await _origCourses(p, el);
    setTimeout(() => {
        const addBtn = document.getElementById('add-course-btn');
        if (addBtn && !addBtn.dataset.fixed) {
            addBtn.dataset.fixed = '1';
            const nb = addBtn.cloneNode(true); nb.dataset.fixed = '1';
            addBtn.parentNode.replaceChild(nb, addBtn);
            nb.addEventListener('click', () => openCourseEditor(null, {}, () => Router.navigate('/admin/courses')));

            // 🎬 KI-Videokurs Button daneben einfuegen
            if (!document.getElementById('ki-videokurs-btn')) {
                const kiBtn = document.createElement('button');
                kiBtn.id = 'ki-videokurs-btn';
                kiBtn.className = 'btn btn-sm';
                kiBtn.style.cssText = 'background:linear-gradient(135deg,#10b981,#3b82f6);color:#fff;margin-right:8px;';
                kiBtn.innerHTML = '🎬 Videokurs mit KI';
                kiBtn.addEventListener('click', () => {
                    if (window.AdminVideoKurs) {
                        window.AdminVideoKurs.generate((result) => {
                            Toast.success('Videokurs erstellt! Seite wird neu geladen...');
                            setTimeout(() => Router.navigate('/admin/courses'), 1500);
                        });
                    } else {
                        Toast.error('Video-Kurs-Generator nicht geladen.');
                    }
                });
                nb.parentNode.insertBefore(kiBtn, nb);
            }
        }

        fixAdminButtons('.toggle-publish', (btn) => {
            btn.addEventListener('click', async () => {
                const newStatus = btn.dataset.pub === '1' ? 'draft' : 'published';
                await API.patch(`/admin/courses/${btn.dataset.id}/publish`, { status: newStatus });
                Toast.success('Status geaendert!'); Router.navigate('/admin/courses');
            });
        });

        fixAdminButtons('.del-course', (btn) => {
            btn.addEventListener('click', async () => {
                if (!confirm('Kurs wirklich loeschen?')) return;
                await API.del(`/admin/courses/${btn.dataset.id}`);
                Toast.success('Geloescht!'); Router.navigate('/admin/courses');
            });
        });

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
