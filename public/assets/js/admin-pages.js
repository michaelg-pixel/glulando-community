/**
 * glulando SPA — Admin Extended Pages v5.4
 * v5.4: Landing Pages NUR ueber KI-Wizard, manuelle Erstellung entfernt
 */

// ═══════════════════════════════════════════════════
// ADMIN: KURSE VERWALTEN
// ═══════════════════════════════════════════════════
async function PageAdminCourses(_, el) {
    Layout.setTitle('Kurse verwalten');
    el.innerHTML = `
    <div class="flex justify-between items-center mb-4" style="flex-wrap:wrap;gap:12px;">
        <h1 class="page-title" style="margin:0">📚 Kurse verwalten</h1>
        <div style="display:flex;gap:12px;">
            <button id="cw-btn-ki" class="course-create-card course-create-card--green">
                <span class="course-create-card__icon">🤖</span>
                <span class="course-create-card__label">Videokurs erstellen<br><strong>mit KI</strong></span>
            </button>
            <button id="cw-btn-manual" class="course-create-card course-create-card--blue">
                <span class="course-create-card__icon">✏️</span>
                <span class="course-create-card__label">Videokurs erstellen<br><strong>ohne KI</strong></span>
            </button>
        </div>
    </div>
    <div id="admin-courses"><div class="skeleton" style="height:300px"></div></div>`;

    async function loadCourses() {
        const data = await API.get('/admin/courses');
        const area = document.getElementById('admin-courses');
        const courses = data?.courses || [];
        if (!courses.length) { area.innerHTML = `<div class="empty-state"><div class="icon">📚</div><h3>Noch keine Kurse</h3><p class="text-muted">Erstelle deinen ersten Kurs mit den Buttons oben.</p></div>`; return; }
        area.innerHTML = courses.map(c => `
            <div class="card mb-3" style="border-left:3px solid ${c.status === 'published' ? 'var(--success)' : 'var(--border)'};">
                <div class="card-body"><div class="flex justify-between items-center">
                    <div style="flex:1;min-width:0;">
                        <div class="flex items-center gap-3 mb-2">
                            ${c.thumbnail_url ? `<img src="${H.esc(c.thumbnail_url)}" style="width:64px;height:42px;border-radius:6px;object-fit:cover;">` : '<div style="width:64px;height:42px;border-radius:6px;background:var(--bg-secondary);display:flex;align-items:center;justify-content:center;">📚</div>'}
                            <div><div class="font-semibold" style="font-size:16px;">${H.esc(c.title)}</div><div class="text-sm text-muted">${c.description ? H.truncate(c.description, 60) : 'Keine Beschreibung'}</div></div>
                        </div>
                        <div class="flex gap-2 flex-wrap">
                            <span class="badge badge-${c.status === 'published' ? 'success' : 'neutral'}">${c.status === 'published' ? '✅ Live' : '📝 Entwurf'}</span>
                            <span class="badge badge-${c.access_level === 'premium' ? 'warning' : c.access_level === 'free' ? 'success' : 'info'}">${c.access_level || 'member'}</span>
                            <span class="badge badge-neutral">${c.video_count || 0} Videos</span>
                        </div>
                    </div>
                    <div class="flex gap-2 flex-wrap" style="flex-shrink:0;">
                        <button class="btn btn-secondary btn-sm edit-course" data-id="${c.id}" title="Bearbeiten">✏️</button>
                        <button class="btn btn-ghost btn-sm cert-course" data-id="${c.id}" title="Zertifikat">🎓</button>
                        <button class="btn btn-ghost btn-sm toggle-course" data-id="${c.id}" data-status="${c.status}">${c.status === 'published' ? '📴' : '📡'}</button>
                        <a href="/courses/${c.id}" target="_blank" class="btn btn-ghost btn-sm" title="Vorschau">👁</a>
                        <button class="btn btn-danger btn-sm del-course" data-id="${c.id}">✕</button>
                    </div>
                </div></div>
            </div>`).join('');

        area.querySelectorAll('.edit-course').forEach(b => { b.addEventListener('click', () => { const course = courses.find(c => c.id == b.dataset.id); openCourseEditor(b.dataset.id, course, loadCourses); }); });
        area.querySelectorAll('.cert-course').forEach(b => { b.addEventListener('click', () => { if (typeof openCertificateEditor === 'function') openCertificateEditor(b.dataset.id); else Toast.error('Zertifikat-Editor nicht geladen'); }); });
        area.querySelectorAll('.toggle-course').forEach(b => { b.addEventListener('click', async () => { const ns = b.dataset.status === 'published' ? 'draft' : 'published'; await API.patch(`/admin/courses/${b.dataset.id}`, { status: ns }); Toast.success(ns === 'published' ? 'Kurs veroeffentlicht!' : 'Kurs deaktiviert'); loadCourses(); }); });
        area.querySelectorAll('.del-course').forEach(b => { b.addEventListener('click', async () => { if (!confirm('Kurs wirklich loeschen?')) return; await API.del(`/admin/courses/${b.dataset.id}`); Toast.success('Geloescht!'); loadCourses(); }); });
    }

    document.getElementById('cw-btn-ki').addEventListener('click', () => { if (window.CourseWizard) CourseWizard.open(); else Toast.error('KI-Wizard nicht geladen'); });
    document.getElementById('cw-btn-manual').addEventListener('click', () => { openCourseEditor(null, null, loadCourses); });
    loadCourses();
}

