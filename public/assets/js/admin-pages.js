/**
 * glulando SPA — Admin Extended Pages
 * Fehlende Admin-Seiten: Kurse, Webinare, VSLs, Analytics, Support, Domains, Legal
 * Wird nach pages.js geladen
 */

// ═══════════════════════════════════════════════════
// ADMIN: KURSE
// ═══════════════════════════════════════════════════
async function PageAdminCourses(_, el) {
    Layout.setTitle('Kurse verwalten');
    el.innerHTML = `
    <div class="flex justify-between items-center mb-4">
        <h1 class="page-title" style="margin:0">📚 Kurse verwalten</h1>
        <button class="btn btn-primary" id="add-course">${icon('plus')} Neuer Kurs</button>
    </div>
    <div id="admin-courses"><div class="skeleton" style="height:300px"></div></div>`;

    async function loadCourses() {
        const data = await API.get('/courses');
        const area = document.getElementById('admin-courses');

        if (!(data?.courses || []).length) {
            area.innerHTML = '<div class="empty-state"><div class="icon">📚</div><h3>Noch keine Kurse</h3><p>Erstelle deinen ersten Kurs!</p></div>';
            return;
        }

        area.innerHTML = `<div class="card"><div class="table-wrap"><table>
            <thead><tr><th>Titel</th><th>Videos</th><th>Level</th><th>Status</th><th>Aktionen</th></tr></thead>
            <tbody>
                ${data.courses.map(c => `
                    <tr>
                        <td><div class="font-semibold">${H.esc(c.title)}</div><div class="text-sm text-muted">${H.truncate(c.description, 60)}</div></td>
                        <td>${c.video_count || 0}</td>
                        <td><span class="badge badge-neutral">${c.access_level || 'free'}</span></td>
                        <td><span class="badge ${c.published ? 'badge-success' : 'badge-warning'}">${c.published ? 'Live' : 'Entwurf'}</span></td>
                        <td>
                            <div class="flex gap-1">
                                <button class="btn btn-secondary btn-sm toggle-pub" data-id="${c.id}" data-pub="${c.published ? 0 : 1}">${c.published ? '⏸' : '▶'}</button>
                                <button class="btn btn-danger btn-sm del-course" data-id="${c.id}">✕</button>
                            </div>
                        </td>
                    </tr>
                `).join('')}
            </tbody>
        </table></div></div>`;

        area.querySelectorAll('.toggle-pub').forEach(b => {
            b.addEventListener('click', async () => {
                await API.patch(`/courses/${b.dataset.id}`, { published: parseInt(b.dataset.pub) });
                Toast.success('Status geändert!'); loadCourses();
            });
        });
        area.querySelectorAll('.del-course').forEach(b => {
            b.addEventListener('click', async () => {
                if (!confirm('Kurs wirklich löschen?')) return;
                await API.del(`/courses/${b.dataset.id}`);
                Toast.success('Gelöscht!'); loadCourses();
            });
        });
    }

    document.getElementById('add-course')?.addEventListener('click', async () => {
        const title = prompt('Kurs-Titel:');
        if (!title) return;
        const desc = prompt('Beschreibung:') || '';
        const res = await API.post('/courses', { title, description: desc, access_level: 'free' });
        if (res) { Toast.success('Kurs erstellt!'); loadCourses(); }
    });

    loadCourses();
}

