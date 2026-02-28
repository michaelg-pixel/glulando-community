/**
 * glulando SPA — Admin Extended Pages
 * Wird nach pages.js geladen
 * 
 * Courses, Webinars, VSLs, Analytics, Support Management
 * 
 * UPDATE 28.02.2026: Komplett neu geschrieben
 */

// ═══════════════════════════════════════════════════
// ADMIN: KURSE VERWALTEN
// ═══════════════════════════════════════════════════
async function PageAdminCourses(_, el) {
    Layout.setTitle('Kurse verwalten');
    el.innerHTML = `
    <div class="flex justify-between items-center mb-4">
        <h1 class="page-title" style="margin:0">📚 Kurse verwalten</h1>
        <button class="btn btn-primary" id="add-course-btn">${icon('plus')} Neuer Kurs</button>
    </div>
    <div id="admin-courses"><div class="skeleton" style="height:300px"></div></div>`;

    async function loadCourses() {
        const data = await API.get('/admin/courses');
        const area = document.getElementById('admin-courses');

        if (!data?.courses?.length) {
            area.innerHTML = '<div class="empty-state"><div class="icon">📚</div><h3>Noch keine Kurse</h3><p>Erstelle deinen ersten Kurs!</p></div>';
            return;
        }

        area.innerHTML = '<div class="card"><div class="table-wrap"><table>' +
            '<thead><tr><th>Titel</th><th>Videos</th><th>Zugang</th><th>Status</th><th>Erstellt</th><th>Aktionen</th></tr></thead><tbody>' +
            data.courses.map(c => `
                <tr>
                    <td class="font-semibold">${H.esc(c.title)}</td>
                    <td>${c.video_count || 0}</td>
                    <td><span class="badge badge-${c.access_level === 'premium' ? 'warning' : 'success'}">${c.access_level || 'free'}</span></td>
                    <td><span class="badge badge-${c.published ? 'success' : 'neutral'}">${c.published ? 'Live' : 'Entwurf'}</span></td>
                    <td class="text-sm text-muted">${c.created_at ? new Date(c.created_at).toLocaleDateString('de-DE') : '-'}</td>
                    <td>
                        <button class="btn btn-ghost btn-sm toggle-publish" data-id="${c.id}" data-pub="${c.published ? 1 : 0}">${c.published ? '📴' : '📡'}</button>
                        <button class="btn btn-danger btn-sm del-course" data-id="${c.id}">✕</button>
                    </td>
                </tr>
            `).join('') +
            '</tbody></table></div></div>';

        area.querySelectorAll('.toggle-publish').forEach(b => {
            b.addEventListener('click', async () => {
                await API.patch(`/courses/${b.dataset.id}`, { published: b.dataset.pub === '1' ? false : true });
                Toast.success('Status geaendert!'); loadCourses();
            });
        });
        area.querySelectorAll('.del-course').forEach(b => {
            b.addEventListener('click', async () => {
                if (!confirm('Kurs wirklich loeschen?')) return;
                await API.del(`/courses/${b.dataset.id}`);
                Toast.success('Geloescht!'); loadCourses();
            });
        });
    }

    document.getElementById('add-course-btn').addEventListener('click', async () => {
        const title = prompt('Kurs-Titel:');
        if (!title) return;
        const res = await API.post('/courses', { title, description: '', access_level: 'free' });
        if (res) { Toast.success('Kurs erstellt!'); loadCourses(); }
    });

    loadCourses();
}