// ═══════════════════════════════════════════════════
// ADMIN: WEBINARE VERWALTEN
// ═══════════════════════════════════════════════════
async function PageAdminWebinars(_, el) {
    Layout.setTitle('Webinare verwalten');
    el.innerHTML = `
    <div class="flex justify-between items-center mb-4" style="flex-wrap:wrap;gap:12px;">
        <h1 class="page-title" style="margin:0">🎥 Webinare verwalten</h1>
        <div style="display:flex;gap:12px;">
            <button id="wb-btn-ki" class="course-create-card course-create-card--green">
                <span class="course-create-card__icon">🤖</span>
                <span class="course-create-card__label">Webinar erstellen<br><strong>mit KI</strong></span>
            </button>
            <button id="wb-btn-manual" class="course-create-card course-create-card--blue">
                <span class="course-create-card__icon">✏️</span>
                <span class="course-create-card__label">Webinar erstellen<br><strong>ohne KI</strong></span>
            </button>
        </div>
    </div>
    <div id="admin-webinars"><div class="skeleton" style="height:300px"></div></div>`;

    async function loadWebinars() {
        const data = await API.get('/admin/webinars');
        const area = document.getElementById('admin-webinars');
        const webinars = data?.webinars || [];
        if (!webinars.length) { area.innerHTML = `<div class="empty-state"><div class="icon">🎥</div><h3>Noch keine Webinare</h3><p class="text-muted">Erstelle dein erstes EverWebinar-Style Webinar.</p></div>`; return; }
        area.innerHTML = webinars.map(w => `
            <div class="card mb-3" style="border-left:3px solid ${w.status === 'live' ? 'var(--danger)' : w.status === 'ended' ? 'var(--success)' : 'var(--warning)'};">
                <div class="card-body"><div class="flex justify-between items-center">
                    <div style="flex:1;">
                        <div class="flex items-center gap-3 mb-2">
                            ${w.thumbnail_url ? `<img src="${H.esc(w.thumbnail_url)}" style="width:80px;height:48px;border-radius:6px;object-fit:cover;">` : '<div style="width:80px;height:48px;border-radius:6px;background:#111;display:flex;align-items:center;justify-content:center;color:#fff;">🎥</div>'}
                            <div><div class="font-semibold" style="font-size:16px;">${H.esc(w.title)}</div><div class="text-sm text-muted">${w.description ? H.truncate(w.description, 60) : ''}</div></div>
                        </div>
                        <div class="flex gap-2 flex-wrap">
                            <span class="badge badge-${w.status === 'live' ? 'danger' : w.status === 'ended' ? 'success' : 'warning'}">${w.status === 'live' ? '🔴 Live' : w.status === 'ended' ? '✅ Beendet' : '📅 Geplant'}</span>
                            <span class="badge badge-info">${w.type || 'evergreen'}</span>
                            ${w.duration_minutes ? `<span class="badge badge-neutral">${w.duration_minutes} Min</span>` : ''}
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
                </div></div>
            </div>`).join('');

        area.querySelectorAll('.edit-webinar').forEach(b => { b.addEventListener('click', () => { const webinar = webinars.find(w => w.id == b.dataset.id); openWebinarEditor(b.dataset.id, webinar, loadWebinars); }); });
        area.querySelectorAll('.status-webinar').forEach(sel => { sel.addEventListener('change', async () => { await API.patch(`/admin/webinars/${sel.dataset.id}`, { status: sel.value }); Toast.success('Status aktualisiert!'); }); });
        area.querySelectorAll('.del-webinar').forEach(b => { b.addEventListener('click', async () => { if (!confirm('Webinar loeschen?')) return; await API.del(`/admin/webinars/${b.dataset.id}`); Toast.success('Geloescht!'); loadWebinars(); }); });
    }

    document.getElementById('wb-btn-ki').addEventListener('click', () => { if (window.WebinarWizard) WebinarWizard.open(); else Toast.error('Webinar-Wizard nicht geladen. Bitte Seite neu laden.'); });
    document.getElementById('wb-btn-manual').addEventListener('click', () => { openWebinarEditor(null, null, loadWebinars); });
    loadWebinars();
}

