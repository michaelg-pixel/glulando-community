/**
 * glulando — SuperAdmin Settings & Tools v3.1
 * System-Einstellungen, Stripe-Keys, Audit-Log, Affiliates, Domains, DSGVO, Launch-Check.
 * Abhängig von: superadmin-core.js (PLANS)
 */

// ═══════════════════════════════════════════════════
// SUPERADMIN: SYSTEM-EINSTELLUNGEN
// ═══════════════════════════════════════════════════
async function PageSASettings(_, el) {
    Layout.setTitle('System');
    el.innerHTML = '<h1 class="page-title">⚙️ System-Einstellungen</h1><div id="sa-settings"><div class="skeleton" style="height:400px"></div></div>';
    const data = await API.get('/superadmin/settings');
    const area = document.getElementById('sa-settings');
    const s = data?.settings || {};

    // Stripe-Keys maskieren (nur letzte 4 Zeichen zeigen)
    const maskKey = (v) => v && v.length > 4 ? '●'.repeat(v.length - 4) + v.slice(-4) : v || '';

    area.innerHTML = `
    <div class="grid-2 mb-4">
        <div class="card"><div class="card-header"><h3>Plattform</h3></div><div class="card-body">
            <div class="form-group"><label class="form-label">Plattform-Name</label><input class="form-input" id="ss-name" value="${H.esc(s.platform_name||'glulando')}"></div>
            <div class="form-group"><label class="form-label">Support-E-Mail</label><input class="form-input" type="email" id="ss-email" value="${H.esc(s.support_email||'')}"></div>
            <div class="form-group"><label class="form-label">Maintenance Mode</label><label style="display:flex;align-items:center;gap:8px;"><input type="checkbox" id="ss-maint" ${s.maintenance_mode==='true'?'checked':''}> Aktiv</label></div>
            <button class="btn btn-primary" id="save-sa-settings">Speichern</button></div></div>
        <div class="card"><div class="card-header"><h3>Credit-Preise (B2C)</h3></div><div class="card-body">
            <div class="form-group"><label class="form-label">Preis pro Credit (EUR)</label><input class="form-input" type="number" step="0.01" id="ss-credit-price" value="${s.credit_price_eur??'0.09'}"></div>
            <div class="form-group"><label class="form-label">Gratis-Credits bei Registrierung</label><input class="form-input" type="number" id="ss-free-credits" value="${s.signup_credits??s.free_credits_on_signup??'10'}"></div>
            <div class="form-group"><label class="form-label">Mitglieder-Abo (B2C) ab</label><input class="form-input" type="number" step="1" id="ss-member-price" value="${s.member_monthly_price??'49'}"><div class="form-hint">Mindestpreis pro Monat</div></div>
            <button class="btn btn-primary" id="save-credit-prices">Preise speichern</button></div></div>
    </div>

    <div class="card mb-4"><div class="card-header"><h3>💳 Stripe — Plattform-Keys</h3><span class="badge badge-${s.stripe_secret_key?'success':'warning'}" style="margin-left:auto;">${s.stripe_secret_key?'Konfiguriert':'Nicht konfiguriert'}</span></div><div class="card-body">
        <p class="text-sm text-muted mb-4">Diese Keys werden für Credit-Käufe der Admins verwendet. Admins können zusätzlich eigene Stripe-Keys für ihre Member hinterlegen.</p>
        <div class="grid-2">
            <div class="form-group"><label class="form-label">Publishable Key</label><input class="form-input" id="ss-stripe-pk" placeholder="pk_live_..." value="${H.esc(maskKey(s.stripe_publishable_key))}"></div>
            <div class="form-group"><label class="form-label">Secret Key</label><input class="form-input" id="ss-stripe-sk" type="password" placeholder="sk_live_..." value="${H.esc(maskKey(s.stripe_secret_key))}"></div>
        </div>
        <div class="form-group"><label class="form-label">Webhook Secret</label><input class="form-input" id="ss-stripe-wh" type="password" placeholder="whsec_..." value="${H.esc(maskKey(s.stripe_webhook_secret))}">
            <div class="form-hint">Webhook-URL: <code style="font-size:12px;">https://glulando.de/api/webhooks/stripe</code></div></div>
        <div class="flex gap-2 mt-2"><button class="btn btn-primary" id="save-stripe-keys">💾 Keys speichern</button><button class="btn btn-secondary" id="test-stripe">🔍 Verbindung testen</button></div>
        <div id="stripe-test-result" class="mt-2"></div>
    </div></div>

    <div class="card mb-4"><div class="card-header"><h3>💰 Abo-Pläne (B2B)</h3></div><div class="card-body" style="padding:0;"><table style="width:100%;">
        <thead><tr><th style="padding:12px 16px;">Plan</th><th>Preis/Mo</th><th>Preis/Jahr</th><th>Member-Limit</th><th>Credits/Mo</th><th>Features</th></tr></thead>
        <tbody>
            <tr><td style="padding:12px 16px;"><span class="badge badge-neutral">Starter</span></td><td class="font-semibold">€199</td><td class="text-muted">€1.990</td><td>250</td><td>500</td><td class="text-sm text-muted">Community, Kurse, KI-Agent, Webinare, VSL, Booking</td></tr>
            <tr style="background:var(--bg-secondary);"><td style="padding:12px 16px;"><span class="badge badge-info">Pro</span> <span class="badge badge-warning" style="font-size:10px;">Beliebt</span></td><td class="font-semibold">€299</td><td class="text-muted">€2.990</td><td>500</td><td>1.500</td><td class="text-sm text-muted">+ ContentFlow, SmartCRM, Custom Domain</td></tr>
            <tr><td style="padding:12px 16px;"><span class="badge badge-warning">Business</span></td><td class="font-semibold">€399</td><td class="text-muted">€3.990</td><td>750</td><td>3.000</td><td class="text-sm text-muted">+ Auto-Pilot, alle Features</td></tr>
            <tr style="background:var(--bg-secondary);"><td style="padding:12px 16px;"><span class="badge badge-danger">Enterprise</span></td><td class="font-semibold">Individuell</td><td class="text-muted">Individuell</td><td>Unbegrenzt</td><td>10.000+</td><td class="text-sm text-muted">Alles + dedizierter Support</td></tr>
        </tbody>
    </table></div></div>`;

    // Event: Plattform speichern
    document.getElementById('save-sa-settings')?.addEventListener('click', async () => {
        await API.patch('/superadmin/settings', { platform_name: document.getElementById('ss-name').value, support_email: document.getElementById('ss-email').value, maintenance_mode: document.getElementById('ss-maint').checked?'true':'false' });
        Toast.success('Gespeichert!');
    });

    // Event: Credit-Preise speichern
    document.getElementById('save-credit-prices')?.addEventListener('click', async () => {
        await API.patch('/superadmin/settings', { credit_price_eur: document.getElementById('ss-credit-price').value, signup_credits: document.getElementById('ss-free-credits').value, member_monthly_price: document.getElementById('ss-member-price').value });
        Toast.success('Preise gespeichert!');
    });

    // Event: Stripe-Keys speichern (nur nicht-maskierte Werte)
    document.getElementById('save-stripe-keys')?.addEventListener('click', async () => {
        const pk = document.getElementById('ss-stripe-pk').value;
        const sk = document.getElementById('ss-stripe-sk').value;
        const wh = document.getElementById('ss-stripe-wh').value;
        const payload = {};
        if (pk && !pk.includes('●')) payload.stripe_publishable_key = pk;
        if (sk && !sk.includes('●')) payload.stripe_secret_key = sk;
        if (wh && !wh.includes('●')) payload.stripe_webhook_secret = wh;
        if (!Object.keys(payload).length) { Toast.info('Keine Änderungen (maskierte Werte werden nicht überschrieben).'); return; }
        await API.patch('/superadmin/settings', payload);
        Toast.success('Stripe-Keys gespeichert!');
        setTimeout(() => Router.navigate('/superadmin/settings'), 800);
    });

    // Event: Stripe testen
    document.getElementById('test-stripe')?.addEventListener('click', async () => {
        const result = document.getElementById('stripe-test-result');
        result.innerHTML = '<span class="text-muted text-sm">Teste Verbindung...</span>';
        try {
            const res = await API.get('/credits/packages');
            if (res?.stripe_enabled) {
                result.innerHTML = `<span class="badge badge-success">✅ Stripe aktiv</span> <span class="text-sm text-muted ml-2">Quelle: ${res.stripe_source||'unbekannt'}</span>`;
            } else {
                result.innerHTML = '<span class="badge badge-danger">❌ Stripe nicht konfiguriert</span>';
            }
        } catch (e) { result.innerHTML = '<span class="badge badge-danger">❌ Fehler beim Testen</span>'; }
    });
}