// ═══════════════════════════════════════════════════
// ADMIN: WEBINARE
// ═══════════════════════════════════════════════════
async function PageAdminWebinars(_, el) {
    Layout.setTitle('Webinare verwalten');
    el.innerHTML = `
    <div class="flex justify-between items-center mb-4">
        <h1 class="page-title" style="margin:0">🎥 Webinare verwalten</h1>
        <button class="btn btn-primary" id="add-webinar">${icon('plus')} Neues Webinar</button>
    </div>
    <div id="admin-webinars"><div class="skeleton" style="height:300px"></div></div>`;

    async function loadWebinars() {
        const data = await API.get('/webinars');
        const area = document.getElementById('admin-webinars');

        if (!(data?.webinars || []).length) {
            area.innerHTML = '<div class="empty-state"><div class="icon">🎥</div><h3>Noch keine Webinare</h3></div>';
            return;
        }

        area.innerHTML = `<div class="card"><div class="table-wrap"><table>
            <thead><tr><th>Titel</th><th>Typ</th><th>Status</th><th>Registrierungen</th><th>Geplant</th><th>Aktionen</th></tr></thead>
            <tbody>
                ${data.webinars.map(w => `
                    <tr>
                        <td class="font-semibold">${H.esc(w.title)}</td>
                        <td><span class="badge badge-info">${w.type || 'evergreen'}</span></td>
                        <td><span class="badge ${w.status === 'live' ? 'badge-danger' : w.status === 'upcoming' ? 'badge-warning' : 'badge-neutral'}">${w.status}</span></td>
                        <td>${w.registrations_count || 0}</td>
                        <td class="text-sm text-muted">${w.scheduled_at ? new Date(w.scheduled_at).toLocaleString('de-DE') : '—'}</td>
                        <td>
                            <button class="btn btn-danger btn-sm del-webinar" data-id="${w.id}">✕</button>
                        </td>
                    </tr>
                `).join('')}
            </tbody>
        </table></div></div>`;

        area.querySelectorAll('.del-webinar').forEach(b => {
            b.addEventListener('click', async () => {
                if (!confirm('Webinar löschen?')) return;
                await API.del(`/webinars/${b.dataset.id}`);
                Toast.success('Gelöscht!'); loadWebinars();
            });
        });
    }

    document.getElementById('add-webinar')?.addEventListener('click', async () => {
        const title = prompt('Webinar-Titel:');
        if (!title) return;
        const res = await API.post('/webinars', { title, type: 'evergreen', status: 'draft' });
        if (res) { Toast.success('Webinar erstellt!'); loadWebinars(); }
    });

    loadWebinars();
}

// ═══════════════════════════════════════════════════
// ADMIN: VSLs
// ═══════════════════════════════════════════════════
async function PageAdminVSLs(_, el) {
    Layout.setTitle('VSLs');
    el.innerHTML = `
    <div class="flex justify-between items-center mb-4">
        <h1 class="page-title" style="margin:0">🎬 VSL-Verwaltung</h1>
        <button class="btn btn-primary" id="add-vsl">${icon('plus')} Neue VSL</button>
    </div>
    <div id="admin-vsls"><div class="skeleton" style="height:300px"></div></div>`;

    async function loadVSLs() {
        const data = await API.get('/vsls');
        const area = document.getElementById('admin-vsls');

        if (!(data?.vsls || []).length) {
            area.innerHTML = '<div class="empty-state"><div class="icon">🎬</div><h3>Noch keine VSLs</h3><p>VSL = Video Sales Letter — dein automatischer Verkaufstrichter.</p></div>';
            return;
        }

        area.innerHTML = `<div class="card"><div class="table-wrap"><table>
            <thead><tr><th>Titel</th><th>Views</th><th>CTA-Klicks</th><th>Status</th><th>Aktionen</th></tr></thead>
            <tbody>
                ${data.vsls.map(v => `
                    <tr>
                        <td class="font-semibold">${H.esc(v.title)}</td>
                        <td>${v.views_count || 0}</td>
                        <td>${v.cta_clicks || 0}</td>
                        <td><span class="badge ${v.published ? 'badge-success' : 'badge-warning'}">${v.published ? 'Live' : 'Entwurf'}</span></td>
                        <td><button class="btn btn-danger btn-sm del-vsl" data-id="${v.id}">✕</button></td>
                    </tr>
                `).join('')}
            </tbody>
        </table></div></div>`;

        area.querySelectorAll('.del-vsl').forEach(b => {
            b.addEventListener('click', async () => {
                if (!confirm('VSL löschen?')) return;
                await API.del(`/vsls/${b.dataset.id}`);
                Toast.success('Gelöscht!'); loadVSLs();
            });
        });
    }

    document.getElementById('add-vsl')?.addEventListener('click', async () => {
        const title = prompt('VSL-Titel:');
        if (!title) return;
        const res = await API.post('/vsls', { title });
        if (res) { Toast.success('VSL erstellt!'); loadVSLs(); }
    });

    loadVSLs();
}