// ═══════════════════════════════════════════════════
// ADMIN: VSLs VERWALTEN
// ═══════════════════════════════════════════════════
async function PageAdminVSLs(_, el) {
    Layout.setTitle('VSL-Verwaltung');
    el.innerHTML = `
    <div class="flex justify-between items-center mb-4" style="flex-wrap:wrap;gap:12px;">
        <h1 class="page-title" style="margin:0">🎬 Video Sales Letters</h1>
        <div style="display:flex;gap:12px;">
            <button id="vsl-btn-ki" class="course-create-card course-create-card--green">
                <span class="course-create-card__icon">🤖</span>
                <span class="course-create-card__label">VSL erstellen<br><strong>mit KI</strong></span>
            </button>
            <button id="vsl-btn-manual" class="course-create-card course-create-card--blue">
                <span class="course-create-card__icon">✏️</span>
                <span class="course-create-card__label">VSL erstellen<br><strong>ohne KI</strong></span>
            </button>
        </div>
    </div>
    <div id="admin-vsls"><div class="skeleton" style="height:300px"></div></div>`;

    async function loadVSLs() {
        const data = await API.get('/admin/vsls');
        const area = document.getElementById('admin-vsls');
        const vsls = data?.vsls || [];
        if (!vsls.length) { area.innerHTML = `<div class="empty-state"><div class="icon">🎬</div><h3>Noch keine VSLs</h3><p class="text-muted">Video Sales Letters — die Conversion-Maschine fuer dein Business.</p></div>`; return; }
        area.innerHTML = vsls.map(v => `
            <div class="card mb-3" style="border-left:3px solid ${v.status === 'published' ? 'var(--success)' : 'var(--border)'};">
                <div class="card-body"><div class="flex justify-between items-center">
                    <div style="flex:1;">
                        <div class="flex items-center gap-3 mb-2">
                            <div style="width:60px;height:40px;border-radius:6px;background:${v.background_color || '#000'};display:flex;align-items:center;justify-content:center;color:${v.text_color || '#fff'};font-size:18px;">▶</div>
                            <div><div class="font-semibold" style="font-size:16px;">${H.esc(v.title)}</div>${v.headline ? `<div class="text-sm text-muted">${H.truncate(v.headline, 50)}</div>` : ''}</div>
                        </div>
                        <div class="flex gap-2 flex-wrap">
                            <span class="badge badge-${v.status === 'published' ? 'success' : 'neutral'}">${v.status === 'published' ? '✅ Live' : '📝 Entwurf'}</span>
                            ${v.cta_timestamp ? `<span class="badge badge-neutral">🎯 CTA nach ${v.cta_timestamp}s</span>` : ''}
                            ${v.view_count ? `<span class="badge badge-info">👁 ${v.view_count} Views</span>` : ''}
                        </div>
                    </div>
                    <div class="flex gap-2" style="flex-shrink:0;">
                        <button class="btn btn-secondary btn-sm edit-vsl" data-id="${v.id}">✏️</button>
                        <button class="btn btn-ghost btn-sm toggle-vsl" data-id="${v.id}" data-status="${v.status}">${v.status === 'published' ? '📴' : '📡'}</button>
                        <a href="/vsl/${v.id}" target="_blank" class="btn btn-ghost btn-sm">👁</a>
                        <button class="btn btn-danger btn-sm del-vsl" data-id="${v.id}">✕</button>
                    </div>
                </div></div>
            </div>`).join('');

        area.querySelectorAll('.edit-vsl').forEach(b => { b.addEventListener('click', () => { const vsl = vsls.find(v => v.id == b.dataset.id); openVslEditor(b.dataset.id, vsl, loadVSLs); }); });
        area.querySelectorAll('.toggle-vsl').forEach(b => { b.addEventListener('click', async () => { const ns = b.dataset.status === 'published' ? 'draft' : 'published'; await API.patch(`/admin/vsls/${b.dataset.id}`, { status: ns }); Toast.success(ns === 'published' ? 'VSL live!' : 'VSL deaktiviert'); loadVSLs(); }); });
        area.querySelectorAll('.del-vsl').forEach(b => { b.addEventListener('click', async () => { if (!confirm('VSL loeschen?')) return; await API.del(`/admin/vsls/${b.dataset.id}`); Toast.success('Geloescht!'); loadVSLs(); }); });
    }

    document.getElementById('vsl-btn-ki').addEventListener('click', () => { Toast.info('KI-VSL-Wizard kommt bald!'); });
    document.getElementById('vsl-btn-manual').addEventListener('click', () => { openVslEditor(null, null, loadVSLs); });
    loadVSLs();
}