// ═══════════════════════════════════════════════════
// SUPERADMIN: AUDIT-LOG
// ═══════════════════════════════════════════════════
async function PageSAAudit(_, el) {
    Layout.setTitle('Audit-Log');
    el.innerHTML = '<h1 class="page-title">📋 Audit-Log</h1><div id="sa-audit"><div class="skeleton" style="height:400px"></div></div>';
    let page = 1;
    async function loadAudit() {
        const data = await API.get(`/superadmin/audit-log?page=${page}&limit=50`);
        const area = document.getElementById('sa-audit');
        const logs = data?.logs || [];
        const pagination = data?.pagination || {};
        area.innerHTML = `<div class="flex justify-between items-center mb-4"><span class="text-sm text-muted">Seite ${page} | ${pagination.total??logs.length} Eintraege</span><div class="flex gap-2"><button class="btn btn-secondary btn-sm" id="audit-prev" ${page<=1?'disabled':''}>←</button><button class="btn btn-secondary btn-sm" id="audit-next" ${logs.length<50?'disabled':''}>→</button></div></div>
        <div class="card"><div class="table-wrap"><table><thead><tr><th>Datum</th><th>Admin</th><th>Aktion</th><th>Entity</th><th>Details</th></tr></thead><tbody>${logs.map(e=>`<tr><td class="text-sm">${e.created_at?new Date(e.created_at).toLocaleString('de-DE'):'-'}</td><td class="text-sm">${H.esc(e.admin_email||e.admin_name||'System')}</td><td><span class="badge badge-neutral">${H.esc(e.action||'')}</span></td><td class="text-sm">${H.esc(e.entity_type||'')} ${e.entity_id?'#'+e.entity_id:''}</td><td class="text-sm text-muted">${H.truncate(typeof e.new_value==='string'?e.new_value:JSON.stringify(e.new_value||''),60)}</td></tr>`).join('')||'<tr><td colspan="5" class="text-muted" style="text-align:center;padding:32px;">Keine Eintraege</td></tr>'}</tbody></table></div></div>`;
        document.getElementById('audit-prev')?.addEventListener('click', () => { page = Math.max(1, page - 1); loadAudit(); });
        document.getElementById('audit-next')?.addEventListener('click', () => { page++; loadAudit(); });
    }
    loadAudit();
}

