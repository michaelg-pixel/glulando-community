/**
 * glulando SPA — Admin Extended Pages v3
 * UPDATE 01.03.2026 #10:
 * - Kurse: Vollständiger Editor mit Video-Management
 * - Webinare: EverWebinar-Editor mit allen Feldern
 * - VSLs: Conversion-Editor mit Live-Vorschau
 * - NEU: Landing Pages (Salespage, Opt-in, Funnel)
 * - Alle nutzen Modal-Editoren aus admin-editors.js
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
        const courses = data?.courses || [];
        if (!courses.length) {
            area.innerHTML = `<div class="empty-state"><div class="icon">📚</div><h3>Noch keine Kurse</h3><p class="text-muted">Erstelle deinen ersten Kurs mit dem Button oben.</p></div>`;
            return;
        }
        area.innerHTML = courses.map(c => `
            <div class="card mb-3" style="border-left:3px solid ${c.status === 'published' ? 'var(--success)' : 'var(--border)'};">
                <div class="card-body">
                    <div class="flex justify-between items-center">
                        <div style="flex:1;min-width:0;">
                            <div class="flex items-center gap-3 mb-2">
                                ${c.thumbnail_url ? `<img src="${H.esc(c.thumbnail_url)}" style="width:64px;height:42px;border-radius:6px;object-fit:cover;">` : '<div style="width:64px;height:42px;border-radius:6px;background:var(--bg-secondary);display:flex;align-items:center;justify-content:center;">📚</div>'}
                                <div>
                                    <div class="font-semibold" style="font-size:16px;">${H.esc(c.title)}</div>
                                    <div class="text-sm text-muted">${c.description ? H.truncate(c.description, 60) : 'Keine Beschreibung'}</div>
                                </div>
                            </div>
                            <div class="flex gap-2 flex-wrap">
                                <span class="badge badge-${c.status === 'published' ? 'success' : 'neutral'}">${c.status === 'published' ? '✅ Live' : '📝 Entwurf'}</span>
                                <span class="badge badge-${c.access_level === 'premium' ? 'warning' : c.access_level === 'free' ? 'success' : 'info'}">${c.access_level || 'member'}</span>
                                <span class="badge badge-neutral">${c.video_count || (c.video_ids ? (typeof c.video_ids === 'string' ? JSON.parse(c.video_ids) : c.video_ids).length : 0)} Videos</span>
                                ${c.category ? `<span class="badge badge-neutral">${H.esc(c.category)}</span>` : ''}
                            </div>
                        </div>
                        <div class="flex gap-2" style="flex-shrink:0;">
                            <button class="btn btn-secondary btn-sm edit-course" data-id="${c.id}" title="Bearbeiten">✏️</button>
                            <button class="btn btn-ghost btn-sm toggle-course" data-id="${c.id}" data-status="${c.status}" title="${c.status === 'published' ? 'Deaktivieren' : 'Veroeffentlichen'}">${c.status === 'published' ? '📴' : '📡'}</button>
                            <a href="/courses/${c.id}" target="_blank" class="btn btn-ghost btn-sm" title="Vorschau">👁</a>
                            <button class="btn btn-danger btn-sm del-course" data-id="${c.id}" title="Loeschen">✕</button>
                        </div>
                    </div>
                </div>
            </div>
        `).join('');

        area.querySelectorAll('.edit-course').forEach(b => {
            b.addEventListener('click', () => {
                const course = courses.find(c => c.id == b.dataset.id);
                openCourseEditor(b.dataset.id, course, loadCourses);
            });
        });
        area.querySelectorAll('.toggle-course').forEach(b => {
            b.addEventListener('click', async () => {
                const newStatus = b.dataset.status === 'published' ? 'draft' : 'published';
                await API.patch(`/admin/courses/${b.dataset.id}`, { status: newStatus });
                Toast.success(newStatus === 'published' ? 'Kurs veroeffentlicht!' : 'Kurs deaktiviert');
                loadCourses();
            });
        });
        area.querySelectorAll('.del-course').forEach(b => {
            b.addEventListener('click', async () => {
                if (!confirm('Kurs wirklich loeschen? Alle Lektionen gehen verloren.')) return;
                await API.del(`/admin/courses/${b.dataset.id}`);
                Toast.success('Kurs geloescht!');
                loadCourses();
            });
        });
    }

    document.getElementById('add-course-btn').addEventListener('click', () => {
        openCourseEditor(null, null, loadCourses);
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
        const webinars = data?.webinars || [];
        if (!webinars.length) {
            area.innerHTML = `<div class="empty-state"><div class="icon">🎥</div><h3>Noch keine Webinare</h3><p class="text-muted">Erstelle dein erstes EverWebinar-Style Webinar.</p></div>`;
            return;
        }
        area.innerHTML = webinars.map(w => `
            <div class="card mb-3" style="border-left:3px solid ${w.status === 'live' ? 'var(--danger)' : w.status === 'ended' ? 'var(--success)' : 'var(--warning)'};">
                <div class="card-body">
                    <div class="flex justify-between items-center">
                        <div style="flex:1;">
                            <div class="flex items-center gap-3 mb-2">
                                ${w.thumbnail_url ? `<img src="${H.esc(w.thumbnail_url)}" style="width:80px;height:48px;border-radius:6px;object-fit:cover;">` : '<div style="width:80px;height:48px;border-radius:6px;background:#111;display:flex;align-items:center;justify-content:center;color:#fff;">🎥</div>'}
                                <div>
                                    <div class="font-semibold" style="font-size:16px;">${H.esc(w.title)}</div>
                                    <div class="text-sm text-muted">${w.description ? H.truncate(w.description, 60) : ''}</div>
                                </div>
                            </div>
                            <div class="flex gap-2 flex-wrap">
                                <span class="badge badge-${w.status === 'live' ? 'danger' : w.status === 'ended' ? 'success' : 'warning'}">
                                    ${w.status === 'live' ? '🔴 Live' : w.status === 'ended' ? '✅ Beendet' : '📅 Geplant'}
                                </span>
                                <span class="badge badge-info">${w.type || 'evergreen'}</span>
                                ${w.duration_minutes ? `<span class="badge badge-neutral">${w.duration_minutes} Min</span>` : ''}
                                ${w.cta_url ? `<span class="badge badge-neutral">🎯 CTA</span>` : ''}
                                ${w.chat_enabled ? `<span class="badge badge-neutral">💬 Chat</span>` : ''}
                                ${w.fake_viewer_count > 0 ? `<span class="badge badge-neutral">👥 ${w.fake_viewer_count}</span>` : ''}
                                ${w.registrations_count ? `<span class="badge badge-success">${w.registrations_count} Registrierungen</span>` : ''}
                            </div>
                        </div>
                        <div class="flex gap-2" style="flex-shrink:0;">
                            <button class="btn btn-secondary btn-sm edit-webinar" data-id="${w.id}">✏️</button>
                            <select class="form-select status-webinar" data-id="${w.id}" style="width:auto;padding:4px 8px;font-size:12px;">
                                <option value="upcoming" ${w.status === 'upcoming' ? 'selected' : ''}>Geplant</option>
                                <option value="live" ${w.status === 'live' ? 'selected' : ''}>Live</option>
                                <option value="ended" ${w.status === 'ended' ? 'selected' : ''}>Beendet</option>
                            </select>
                            <a href="/webinars/${w.id}" target="_blank" class="btn btn-ghost btn-sm">👁</a>
                            <button class="btn btn-danger btn-sm del-webinar" data-id="${w.id}">✕</button>
                        </div>
                    </div>
                </div>
            </div>
        `).join('');

        area.querySelectorAll('.edit-webinar').forEach(b => {
            b.addEventListener('click', () => {
                const webinar = webinars.find(w => w.id == b.dataset.id);
                openWebinarEditor(b.dataset.id, webinar, loadWebinars);
            });
        });
        area.querySelectorAll('.status-webinar').forEach(sel => {
            sel.addEventListener('change', async () => {
                await API.patch(`/admin/webinars/${sel.dataset.id}`, { status: sel.value });
                Toast.success('Status aktualisiert!');
            });
        });
        area.querySelectorAll('.del-webinar').forEach(b => {
            b.addEventListener('click', async () => {
                if (!confirm('Webinar wirklich loeschen?')) return;
                await API.del(`/admin/webinars/${b.dataset.id}`);
                Toast.success('Webinar geloescht!');
                loadWebinars();
            });
        });
    }

    document.getElementById('add-webinar-btn').addEventListener('click', () => {
        openWebinarEditor(null, null, loadWebinars);
    });
    loadWebinars();
}

// ═══════════════════════════════════════════════════
// ADMIN: VSLs VERWALTEN
// ═══════════════════════════════════════════════════
async function PageAdminVSLs(_, el) {
    Layout.setTitle('VSL-Verwaltung');
    el.innerHTML = `
    <div class="flex justify-between items-center mb-4">
        <h1 class="page-title" style="margin:0">🎬 Video Sales Letters</h1>
        <button class="btn btn-primary" id="add-vsl-btn">${icon('plus')} Neue VSL</button>
    </div>
    <div id="admin-vsls"><div class="skeleton" style="height:300px"></div></div>`;

    async function loadVSLs() {
        const data = await API.get('/admin/vsls');
        const area = document.getElementById('admin-vsls');
        const vsls = data?.vsls || [];
        if (!vsls.length) {
            area.innerHTML = `<div class="empty-state"><div class="icon">🎬</div><h3>Noch keine VSLs</h3><p class="text-muted">Video Sales Letters — die Conversion-Maschine fuer dein Business.</p></div>`;
            return;
        }
        area.innerHTML = vsls.map(v => `
            <div class="card mb-3" style="border-left:3px solid ${v.status === 'published' ? 'var(--success)' : 'var(--border)'};">
                <div class="card-body">
                    <div class="flex justify-between items-center">
                        <div style="flex:1;">
                            <div class="flex items-center gap-3 mb-2">
                                <div style="width:60px;height:40px;border-radius:6px;background:${v.background_color || '#000'};display:flex;align-items:center;justify-content:center;color:${v.text_color || '#fff'};font-size:18px;">▶</div>
                                <div>
                                    <div class="font-semibold" style="font-size:16px;">${H.esc(v.title)}</div>
                                    ${v.headline ? `<div class="text-sm text-muted">${H.truncate(v.headline, 50)}</div>` : ''}
                                </div>
                            </div>
                            <div class="flex gap-2 flex-wrap">
                                <span class="badge badge-${v.status === 'published' ? 'success' : 'neutral'}">${v.status === 'published' ? '✅ Live' : '📝 Entwurf'}</span>
                                ${v.cta_timestamp ? `<span class="badge badge-neutral">🎯 CTA nach ${v.cta_timestamp}s</span>` : ''}
                                ${v.countdown_enabled ? `<span class="badge badge-warning">⏰ Countdown</span>` : ''}
                                ${v.exit_popup_enabled ? `<span class="badge badge-neutral">🚪 Exit-Popup</span>` : ''}
                                ${v.view_count ? `<span class="badge badge-info">👁 ${v.view_count} Views</span>` : ''}
                            </div>
                        </div>
                        <div class="flex gap-2" style="flex-shrink:0;">
                            <button class="btn btn-secondary btn-sm edit-vsl" data-id="${v.id}">✏️</button>
                            <button class="btn btn-ghost btn-sm toggle-vsl" data-id="${v.id}" data-status="${v.status}">${v.status === 'published' ? '📴' : '📡'}</button>
                            <a href="/vsl/${v.id}" target="_blank" class="btn btn-ghost btn-sm">👁</a>
                            <button class="btn btn-danger btn-sm del-vsl" data-id="${v.id}">✕</button>
                        </div>
                    </div>
                </div>
            </div>
        `).join('');

        area.querySelectorAll('.edit-vsl').forEach(b => {
            b.addEventListener('click', () => {
                const vsl = vsls.find(v => v.id == b.dataset.id);
                openVslEditor(b.dataset.id, vsl, loadVSLs);
            });
        });
        area.querySelectorAll('.toggle-vsl').forEach(b => {
            b.addEventListener('click', async () => {
                const newStatus = b.dataset.status === 'published' ? 'draft' : 'published';
                await API.patch(`/admin/vsls/${b.dataset.id}`, { status: newStatus });
                Toast.success(newStatus === 'published' ? 'VSL live!' : 'VSL deaktiviert');
                loadVSLs();
            });
        });
        area.querySelectorAll('.del-vsl').forEach(b => {
            b.addEventListener('click', async () => {
                if (!confirm('VSL wirklich loeschen?')) return;
                await API.del(`/admin/vsls/${b.dataset.id}`);
                Toast.success('VSL geloescht!');
                loadVSLs();
            });
        });
    }

    document.getElementById('add-vsl-btn').addEventListener('click', () => {
        openVslEditor(null, null, loadVSLs);
    });
    loadVSLs();
}

// ═══════════════════════════════════════════════════
// ★ NEU: LANDING PAGES VERWALTEN
// ═══════════════════════════════════════════════════
async function PageAdminLandingPages(_, el) {
    Layout.setTitle('Landing Pages');
    el.innerHTML = `
    <div class="flex justify-between items-center mb-4">
        <h1 class="page-title" style="margin:0">📄 Landing Pages</h1>
        <button class="btn btn-primary" id="add-lp-btn">${icon('plus')} Neue Seite</button>
    </div>
    <div class="card mb-4" style="border-left:4px solid #8B5CF6;">
        <div class="card-body">
            <div class="text-sm"><strong>💡 Seiten-Typen:</strong> Salespage (Verkaufsseite), Opt-in (E-Mail-Sammlung), Danke-Seite, VSL-Seite, Funnel-Seite, Custom</div>
        </div>
    </div>
    <div id="admin-lp"><div class="skeleton" style="height:300px"></div></div>`;

    const typeLabels = {
        salespage: '💰 Salespage',
        optin: '📧 Opt-in',
        thankyou: '🙏 Danke',
        vsl_page: '🎬 VSL-Seite',
        funnel: '🎯 Funnel',
        custom: '✏️ Custom',
    };

    async function loadPages() {
        const data = await API.get('/admin/landing-pages');
        const area = document.getElementById('admin-lp');
        const pages = data?.pages || data?.landing_pages || [];
        if (!pages.length) {
            area.innerHTML = `<div class="empty-state"><div class="icon">📄</div><h3>Noch keine Landing Pages</h3><p class="text-muted">Erstelle Verkaufsseiten, Opt-in Seiten und Funnels fuer dein Business.</p></div>`;
            return;
        }
        area.innerHTML = pages.map(p => `
            <div class="card mb-3" style="border-left:3px solid ${p.status === 'published' ? 'var(--success)' : 'var(--border)'};">
                <div class="card-body">
                    <div class="flex justify-between items-center">
                        <div style="flex:1;">
                            <div class="font-semibold" style="font-size:16px;">${H.esc(p.title)}</div>
                            ${p.headline ? `<div class="text-sm text-muted mb-2">${H.truncate(p.headline, 60)}</div>` : ''}
                            <div class="flex gap-2 flex-wrap">
                                <span class="badge badge-${p.status === 'published' ? 'success' : 'neutral'}">${p.status === 'published' ? '✅ Live' : '📝 Entwurf'}</span>
                                <span class="badge badge-info">${typeLabels[p.page_type] || p.page_type}</span>
                                ${p.slug ? `<span class="badge badge-neutral" style="font-family:monospace;">/p/${H.esc(p.slug)}</span>` : ''}
                                ${p.optin_enabled ? `<span class="badge badge-warning">📧 Opt-in</span>` : ''}
                                ${p.view_count ? `<span class="badge badge-neutral">👁 ${p.view_count}</span>` : ''}
                                ${p.conversion_count ? `<span class="badge badge-success">🎯 ${p.conversion_count}</span>` : ''}
                            </div>
                        </div>
                        <div class="flex gap-2" style="flex-shrink:0;">
                            <button class="btn btn-secondary btn-sm edit-lp" data-id="${p.id}">✏️</button>
                            <button class="btn btn-ghost btn-sm toggle-lp" data-id="${p.id}" data-status="${p.status}">${p.status === 'published' ? '📴' : '📡'}</button>
                            ${p.slug ? `<a href="/p/${H.esc(p.slug)}" target="_blank" class="btn btn-ghost btn-sm">👁</a>` : ''}
                            <button class="btn btn-ghost btn-sm copy-lp-link" data-slug="${p.slug || ''}" title="Link kopieren">🔗</button>
                            <button class="btn btn-danger btn-sm del-lp" data-id="${p.id}">✕</button>
                        </div>
                    </div>
                </div>
            </div>
        `).join('');

        area.querySelectorAll('.edit-lp').forEach(b => {
            b.addEventListener('click', () => {
                const page = pages.find(p => p.id == b.dataset.id);
                openLandingPageEditor(b.dataset.id, page, loadPages);
            });
        });
        area.querySelectorAll('.toggle-lp').forEach(b => {
            b.addEventListener('click', async () => {
                const newStatus = b.dataset.status === 'published' ? 'draft' : 'published';
                await API.patch(`/admin/landing-pages/${b.dataset.id}`, { status: newStatus });
                Toast.success(newStatus === 'published' ? 'Seite live!' : 'Seite deaktiviert');
                loadPages();
            });
        });
        area.querySelectorAll('.copy-lp-link').forEach(b => {
            b.addEventListener('click', () => {
                const url = `${location.origin}/p/${b.dataset.slug}`;
                navigator.clipboard?.writeText(url).then(() => Toast.success('Link kopiert!')).catch(() => Toast.info(url));
            });
        });
        area.querySelectorAll('.del-lp').forEach(b => {
            b.addEventListener('click', async () => {
                if (!confirm('Seite wirklich loeschen?')) return;
                await API.del(`/admin/landing-pages/${b.dataset.id}`);
                Toast.success('Seite geloescht!');
                loadPages();
            });
        });
    }

    document.getElementById('add-lp-btn').addEventListener('click', () => {
        openLandingPageEditor(null, null, loadPages);
    });
    loadPages();
}

// ═══════════════════════════════════════════════════
// ADMIN: ANALYTICS (unveraendert)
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
        const path = points.map((p, i) => { const x = (i / Math.max(points.length - 1, 1)) * w; const y = h - (p.count / max) * h; return (i === 0 ? 'M' : 'L') + x + ',' + y; }).join(' ');
        return `<svg width="${w}" height="${h}" style="overflow:visible;"><path d="${path}" fill="none" stroke="${color || '#3B82F6'}" stroke-width="2"/></svg>`;
    };
    area.innerHTML = `
    <div class="grid-2 mb-4">
        <div class="card"><div class="card-header"><h3>👥 Member-Wachstum</h3></div><div class="card-body">${sparkline(data?.member_growth, '#10B981')}</div></div>
        <div class="card"><div class="card-header"><h3>📝 Post-Aktivitaet</h3></div><div class="card-body">${sparkline(data?.post_activity, '#3B82F6')}</div></div>
    </div>
    <div class="grid-2 mb-4">
        <div class="card"><div class="card-header"><h3>🤖 KI-Chat Nutzung</h3></div><div class="card-body">${sparkline(data?.chat_activity, '#8B5CF6')}</div></div>
        <div class="card"><div class="card-header"><h3>💰 Credit-Verbrauch</h3></div><div class="card-body">
            ${(data?.credits_by_feature || []).map(c => `<div class="flex justify-between items-center mb-2"><span class="text-sm">${H.esc(c.description || '-')}</span><span class="font-semibold text-sm">${c.total ?? 0}</span></div>`).join('') || '<span class="text-muted text-sm">Noch keine Daten</span>'}
        </div></div>
    </div>`;
}

// ═══════════════════════════════════════════════════
// ADMIN: SUPPORT-VERWALTUNG (unveraendert)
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
            ${(data?.tickets || []).map(t => `<tr><td class="font-semibold">${H.esc(t.subject)}</td><td class="text-sm">${H.esc(t.user_name || t.user_email || '')}</td><td><span class="badge badge-${t.status === 'open' ? 'warning' : t.status === 'resolved' ? 'success' : 'info'}">${t.status}</span></td><td><span class="badge badge-${t.priority === 'high' ? 'danger' : t.priority === 'medium' ? 'warning' : 'neutral'}">${t.priority || 'normal'}</span></td><td class="text-sm text-muted">${t.created_at ? new Date(t.created_at).toLocaleDateString('de-DE') : '-'}</td><td><select class="form-select" style="width:auto;padding:4px 8px;font-size:12px;" onchange="API.patch('/admin/support/tickets/${t.id}', {status: this.value}).then(()=>Toast.success('Aktualisiert!'))"><option value="open" ${t.status === 'open' ? 'selected' : ''}>Offen</option><option value="in_progress" ${t.status === 'in_progress' ? 'selected' : ''}>In Bearbeitung</option><option value="resolved" ${t.status === 'resolved' ? 'selected' : ''}>Geloest</option><option value="closed" ${t.status === 'closed' ? 'selected' : ''}>Geschlossen</option></select></td></tr>`).join('') || '<tr><td colspan="6" class="text-muted" style="text-align:center;padding:32px;">Keine Tickets</td></tr>'}
        </tbody>
    </table></div></div>`;
}

// ═══════════════════════════════════════════════════
// ADMIN: CUSTOM DOMAINS (unveraendert)
// ═══════════════════════════════════════════════════
async function PageAdminDomains(_, el) {
    Layout.setTitle('Custom Domains');
    el.innerHTML = `<div class="flex justify-between items-center mb-4"><h1 class="page-title" style="margin:0">🌍 Custom Domains</h1><button class="btn btn-primary" id="add-domain-btn">${icon('plus')} Domain hinzufuegen</button></div><div id="admin-domains"><div class="skeleton" style="height:300px"></div></div>`;
    async function loadDomains() {
        const data = await API.get('/domains');
        const area = document.getElementById('admin-domains');
        const domains = data?.domains || [];
        area.innerHTML = `<div class="card mb-4" style="border-left:4px solid #3B82F6;"><div class="card-body"><p class="text-sm"><strong>CNAME-Eintrag:</strong> Trage bei deinem Domain-Anbieter einen CNAME-Record ein, der auf <code>cname.glulando.de</code> zeigt.</p><p class="text-sm text-muted mt-2">${domains.length} / 2 Domains verwendet</p></div></div>
        ${domains.length ? domains.map(d => `<div class="card mb-3"><div class="card-body"><div class="flex justify-between items-center"><div><div class="font-semibold" style="font-size:16px;">${H.esc(d.domain)}</div><div class="flex gap-2 mt-2"><span class="badge badge-neutral">${d.slot || 'primary'}</span><span class="badge badge-${d.dns_verified || d.verified ? 'success' : 'warning'}">${d.dns_verified || d.verified ? '✓ DNS' : '⏳ DNS'}</span><span class="badge badge-${d.ssl_status === 'active' ? 'success' : d.ssl_status === 'failed' ? 'danger' : 'info'}">${d.ssl_status === 'active' ? '🔒 SSL' : '⏳ SSL'}</span></div></div><div class="flex gap-2"><button class="btn btn-secondary btn-sm verify-dns" data-id="${d.id}">🔍 Pruefen</button><button class="btn btn-danger btn-sm del-domain" data-id="${d.id}">✕</button></div></div></div></div>`).join('') : '<div class="empty-state"><div class="icon">🌍</div><h3>Noch keine Custom Domains</h3></div>'}`;
        area.querySelectorAll('.verify-dns').forEach(b => { b.addEventListener('click', async () => { b.disabled = true; const res = await API.post(`/admin/domains/${b.dataset.id}/verify`); if (res?.verified) Toast.success('DNS verifiziert!'); else Toast.info('DNS noch nicht korrekt.'); setTimeout(() => loadDomains(), 1000); }); });
        area.querySelectorAll('.del-domain').forEach(b => { b.addEventListener('click', async () => { if (!confirm('Domain entfernen?')) return; await API.del(`/admin/domains/${b.dataset.id}`); Toast.success('Entfernt!'); loadDomains(); }); });
    }
    document.getElementById('add-domain-btn').addEventListener('click', async () => { const domain = prompt('Deine Domain (z.B. community.deinebrand.de):'); if (!domain) return; const res = await API.post('/admin/domains', { domain, slot: 'primary' }); if (res) { Toast.success('Domain hinzugefuegt!'); loadDomains(); } });
    loadDomains();
}

// ═══════════════════════════════════════════════════
// ADMIN: LEGAL/COMPLIANCE (unveraendert)
// ═══════════════════════════════════════════════════
async function PageAdminLegal(_, el) {
    Layout.setTitle('Rechtliches');
    el.innerHTML = '<h1 class="page-title">⚖️ Rechtliches & Compliance</h1><div id="admin-legal"><div class="skeleton" style="height:400px"></div></div>';
    const [legalData, consentData] = await Promise.all([API.get('/admin/legal'), API.get('/admin/compliance/consents')]);
    const area = document.getElementById('admin-legal');
    const pages = legalData?.pages || legalData?.legal_pages || [];
    const consents = consentData?.consents || [];
    area.innerHTML = `
    <div class="tabs mb-4" id="legal-tabs"><button class="tab active" data-tab="pages">📄 Legal Pages</button><button class="tab" data-tab="consents">✅ Consents</button></div><div id="legal-content"></div>`;
    function renderTab(tab) {
        const tc = document.getElementById('legal-content');
        if (tab === 'pages') {
            tc.innerHTML = `<div class="flex justify-end mb-4"><button class="btn btn-primary btn-sm" id="add-legal-btn">${icon('plus')} Neue Seite</button></div>${pages.length ? pages.map(p => `<div class="card mb-3"><div class="card-body flex justify-between items-center"><div><div class="font-semibold">${H.esc(p.title || p.type || '')}</div><div class="text-sm text-muted">Typ: ${H.esc(p.type || '-')} | Version: ${p.version || '1.0'}</div></div><div class="flex gap-2"><span class="badge badge-${p.published ? 'success' : 'neutral'}">${p.published ? 'Live' : 'Entwurf'}</span></div></div></div>`).join('') : '<div class="empty-state"><div class="icon">📄</div><h3>Noch keine Legal Pages</h3></div>'}`;
            document.getElementById('add-legal-btn')?.addEventListener('click', async () => { const type = prompt('Typ (impressum, datenschutz, agb):'); if (!type) return; const res = await API.post('/admin/legal', { type, title: type, content: '' }); if (res) { Toast.success('Erstellt!'); Router.navigate('/admin/legal'); } });
        } else {
            tc.innerHTML = `<div class="card"><div class="table-wrap"><table><thead><tr><th>Mitglied</th><th>TOS</th><th>Datenschutz</th><th>Marketing</th></tr></thead><tbody>${consents.map(c => `<tr><td>${H.esc(c.name || c.email || '')}</td><td>${c.tos_accepted ? '✅' : '❌'}</td><td>${c.privacy_accepted ? '✅' : '❌'}</td><td>${c.marketing_accepted ? '✅' : '—'}</td></tr>`).join('') || '<tr><td colspan="4" class="text-muted" style="text-align:center;padding:32px;">Keine Daten</td></tr>'}</tbody></table></div></div>`;
        }
    }
    document.getElementById('legal-tabs').addEventListener('click', (e) => { if (!e.target.classList.contains('tab')) return; document.querySelectorAll('#legal-tabs .tab').forEach(t => t.classList.remove('active')); e.target.classList.add('active'); renderTab(e.target.dataset.tab); });
    renderTab('pages');
}

// ═══════════════════════════════════════════════════
// REGISTER ALL ADMIN ROUTES
// ═══════════════════════════════════════════════════
Router.add('/admin/courses', PageAdminCourses, { auth: true, admin: true });
Router.add('/admin/webinars', PageAdminWebinars, { auth: true, admin: true });
Router.add('/admin/vsls', PageAdminVSLs, { auth: true, admin: true });
Router.add('/admin/landing-pages', PageAdminLandingPages, { auth: true, admin: true });
Router.add('/admin/analytics', PageAdminAnalytics, { auth: true, admin: true });
Router.add('/admin/support', PageAdminSupport, { auth: true, admin: true });
Router.add('/admin/domains', PageAdminDomains, { auth: true, admin: true });
Router.add('/admin/legal', PageAdminLegal, { auth: true, admin: true });