// ═══════════════════════════════════════════════════
// LANDING PAGES — NUR KI-WIZARD (v5.4)
// ═══════════════════════════════════════════════════
async function PageAdminLandingPages(_, el) {
    Layout.setTitle('Landing Pages');
    const typeLabels = { salespage:'💰 Salespage', optin:'📧 Opt-in', thankyou:'🙏 Danke', vsl_page:'🎬 VSL', funnel:'🎯 Funnel', custom:'✏️ Custom' };
    const typeColors = { salespage:'#8B5CF6', optin:'#3B82F6', thankyou:'#10B981', vsl_page:'#EF4444', funnel:'#F59E0B', custom:'#6B7280' };

    el.innerHTML = `
    <div class="flex justify-between items-center mb-4" style="flex-wrap:wrap;gap:12px;">
        <h1 class="page-title" style="margin:0">📄 Landing Pages</h1>
        <button id="lp-btn-ki" class="btn btn-primary btn-lg" style="gap:8px;font-size:15px;padding:12px 24px;border-radius:12px;background:linear-gradient(135deg,#8B5CF6,#6D28D9);border:none;box-shadow:0 4px 15px rgba(139,92,246,.3);">
            🤖 Neue Landing Page mit KI
        </button>
    </div>
    <div id="admin-lp"><div class="skeleton" style="height:300px"></div></div>`;

    async function loadPages() {
        const data = await API.get('/admin/landing-pages');
        const area = document.getElementById('admin-lp');
        const pages = data?.pages || data?.landing_pages || [];

        if (!pages.length) {
            area.innerHTML = `
            <div class="empty-state" style="padding:48px 20px;">
                <div class="icon" style="font-size:56px;margin-bottom:12px;">🎨</div>
                <h3 style="font-size:20px;margin-bottom:8px;">Erstelle deine erste Landing Page</h3>
                <p class="text-muted" style="max-width:400px;margin:0 auto 24px;">
                    Der KI-Coach fuehrt dich Schritt fuer Schritt — von der Zielgruppe ueber Design bis zum fertigen Text. In unter 5 Minuten.
                </p>
                <button class="btn btn-primary btn-lg lp-start-ki" style="gap:8px;font-size:16px;padding:14px 32px;border-radius:14px;background:linear-gradient(135deg,#8B5CF6,#6D28D9);border:none;box-shadow:0 4px 15px rgba(139,92,246,.3);">
                    🤖 Jetzt mit KI erstellen
                </button>
                <div style="margin-top:24px;display:flex;justify-content:center;gap:20px;flex-wrap:wrap;">
                    <div class="text-sm text-muted" style="display:flex;align-items:center;gap:6px;">📧 Opt-in Pages</div>
                    <div class="text-sm text-muted" style="display:flex;align-items:center;gap:6px;">💰 Salespages</div>
                    <div class="text-sm text-muted" style="display:flex;align-items:center;gap:6px;">🙏 Danke-Seiten</div>
                    <div class="text-sm text-muted" style="display:flex;align-items:center;gap:6px;">🎬 VSL-Seiten</div>
                </div>
            </div>`;
            area.querySelector('.lp-start-ki')?.addEventListener('click', openKiWizard);
            return;
        }

        // Stats berechnen
        const totalViews = pages.reduce((s, p) => s + (p.view_count || 0), 0);
        const totalConv = pages.reduce((s, p) => s + (p.conversion_count || 0), 0);
        const liveCount = pages.filter(p => p.status === 'published').length;

        area.innerHTML = `
        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(120px,1fr));gap:12px;margin-bottom:20px;">
            <div class="card" style="text-align:center;padding:16px 12px;">
                <div class="text-sm text-muted">Seiten</div>
                <div class="font-semibold" style="font-size:22px;">${pages.length}</div>
            </div>
            <div class="card" style="text-align:center;padding:16px 12px;">
                <div class="text-sm text-muted">Live</div>
                <div class="font-semibold" style="font-size:22px;color:var(--success);">${liveCount}</div>
            </div>
            <div class="card" style="text-align:center;padding:16px 12px;">
                <div class="text-sm text-muted">👁 Views</div>
                <div class="font-semibold" style="font-size:22px;">${totalViews}</div>
            </div>
            <div class="card" style="text-align:center;padding:16px 12px;">
                <div class="text-sm text-muted">🎯 Conversions</div>
                <div class="font-semibold" style="font-size:22px;color:var(--primary);">${totalConv}</div>
            </div>
        </div>
        <div id="lp-list"></div>`;

        const list = document.getElementById('lp-list');
        list.innerHTML = pages.map(p => {
            const color = typeColors[p.page_type] || '#6B7280';
            const convRate = p.view_count > 0 ? ((p.conversion_count || 0) / p.view_count * 100).toFixed(1) : '—';
            return `
            <div class="card mb-3" style="border-left:4px solid ${color};overflow:hidden;">
                <div class="card-body" style="padding:14px 16px;">
                    <div class="flex justify-between items-center" style="gap:12px;">
                        <div style="flex:1;min-width:0;">
                            <div class="font-semibold" style="font-size:15px;margin-bottom:6px;">${H.esc(p.title)}</div>
                            <div class="flex gap-2 flex-wrap" style="margin-bottom:6px;">
                                <span class="badge badge-${p.status === 'published' ? 'success' : 'neutral'}">${p.status === 'published' ? '✅ Live' : '📝 Entwurf'}</span>
                                <span class="badge" style="background:${color}15;color:${color};border:1px solid ${color}30;">${typeLabels[p.page_type] || p.page_type}</span>
                                ${p.slug ? `<span class="badge badge-neutral" style="font-family:monospace;font-size:11px;">/p/${H.esc(p.slug)}</span>` : ''}
                            </div>
                            <div class="flex gap-4 text-sm text-muted">
                                <span>👁 ${p.view_count || 0}</span>
                                <span>🎯 ${p.conversion_count || 0}</span>
                                ${p.view_count > 0 ? `<span style="color:var(--primary);font-weight:600;">${convRate}% CR</span>` : ''}
                                ${p.created_at ? `<span>${new Date(p.created_at).toLocaleDateString('de-DE')}</span>` : ''}
                            </div>
                        </div>
                        <div class="flex gap-2" style="flex-shrink:0;flex-wrap:wrap;">
                            <button class="btn btn-secondary btn-sm edit-lp" data-id="${p.id}" title="Bearbeiten">✏️</button>
                            <button class="btn btn-ghost btn-sm toggle-lp" data-id="${p.id}" data-status="${p.status}" title="${p.status === 'published' ? 'Deaktivieren' : 'Veroeffentlichen'}">${p.status === 'published' ? '📴' : '📡'}</button>
                            ${p.slug ? `<a href="/p/${H.esc(p.slug)}" target="_blank" class="btn btn-ghost btn-sm" title="Vorschau">👁</a>` : ''}
                            <button class="btn btn-danger btn-sm del-lp" data-id="${p.id}" title="Loeschen">✕</button>
                        </div>
                    </div>
                </div>
            </div>`;
        }).join('');

        list.querySelectorAll('.edit-lp').forEach(b => { b.addEventListener('click', () => { const page = pages.find(p => p.id == b.dataset.id); openLandingPageEditor(b.dataset.id, page, loadPages); }); });
        list.querySelectorAll('.toggle-lp').forEach(b => { b.addEventListener('click', async () => { const ns = b.dataset.status === 'published' ? 'draft' : 'published'; await API.patch(`/admin/landing-pages/${b.dataset.id}`, { status: ns }); Toast.success(ns === 'published' ? 'Seite live!' : 'Deaktiviert'); loadPages(); }); });
        list.querySelectorAll('.del-lp').forEach(b => { b.addEventListener('click', async () => { if (!confirm('Landing Page wirklich loeschen?')) return; await API.del(`/admin/landing-pages/${b.dataset.id}`); Toast.success('Geloescht!'); loadPages(); }); });
    }

    function openKiWizard() {
        if (window.LandingPageWizard) LandingPageWizard.open();
        else Toast.error('KI-Wizard wird geladen... Bitte Seite neu laden.');
    }

    document.getElementById('lp-btn-ki').addEventListener('click', openKiWizard);
    loadPages();
}