// ═══════════════════════════════════════════════════
// ADMIN: ANALYTICS
// ═══════════════════════════════════════════════════
async function PageAdminAnalytics(_, el) {
    Layout.setTitle('Analytics');
    el.innerHTML = '<h1 class="page-title">📊 Analytics</h1><div id="admin-analytics"><div class="skeleton" style="height:400px"></div></div>';

    const data = await API.get('/admin/analytics');
    const area = document.getElementById('admin-analytics');

    const chartBar = (items, label) => {
        if (!items?.length) return '<p class="text-muted text-sm">Keine Daten</p>';
        const max = Math.max(...items.map(i => i.count || i.total || 0), 1);
        return items.map(i => {
            const val = i.count || i.total || 0;
            const pct = Math.round((val / max) * 100);
            const dateLabel = i.date ? new Date(i.date).toLocaleDateString('de-DE', { day: '2-digit', month: '2-digit' }) : H.esc(i.description || i.title || '');
            return `<div class="flex items-center gap-3 mb-2">
                <div class="text-sm" style="width:60px;">${dateLabel}</div>
                <div style="flex:1;height:24px;background:var(--border);border-radius:6px;overflow:hidden;">
                    <div style="width:${pct}%;height:100%;background:var(--primary);border-radius:6px;"></div>
                </div>
                <div class="text-sm font-semibold" style="width:40px;text-align:right;">${val}</div>
            </div>`;
        }).join('');
    };

    area.innerHTML = `
    <div class="grid-2 mb-4">
        <div class="card">
            <div class="card-header"><h3>📈 Neue Mitglieder (30 Tage)</h3></div>
            <div class="card-body">${chartBar(data?.member_growth)}</div>
        </div>
        <div class="card">
            <div class="card-header"><h3>💬 Community-Posts (30 Tage)</h3></div>
            <div class="card-body">${chartBar(data?.post_activity)}</div>
        </div>
    </div>
    <div class="grid-2 mb-4">
        <div class="card">
            <div class="card-header"><h3>🤖 KI-Chat Nachrichten (30 Tage)</h3></div>
            <div class="card-body">${chartBar(data?.chat_activity)}</div>
        </div>
        <div class="card">
            <div class="card-header"><h3>💰 Credit-Verbrauch (Top-Features)</h3></div>
            <div class="card-body">${chartBar(data?.credits_by_feature)}</div>
        </div>
    </div>
    ${(data?.course_progress || []).length ? `
    <div class="card">
        <div class="card-header"><h3>📚 Kurs-Fortschritt</h3></div>
        <div class="card-body"><div class="table-wrap"><table>
            <thead><tr><th>Kurs</th><th>Eingeschrieben</th><th>Abgeschlossen</th><th>Quote</th></tr></thead>
            <tbody>
                ${data.course_progress.map(c => {
                    const pct = c.enrolled > 0 ? Math.round((c.completed / c.enrolled) * 100) : 0;
                    return `<tr>
                        <td class="font-semibold">${H.esc(c.title)}</td>
                        <td>${c.enrolled}</td>
                        <td>${c.completed}</td>
                        <td><span class="badge ${pct >= 50 ? 'badge-success' : 'badge-warning'}">${pct}%</span></td>
                    </tr>`;
                }).join('')}
            </tbody>
        </table></div></div>
    </div>` : ''}`;
}

// ═══════════════════════════════════════════════════
// ADMIN: SUPPORT
// ═══════════════════════════════════════════════════
async function PageAdminSupport(_, el) {
    Layout.setTitle('Support');
    el.innerHTML = '<h1 class="page-title">🎧 Support-Verwaltung</h1><div id="admin-support"><div class="skeleton" style="height:400px"></div></div>';

    const data = await API.get('/admin/support/tickets');
    const area = document.getElementById('admin-support');

    const statusColors = { open: 'badge-warning', in_progress: 'badge-info', resolved: 'badge-success', closed: 'badge-neutral' };

    area.innerHTML = `
    <div class="kpi-grid mb-4">
        <div class="card kpi-card"><div class="kpi-label">Offen</div><div class="kpi-value">${data?.stats?.open ?? 0}</div></div>
        <div class="card kpi-card"><div class="kpi-label">In Bearbeitung</div><div class="kpi-value">${data?.stats?.in_progress ?? 0}</div></div>
        <div class="card kpi-card"><div class="kpi-label">Gelöst</div><div class="kpi-value">${data?.stats?.resolved ?? 0}</div></div>
        <div class="card kpi-card"><div class="kpi-label">Ø Antwortzeit</div><div class="kpi-value">${data?.stats?.avg_response_time || '—'}</div></div>
    </div>
    <div class="card"><div class="table-wrap"><table>
        <thead><tr><th>Betreff</th><th>Von</th><th>Status</th><th>Priorität</th><th>Erstellt</th><th>Aktion</th></tr></thead>
        <tbody>
            ${(data?.tickets || []).map(t => `
                <tr>
                    <td class="font-semibold">${H.esc(t.subject)}</td>
                    <td class="text-sm">${H.esc(t.user_name || t.user_email || '')}</td>
                    <td><span class="badge ${statusColors[t.status] || 'badge-neutral'}">${t.status}</span></td>
                    <td><span class="badge ${t.priority === 'high' ? 'badge-danger' : t.priority === 'medium' ? 'badge-warning' : 'badge-neutral'}">${t.priority || 'normal'}</span></td>
                    <td class="text-sm text-muted">${t.created_at ? H.ago(t.created_at) : '—'}</td>
                    <td>
                        <div class="flex gap-1">
                            ${t.status === 'open' ? `<button class="btn btn-info btn-sm ticket-action" data-id="${t.id}" data-status="in_progress">📝</button>` : ''}
                            ${t.status !== 'resolved' ? `<button class="btn btn-success btn-sm ticket-action" data-id="${t.id}" data-status="resolved">✓</button>` : ''}
                        </div>
                    </td>
                </tr>
            `).join('') || '<tr><td colspan="6" class="text-muted" style="text-align:center;padding:32px;">Keine Tickets</td></tr>'}
        </tbody>
    </table></div></div>`;

    area.querySelectorAll('.ticket-action').forEach(b => {
        b.addEventListener('click', async () => {
            await API.patch(`/admin/support/tickets/${b.dataset.id}`, { status: b.dataset.status });
            Toast.success('Ticket aktualisiert!'); Router.navigate('/admin/support');
        });
    });
}