// ═══════════════════════════════════════════════════
// ADMIN: WEBINARE VERWALTEN
// ═══════════════════════════════════════════════════
async function PageAdminWebinars(_, el) {
    Layout.setTitle('Webinare verwalten');
    el.innerHTML = `
    <div class="flex justify-between items-center mb-4">
        <h1 class="page-title" style="margin:0">🎥 Webinare verwalten</h1>
        <button class="btn btn-primary" id="add-webinar-btn">${icon('plus')} Neues Webinar</button>
    </div>
    <div id="admin-webinars"><div class="skeleton" style="height:300px"></div></div>`;

    async function loadWebinars() {
        const data = await API.get('/admin/webinars');
        const area = document.getElementById('admin-webinars');

        if (!data?.webinars?.length) {
            area.innerHTML = '<div class="empty-state"><div class="icon">🎥</div><h3>Noch keine Webinare</h3></div>';
            return;
        }

        area.innerHTML = '<div class="card"><div class="table-wrap"><table>' +
            '<thead><tr><th>Titel</th><th>Typ</th><th>Status</th><th>Geplant</th><th>Registrierungen</th><th>Aktionen</th></tr></thead><tbody>' +
            data.webinars.map(w => `
                <tr>
                    <td class="font-semibold">${H.esc(w.title)}</td>
                    <td><span class="badge badge-info">${w.type || 'evergreen'}</span></td>
                    <td><span class="badge badge-${w.status === 'live' ? 'danger' : w.status === 'active' ? 'success' : 'neutral'}">${w.status}</span></td>
                    <td class="text-sm">${w.scheduled_at ? new Date(w.scheduled_at).toLocaleDateString('de-DE') : 'Evergreen'}</td>
                    <td>${w.registrations_count ?? 0}</td>
                    <td><button class="btn btn-danger btn-sm del-webinar" data-id="${w.id}">✕</button></td>
                </tr>
            `).join('') +
            '</tbody></table></div></div>';

        area.querySelectorAll('.del-webinar').forEach(b => {
            b.addEventListener('click', async () => {
                if (!confirm('Webinar loeschen?')) return;
                await API.del(`/webinars/${b.dataset.id}`);
                Toast.success('Geloescht!'); loadWebinars();
            });
        });
    }

    document.getElementById('add-webinar-btn').addEventListener('click', async () => {
        const title = prompt('Webinar-Titel:');
        if (!title) return;
        const res = await API.post('/webinars', { title, type: 'evergreen', status: 'draft' });
        if (res) { Toast.success('Webinar erstellt!'); loadWebinars(); }
    });

    loadWebinars();
}

// ═══════════════════════════════════════════════════
// ADMIN: VSLs VERWALTEN
// ═══════════════════════════════════════════════════
async function PageAdminVSLs(_, el) {
    Layout.setTitle('VSLs verwalten');
    el.innerHTML = `
    <div class="flex justify-between items-center mb-4">
        <h1 class="page-title" style="margin:0">🎬 VSL-Verwaltung</h1>
        <button class="btn btn-primary" id="add-vsl-btn">${icon('plus')} Neue VSL</button>
    </div>
    <div id="admin-vsls"><div class="skeleton" style="height:300px"></div></div>`;

    async function loadVSLs() {
        const data = await API.get('/admin/vsls');
        const area = document.getElementById('admin-vsls');

        if (!data?.vsls?.length) {
            area.innerHTML = '<div class="empty-state"><div class="icon">🎬</div><h3>Noch keine VSLs</h3><p>Video Sales Letters fuer mehr Conversions!</p></div>';
            return;
        }

        area.innerHTML = '<div class="card"><div class="table-wrap"><table>' +
            '<thead><tr><th>Titel</th><th>CTA-Delay</th><th>Status</th><th>Views</th><th>Aktionen</th></tr></thead><tbody>' +
            data.vsls.map(v => `
                <tr>
                    <td class="font-semibold">${H.esc(v.title)}</td>
                    <td>${v.cta_delay_seconds ?? 0}s</td>
                    <td><span class="badge badge-${v.active ? 'success' : 'neutral'}">${v.active ? 'Aktiv' : 'Inaktiv'}</span></td>
                    <td>${v.view_count ?? 0}</td>
                    <td><button class="btn btn-danger btn-sm del-vsl" data-id="${v.id}">✕</button></td>
                </tr>
            `).join('') +
            '</tbody></table></div></div>';

        area.querySelectorAll('.del-vsl').forEach(b => {
            b.addEventListener('click', async () => {
                if (!confirm('VSL loeschen?')) return;
                await API.del(`/vsls/${b.dataset.id}`);
                Toast.success('Geloescht!'); loadVSLs();
            });
        });
    }

    document.getElementById('add-vsl-btn').addEventListener('click', async () => {
        const title = prompt('VSL-Titel:');
        if (!title) return;
        const res = await API.post('/vsls', { title, cta_delay_seconds: 300 });
        if (res) { Toast.success('VSL erstellt!'); loadVSLs(); }
    });

    loadVSLs();
}

