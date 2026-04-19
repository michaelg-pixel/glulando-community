/**
 * glulando — SuperAdmin Dashboard v3.1
 * v3.1: Credits-Kachel raus, Zahlungsarten-Kachel + Digistore-Webhook-Health rein (BYOK-Modell)
 * v3.0: Kunden-Admins vs Abo-Members getrennt.
 * Abh.: superadmin-core.js (PLANS, planBadge, icon)
 */

function _fmtRel(iso) {
    if (!iso) return 'nie';
    try {
        const d = new Date(String(iso).replace(' ', 'T')); if (isNaN(d.getTime())) return '—';
        const diff = (Date.now() - d.getTime()) / 1000;
        if (diff < 3600) return Math.floor(diff/60)+' Min';
        if (diff < 86400) return Math.floor(diff/3600)+' Std';
        if (diff < 2592000) return Math.floor(diff/86400)+' Tg';
        return d.toLocaleDateString('de-DE');
    } catch(e) { return '—'; }
}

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
    const r = data.revenue || {};
    const eng = data.engagement || {};
    const pm = data.payment_methods || { digistore: 0, stripe: 0, lifetime: 0, manual: 0 };
    const dh = data.digistore_health || { total_events: 0, events_30d: 0, events_7d: 0, last_event_at: null };
    const tenants = (tenantsData?.tenants || []).filter(x => x.id !== 1);
    const totalMembers = tenants.reduce((s, x) => s + (x.member_count || 0), 0);

    // Digistore-Webhook Health
    const daysSince = dh.last_event_at ? Math.floor((Date.now() - new Date(String(dh.last_event_at).replace(' ','T')).getTime()) / 86400000) : null;
    const digiHealthy = dh.events_7d > 0;
    const digiColor = digiHealthy ? '#10B981' : (dh.total_events > 0 ? '#F59E0B' : '#EF4444');
    const digiStatus = digiHealthy ? `✓ Aktiv (${dh.events_7d} Events 7d)` : (dh.total_events > 0 ? `⚠️ Still seit ${daysSince}d` : '❌ Noch nie empfangen');

    area.innerHTML = `
    <div class="kpi-grid mb-4">
        <div class="card kpi-card" style="border-left:4px solid #8B5CF6;"><div class="kpi-label">👑 Kunden-Admins</div><div class="kpi-value">${tenants.length}</div><div class="text-sm text-muted">Zahlen dir Abo / Lifetime</div></div>
        <div class="card kpi-card" style="border-left:4px solid #3B82F6;"><div class="kpi-label">👥 Abo-Members</div><div class="kpi-value">${totalMembers}</div><div class="text-sm text-muted">End-Nutzer in allen WebApps</div></div>
        <div class="card kpi-card" style="border-left:4px solid #10B981;"><div class="kpi-label">MRR</div><div class="kpi-value">${H.formatEur(r.mrr ?? 0)}</div><div class="text-sm text-muted">ARR: ${H.formatEur(r.arr ?? 0)}</div></div>
        <div class="card kpi-card" style="border-left:4px solid #F59E0B;"><div class="kpi-label">💳 Zahlungsarten</div>
            <div style="display:flex;gap:10px;margin-top:4px;flex-wrap:wrap;">
                <span title="Digistore24" style="font-size:13px;"><strong>${pm.digistore||0}</strong> <span style="color:#666;">Digi</span></span>
                <span title="Stripe" style="font-size:13px;"><strong>${pm.stripe||0}</strong> <span style="color:#666;">Stripe</span></span>
                <span title="Lifetime" style="font-size:13px;"><strong>${pm.lifetime||0}</strong> <span style="color:#666;">Lifetime</span></span>
                <span title="Manuell" style="font-size:13px;"><strong>${pm.manual||0}</strong> <span style="color:#666;">Manuell</span></span>
            </div>
            <div class="text-xs text-muted" style="margin-top:4px;">${tenants.length} Kunden gesamt</div>
        </div>
    </div>

    <div class="card mb-4" style="border-left:4px solid ${digiColor};">
        <div class="card-body" style="padding:12px 16px;">
            <div class="flex items-center justify-between" style="flex-wrap:wrap;gap:8px;">
                <div>
                    <div class="flex items-center gap-2"><span style="font-size:18px;">💳</span><strong>Digistore24 Webhook</strong> <span class="text-sm" style="color:${digiColor};">${digiStatus}</span></div>
                    <div class="text-xs text-muted" style="margin-top:2px;">Letzter Event: ${_fmtRel(dh.last_event_at)} · 30 Tage: ${dh.events_30d||0} · Gesamt: ${dh.total_events||0}</div>
                </div>
                <div class="flex gap-2 items-center">
                    <code style="font-size:11px;background:var(--bg-secondary);padding:4px 8px;border-radius:4px;">https://glulando.de/api/v1/webhooks/digistore24</code>
                    <button class="btn btn-ghost btn-sm" id="sa-copy-webhook" title="URL kopieren">📋</button>
                </div>
            </div>
        </div>
    </div>

    <div class="tabs mb-4" id="dash-tabs">
        <button class="tab active" data-tab="admins">👑 Kunden-Admins (${tenants.length})</button>
        <button class="tab" data-tab="members">👥 Abo-Members (${totalMembers})</button>
        <button class="tab" data-tab="activity">📊 Aktivität</button>
    </div>
    <div id="dash-content"></div>

    <h2 class="font-semibold mb-3 mt-6">Schnellzugriff</h2>
    <div class="kpi-grid">
        <a href="/superadmin/tenants" data-link class="card" style="text-decoration:none;"><div class="card-body flex items-center gap-3">${icon('users')} <div><div class="font-semibold">Kunden verwalten</div><div class="text-sm text-muted">${tenants.length} Admins</div></div></div></a>
        <a href="/superadmin/revenue" data-link class="card" style="text-decoration:none;"><div class="card-body flex items-center gap-3">${icon('dollar')} <div><div class="font-semibold">Revenue &amp; Transaktionen</div><div class="text-sm text-muted">Stripe + Digistore</div></div></div></a>
        <a href="/admin/settings#ai" data-link class="card" style="text-decoration:none;"><div class="card-body flex items-center gap-3">${icon('robot')} <div><div class="font-semibold">Eigene KI konfigurieren</div><div class="text-sm text-muted">app.glulando.de</div></div></div></a>
    </div>`;

    // Copy Webhook URL
    document.getElementById('sa-copy-webhook')?.addEventListener('click', async () => {
        try {
            await navigator.clipboard.writeText('https://glulando.de/api/v1/webhooks/digistore24');
            Toast.success('Webhook-URL kopiert');
        } catch { Toast.error('Kopieren fehlgeschlagen'); }
    });

    function renderDashTab(tab) {
        const dc = document.getElementById('dash-content');
        const payBadge = (x) => {
            if (x.digistore_order_id) return '<span class="badge" style="background:#fef3c7;color:#92400e;">💳 Digi</span>';
            if (x.stripe_customer_id) return '<span class="badge badge-info">S Stripe</span>';
            if (x.lifetime_granted_at) return '<span class="badge badge-success">∞ Lifetime</span>';
            return '<span class="badge badge-neutral">Manuell</span>';
        };
        switch(tab) {
            case 'admins':
                dc.innerHTML = `<div class="card mb-4" style="border-left:4px solid #8B5CF6;"><div class="card-body"><div class="text-sm" style="color:#7C3AED;"><strong>👑 Deine Kunden-Admins</strong> — Diese Leute zahlen dir das Abo. Jeder betreibt seine eigene WebApp mit eigener KI (BYOK).</div></div></div>
                <div class="card"><div class="table-wrap"><table><thead><tr><th>Admin</th><th>WebApp</th><th>Plan</th><th>Zahlung</th><th>Members</th><th>Push</th><th>Status</th><th>Login</th><th></th></tr></thead><tbody>
                ${tenants.map(x => `<tr><td><div class="font-semibold">${H.esc((x.first_name||x.name||''))} ${H.esc(x.last_name||'')}</div><div class="text-sm text-muted">${H.esc(x.email||'')}</div></td><td>${x.subdomain?`<a href="https://${H.esc(x.subdomain)}.glulando.de" target="_blank" class="badge badge-info" style="text-decoration:none;">${H.esc(x.subdomain)} ↗</a>`:'—'}</td><td>${planBadge(x.plan||'starter')}</td><td>${payBadge(x)}</td><td class="text-sm" style="text-align:center;"><strong>${x.member_count||0}</strong></td><td class="text-sm" style="text-align:center;">${x.push_subs||0}</td><td><span class="badge badge-${x.status==='active'?'success':'danger'}">${x.status==='active'?'Aktiv':'Gesperrt'}</span></td><td class="text-sm text-muted">${x.last_login_at?H.ago(x.last_login_at):'nie'}</td><td><button class="btn btn-ghost btn-sm sa-imp" data-id="${x.id}" title="Als Kunde einloggen">👤</button></td></tr>`).join('')||'<tr><td colspan="9" class="text-muted" style="text-align:center;padding:32px;">Noch keine Kunden</td></tr>'}
                </tbody></table></div></div>`;
                dc.querySelectorAll('.sa-imp').forEach(b => { b.addEventListener('click', async () => { if(!confirm('Als dieser Kunde einloggen?'))return; const res=await API.post('/superadmin/tenants/'+b.dataset.id+'/impersonate'); if(res?.token){localStorage.setItem('gl_sa_backup',State.token);State.token=res.token;localStorage.setItem('gl_token',res.token);Toast.success('Impersonierung aktiv!');Router.navigate('/admin');} }); });
                break;
            case 'members':
                dc.innerHTML = `<div class="card mb-4" style="border-left:4px solid #3B82F6;"><div class="card-body"><div class="text-sm" style="color:#1E40AF;"><strong>👥 Abo-Members</strong> — End-Nutzer in den WebApps deiner Kunden-Admins.</div></div></div>
                <div class="card"><div class="table-wrap"><table><thead><tr><th>WebApp</th><th>Admin</th><th>Plan</th><th>Members</th><th>Push-Abos</th><th>Status</th></tr></thead><tbody>
                ${tenants.filter(x=>(x.member_count||0)>0).map(x=>`<tr><td><div class="font-semibold">${H.esc(x.webapp_name||x.name||'')}</div><div class="text-sm text-muted">${x.subdomain?x.subdomain+'.glulando.de':''}</div></td><td class="text-sm">${H.esc((x.first_name||''))} ${H.esc(x.last_name||'')}</td><td>${planBadge(x.plan||'starter')}</td><td style="text-align:center;"><strong style="font-size:18px;">${x.member_count}</strong></td><td class="text-sm" style="text-align:center;">🔔 ${x.push_subs||0}</td><td><span class="badge badge-${x.status==='active'?'success':'danger'}">${x.status}</span></td></tr>`).join('')}
                ${tenants.filter(x=>(x.member_count||0)===0).map(x=>`<tr style="opacity:0.5;"><td class="text-sm text-muted">${H.esc(x.webapp_name||x.name||'')}</td><td class="text-sm text-muted">${H.esc((x.first_name||''))}</td><td><span class="badge badge-neutral">${x.plan}</span></td><td style="text-align:center;">0</td><td class="text-muted">—</td><td><span class="badge badge-neutral">Leer</span></td></tr>`).join('')}
                </tbody></table></div></div>
                <div class="card mt-4" style="text-align:center;padding:20px;"><div class="text-sm text-muted">Gesamt: <strong>${totalMembers} Members</strong> in ${tenants.filter(x=>(x.member_count||0)>0).length} aktiven WebApps</div></div>`;
                break;
            case 'activity':
                dc.innerHTML = `<div class="kpi-grid mb-4"><div class="card kpi-card"><div class="kpi-label">WebApps</div><div class="kpi-value">${data.webapps??0}</div></div><div class="card kpi-card"><div class="kpi-label">Chats (24h)</div><div class="kpi-value">${eng.messages_24h??0}</div><div class="text-sm text-muted">${eng.posts_24h??0} Posts / ${eng.comments_24h??0} Kommentare</div></div><div class="card kpi-card"><div class="kpi-label">Offene Tickets</div><div class="kpi-value">${data.open_tickets??0}</div></div><div class="card kpi-card"><div class="kpi-label">Digistore 30d</div><div class="kpi-value">${dh.events_30d||0}</div><div class="text-sm text-muted">IPN-Events</div></div></div>
                <div class="grid-2"><div class="card"><div class="card-header"><h3>Plan-Verteilung</h3></div><div class="card-body">${Object.entries(PLANS).map(([k,v])=>`<div class="flex justify-between items-center mb-2"><span class="text-sm">${v.label}</span><span class="font-semibold">${tenants.filter(x=>x.plan===k).length}</span></div>`).join('')}</div></div>
                <div class="card"><div class="card-header"><h3>Gesundheit</h3></div><div class="card-body"><div class="flex justify-between items-center mb-2"><span class="text-sm">Aktive Admins</span><span class="font-semibold" style="color:var(--success);">${tenants.filter(x=>x.status==='active').length}</span></div><div class="flex justify-between items-center mb-2"><span class="text-sm">Gesperrte</span><span class="font-semibold" style="color:var(--danger);">${tenants.filter(x=>x.status==='suspended').length}</span></div><div class="flex justify-between items-center"><span class="text-sm">Digistore-Webhook</span><span class="font-semibold" style="color:${digiColor};">${digiHealthy?'✓ Aktiv':'⚠️ Inaktiv'}</span></div></div></div></div>`;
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

Router.add('/superadmin', PageSADashboard, { auth: true, superadmin: true });