// ═══════════════════════════════════════════════════
// MEMBER: SUPPORT TICKET DETAIL
// ═══════════════════════════════════════════════════
async function PageSupportDetail({ id }, el) {
    Layout.setTitle('Ticket');
    el.innerHTML = '<h1 class="page-title">Support-Ticket</h1><div id="ticket-detail"><div class="skeleton" style="height:300px"></div></div>';

    const data = await API.get(`/support/tickets/${id}`);
    const area = document.getElementById('ticket-detail');

    if (!data?.ticket) {
        area.innerHTML = '<div class="empty-state"><div class="icon">❌</div><h3>Ticket nicht gefunden</h3></div>';
        return;
    }

    const t = data.ticket;
    area.innerHTML = `
    <div class="card mb-4">
        <div class="card-body">
            <div class="flex justify-between items-center mb-4">
                <h2 style="font-size:18px;">${H.esc(t.subject)}</h2>
                <span class="badge ${t.status === 'resolved' ? 'badge-success' : t.status === 'open' ? 'badge-warning' : 'badge-info'}">${t.status}</span>
            </div>
            <div class="text-sm text-muted mb-4">Erstellt: ${t.created_at ? new Date(t.created_at).toLocaleString('de-DE') : '—'}</div>
        </div>
    </div>
    <div id="ticket-messages" class="mb-4">
        ${(data.messages || []).map(m => `
            <div class="card mb-2" style="${m.is_admin ? 'border-left:3px solid var(--primary);' : ''}">
                <div class="card-body">
                    <div class="flex justify-between items-center mb-2">
                        <span class="font-semibold text-sm">${m.is_admin ? '🛡️ Support' : '👤 Du'}</span>
                        <span class="text-sm text-muted">${m.created_at ? H.ago(m.created_at) : ''}</span>
                    </div>
                    <div class="text-sm">${H.esc(m.message || m.content || '')}</div>
                </div>
            </div>
        `).join('') || '<p class="text-muted text-sm">Keine Nachrichten</p>'}
    </div>
    ${t.status !== 'resolved' && t.status !== 'closed' ? `
    <div class="card">
        <div class="card-body">
            <textarea class="form-textarea" id="reply-msg" placeholder="Deine Antwort..."></textarea>
            <button class="btn btn-primary mt-3" id="send-reply">Antworten</button>
        </div>
    </div>` : ''}`;

    document.getElementById('send-reply')?.addEventListener('click', async () => {
        const msg = document.getElementById('reply-msg').value.trim();
        if (!msg) return;
        const res = await API.post(`/support/tickets/${id}/reply`, { message: msg });
        if (res) { Toast.success('Nachricht gesendet!'); Router.navigate(`/support/${id}`); }
    });
}

// ═══════════════════════════════════════════════════
// REGISTER ADMIN + MEMBER ROUTES
// ═══════════════════════════════════════════════════
Router.add('/admin/courses', PageAdminCourses, { auth: true, admin: true });
Router.add('/admin/webinars', PageAdminWebinars, { auth: true, admin: true });
Router.add('/admin/vsls', PageAdminVSLs, { auth: true, admin: true });
Router.add('/admin/analytics', PageAdminAnalytics, { auth: true, admin: true });
Router.add('/admin/support', PageAdminSupport, { auth: true, admin: true });
Router.add('/support/:id', PageSupportDetail, { auth: true });