// ═══════════════════════════════════════════════════
// ADMIN: ANALYTICS
// ═══════════════════════════════════════════════════
async function PageAdminAnalytics(_, el) {
    Layout.setTitle('Analytics');
    el.innerHTML = '<h1 class="page-title">📊 Analytics (30 Tage)</h1><div id="admin-analytics"><div class="skeleton" style="height:400px"></div></div>';

    const data = await API.get('/admin/analytics');
    const area = document.getElementById('admin-analytics');

    const sparkline = (points, color) => {
        if (!points?.length) return '<span class="text-muted text-sm">Keine Daten</span>';
        const max = Math.max(...points.map(p => p.count), 1);
        const w = 200, h = 40;
        const path = points.map((p, i) => {
            const x = (i / Math.max(points.length - 1, 1)) * w;
            const y = h - (p.count / max) * h;
            return (i === 0 ? 'M' : 'L') + x + ',' + y;
        }).join(' ');
        return `<svg width="${w}" height="${h}" style="overflow:visible;"><path d="${path}" fill="none" stroke="${color || '#3B82F6'}" stroke-width="2"/></svg>`;
    };

    area.innerHTML = `
    <div class="grid-2 mb-4">
        <div class="card"><div class="card-header"><h3>👥 Member-Wachstum</h3></div><div class="card-body">${sparkline(data?.member_growth, '#10B981')}</div></div>
        <div class="card"><div class="card-header"><h3>📝 Post-Aktivitaet</h3></div><div class="card-body">${sparkline(data?.post_activity, '#3B82F6')}</div></div>
    </div>
    <div class="grid-2 mb-4">
        <div class="card"><div class="card-header"><h3>🤖 KI-Chat Nutzung</h3></div><div class="card-body">${sparkline(data?.chat_activity, '#8B5CF6')}</div></div>
        <div class="card">
            <div class="card-header"><h3>💰 Credit-Verbrauch nach Feature</h3></div>
            <div class="card-body">
                ${(data?.credits_by_feature || []).map(c => `
                    <div class="flex justify-between items-center mb-2">
                        <span class="text-sm">${H.esc(c.description || '-')}</span>
                        <span class="font-semibold text-sm">${c.total ?? 0}</span>
                    </div>
                `).join('') || '<span class="text-muted text-sm">Noch keine Daten</span>'}
            </div>
        </div>
    </div>
    <div class="card">
        <div class="card-header"><h3>📚 Kurs-Fortschritt</h3></div>
        <div class="card-body">
            ${(data?.course_progress || []).length ? '<div class="table-wrap"><table><thead><tr><th>Kurs</th><th>Eingeschrieben</th><th>Abgeschlossen</th><th>Rate</th></tr></thead><tbody>' +
            data.course_progress.map(c => `
                <tr>
                    <td class="font-semibold">${H.esc(c.title)}</td>
                    <td>${c.enrolled ?? 0}</td>
                    <td>${c.completed ?? 0}</td>
                    <td>${c.enrolled > 0 ? Math.round((c.completed / c.enrolled) * 100) : 0}%</td>
                </tr>
            `).join('') + '</tbody></table></div>' : '<span class="text-muted text-sm">Noch keine Kursdaten</span>'}
        </div>
    </div>`;
}

