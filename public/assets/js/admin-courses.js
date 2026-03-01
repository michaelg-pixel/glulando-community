/**
 * glulando — Admin Kurse v1.0
 * Seite: /admin/courses (#15)
 * CRUD: Erstellen, Bearbeiten, Löschen, Veröffentlichen
 */

async function PageAdminCourses(_, el) {
    Layout.setTitle('Kurse verwalten');
    el.innerHTML = `
        <div class="flex justify-between items-center mb-4">
            <h1 class="page-title" style="margin:0">Kurse verwalten</h1>
            <button class="btn btn-primary" id="new-course-btn">${icon('plus')} Neuer Kurs</button>
        </div>
        <div id="courses-list"><div class="skeleton" style="height:300px"></div></div>
        <div class="modal-backdrop hidden" id="course-modal-bg">
            <div class="modal-content">
                <div class="modal-header"><h3 id="course-modal-title">Kurs erstellen</h3><button class="btn-icon" id="close-course-modal">${icon('close')}</button></div>
                <div class="modal-body" id="course-modal-body"></div>
            </div>
        </div>`;

    loadCourses();
    document.getElementById('new-course-btn').addEventListener('click', () => showCourseForm());
    document.getElementById('close-course-modal').addEventListener('click', closeCourseModal);
    document.getElementById('course-modal-bg').addEventListener('click', (e) => { if (e.target.id === 'course-modal-bg') closeCourseModal(); });
}

async function loadCourses() {
    const data = await API.get('/admin/courses');
    const list = document.getElementById('courses-list');
    const courses = data?.courses || data || [];

    if (!courses.length) {
        list.innerHTML = '<div class="empty-state"><div class="icon">📚</div><h3>Noch keine Kurse</h3><p class="text-muted">Erstelle deinen ersten Kurs.</p></div>';
        return;
    }

    list.innerHTML = `<div class="card"><div class="table-wrap"><table>
        <thead><tr><th>Titel</th><th>Videos</th><th>Zugang</th><th>Status</th><th>Erstellt</th><th style="width:140px">Aktionen</th></tr></thead>
        <tbody>${courses.map(c => `<tr>
            <td class="font-semibold">${H.esc(c.title)}</td>
            <td>${c.video_count || c.videos_count || 0}</td>
            <td><span class="badge ${c.access_level === 'premium' ? 'badge-warning' : 'badge-success'}">${c.access_level || 'free'}</span></td>
            <td><span class="badge ${c.status === 'published' ? 'badge-success' : 'badge-neutral'}">${c.status || 'draft'}</span></td>
            <td class="text-muted text-sm">${c.created_at ? new Date(c.created_at).toLocaleDateString('de-DE') : '-'}</td>
            <td class="flex gap-2">
                <button class="btn btn-secondary btn-sm edit-course" data-id="${c.id}">Bearbeiten</button>
                <button class="btn btn-sm ${c.status === 'published' ? 'btn-ghost' : 'btn-primary'} toggle-course" data-id="${c.id}">${c.status === 'published' ? 'Entwurf' : 'Live'}</button>
                <button class="btn btn-ghost btn-sm del-course" data-id="${c.id}" style="color:var(--danger)">✕</button>
            </td>
        </tr>`).join('')}</tbody></table></div></div>`;

    list.querySelectorAll('.edit-course').forEach(b => b.addEventListener('click', () => showCourseForm(courses.find(c => c.id == b.dataset.id))));
    list.querySelectorAll('.toggle-course').forEach(b => b.addEventListener('click', async () => { await API.patch(`/admin/courses/${b.dataset.id}/publish`); loadCourses(); }));
    list.querySelectorAll('.del-course').forEach(b => b.addEventListener('click', async () => { if (confirm('Kurs wirklich loeschen?')) { await API.del(`/admin/courses/${b.dataset.id}`); Toast.success('Geloescht'); loadCourses(); } }));
}

function showCourseForm(course = null) {
    const isEdit = !!course;
    document.getElementById('course-modal-title').textContent = isEdit ? 'Kurs bearbeiten' : 'Neuer Kurs';
    document.getElementById('course-modal-body').innerHTML = `
        <div class="form-group"><label class="form-label">Titel</label><input class="form-input" id="cf-title" value="${H.esc(course?.title || '')}"></div>
        <div class="form-group"><label class="form-label">Beschreibung</label><textarea class="form-textarea" id="cf-desc" rows="3">${H.esc(course?.description || '')}</textarea></div>
        <div class="form-group"><label class="form-label">Thumbnail URL</label><input class="form-input" id="cf-thumb" value="${H.esc(course?.thumbnail_url || '')}" placeholder="https://..."></div>
        <div class="form-group"><label class="form-label">Zugangs-Level</label>
            <select class="form-input" id="cf-access"><option value="free" ${course?.access_level === 'free' ? 'selected' : ''}>Free</option><option value="premium" ${course?.access_level === 'premium' ? 'selected' : ''}>Premium</option><option value="vip" ${course?.access_level === 'vip' ? 'selected' : ''}>VIP</option></select></div>
        <button class="btn btn-primary btn-block mt-4" id="cf-save">${isEdit ? 'Speichern' : 'Erstellen'}</button>`;

    document.getElementById('course-modal-bg').classList.remove('hidden');
    document.getElementById('cf-save').addEventListener('click', async () => {
        const body = { title: document.getElementById('cf-title').value, description: document.getElementById('cf-desc').value, thumbnail_url: document.getElementById('cf-thumb').value, access_level: document.getElementById('cf-access').value };
        if (!body.title) { Toast.error('Titel erforderlich'); return; }
        const res = isEdit ? await API.patch(`/admin/courses/${course.id}`, body) : await API.post('/admin/courses', body);
        if (res) { Toast.success(isEdit ? 'Gespeichert' : 'Erstellt'); closeCourseModal(); loadCourses(); }
    });
}

function closeCourseModal() { document.getElementById('course-modal-bg')?.classList.add('hidden'); }

// Route registrieren
if (typeof Router !== 'undefined') {
    Router.add('/admin/courses', PageAdminCourses, { auth: true, admin: true });
}