// ═══════════════════════════════════════════════════
// SUPERADMIN: AFFILIATES
// ═══════════════════════════════════════════════════
async function PageSAAffiliates(_, el) {
    Layout.setTitle('Affiliates');
    el.innerHTML = '<h1 class="page-title">🤝 Affiliate-Verwaltung</h1><div id="sa-affiliates"><div class="skeleton" style="height:400px"></div></div>';
    const [data, topData] = await Promise.all([API.get('/superadmin/affiliates'), API.get('/superadmin/affiliates/top')]);
    const area = document.getElementById('sa-affiliates');
    const affiliates = data?.affiliates || [];
    const totalClicks = affiliates.reduce((s,a)=>s+(a.total_clicks||0),0);
    const totalConversions = affiliates.reduce((s,a)=>s+(a.total_conversions||0),0);
    const totalEarnings = affiliates.reduce((s,a)=>s+(a.total_earnings||0),0);
    area.innerHTML = `<div class="kpi-grid mb-4"><div class="card kpi-card"><div class="kpi-label">Affiliates</div><div class="kpi-value">${affiliates.length}</div></div><div class="card kpi-card"><div class="kpi-label">Clicks</div><div class="kpi-value">${totalClicks}</div></div><div class="card kpi-card"><div class="kpi-label">Conversions</div><div class="kpi-value">${totalConversions}</div></div><div class="card kpi-card"><div class="kpi-label">Auszahlungen</div><div class="kpi-value">${H.formatEur(totalEarnings)}</div></div></div>
    <div class="card"><div class="table-wrap"><table><thead><tr><th>Name</th><th>E-Mail</th><th>Code</th><th>Clicks</th><th>Conv.</th><th>Verdienst</th><th>Status</th></tr></thead><tbody>${affiliates.map(a=>`<tr><td class="font-semibold">${H.esc(a.name||'')}</td><td class="text-sm">${H.esc(a.email||'')}</td><td><code style="font-size:12px;background:var(--bg-secondary);padding:2px 6px;border-radius:4px;">${H.esc(a.affiliate_code||a.code||'')}</code></td><td class="text-sm">${a.total_clicks||0}</td><td class="text-sm">${a.total_conversions||0}</td><td class="text-sm font-semibold">${H.formatEur(a.total_earnings||0)}</td><td><span class="badge badge-${a.status==='active'?'success':'danger'}">${a.status||'-'}</span></td></tr>`).join('')||'<tr><td colspan="7" class="text-muted" style="text-align:center;padding:32px;">Keine Affiliates</td></tr>'}</tbody></table></div></div>`;
}