// ═══════════════════════════════════════════════════
// ANALYTICS
// ═══════════════════════════════════════════════════
async function PageAdminAnalytics(_, el) {
    Layout.setTitle('Analytics');
    el.innerHTML = '<h1 class="page-title">📊 Analytics (30 Tage)</h1><div id="admin-analytics"><div class="skeleton" style="height:400px"></div></div>';
    const data = await API.get('/admin/analytics');
    const area = document.getElementById('admin-analytics');
    const sparkline = (points, color) => {
        if (!points?.length) return '<span class="text-muted text-sm">Keine Daten</span>';
        const max = Math.max(...points.map(p => p.count), 1); const w = 200, h = 40;
        const path = points.map((p, i) => { const x = (i / Math.max(points.length - 1, 1)) * w; const y = h - (p.count / max) * h; return (i === 0 ? 'M' : 'L') + x + ',' + y; }).join(' ');
        return `<svg width="${w}" height="${h}" style="overflow:visible;"><path d="${path}" fill="none" stroke="${color}" stroke-width="2"/></svg>`;
    };
    area.innerHTML = `<div class="grid-2 mb-4"><div class="card"><div class="card-header"><h3>👥 Member-Wachstum</h3></div><div class="card-body">${sparkline(data?.member_growth, '#10B981')}</div></div><div class="card"><div class="card-header"><h3>📝 Post-Aktivitaet</h3></div><div class="card-body">${sparkline(data?.post_activity, '#3B82F6')}</div></div></div><div class="grid-2 mb-4"><div class="card"><div class="card-header"><h3>🤖 KI-Chat</h3></div><div class="card-body">${sparkline(data?.chat_activity, '#8B5CF6')}</div></div><div class="card"><div class="card-header"><h3>💰 Credits</h3></div><div class="card-body">${(data?.credits_by_feature || []).map(c => `<div class="flex justify-between items-center mb-2"><span class="text-sm">${H.esc(c.description || '-')}</span><span class="font-semibold text-sm">${c.total ?? 0}</span></div>`).join('') || '<span class="text-muted text-sm">Keine Daten</span>'}</div></div></div>`;
}

