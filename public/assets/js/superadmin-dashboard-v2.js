/**
 * glulando — SuperAdmin Dashboard v2.2
 * Überschreibt PageSADashboard aus superadmin-pages.js
 * Kunden-Admins vs Abo-Members klar getrennt
 * 01.03.2026
 */

// Überschreibe die Dashboard-Funktion
async function PageSADashboard(_, el) {
    Layout.setTitle('Plattform-Dashboard');
    el.innerHTML = '<h1 class="page-title">⚡ Plattform-Dashboard</h1><div id="sa-dash"><div class="skeleton" style="height:400px"></div></div>';

    const [data, tenantsData] = await Promise.all([
        API.get('/superadmin/dashboard'),
        API.get('/superadmin/tenants'),
    ]);

    const area = document.getElementById('sa-dash');
    if (!data) { area.innerHTML = '<div class="empty-state"><div class="icon">⚠️</div><h3>Daten konnten nicht geladen werden</h3></div>'; return; }

    const t = data.tenants || {};
    const u = data.users || {};
    const r = data.revenue || {};
    const eng = data.engagement || {};
    const cr = data.credits || {};
    const tenants = (tenantsData?.tenants || []).filter(x => x.id !== 1);
    const totalMembers = tenants.reduce((s, x) => s + (x.member_count || 0), 0);

    area.innerHTML = `
    <div class="kpi-grid mb-4">
        <div class="card kpi-card" style="border-left:4px solid #8B5CF6;">
            <div class="kpi-label">👑 Kunden-Admins</div>
            <div class="kpi-value">${tenants.length}</div>
            <div class="text-sm text-muted">Zahlen dir Abo / Lifetime</div>
        </div>
        <div class="card kpi-card" style="border-left:4px solid #3B82F6;">
            <div class="kpi-label">👥 Abo-Members</div>
            <div class="kpi-value">${totalMembers}</div>
            <div class="text-sm text-muted">End-Nutzer in allen WebApps</div>
        </div>
        <div class="card kpi-card" style="border-left:4px solid #10B981;">
            <div class="kpi-label">MRR</div>
            <div class="kpi-value">${H.formatEur(r.mrr ?? 0)}</div>
            <div class="text-sm text-muted">ARR: ${H.formatEur(r.arr ?? 0)}</div>
        </div>
        <div class="card kpi-card" style="border-left:4px solid #F59E0B;">
            <div class="kpi-label">Credits im Umlauf</div>
            <div class="kpi-value">${cr.total_balance ?? 0}</div>
            <div class="text-sm text-muted">${cr.low_credit_webapps ?? 0} unter 50</div>
        </div>
    </div>

    <div class="tabs mb-4" id="dash-tabs">
        <button class="tab active" data-tab="admins">👑 Kunden-Admins (${tenants.length})</button>
        <button class="tab" data-tab="members">👥 Abo-Members (${totalMembers})</button>
        <button class="tab" data-tab="activity">📊 Aktivitaet</button>
    </div>
    <div id="dash-content"></div>

    <h2 class="font-semibold mb-3 mt-6">Schnellzugriff</h2>
    <div class="kpi-grid">
        <a href="/superadmin/tenants" data-link class="card" style="text-decoration:none;">
            <div class="card-body flex items-center gap-3">${icon('users')} <div><div class="font-semibold">Kunden verwalten</div><div class="text-sm text-muted">${tenants.length} Admins</div></div></div></a>
        <a href="/admin/settings#ai" data-link class="card" style="text-decoration:none;">
            <div class="card-body flex items-center gap-3">${icon('robot')} <div><div class="font-semibold">Eigene KI konfigurieren</div><div class="text-sm text-muted">app.glulando.de</div></div></div></a>
        <a href="/superadmin/credits" data-link class="card" style="text-decoration:none;">
            <div class="card-body flex items-center gap-3">${icon('credit')} <div><div class="font-semibold">Credits</div><div class="text-sm text-muted">${cr.zero_credit_webapps ?? 0} ohne</div></div></div></a>
        <a href="/superadmin/launch" data-link class="card" style="text-decoration:none;">
            <div class="card-body flex items-center gap-3">${icon('zap')} <div><div class="font-semibold">Launch-Check</div><div class="text-sm text-muted">Go-Live Readiness</div></div></div></a>
    </div>`;

    function renderDashTab(tab) {
        const dc = document.getElementById('dash-content');
        switch(tab) {
            case 'admins':
                dc.innerHTML = `
                <div class="card mb-4" style="border-left:4px solid #8B5CF6;">
                    <div class="card-body">
                        <div class="text-sm" style="color:#7C3AED;"><strong>👑 Deine Kunden-Admins</strong> — Diese Leute zahlen dir das Abo (Lifetime oder monatlich). Jeder betreibt seine eigene WebApp mit eigener KI.</div>
                    </div>
                </div>
                <div class="card"><div class="table-wrap"><table>
                    <thead><tr><th>Admin</th><th>WebApp</th><th>Plan</th><th>Members</th><th>Credits</th><th>Status</th><th>Letzter Login</th><th>Aktion</th></tr></thead>
                    <tbody>
                        ${tenants.map(x => `
                        <tr>
                            <td>
                                <div class="font-semibold">${H.esc((x.first_name||x.name||''))} ${H.esc(x.last_name||'')}</div>
                                <div class="text-sm text-muted">${H.esc(x.email||'')}</div>
                            </td>
                            <td>${x.subdomain ? `<a href="https://${H.esc(x.subdomain)}.glulando.de" target="_blank" class="badge badge-info" style="text-decoration:none;">${H.esc(x.subdomain)} ↗</a>` : '—'}</td>
                            <td><span class="badge badge-${x.plan==='enterprise'?'warning':x.plan==='professional'?'info':'neutral'}">${x.plan||'starter'}</span></td>
                            <td class="text-sm" style="text-align:center;"><strong>${x.member_count||0}</strong></td>
                            <td><span class="badge badge-${(x.total_credits||0)>100?'success':(x.total_credits||0)>0?'warning':'danger'}">${x.total_credits||0}</span></td>
                            <td><span class="badge badge-${x.status==='active'?'success':'danger'}">${x.status==='active'?'Aktiv':'Gesperrt'}</span></td>
                            <td class="text-sm text-muted">${x.last_login_at?H.ago(x.last_login_at):'nie'}</td>
                            <td><button class="btn btn-ghost btn-sm sa-imp" data-id="${x.id}" title="Als Kunde einloggen">👤</button></td>
                        </tr>`).join('')||'<tr><td colspan="8" class="text-muted" style="text-align:center;padding:32px;">Noch keine Kunden</td></tr>'}
                    </tbody>
                </table></div></div>`;
                dc.querySelectorAll('.sa-imp').forEach(b => {
                    b.addEventListener('click', async () => {
                        if (!confirm('Als dieser Kunde einloggen?')) return;
                        const res = await API.post('/superadmin/tenants/' + b.dataset.id + '/impersonate');
                        if (res?.token) { localStorage.setItem('gl_sa_backup', State.token); State.token = res.token; localStorage.setItem('gl_token', res.token); Toast.success('Impersonierung aktiv!'); Router.navigate('/admin'); }
                    });
                });
                break;

            case 'members':
                dc.innerHTML = `
                <div class="card mb-4" style="border-left:4px solid #3B82F6;">
                    <div class="card-body">
                        <div class="text-sm" style="color:#1E40AF;"><strong>👥 Abo-Members</strong> — End-Nutzer in den WebApps deiner Kunden-Admins. Diese zahlen den jeweiligen Admins, nicht dir direkt.</div>
                    </div>
                </div>
                <div class="card"><div class="table-wrap"><table>
                    <thead><tr><th>WebApp</th><th>Admin</th><th>Plan</th><th>Members</th><th>Credits verbraucht</th><th>Status</th></tr></thead>
                    <tbody>
                        ${tenants.filter(x => (x.member_count||0) > 0).map(x => `
                        <tr>
                            <td>
                                <div class="font-semibold">${H.esc(x.webapp_name || x.name || '')}</div>
                                <div class="text-sm text-muted">${x.subdomain ? x.subdomain + '.glulando.de' : ''}</div>
                            </td>
                            <td class="text-sm">${H.esc((x.first_name||''))} ${H.esc(x.last_name||'')}</td>
                            <td><span class="badge badge-${x.plan==='enterprise'?'warning':x.plan==='professional'?'info':'neutral'}">${x.plan}</span></td>
                            <td style="text-align:center;"><strong style="font-size:18px;">${x.member_count}</strong></td>
                            <td class="text-sm text-muted">${x.credits_used_30d || '—'}</td>
                            <td><span class="badge badge-${x.status==='active'?'success':'danger'}">${x.status}</span></td>
                        </tr>`).join('')}
                        ${tenants.filter(x => (x.member_count||0) === 0).map(x => `
                        <tr style="opacity:0.5;">
                            <td><div class="text-sm text-muted">${H.esc(x.webapp_name || x.name || '')}</div></td>
                            <td class="text-sm text-muted">${H.esc((x.first_name||''))}</td>
                            <td><span class="badge badge-neutral">${x.plan}</span></td>
                            <td style="text-align:center;">0</td>
                            <td class="text-muted">—</td>
                            <td><span class="badge badge-neutral">Leer</span></td>
                        </tr>`).join('')}
                    </tbody>
                </table></div></div>
                <div class="card mt-4" style="text-align:center;padding:20px;">
                    <div class="text-sm text-muted">Gesamt: <strong>${totalMembers} Members</strong> in ${tenants.filter(x => (x.member_count||0)>0).length} aktiven WebApps</div>
                </div>`;
                break;

            case 'activity':
                dc.innerHTML = `
                <div class="kpi-grid mb-4">
                    <div class="card kpi-card"><div class="kpi-label">WebApps</div><div class="kpi-value">${data.webapps ?? 0}</div></div>
                    <div class="card kpi-card"><div class="kpi-label">Chats (24h)</div><div class="kpi-value">${eng.messages_24h ?? 0}</div>
                        <div class="text-sm text-muted">${eng.posts_24h ?? 0} Posts / ${eng.comments_24h ?? 0} Kommentare</div></div>
                    <div class="card kpi-card"><div class="kpi-label">Offene Tickets</div><div class="kpi-value">${data.open_tickets ?? 0}</div></div>
                    <div class="card kpi-card"><div class="kpi-label">Lifetime-Umsatz</div><div class="kpi-value">${H.formatEur(r.lifetime_total ?? 0)}</div></div>
                </div>
                <div class="grid-2">
                    <div class="card">
                        <div class="card-header"><h3>Plan-Verteilung</h3></div>
                        <div class="card-body">
                            <div class="flex justify-between items-center mb-3 pb-3" style="border-bottom:1px solid var(--border);">
                                <span class="text-sm">🟢 Enterprise</span>
                                <span class="font-semibold">${tenants.filter(x=>x.plan==='enterprise').length}</span>
                            </div>
                            <div class="flex justify-between items-center mb-3 pb-3" style="border-bottom:1px solid var(--border);">
                                <span class="text-sm">🔵 Professional</span>
                                <span class="font-semibold">${tenants.filter(x=>x.plan==='professional').length}</span>
                            </div>
                            <div class="flex justify-between items-center">
                                <span class="text-sm">⚪ Starter</span>
                                <span class="font-semibold">${tenants.filter(x=>x.plan==='starter').length}</span>
                            </div>
                        </div>
                    </div>
                    <div class="card">
                        <div class="card-header"><h3>Gesundheit</h3></div>
                        <div class="card-body">
                            <div class="flex justify-between items-center mb-3 pb-3" style="border-bottom:1px solid var(--border);">
                                <span class="text-sm">Aktive Admins</span>
                                <span class="font-semibold" style="color:var(--success);">${tenants.filter(x=>x.status==='active').length}</span>
                            </div>
                            <div class="flex justify-between items-center mb-3 pb-3" style="border-bottom:1px solid var(--border);">
                                <span class="text-sm">Gesperrte</span>
                                <span class="font-semibold" style="color:var(--danger);">${tenants.filter(x=>x.status==='suspended').length}</span>
                            </div>
                            <div class="flex justify-between items-center">
                                <span class="text-sm">Credits-Warnung (&lt; 50)</span>
                                <span class="font-semibold" style="color:var(--warning);">${cr.low_credit_webapps ?? 0}</span>
                            </div>
                        </div>
                    </div>
                </div>`;
                break;
        }
    }

    document.getElementById('dash-tabs').addEventListener('click', (e) => {
        if (!e.target.classList.contains('tab')) return;
        document.querySelectorAll('#dash-tabs .tab').forEach(t => t.classList.remove('active'));
        e.target.classList.add('active');
        renderDashTab(e.target.dataset.tab);
    });

    renderDashTab('admins');
}
