/**
 * glulando — SuperAdmin Tenants + WebApps v3.1
 * Kunden-Verwaltung mit Plan-Filter, Impersonierung, WebApp-Übersicht.
 * v3.1: PLANS aus superadmin-core.js (3 Pläne, korrekte Preise + Lifetime)
 * Abhängig von: superadmin-core.js (PLANS, planBadge, planPrice, memberBadge)
 */

// ═══════════════════════════════════════════════════
// SUPERADMIN: KUNDEN (TENANTS)
// ═══════════════════════════════════════════════════
async function PageSATenants(_, el) {
    Layout.setTitle('Kunden');
    el.innerHTML = '<h1 class="page-title">👥 Kunden-Verwaltung</h1><div id="sa-tenants"><div class="skeleton" style="height:400px"></div></div>';
    const data = await API.get('/superadmin/tenants');
    const area = document.getElementById('sa-tenants');
    const tenants = data?.tenants || [];

    const contractBadge = (t) => {
        if (t.contract_signed_at) return '<span class="badge badge-success">✓ Signed</span>';
        if (t.tos_accepted_at) return '<span class="badge badge-warning">AVV offen</span>';
        return '<span class="badge badge-danger">Fehlt</span>';
    };
    const subBadge = (t) => {
        const ss = t.subscription_status || 'active';
        const m = { active: ['Aktiv','success'], past_due: ['Überfällig','danger'], cancelled: ['Gekündigt','neutral'], trialing: ['Trial','info'] };
        const [l,c] = m[ss] || [ss,'neutral'];
        return `<span class="badge badge-${c}">${l}</span>`;
    };

    // Plan-Filter dynamisch aus PLANS generieren
    const planFilterOpts = Object.entries(PLANS).map(([k,v]) =>
        `<option value="${k}">${v.label} (${H.formatEur(v.monthly)}/Mo)</option>`
    ).join('');

    area.innerHTML = `
    <div class="flex justify-between items-center mb-4" style="flex-wrap:wrap;gap:8px;">
        <div class="flex gap-2 items-center flex-wrap">
            <input class="form-input" id="tenant-search" placeholder="Suche Name, E-Mail, Subdomain…" style="max-width:280px;">
            <select class="form-select" id="tenant-filter-plan" style="max-width:180px;">
                <option value="">Alle Pläne</option>${planFilterOpts}
            </select>
            <select class="form-select" id="tenant-filter-status" style="max-width:140px;">
                <option value="">Alle Status</option><option value="active">Aktiv</option><option value="suspended">Gesperrt</option>
            </select>
        </div>
        <div class="flex items-center gap-3">
            <span class="text-sm text-muted">${tenants.length} Kunden</span>
            <button class="btn btn-primary btn-sm" id="add-tenant-btn">+ Kunden anlegen</button>
        </div>
    </div>
    <div class="card"><div class="table-wrap"><table>
        <thead><tr><th>Kunde</th><th>Subdomain</th><th>Plan</th><th>Abo</th><th>Mitglieder</th><th>Vertrag</th><th>Credits</th><th>Aktionen</th></tr></thead>
        <tbody id="tenant-tbody">${tenants.map(t => `
            <tr data-search="${((t.name||'')+(t.subdomain||'')+(t.email||'')).toLowerCase()}" data-plan="${t.plan||''}" data-status="${t.status||''}">
                <td><div class="font-semibold">${H.esc(t.first_name||t.name||'')} ${H.esc(t.last_name||'')}</div><div class="text-sm text-muted">${H.esc(t.email||'')}</div></td>
                <td>${t.subdomain ? `<a href="https://${H.esc(t.subdomain)}.glulando.de" target="_blank" class="badge badge-info" style="text-decoration:none;">${H.esc(t.subdomain)} ↗</a>` : '—'}</td>
                <td>${planBadge(t.plan)}<div class="text-sm text-muted" style="margin-top:2px;">${planPrice(t.plan, t.billing_type||'monthly')}</div></td>
                <td>${subBadge(t)}</td>
                <td>${memberBadge(t.member_count, t.plan)}</td>
                <td>${contractBadge(t)}</td>
                <td class="text-sm">${t.total_credits??0}</td>
                <td><div class="flex gap-2">
                    <button class="btn btn-ghost btn-sm impersonate-btn" data-id="${t.id}" title="Als Kunde einloggen">👤</button>
                    <button class="btn btn-ghost btn-sm toggle-btn" data-id="${t.id}" data-status="${t.status}">${t.status==='active'?'🔒':'🔓'}</button>
                </div></td>
            </tr>`).join('')||'<tr><td colspan="8" class="text-muted" style="text-align:center;padding:32px;">Keine Kunden</td></tr>'}</tbody>
    </table></div></div>`;

    // Filter-Logik
    function applyFilter() {
        const q = document.getElementById('tenant-search').value.toLowerCase();
        const plan = document.getElementById('tenant-filter-plan').value;
        const status = document.getElementById('tenant-filter-status').value;
        document.querySelectorAll('#tenant-tbody tr').forEach(row => {
            row.style.display = (!q||(row.dataset.search||'').includes(q))&&(!plan||row.dataset.plan===plan)&&(!status||row.dataset.status===status)?'':'none';
        });
    }
    document.getElementById('tenant-search')?.addEventListener('input', applyFilter);
    document.getElementById('tenant-filter-plan')?.addEventListener('change', applyFilter);
    document.getElementById('tenant-filter-status')?.addEventListener('change', applyFilter);

    // Impersonierung
    el.querySelectorAll('.impersonate-btn').forEach(b => {
        b.addEventListener('click', async () => {
            if (!confirm('Als dieser Kunde einloggen?')) return;
            const res = await API.post(`/superadmin/tenants/${b.dataset.id}/impersonate`);
            if (res?.token) {
                localStorage.setItem('gl_sa_backup', State.token);
                State.token = res.token;
                localStorage.setItem('gl_token', res.token);
                Toast.success('Impersonierung aktiv!');
                Router.navigate('/admin');
            }
        });
    });

    // Status-Toggle
    el.querySelectorAll('.toggle-btn').forEach(b => {
        b.addEventListener('click', async () => {
            const ns = b.dataset.status==='active'?'suspended':'active';
            if(!confirm(`Kunde ${ns==='active'?'aktivieren':'sperren'}?`)) return;
            const res=await API.patch(`/superadmin/tenants/${b.dataset.id}`,{status:ns});
            if(res){Toast.success('Status geaendert!');Router.navigate('/superadmin/tenants');}
        });
    });

    // Kunden-anlegen Modal — dynamisch aus PLANS
    document.getElementById('add-tenant-btn')?.addEventListener('click', () => {
        const planOpts = Object.entries(PLANS).map(([k,v]) =>
            `<option value="${k}" ${k==='pro'?'selected':''}>${v.label} — ${H.formatEur(v.monthly)}/Mo | ${H.formatEur(v.lifetime)} Lifetime</option>`
        ).join('');

        const modal = document.createElement('div'); modal.className = 'modal-overlay';
        modal.innerHTML = `<div class="modal"><div class="modal-header"><h3>Kunden anlegen</h3><button class="btn btn-ghost btn-sm" id="close-modal">✕</button></div><div class="modal-body">
            <div class="form-row"><div class="form-group"><label class="form-label">Vorname *</label><input class="form-input" id="nt-firstname" placeholder="Max"></div><div class="form-group"><label class="form-label">Nachname</label><input class="form-input" id="nt-lastname" placeholder="Mustermann"></div></div>
            <div class="form-group"><label class="form-label">E-Mail *</label><input class="form-input" type="email" id="nt-email" placeholder="max@beispiel.de"></div>
            <div class="form-group"><label class="form-label">Subdomain *</label><div style="display:flex;align-items:center;gap:4px;"><input class="form-input" id="nt-subdomain" placeholder="max-mustermann" style="flex:1;"><span class="text-sm text-muted">.glulando.de</span></div><div class="form-hint">Kleinbuchstaben, Zahlen, Bindestriche. Wird bei Registrierung geprüft.</div></div>
            <div class="form-row">
                <div class="form-group"><label class="form-label">Plan</label>
                    <select class="form-select" id="nt-plan">${planOpts}</select></div>
                <div class="form-group"><label class="form-label">Abrechnung</label>
                    <select class="form-select" id="nt-billing"><option value="monthly">Monatlich</option><option value="yearly">Jährlich (2 Monate gratis)</option><option value="lifetime">Lifetime (einmalig)</option></select></div>
            </div>
            <div id="nt-plan-info" class="text-sm" style="background:var(--bg-secondary);padding:10px 14px;border-radius:8px;margin-bottom:12px;"></div>
            <div class="form-group"><label class="form-label">Passwort (leer=auto)</label><input class="form-input" type="password" id="nt-password"></div>
            <div class="form-group" style="background:#F0FDF4;padding:12px;border-radius:8px;border:1px solid #BBF7D0;"><label style="display:flex;align-items:center;gap:8px;cursor:pointer;font-size:14px;"><input type="checkbox" id="nt-send-email" checked> Willkommens-E-Mail</label></div>
        </div><div class="modal-footer"><button class="btn btn-secondary" id="cancel-modal">Abbrechen</button><button class="btn btn-primary" id="submit-new-tenant">Anlegen</button></div></div>`;
        document.body.appendChild(modal);

        // Plan-Info dynamisch updaten
        function updatePlanInfo() {
            const pk = document.getElementById('nt-plan').value;
            const bt = document.getElementById('nt-billing').value;
            const p = PLANS[pk];
            if (!p) return;
            const price = bt==='lifetime' ? H.formatEur(p.lifetime)+' einmalig' : bt==='yearly' ? H.formatEur(p.yearly)+'/Jahr' : H.formatEur(p.monthly)+'/Mo';
            const bonus = bt==='lifetime' ? `<br>🎁 Launch-Bonus: <strong>+${p.launch_bonus} Credits</strong>` : '';
            document.getElementById('nt-plan-info').innerHTML = `💎 ${p.credits_monthly} Credits/Monat · 👥 Max. ${p.member_limit} Members · 💰 ${price}${bonus}`;
        }
        document.getElementById('nt-plan').addEventListener('change', updatePlanInfo);
        document.getElementById('nt-billing').addEventListener('change', updatePlanInfo);
        updatePlanInfo();

        // Subdomain auto-fill aus E-Mail
        document.getElementById('nt-email').addEventListener('blur',()=>{const e=document.getElementById('nt-email').value;const s=document.getElementById('nt-subdomain');if(e&&!s.value)s.value=e.split('@')[0].toLowerCase().replace(/[^a-z0-9]/g,'-').replace(/-+/g,'-').replace(/^-|-$/g,'');});

        const closeModal=()=>document.body.removeChild(modal);
        document.getElementById('close-modal').addEventListener('click',closeModal);
        document.getElementById('cancel-modal').addEventListener('click',closeModal);
        modal.addEventListener('click',(e)=>{if(e.target===modal)closeModal();});

        document.getElementById('submit-new-tenant').addEventListener('click', async () => {
            const fn=document.getElementById('nt-firstname').value.trim();const ln=document.getElementById('nt-lastname').value.trim();
            const em=document.getElementById('nt-email').value.trim();const sd=document.getElementById('nt-subdomain').value.trim().toLowerCase();
            if(!fn||!em||!sd){Toast.error('Pflichtfelder ausfuellen.');return;}
            if(!/^[a-z0-9][a-z0-9-]{2,30}[a-z0-9]$/.test(sd)){Toast.error('Subdomain: 4-32 Zeichen, nur a-z, 0-9, Bindestriche.');return;}
            const btn=document.getElementById('submit-new-tenant');btn.disabled=true;btn.innerHTML='<span class="spinner-sm"></span>';
            const pl={first_name:fn,last_name:ln,email:em,subdomain:sd,plan:document.getElementById('nt-plan').value,billing_type:document.getElementById('nt-billing').value,send_welcome_email:document.getElementById('nt-send-email').checked};
            const pw=document.getElementById('nt-password').value;if(pw)pl.password=pw;
            const res=await API.post('/superadmin/tenants',pl);
            if(res){Toast.success(`Kunde ${fn} angelegt!`);closeModal();Router.navigate('/superadmin/tenants');}
            else{btn.disabled=false;btn.textContent='Anlegen';}
        });
    });
}