// ═══════════════════════════════════════════════════
// ADMIN: SUPPORT-VERWALTUNG
// ═══════════════════════════════════════════════════
async function PageAdminSupport(_, el) {
    Layout.setTitle('Support');
    el.innerHTML = '<h1 class="page-title">🎧 Support-Verwaltung</h1><div id="admin-support"><div class="skeleton" style="height:400px"></div></div>';

    const data = await API.get('/admin/support/tickets');
    const area = document.getElementById('admin-support');

    const sc = {};
    (data?.tickets || []).forEach(t => { sc[t.status] = (sc[t.status] || 0) + 1; });

    area.innerHTML = `
    <div class="kpi-grid mb-4">
        <div class="card kpi-card"><div class="kpi-label">Gesamt</div><div class="kpi-value">${data?.tickets?.length ?? 0}</div></div>
        <div class="card kpi-card"><div class="kpi-label">Offen</div><div class="kpi-value" style="color:var(--warning);">${sc.open ?? 0}</div></div>
        <div class="card kpi-card"><div class="kpi-label">In Bearbeitung</div><div class="kpi-value">${sc.in_progress ?? 0}</div></div>
        <div class="card kpi-card"><div class="kpi-label">Geloest</div><div class="kpi-value" style="color:var(--success);">${sc.resolved ?? 0}</div></div>
    </div>
    <div class="card"><div class="table-wrap"><table>
        <thead><tr><th>Betreff</th><th>Von</th><th>Status</th><th>Prioritaet</th><th>Erstellt</th><th>Aktion</th></tr></thead>
        <tbody>
            ${(data?.tickets || []).map(t => `
                <tr>
                    <td class="font-semibold">${H.esc(t.subject)}</td>
                    <td class="text-sm">${H.esc(t.user_name || t.user_email || '')}</td>
                    <td><span class="badge badge-${t.status === 'open' ? 'warning' : t.status === 'resolved' ? 'success' : 'info'}">${t.status}</span></td>
                    <td><span class="badge badge-${t.priority === 'high' ? 'danger' : t.priority === 'medium' ? 'warning' : 'neutral'}">${t.priority || 'normal'}</span></td>
                    <td class="text-sm text-muted">${t.created_at ? new Date(t.created_at).toLocaleDateString('de-DE') : '-'}</td>
                    <td>
                        <select class="form-select" style="width:auto;padding:4px 8px;font-size:12px;" onchange="API.patch('/admin/support/tickets/${t.id}', {status: this.value}).then(()=>Toast.success('Aktualisiert!'))">
                            <option value="open" ${t.status === 'open' ? 'selected' : ''}>Offen</option>
                            <option value="in_progress" ${t.status === 'in_progress' ? 'selected' : ''}>In Bearbeitung</option>
                            <option value="resolved" ${t.status === 'resolved' ? 'selected' : ''}>Geloest</option>
                            <option value="closed" ${t.status === 'closed' ? 'selected' : ''}>Geschlossen</option>
                        </select>
                    </td>
                </tr>
            `).join('') || '<tr><td colspan="6" class="text-muted" style="text-align:center;padding:32px;">Keine Tickets</td></tr>'}
        </tbody>
    </table></div></div>`;
}

// ═══════════════════════════════════════════════════
// REGISTER ADMIN ROUTES
// ═══════════════════════════════════════════════════
Router.add('/admin/courses', PageAdminCourses, { auth: true, admin: true });
Router.add('/admin/webinars', PageAdminWebinars, { auth: true, admin: true });
Router.add('/admin/vsls', PageAdminVSLs, { auth: true, admin: true });
Router.add('/admin/analytics', PageAdminAnalytics, { auth: true, admin: true });
Router.add('/admin/support', PageAdminSupport, { auth: true, admin: true });