// ═══════════════════════════════════════════════════
// SUPERADMIN: DOMAINS
// ═══════════════════════════════════════════════════
async function PageSADomains(_, el) {
    Layout.setTitle('Domains');
    el.innerHTML = '<h1 class="page-title">🌍 Custom Domains</h1><div id="sa-domains"><div class="skeleton" style="height:400px"></div></div>';
    const data = await API.get('/superadmin/domains');
    const area = document.getElementById('sa-domains');
    const domains = data?.domains || [];
    area.innerHTML = `<div class="card"><div class="table-wrap"><table><thead><tr><th>Domain</th><th>WebApp</th><th>DNS</th><th>SSL</th><th>Tenant</th><th>Aktion</th></tr></thead><tbody>${domains.map(d=>`<tr><td class="font-semibold">${H.esc(d.domain||'')}</td><td class="text-sm">${H.esc(d.webapp_name||'')}</td><td><span class="badge badge-${d.dns_verified?'success':'warning'}">${d.dns_verified?'✓':'⏳'}</span></td><td><span class="badge badge-${d.ssl_status==='active'?'success':d.ssl_status==='failed'?'danger':'info'}">${d.ssl_status||'—'}</span></td><td class="text-sm text-muted">${H.esc(d.tenant_name||'')}</td><td><button class="btn btn-secondary btn-sm retry-ssl" data-id="${d.id}" ${d.ssl_status==='active'?'disabled':''}>🔄</button></td></tr>`).join('')||'<tr><td colspan="6" class="text-muted" style="text-align:center;padding:32px;">Keine Domains</td></tr>'}</tbody></table></div></div>`;
    el.querySelectorAll('.retry-ssl').forEach(b => { b.addEventListener('click', async () => { b.disabled=true; await API.post(`/superadmin/domains/${b.dataset.id}/retry-ssl`); Toast.success('SSL-Retry!'); setTimeout(()=>Router.navigate('/superadmin/domains'),2000); }); });
}

// ═══════════════════════════════════════════════════
// SUPERADMIN: DSGVO & COMPLIANCE
// ═══════════════════════════════════════════════════
async function PageSACompliance(_, el) {
    Layout.setTitle('DSGVO');
    el.innerHTML = '<h1 class="page-title">🛡️ DSGVO & Datenschutz</h1><div id="sa-compliance"><div class="skeleton" style="height:400px"></div></div>';
    const [deletions, consentStats] = await Promise.all([API.get('/superadmin/compliance/deletions'), API.get('/superadmin/compliance/consent-stats')]);
    const area = document.getElementById('sa-compliance');
    const requests = deletions?.requests || deletions?.deletions || [];
    const stats = consentStats?.stats || consentStats || {};
    area.innerHTML = `<div class="kpi-grid mb-4"><div class="card kpi-card"><div class="kpi-label">Loeschanfragen</div><div class="kpi-value">${requests.length}</div></div><div class="card kpi-card"><div class="kpi-label">TOS</div><div class="kpi-value">${stats.tos_accepted??0}</div></div><div class="card kpi-card"><div class="kpi-label">Datenschutz</div><div class="kpi-value">${stats.privacy_accepted??0}</div></div><div class="card kpi-card"><div class="kpi-label">Marketing</div><div class="kpi-value">${stats.marketing_optin??0}</div></div></div>
    <div class="card"><div class="table-wrap"><table><thead><tr><th>User</th><th>E-Mail</th><th>Tenant</th><th>Datum</th><th>Status</th><th>Aktion</th></tr></thead><tbody>${requests.map(r=>`<tr><td class="font-semibold">${H.esc(r.user_name||r.name||'')}</td><td class="text-sm">${H.esc(r.email||'')}</td><td class="text-sm text-muted">${H.esc(r.tenant_name||'')}</td><td class="text-sm">${r.created_at?new Date(r.created_at).toLocaleDateString('de-DE'):'-'}</td><td><span class="badge badge-${r.status==='pending'?'warning':r.status==='completed'?'success':'neutral'}">${r.status||'-'}</span></td><td>${r.status==='pending'?`<button class="btn btn-success btn-sm approve-del" data-id="${r.id}">✓</button>`:'-'}</td></tr>`).join('')||'<tr><td colspan="6" class="text-muted" style="text-align:center;padding:32px;">Keine Anfragen</td></tr>'}</tbody></table></div></div>`;
    el.querySelectorAll('.approve-del').forEach(b => { b.addEventListener('click', async () => { if(!confirm('Unwiderruflich loeschen?'))return; await API.patch(`/superadmin/compliance/deletions/${b.dataset.id}`,{status:'completed'}); Toast.success('Geloescht.'); Router.navigate('/superadmin/compliance'); }); });
}