// ═══════════════════════════════════════════════════
// SUPPORT v2 — mit KI/Mensch Zuweisung
// ═══════════════════════════════════════════════════
async function PageAdminSupport(_, el) {
    Layout.setTitle('Support');
    el.innerHTML = '<h1 class="page-title">🎧 Support-Verwaltung</h1><div id="admin-support"><div class="skeleton" style="height:400px"></div></div>';

    async function loadTickets() {
        const data = await API.get('/admin/support/tickets');
        const area = document.getElementById('admin-support');
        const tickets = data?.tickets || [];
        const sc = {}; const ac = { ai: 0, human: 0 };
        tickets.forEach(t => { sc[t.status] = (sc[t.status] || 0) + 1; ac[t.assigned_to] = (ac[t.assigned_to] || 0) + 1; });

        area.innerHTML = `
        <div class="kpi-grid mb-4">
            <div class="card kpi-card"><div class="kpi-label">Gesamt</div><div class="kpi-value">${tickets.length}</div></div>
            <div class="card kpi-card"><div class="kpi-label">Offen</div><div class="kpi-value" style="color:var(--warning);">${sc.open ?? 0}</div></div>
            <div class="card kpi-card"><div class="kpi-label">In Bearbeitung</div><div class="kpi-value">${sc.in_progress ?? 0}</div></div>
            <div class="card kpi-card"><div class="kpi-label">🤖 KI-Agent</div><div class="kpi-value" style="color:#8B5CF6;">${ac.ai ?? 0}</div></div>
            <div class="card kpi-card"><div class="kpi-label">Geloest</div><div class="kpi-value" style="color:var(--success);">${sc.resolved ?? 0}</div></div>
        </div>
        <div class="card"><div class="table-wrap"><table><thead><tr>
            <th>Betreff</th><th>Von</th><th>Status</th><th>Zugewiesen</th><th>Prioritaet</th><th>Erstellt</th>
        </tr></thead><tbody id="support-tbody"></tbody></table></div></div>`;

        const tbody = document.getElementById('support-tbody');
        if (!tickets.length) { tbody.innerHTML = '<tr><td colspan="6" class="text-muted" style="text-align:center;padding:32px;">Keine Tickets</td></tr>'; return; }

        tbody.innerHTML = tickets.map(t => `<tr>
            <td class="font-semibold">${H.esc(t.subject)}</td>
            <td class="text-sm">${H.esc(t.first_name || t.user_name || t.email || t.user_email || '')}</td>
            <td><select class="form-select st-status" data-id="${t.id}" style="width:auto;padding:4px 8px;font-size:12px;">
                <option value="open" ${t.status === 'open' ? 'selected' : ''}>Offen</option>
                <option value="in_progress" ${t.status === 'in_progress' ? 'selected' : ''}>In Bearbeitung</option>
                <option value="resolved" ${t.status === 'resolved' ? 'selected' : ''}>Geloest</option>
                <option value="closed" ${t.status === 'closed' ? 'selected' : ''}>Geschlossen</option>
            </select></td>
            <td><select class="form-select st-assign" data-id="${t.id}" style="width:auto;padding:4px 8px;font-size:12px;">
                <option value="ai" ${t.assigned_to === 'ai' ? 'selected' : ''}>🤖 KI-Agent</option>
                <option value="human" ${t.assigned_to === 'human' ? 'selected' : ''}>👤 Mensch</option>
            </select></td>
            <td><span class="badge badge-${t.priority === 'high' || t.priority === 'urgent' ? 'danger' : t.priority === 'medium' ? 'warning' : 'neutral'}">${t.priority || 'normal'}</span></td>
            <td class="text-sm text-muted">${t.created_at ? new Date(t.created_at).toLocaleDateString('de-DE') : '-'}</td>
        </tr>`).join('');

        tbody.querySelectorAll('.st-status').forEach(sel => {
            sel.addEventListener('change', async () => {
                await API.patch(`/admin/support/tickets/${sel.dataset.id}`, { status: sel.value });
                Toast.success('Status aktualisiert!'); loadTickets();
            });
        });
        tbody.querySelectorAll('.st-assign').forEach(sel => {
            sel.addEventListener('change', async () => {
                await API.patch(`/admin/support/tickets/${sel.dataset.id}`, { assigned_to: sel.value });
                Toast.success(sel.value === 'ai' ? 'KI-Agent uebernimmt!' : 'Mensch uebernimmt!'); loadTickets();
            });
        });
    }
    loadTickets();
}

