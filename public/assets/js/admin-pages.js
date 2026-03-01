/**
 * glulando SPA — Admin Extended Pages v2.2
 * UPDATE 01.03.2026 #9:
 * - FIX: Settings verwendet korrekte API-Endpoints (/admin/settings/ai, /admin/settings/api-keys)
 * - FIX: KI-Settings Feldnamen matchen webapp_ai_settings Tabelle
 * - FIX: API-Keys Feldnamen matchen webapp_api_configs Tabelle
 * - NEU: Branding + General Settings nutzen /admin/settings/general
 * 
 * UPDATE 01.03.2026 #8: PageAdminSettings + PageAdminBooking
 * UPDATE 28.02.2026 #4: Courses, Webinars, VSLs, Analytics, Support, Domains, Legal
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
            ${(data?.tickets || []).map(t => `<tr><td class="font-semibold">${H.esc(t.subject)}</td><td class="text-sm">${H.esc(t.user_name || t.user_email || '')}</td><td><span class="badge badge-${t.status === 'open' ? 'warning' : t.status === 'resolved' ? 'success' : 'info'}">${t.status}</span></td><td><span class="badge badge-${t.priority === 'high' ? 'danger' : t.priority === 'medium' ? 'warning' : 'neutral'}">${t.priority || 'normal'}</span></td><td class="text-sm text-muted">${t.created_at ? new Date(t.created_at).toLocaleDateString('de-DE') : '-'}</td><td><select class="form-select" style="width:auto;padding:4px 8px;font-size:12px;" onchange="API.patch('/admin/support/tickets/${t.id}', {status: this.value}).then(()=>Toast.success('Aktualisiert!'))"><option value="open" ${t.status === 'open' ? 'selected' : ''}>Offen</option><option value="in_progress" ${t.status === 'in_progress' ? 'selected' : ''}>In Bearbeitung</option><option value="resolved" ${t.status === 'resolved' ? 'selected' : ''}>Geloest</option><option value="closed" ${t.status === 'closed' ? 'selected' : ''}>Geschlossen</option></select></td></tr>`).join('') || '<tr><td colspan="6" class="text-muted" style="text-align:center;padding:32px;">Keine Tickets</td></tr>'}
        </tbody>
    </table></div></div>`;
}

// ═══════════════════════════════════════════════════
// ADMIN: CUSTOM DOMAINS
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
// ADMIN: LEGAL/COMPLIANCE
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
// ★ ADMIN: EINSTELLUNGEN v2 — Korrekte Endpoints
// Endpoints:
//   GET/PATCH /admin/settings/ai      → webapp_ai_settings
//   GET/PATCH /admin/settings/api-keys → webapp_api_configs
//   GET/PATCH /admin/settings/general  → tenants + webapps
// ═══════════════════════════════════════════════════
async function PageAdminSettings(_, el) {
    Layout.setTitle('Einstellungen');
    el.innerHTML = '<h1 class="page-title">⚙️ Einstellungen</h1><div id="admin-settings"><div class="skeleton" style="height:500px"></div></div>';

    // Alle drei Endpoints parallel laden
    const [generalData, aiData, keysData] = await Promise.all([
        API.get('/admin/settings/general'),
        API.get('/admin/settings/ai'),
        API.get('/admin/settings/api-keys'),
    ]);

    const area = document.getElementById('admin-settings');
    const gen = generalData?.general || generalData?.settings || generalData || {};
    const ai = aiData?.ai_settings || aiData?.config || aiData || {};
    const keys = keysData?.api_keys || keysData?.keys || keysData || {};

    const hash = location.hash?.replace('#', '') || '';

    area.innerHTML = `
    <div class="tabs mb-4" id="settings-tabs">
        <button class="tab ${hash === 'ai' || !hash ? 'active' : ''}" data-tab="ai">🤖 KI-Agent</button>
        <button class="tab ${hash === 'keys' ? 'active' : ''}" data-tab="keys">🔑 API-Keys</button>
        <button class="tab ${hash === 'branding' ? 'active' : ''}" data-tab="branding">🎨 Branding</button>
        <button class="tab ${hash === 'notifications' ? 'active' : ''}" data-tab="notifications">🔔 Benachrichtigungen</button>
        <button class="tab ${hash === 'credits' ? 'active' : ''}" data-tab="credits">💰 Credit-Preise</button>
    </div>
    <div id="settings-content"></div>`;

    // Provider → Modell-Mapping fuer automatische Auswahl
    const providerModels = {
        gemini:  ['gemini-2.0-flash', 'gemini-1.5-flash', 'gemini-1.5-pro'],
        claude:  ['claude-sonnet-4', 'claude-haiku'],
        openai:  ['gpt-4o', 'gpt-4o-mini'],
    };
    const modelLabels = {
        'gemini-2.0-flash': 'Gemini 2.0 Flash (schnell & guenstig)',
        'gemini-1.5-flash': 'Gemini 1.5 Flash',
        'gemini-1.5-pro':   'Gemini 1.5 Pro (beste Qualitaet)',
        'claude-sonnet-4':  'Claude Sonnet 4 (Premium)',
        'claude-haiku':     'Claude Haiku (schnell)',
        'gpt-4o':           'GPT-4o (Premium)',
        'gpt-4o-mini':      'GPT-4o Mini (guenstig)',
    };

    function renderSettingsTab(tab) {
        const tc = document.getElementById('settings-content');

        switch(tab) {
            // ─────────────────────────────────────
            // TAB: KI-AGENT KONFIGURATION
            // Felder: webapp_ai_settings Tabelle
            // ─────────────────────────────────────
            case 'ai':
                // Aktuellen Provider aus model_coaching ableiten
                let currentProvider = ai.provider_coaching || 'gemini';
                const currentModel = ai.model_coaching || 'gemini-2.0-flash';

                tc.innerHTML = `
                <div class="card mb-4" style="border-left:4px solid #8B5CF6;">
                    <div class="card-body">
                        <div class="text-sm" style="color:#7C3AED;"><strong>🤖 Dein KI-Agent</strong> — So verhaelt sich die KI in deiner Community gegenueber deinen Members. Name, Persoenlichkeit, Wissen und Provider.</div>
                    </div>
                </div>

                <div class="grid-2 mb-4">
                    <div class="card">
                        <div class="card-header"><h3>Identitaet</h3></div>
                        <div class="card-body">
                            <div class="form-group">
                                <label class="form-label">Agent-Name</label>
                                <input class="form-input" id="ai-name" value="${H.esc(ai.agent_name || 'KI-Coach')}" placeholder="z.B. Coach Max, Business-Buddy">
                                <div class="form-hint">Der Name, mit dem sich die KI vorstellt</div>
                            </div>
                            <div class="form-group">
                                <label class="form-label">Persona</label>
                                <textarea class="form-textarea" id="ai-persona" rows="4" placeholder="Erfahrener Business-Coach, motivierend, konkret...">${H.esc(ai.agent_persona || '')}</textarea>
                                <div class="form-hint">Kurze Beschreibung der Persoenlichkeit (1-2 Saetze)</div>
                            </div>
                            <div class="form-group">
                                <label class="form-label">System-Prompt / Basis-Anweisung</label>
                                <textarea class="form-textarea" id="ai-base-prompt" rows="8" placeholder="Du bist ein erfahrener Business-Coach...">${H.esc(ai.base_prompt || '')}</textarea>
                                <div class="form-hint">Detaillierte Anweisung fuer die KI. Je genauer, desto besser reagiert sie auf deine Members.</div>
                            </div>
                            <div class="form-group">
                                <label class="form-label">Tageslimit (Nachrichten pro User)</label>
                                <input class="form-input" id="ai-daily-limit" type="number" value="${ai.daily_message_limit || 20}" min="5" max="200">
                                <div class="form-hint">Max. Nachrichten pro Member pro Tag</div>
                            </div>
                        </div>
                    </div>

                    <div class="card">
                        <div class="card-header"><h3>KI-Provider & Modell</h3></div>
                        <div class="card-body">
                            <div class="form-group">
                                <label class="form-label">Coaching-Provider</label>
                                <select class="form-select" id="ai-provider">
                                    <option value="gemini" ${currentProvider === 'gemini' ? 'selected' : ''}>Google Gemini (kostenguenstig, ~0.5 Credits)</option>
                                    <option value="claude" ${currentProvider === 'claude' || currentProvider === 'anthropic' ? 'selected' : ''}>Anthropic Claude (premium, ~2 Credits)</option>
                                    <option value="openai" ${currentProvider === 'openai' ? 'selected' : ''}>OpenAI GPT (alternativ, ~1.5 Credits)</option>
                                </select>
                                <div class="form-hint">Deine Members nutzen diesen Provider im KI-Chat</div>
                            </div>
                            <div class="form-group">
                                <label class="form-label">Modell</label>
                                <select class="form-select" id="ai-model">
                                    ${(providerModels[currentProvider] || providerModels.gemini).map(m =>
                                        `<option value="${m}" ${m === currentModel ? 'selected' : ''}>${modelLabels[m] || m}</option>`
                                    ).join('')}
                                </select>
                            </div>

                            <hr style="margin:16px 0;border-color:var(--border);">

                            <div class="form-group">
                                <label class="form-label">Support-Provider</label>
                                <select class="form-select" id="ai-provider-support">
                                    <option value="gemini" ${(ai.provider_support || 'gemini') === 'gemini' ? 'selected' : ''}>Gemini (guenstig)</option>
                                    <option value="claude" ${ai.provider_support === 'claude' ? 'selected' : ''}>Claude</option>
                                    <option value="openai" ${ai.provider_support === 'openai' ? 'selected' : ''}>OpenAI</option>
                                </select>
                                <div class="form-hint">Fuer den Support-Agent (kann anders sein als Coaching)</div>
                            </div>
                            <div class="form-group">
                                <label class="form-label">Content-Provider</label>
                                <select class="form-select" id="ai-provider-content">
                                    <option value="gemini" ${(ai.provider_content || 'gemini') === 'gemini' ? 'selected' : ''}>Gemini</option>
                                    <option value="claude" ${ai.provider_content === 'claude' ? 'selected' : ''}>Claude</option>
                                    <option value="openai" ${ai.provider_content === 'openai' ? 'selected' : ''}>OpenAI</option>
                                </select>
                                <div class="form-hint">Fuer Content-Generierung (Social Media, Texte)</div>
                            </div>

                            <div class="card mt-4" style="background:var(--bg-secondary);">
                                <div class="card-body">
                                    <div class="text-sm font-semibold mb-2">💡 API-Key erforderlich</div>
                                    <div class="text-sm text-muted">Damit dein gewaehlter Provider funktioniert, muss der passende API-Key unter <a href="#" onclick="event.preventDefault();document.querySelector('[data-tab=keys]').click();" style="color:var(--primary);">🔑 API-Keys</a> eingetragen sein.</div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="flex justify-end">
                    <button class="btn btn-primary btn-lg" id="save-ai-config">🤖 KI-Konfiguration speichern</button>
                </div>`;

                // Provider-Wechsel → Modell-Dropdown aktualisieren
                document.getElementById('ai-provider')?.addEventListener('change', (e) => {
                    const prov = e.target.value;
                    const modelSelect = document.getElementById('ai-model');
                    const models = providerModels[prov] || providerModels.gemini;
                    modelSelect.innerHTML = models.map(m =>
                        `<option value="${m}">${modelLabels[m] || m}</option>`
                    ).join('');
                });

                // Save → PATCH /admin/settings/ai
                document.getElementById('save-ai-config')?.addEventListener('click', async () => {
                    const provider = document.getElementById('ai-provider').value;
                    const payload = {
                        agent_name:          document.getElementById('ai-name').value,
                        agent_persona:       document.getElementById('ai-persona').value,
                        base_prompt:         document.getElementById('ai-base-prompt').value,
                        daily_message_limit: parseInt(document.getElementById('ai-daily-limit').value) || 20,
                        provider_coaching:   provider,
                        model_coaching:      document.getElementById('ai-model').value,
                        provider_support:    document.getElementById('ai-provider-support').value,
                        provider_content:    document.getElementById('ai-provider-content').value,
                        agent_enabled:       true,
                    };
                    const btn = document.getElementById('save-ai-config');
                    btn.disabled = true; btn.innerHTML = '<span class="spinner-sm"></span> Speichern...';
                    const res = await API.patch('/admin/settings/ai', payload);
                    btn.disabled = false; btn.innerHTML = '🤖 KI-Konfiguration speichern';
                    if (res) Toast.success('KI-Agent konfiguriert! Aenderungen sind sofort aktiv.');
                });
                break;

            // ─────────────────────────────────────
            // TAB: API-KEYS
            // Felder: webapp_api_configs Tabelle
            // ─────────────────────────────────────
            case 'keys':
                const keyFields = [
                    { key: 'gemini_api_key', label: 'Google Gemini API Key', hint: 'Fuer KI-Coach (Standard). Kostenlos auf aistudio.google.com', provider: 'gemini' },
                    { key: 'claude_api_key', label: 'Anthropic Claude API Key', hint: 'Premium KI-Coach. console.anthropic.com', provider: 'claude' },
                    { key: 'openai_api_key', label: 'OpenAI API Key', hint: 'GPT-Modelle. platform.openai.com', provider: 'openai' },
                    { key: 'elevenlabs_api_key', label: 'ElevenLabs API Key', hint: 'Voice-Clone & Text-to-Speech', provider: 'elevenlabs' },
                    { key: 'bunny_api_key', label: 'Bunny.net API Key', hint: 'Video-Hosting fuer Kurse & Webinare', provider: 'bunny' },
                    { key: 'stripe_secret_key', label: 'Stripe Secret Key', hint: 'Fuer Credit-Verkauf an deine Members', provider: 'stripe' },
                ];
                tc.innerHTML = `
                <div class="card mb-4" style="border-left:4px solid #F59E0B;">
                    <div class="card-body">
                        <div class="text-sm" style="color:#D97706;"><strong>🔑 Eigene API-Keys</strong> — Du traegst deine eigenen API-Keys ein. Deine Kosten, deine Kontrolle. Ohne Key fuer einen Provider faellt der Chat auf den Plattform-Key zurueck (falls vorhanden).</div>
                    </div>
                </div>
                <div class="card">
                    <div class="card-body">
                        ${keyFields.map(f => {
                            const configured = keys[f.key + '_configured'];
                            const maskedVal = keys[f.key] || '';
                            return `
                            <div class="form-group">
                                <label class="form-label">${f.label}</label>
                                <div class="flex gap-2">
                                    <input class="form-input" id="key-${f.key}" type="password" value="" placeholder="${maskedVal || 'Noch nicht konfiguriert'}">
                                    <button class="btn btn-ghost btn-sm toggle-key" data-input="key-${f.key}" title="Anzeigen">${icon('eye')}</button>
                                    <button class="btn btn-secondary btn-sm test-key" data-provider="${f.provider}" title="Testen">🧪</button>
                                </div>
                                <div class="form-hint">${f.hint}</div>
                                ${configured ? '<span class="badge badge-success" style="margin-top:4px;">✓ Konfiguriert</span>' : '<span class="badge badge-neutral" style="margin-top:4px;">Nicht gesetzt</span>'}
                            </div>`;
                        }).join('')}
                        <div class="flex justify-end mt-4">
                            <button class="btn btn-primary" id="save-api-keys">🔑 API-Keys speichern</button>
                        </div>
                    </div>
                </div>`;

                // Toggle visibility
                tc.querySelectorAll('.toggle-key').forEach(b => {
                    b.addEventListener('click', () => {
                        const input = document.getElementById(b.dataset.input);
                        input.type = input.type === 'password' ? 'text' : 'password';
                    });
                });

                // Test key
                tc.querySelectorAll('.test-key').forEach(b => {
                    b.addEventListener('click', async () => {
                        b.disabled = true; b.textContent = '...';
                        const res = await API.post('/admin/settings/api-keys/test', { provider: b.dataset.provider });
                        b.disabled = false; b.textContent = '🧪';
                        if (res?.success) Toast.success(`${b.dataset.provider}: Verbindung OK!`);
                        else Toast.error(`${b.dataset.provider}: ${res?.message || 'Fehler'}`);
                    });
                });

                // Save → PATCH /admin/settings/api-keys
                document.getElementById('save-api-keys')?.addEventListener('click', async () => {
                    const payload = {};
                    keyFields.forEach(f => {
                        const val = document.getElementById('key-' + f.key)?.value?.trim();
                        if (val) payload[f.key] = val;
                    });
                    if (Object.keys(payload).length === 0) {
                        Toast.info('Keine neuen Keys eingegeben.');
                        return;
                    }
                    const btn = document.getElementById('save-api-keys');
                    btn.disabled = true; btn.innerHTML = '<span class="spinner-sm"></span> Speichern...';
                    const res = await API.patch('/admin/settings/api-keys', payload);
                    btn.disabled = false; btn.textContent = '🔑 API-Keys speichern';
                    if (res) Toast.success('API-Keys gespeichert!');
                });
                break;

            // ─────────────────────────────────────
            // TAB: BRANDING
            // Endpoint: /admin/settings/general
            // ─────────────────────────────────────
            case 'branding':
                tc.innerHTML = `
                <div class="grid-2 mb-4">
                    <div class="card">
                        <div class="card-header"><h3>🎨 Community-Branding</h3></div>
                        <div class="card-body">
                            <div class="form-group">
                                <label class="form-label">Community-Name</label>
                                <input class="form-input" id="brand-name" value="${H.esc(gen.name || '')}" placeholder="Deine Community">
                            </div>
                            <div class="form-group">
                                <label class="form-label">Primaerfarbe</label>
                                <div class="flex items-center gap-3">
                                    <input type="color" id="brand-color" value="${gen.primary_color || '#1E40AF'}" style="width:48px;height:36px;border:none;cursor:pointer;">
                                    <input class="form-input" id="brand-color-hex" value="${gen.primary_color || '#1E40AF'}" style="max-width:120px;">
                                </div>
                            </div>
                            <div class="form-group">
                                <label class="form-label">Logo-URL</label>
                                <input class="form-input" id="brand-logo" value="${H.esc(gen.logo_url || '')}" placeholder="https://...">
                            </div>
                        </div>
                    </div>
                    <div class="card">
                        <div class="card-header"><h3>📱 Vorschau</h3></div>
                        <div class="card-body" style="text-align:center;">
                            <div style="background:var(--bg-secondary);border-radius:12px;padding:24px;margin-bottom:16px;">
                                ${gen.logo_url ? `<img src="${H.esc(gen.logo_url)}" style="max-height:60px;margin-bottom:12px;" alt="Logo">` : '<div style="font-size:32px;font-weight:800;margin-bottom:8px;">🚀</div>'}
                                <div class="font-semibold" style="font-size:18px;" id="preview-name">${H.esc(gen.name || 'Deine Community')}</div>
                                <div class="text-sm text-muted mt-2">Plan: <span class="badge badge-info">${gen.plan || 'starter'}</span></div>
                            </div>
                            <p class="text-sm text-muted">So sehen deine Members die Community</p>
                        </div>
                    </div>
                </div>
                <div class="flex justify-end">
                    <button class="btn btn-primary" id="save-branding">🎨 Branding speichern</button>
                </div>`;

                document.getElementById('brand-name')?.addEventListener('input', (e) => {
                    const pn = document.getElementById('preview-name');
                    if (pn) pn.textContent = e.target.value || 'Deine Community';
                });
                document.getElementById('brand-color')?.addEventListener('input', (e) => {
                    document.getElementById('brand-color-hex').value = e.target.value;
                });
                document.getElementById('brand-color-hex')?.addEventListener('input', (e) => {
                    document.getElementById('brand-color').value = e.target.value;
                });

                // Save → PATCH /admin/settings/general
                document.getElementById('save-branding')?.addEventListener('click', async () => {
                    const res = await API.patch('/admin/settings/general', {
                        name:          document.getElementById('brand-name').value,
                        primary_color: document.getElementById('brand-color-hex').value,
                        logo_url:      document.getElementById('brand-logo').value,
                    });
                    if (res) Toast.success('Branding gespeichert!');
                });
                break;

            // ─────────────────────────────────────
            // TAB: BENACHRICHTIGUNGEN
            // ─────────────────────────────────────
            case 'notifications':
                tc.innerHTML = `
                <div class="card">
                    <div class="card-header"><h3>🔔 E-Mail Benachrichtigungen</h3></div>
                    <div class="card-body">
                        <div class="form-group">
                            <label style="display:flex;align-items:center;gap:12px;padding:12px 0;border-bottom:1px solid var(--border);cursor:pointer;">
                                <input type="checkbox" id="notif-new-member" ${gen.notify_new_member !== 'false' && gen.notify_new_member !== false ? 'checked' : ''} style="width:18px;height:18px;">
                                <div><div class="font-semibold text-sm">Neues Mitglied</div><div class="text-sm text-muted">E-Mail wenn sich jemand registriert</div></div>
                            </label>
                        </div>
                        <div class="form-group">
                            <label style="display:flex;align-items:center;gap:12px;padding:12px 0;border-bottom:1px solid var(--border);cursor:pointer;">
                                <input type="checkbox" id="notif-new-ticket" ${gen.notify_new_ticket !== 'false' && gen.notify_new_ticket !== false ? 'checked' : ''} style="width:18px;height:18px;">
                                <div><div class="font-semibold text-sm">Neues Support-Ticket</div><div class="text-sm text-muted">Sofort informiert ueber Kundenanfragen</div></div>
                            </label>
                        </div>
                        <div class="form-group">
                            <label style="display:flex;align-items:center;gap:12px;padding:12px 0;border-bottom:1px solid var(--border);cursor:pointer;">
                                <input type="checkbox" id="notif-low-credits" ${gen.notify_low_credits !== 'false' && gen.notify_low_credits !== false ? 'checked' : ''} style="width:18px;height:18px;">
                                <div><div class="font-semibold text-sm">Credits niedrig</div><div class="text-sm text-muted">Warnung wenn weniger als 50 Credits</div></div>
                            </label>
                        </div>
                        <div class="form-group">
                            <label style="display:flex;align-items:center;gap:12px;padding:12px 0;cursor:pointer;">
                                <input type="checkbox" id="notif-weekly" ${gen.notify_weekly_report === 'true' || gen.notify_weekly_report === true ? 'checked' : ''} style="width:18px;height:18px;">
                                <div><div class="font-semibold text-sm">Woechentlicher Report</div><div class="text-sm text-muted">Zusammenfassung per E-Mail jeden Montag</div></div>
                            </label>
                        </div>
                        <div class="flex justify-end mt-4">
                            <button class="btn btn-primary" id="save-notif">🔔 Benachrichtigungen speichern</button>
                        </div>
                    </div>
                </div>`;

                document.getElementById('save-notif')?.addEventListener('click', async () => {
                    // TODO: Eigener Notifications-Endpoint oder in general settings
                    Toast.info('Benachrichtigungen werden in einem spaeteren Update gespeichert.');
                });
                break;

            // ─────────────────────────────────────
            // TAB: CREDIT-PREISE
            // ─────────────────────────────────────
            case 'credits':
                tc.innerHTML = `
                <div class="card mb-4" style="border-left:4px solid #10B981;">
                    <div class="card-body">
                        <div class="text-sm" style="color:#059669;"><strong>💰 Credit-Pricing</strong> — Lege fest, was deine Members fuer Credits bezahlen. Empfehlung: Mindestens 2x deiner API-Kosten als Marge.</div>
                    </div>
                </div>
                <div class="grid-2">
                    <div class="card">
                        <div class="card-header"><h3>Preise fuer Members</h3></div>
                        <div class="card-body">
                            <div class="form-group">
                                <label class="form-label">Preis pro Credit (EUR)</label>
                                <input class="form-input" id="credit-price" type="number" step="0.01" value="0.15" min="0.01">
                                <div class="form-hint">Was deine Members pro Credit zahlen</div>
                            </div>
                            <div class="form-group">
                                <label class="form-label">Gratis-Credits bei Registrierung</label>
                                <input class="form-input" id="credit-free" type="number" value="10" min="0">
                            </div>
                        </div>
                    </div>
                    <div class="card">
                        <div class="card-header"><h3>Kosten pro Aktion (Richtwerte)</h3></div>
                        <div class="card-body">
                            <div class="flex justify-between items-center mb-3 pb-3" style="border-bottom:1px solid var(--border);"><span class="text-sm">🤖 KI-Chat (Gemini)</span><span class="font-semibold">~0.5 Credits</span></div>
                            <div class="flex justify-between items-center mb-3 pb-3" style="border-bottom:1px solid var(--border);"><span class="text-sm">🤖 KI-Chat (Claude)</span><span class="font-semibold">~2.0 Credits</span></div>
                            <div class="flex justify-between items-center mb-3 pb-3" style="border-bottom:1px solid var(--border);"><span class="text-sm">🤖 KI-Chat (GPT-4o)</span><span class="font-semibold">~1.5 Credits</span></div>
                            <div class="flex justify-between items-center mb-3 pb-3" style="border-bottom:1px solid var(--border);"><span class="text-sm">🎙️ Voice-Clone</span><span class="font-semibold">~5.0 Credits</span></div>
                            <div class="flex justify-between items-center mb-3 pb-3" style="border-bottom:1px solid var(--border);"><span class="text-sm">📝 Content generieren</span><span class="font-semibold">~1.0 Credits</span></div>
                            <div class="flex justify-between items-center"><span class="text-sm">🎬 Video generieren</span><span class="font-semibold">~10.0 Credits</span></div>
                        </div>
                    </div>
                </div>
                <div class="flex justify-end mt-4">
                    <button class="btn btn-primary" id="save-credit-pricing">💰 Preise speichern</button>
                </div>`;

                document.getElementById('save-credit-pricing')?.addEventListener('click', async () => {
                    // TODO: Credit-Pricing Endpoint
                    Toast.info('Credit-Preise werden in einem spaeteren Update gespeichert.');
                });
                break;
        }
    }

    document.getElementById('settings-tabs').addEventListener('click', (e) => {
        if (!e.target.classList.contains('tab')) return;
        document.querySelectorAll('#settings-tabs .tab').forEach(t => t.classList.remove('active'));
        e.target.classList.add('active');
        const tab = e.target.dataset.tab;
        history.replaceState(null, '', '/admin/settings#' + tab);
        renderSettingsTab(tab);
    });

    renderSettingsTab(hash === 'ai' || !hash ? 'ai' : hash);
}

// ═══════════════════════════════════════════════════
// ★ ADMIN: SMART BOOKING
// ═══════════════════════════════════════════════════
async function PageAdminBooking(_, el) {
    Layout.setTitle('Booking');
    el.innerHTML = `
    <div class="flex justify-between items-center mb-4">
        <h1 class="page-title" style="margin:0">📅 Smart Booking</h1>
        <button class="btn btn-primary" id="add-slot-btn">${icon('plus')} Termin-Typ erstellen</button>
    </div>
    <div id="admin-booking"><div class="skeleton" style="height:400px"></div></div>`;

    const [slotsData, bookingsData] = await Promise.all([
        API.get('/admin/booking/slots'),
        API.get('/admin/booking/appointments'),
    ]);

    const area = document.getElementById('admin-booking');
    const slots = slotsData?.slots || slotsData?.booking_types || [];
    const bookings = bookingsData?.bookings || bookingsData?.appointments || [];

    area.innerHTML = `
    <div class="tabs mb-4" id="booking-tabs">
        <button class="tab active" data-tab="types">📋 Termin-Typen</button>
        <button class="tab" data-tab="upcoming">📅 Anstehende Termine${bookings.length ? ` <span class="badge badge-info" style="font-size:11px;">${bookings.length}</span>` : ''}</button>
    </div>
    <div id="booking-content"></div>`;

    function renderBookingTab(tab) {
        const bc = document.getElementById('booking-content');
        if (tab === 'types') {
            bc.innerHTML = slots.length ? `
            <div class="kpi-grid">
                ${slots.map(s => `
                <div class="card">
                    <div class="card-body">
                        <div class="flex justify-between items-center mb-3">
                            <h3 style="margin:0;">${H.esc(s.title || s.name)}</h3>
                            <span class="badge badge-${s.active !== false ? 'success' : 'neutral'}">${s.active !== false ? 'Aktiv' : 'Inaktiv'}</span>
                        </div>
                        <div class="text-sm text-muted mb-3">${H.esc(s.description || 'Keine Beschreibung')}</div>
                        <div class="flex gap-2 flex-wrap mb-3">
                            <span class="badge badge-neutral">⏱ ${s.duration_minutes || 30} Min</span>
                            <span class="badge badge-neutral">💰 ${s.credits_cost || 0} Credits</span>
                            ${s.price_eur ? `<span class="badge badge-warning">${s.price_eur} EUR</span>` : ''}
                        </div>
                        <div class="flex gap-2">
                            <button class="btn btn-secondary btn-sm copy-link" data-slug="${s.slug || s.id}" style="flex:1;">🔗 Link kopieren</button>
                            <button class="btn btn-danger btn-sm del-slot" data-id="${s.id}">✕</button>
                        </div>
                    </div>
                </div>`).join('')}
            </div>` : '<div class="empty-state"><div class="icon">📅</div><h3>Noch keine Termin-Typen</h3><p>Erstelle deinen ersten Termin-Typ, damit Members buchen koennen.</p></div>';

            bc.querySelectorAll('.copy-link').forEach(b => {
                b.addEventListener('click', () => {
                    const url = `${location.origin}/booking/${b.dataset.slug}`;
                    navigator.clipboard?.writeText(url).then(() => Toast.success('Link kopiert!')).catch(() => Toast.info(url));
                });
            });
            bc.querySelectorAll('.del-slot').forEach(b => {
                b.addEventListener('click', async () => {
                    if (!confirm('Termin-Typ loeschen?')) return;
                    await API.del(`/admin/booking/slots/${b.dataset.id}`);
                    Toast.success('Geloescht!'); Router.navigate('/admin/booking');
                });
            });
        } else {
            bc.innerHTML = bookings.length ? `
            <div class="card"><div class="table-wrap"><table>
                <thead><tr><th>Datum/Zeit</th><th>Typ</th><th>Gebucht von</th><th>Status</th><th>Aktion</th></tr></thead>
                <tbody>
                    ${bookings.map(b => `
                    <tr>
                        <td class="font-semibold">${b.scheduled_at ? new Date(b.scheduled_at).toLocaleString('de-DE', { day: '2-digit', month: '2-digit', year: 'numeric', hour: '2-digit', minute: '2-digit' }) : '-'}</td>
                        <td class="text-sm">${H.esc(b.slot_title || b.type || '')}</td>
                        <td class="text-sm">${H.esc(b.user_name || b.user_email || '')}</td>
                        <td><span class="badge badge-${b.status === 'confirmed' ? 'success' : b.status === 'cancelled' ? 'danger' : 'warning'}">${b.status || 'pending'}</span></td>
                        <td>
                            ${b.status !== 'cancelled' ? `<button class="btn btn-danger btn-sm cancel-booking" data-id="${b.id}">Absagen</button>` : '—'}
                        </td>
                    </tr>`).join('')}
                </tbody>
            </table></div></div>` : '<div class="empty-state"><div class="icon">📅</div><h3>Keine anstehenden Termine</h3></div>';

            bc.querySelectorAll('.cancel-booking').forEach(b => {
                b.addEventListener('click', async () => {
                    if (!confirm('Termin wirklich absagen?')) return;
                    await API.patch(`/admin/booking/appointments/${b.dataset.id}`, { status: 'cancelled' });
                    Toast.success('Termin abgesagt!'); Router.navigate('/admin/booking');
                });
            });
        }
    }

    document.getElementById('booking-tabs').addEventListener('click', (e) => {
        if (!e.target.classList.contains('tab')) return;
        document.querySelectorAll('#booking-tabs .tab').forEach(t => t.classList.remove('active'));
        e.target.classList.add('active');
        renderBookingTab(e.target.dataset.tab);
    });

    document.getElementById('add-slot-btn').addEventListener('click', async () => {
        const title = prompt('Termin-Typ Name (z.B. "Erstgespraech", "Coaching 1:1"):');
        if (!title) return;
        const duration = prompt('Dauer in Minuten:', '30');
        const res = await API.post('/admin/booking/slots', {
            title, duration_minutes: parseInt(duration) || 30, active: true,
        });
        if (res) { Toast.success('Termin-Typ erstellt!'); Router.navigate('/admin/booking'); }
    });

    renderBookingTab('types');
}

// ═══════════════════════════════════════════════════
// REGISTER ALL ADMIN ROUTES
// ═══════════════════════════════════════════════════
Router.add('/admin/courses', PageAdminCourses, { auth: true, admin: true });
Router.add('/admin/webinars', PageAdminWebinars, { auth: true, admin: true });
Router.add('/admin/vsls', PageAdminVSLs, { auth: true, admin: true });
Router.add('/admin/analytics', PageAdminAnalytics, { auth: true, admin: true });
Router.add('/admin/support', PageAdminSupport, { auth: true, admin: true });
Router.add('/admin/domains', PageAdminDomains, { auth: true, admin: true });
Router.add('/admin/legal', PageAdminLegal, { auth: true, admin: true });
Router.add('/admin/settings', PageAdminSettings, { auth: true, admin: true });
Router.add('/admin/booking', PageAdminBooking, { auth: true, admin: true });