// ═══════════════════════════════════════════════════
// SUPERADMIN: LAUNCH-CHECK
// ═══════════════════════════════════════════════════
async function PageSALaunch(_, el) {
    Layout.setTitle('Launch-Check');
    el.innerHTML = '<h1 class="page-title">🚀 Launch-Readiness</h1><div id="sa-launch"><div class="skeleton" style="height:400px"></div></div>';
    const [checklist, readiness] = await Promise.all([API.get('/superadmin/launch/checklist'), API.get('/superadmin/launch/readiness')]);
    const area = document.getElementById('sa-launch');
    const items = checklist?.items || checklist?.checklist || [];
    const score = readiness?.score ?? readiness?.readiness_score ?? null;
    const defaultChecklist = [{category:'Infrastruktur',label:'Server laeuft'},{category:'Infrastruktur',label:'SSL aktiv'},{category:'Payment',label:'Stripe-Keys'},{category:'Payment',label:'Webhook'},{category:'Content',label:'Credit-Pakete'},{category:'Content',label:'Legal Pages'},{category:'Sicherheit',label:'APP_DEBUG=false'},{category:'Sicherheit',label:'SuperAdmin'}];
    const checkItems = items.length ? items : defaultChecklist;
    const passedItems = checkItems.filter(i => i.passed||i.status==='ok'||i.status===true);
    const displayScore = score!==null?score:Math.round((passedItems.length/checkItems.length)*100);
    const scoreColor = displayScore>=90?'#22C55E':displayScore>=70?'#F59E0B':'#EF4444';
    const categories = {}; checkItems.forEach(item => { const cat=item.category||'Allgemein'; if(!categories[cat]) categories[cat]=[]; categories[cat].push(item); });
    area.innerHTML = `
    <div class="kpi-grid mb-4">
        <div class="card kpi-card" style="text-align:center;"><div class="kpi-label">Score</div><div class="kpi-value" style="font-size:48px;color:${scoreColor};">${displayScore}%</div><div class="text-sm text-muted">${passedItems.length}/${checkItems.length}</div></div>
        <div class="card kpi-card"><div class="kpi-label">Status</div><div class="kpi-value" style="font-size:24px;">${displayScore>=90?'✅ Ready':'🚧 In Arbeit'}</div></div>
    </div>
    ${Object.entries(categories).map(([cat,ci])=>`<div class="card mb-4"><div class="card-header"><h3>${cat}</h3></div><div class="card-body" style="padding:0;">${ci.map(i=>{const p=i.passed||i.status==='ok'||i.status===true;return `<div class="flex items-center gap-3" style="padding:12px 16px;border-bottom:1px solid var(--border);"><span style="font-size:18px;">${p?'✅':'❌'}</span><span class="text-sm" style="flex:1;">${H.esc(i.label||i.name||'')}</span></div>`;}).join('')}</div></div>`).join('')}
    <div class="card" style="text-align:center;padding:32px;"><button class="btn btn-secondary" onclick="Router.navigate('/superadmin/launch');">🔄 Pruefen</button> ${displayScore>=90?`<button class="btn btn-primary btn-lg" id="go-live-btn" style="margin-left:12px;">🚀 Go Live!</button>`:''}</div>`;
    document.getElementById('go-live-btn')?.addEventListener('click', async () => { if(!confirm('Live schalten?'))return; await API.patch('/superadmin/settings',{maintenance_mode:'false'}); Toast.success('🎉 LIVE!'); });
}

// Routes
Router.add('/superadmin/settings', PageSASettings, { auth: true, superadmin: true });
Router.add('/superadmin/audit', PageSAAudit, { auth: true, superadmin: true });
Router.add('/superadmin/affiliates', PageSAAffiliates, { auth: true, superadmin: true });
Router.add('/superadmin/domains', PageSADomains, { auth: true, superadmin: true });
Router.add('/superadmin/compliance', PageSACompliance, { auth: true, superadmin: true });
Router.add('/superadmin/launch', PageSALaunch, { auth: true, superadmin: true });