// ═══════════════════════════════════════════════════
// CUSTOM DOMAINS
// ═══════════════════════════════════════════════════
async function PageAdminDomains(_, el) {
    Layout.setTitle('Custom Domains');
    el.innerHTML = `<div class="flex justify-between items-center mb-4"><h1 class="page-title" style="margin:0">🌍 Custom Domains</h1><button class="btn btn-primary" id="add-domain-btn">${icon('plus')} Domain hinzufuegen</button></div><div id="admin-domains"><div class="skeleton" style="height:300px"></div></div>`;
    async function loadDomains() {
        const data = await API.get('/domains'); const area = document.getElementById('admin-domains'); const domains = data?.domains || [];
        area.innerHTML = `<div class="card mb-4" style="border-left:4px solid #3B82F6;"><div class="card-body"><p class="text-sm"><strong>CNAME:</strong> Trage einen CNAME-Record auf <code>cname.glulando.de</code> ein.</p><p class="text-sm text-muted mt-2">${domains.length} / 2 Domains</p></div></div>${domains.length ? domains.map(d => `<div class="card mb-3"><div class="card-body"><div class="flex justify-between items-center"><div><div class="font-semibold">${H.esc(d.domain)}</div><div class="flex gap-2 mt-2"><span class="badge badge-${d.dns_verified || d.verified ? 'success' : 'warning'}">${d.dns_verified || d.verified ? '✓ DNS' : '⏳ DNS'}</span><span class="badge badge-${d.ssl_status === 'active' ? 'success' : 'info'}">${d.ssl_status === 'active' ? '🔒 SSL' : '⏳ SSL'}</span></div></div><div class="flex gap-2"><button class="btn btn-secondary btn-sm verify-dns" data-id="${d.id}">🔍</button><button class="btn btn-danger btn-sm del-domain" data-id="${d.id}">✕</button></div></div></div></div>`).join('') : '<div class="empty-state"><div class="icon">🌍</div><h3>Noch keine Custom Domains</h3></div>'}`;
        area.querySelectorAll('.verify-dns').forEach(b => { b.addEventListener('click', async () => { b.disabled = true; const res = await API.post(`/admin/domains/${b.dataset.id}/verify`); if (res?.verified) Toast.success('DNS verifiziert!'); else Toast.info('DNS noch nicht korrekt.'); setTimeout(() => loadDomains(), 1000); }); });
        area.querySelectorAll('.del-domain').forEach(b => { b.addEventListener('click', async () => { if (!confirm('Domain entfernen?')) return; await API.del(`/admin/domains/${b.dataset.id}`); Toast.success('Entfernt!'); loadDomains(); }); });
    }
    document.getElementById('add-domain-btn').addEventListener('click', async () => { const domain = prompt('Deine Domain (z.B. community.deinebrand.de):'); if (!domain) return; const res = await API.post('/admin/domains', { domain, slot: 'primary' }); if (res) { Toast.success('Hinzugefuegt!'); loadDomains(); } });
    loadDomains();
}