// ═══════════════════════════════════════════════════
// SUPERADMIN: WEBAPPS
// ═══════════════════════════════════════════════════
async function PageSAWebApps(_, el) {
    Layout.setTitle('WebApps');
    el.innerHTML = '<h1 class="page-title">🌐 WebApp-Verwaltung</h1><div id="sa-webapps"><div class="skeleton" style="height:400px"></div></div>';
    const data = await API.get('/superadmin/webapps');
    const area = document.getElementById('sa-webapps');
    const webapps = data?.webapps || [];

    area.innerHTML = `<div class="card"><div class="table-wrap"><table>
        <thead><tr><th>Name</th><th>Tenant</th><th>Subdomain</th><th>Plan</th><th>Status</th><th>Members</th><th>Credits</th></tr></thead>
        <tbody>${webapps.map(w=>`<tr>
            <td class="font-semibold">${H.esc(w.name||'')}</td>
            <td class="text-sm">${H.esc(w.tenant_name||'')}</td>
            <td>${w.subdomain||w.slug?`<a href="https://${H.esc(w.subdomain||w.slug)}.glulando.de" target="_blank" class="badge badge-info" style="text-decoration:none;">${H.esc(w.subdomain||w.slug)} ↗</a>`:'—'}</td>
            <td>${planBadge(w.billing_plan||w.plan||'starter')}</td>
            <td><span class="badge badge-${w.status==='active'?'success':'danger'}">${w.status}</span></td>
            <td class="text-sm">${w.member_count??0}</td>
            <td class="text-sm">${w.credit_balance??0}</td>
        </tr>`).join('')||'<tr><td colspan="7" class="text-muted" style="text-align:center;padding:32px;">Keine WebApps</td></tr>'}</tbody>
    </table></div></div>`;
}

// Routes
Router.add('/superadmin/tenants', PageSATenants, { auth: true, superadmin: true });
Router.add('/superadmin/webapps', PageSAWebApps, { auth: true, superadmin: true });