// ═══════════════════════════════════════════════════
// LEGAL
// ═══════════════════════════════════════════════════
async function PageAdminLegal(_, el) {
    Layout.setTitle('Rechtliches');
    el.innerHTML = '<h1 class="page-title">⚖️ Rechtliches & Compliance</h1><div id="admin-legal"><div class="skeleton" style="height:400px"></div></div>';
    const [legalData, consentData] = await Promise.all([API.get('/admin/legal'), API.get('/admin/compliance/consents')]);
    const area = document.getElementById('admin-legal');
    const pages = legalData?.pages || legalData?.legal_pages || [];
    const consents = consentData?.consents || [];
    area.innerHTML = `<div class="tabs mb-4" id="legal-tabs"><button class="tab active" data-tab="pages">📄 Legal Pages</button><button class="tab" data-tab="consents">✅ Consents</button></div><div id="legal-content"></div>`;
    function renderTab(tab) {
        const tc = document.getElementById('legal-content');
        if (tab === 'pages') { tc.innerHTML = `<div class="flex justify-end mb-4"><button class="btn btn-primary btn-sm" id="add-legal-btn">${icon('plus')} Neue Seite</button></div>${pages.length ? pages.map(p => `<div class="card mb-3"><div class="card-body flex justify-between items-center"><div><div class="font-semibold">${H.esc(p.title || p.type || '')}</div><div class="text-sm text-muted">Typ: ${H.esc(p.type || '-')}</div></div><div><span class="badge badge-${p.published ? 'success' : 'neutral'}">${p.published ? 'Live' : 'Entwurf'}</span></div></div></div>`).join('') : '<div class="empty-state"><div class="icon">📄</div><h3>Noch keine Legal Pages</h3></div>'}`; document.getElementById('add-legal-btn')?.addEventListener('click', async () => { const type = prompt('Typ (impressum, datenschutz, agb):'); if (!type) return; const res = await API.post('/admin/legal', { type, title: type,