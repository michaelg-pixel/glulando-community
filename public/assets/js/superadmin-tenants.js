/**
 * glulando — SuperAdmin Tenants v6
 * v6: Referral-Link Spalte mit Copy-Button (promo_code aus affiliates)
 * v5: Impersonate öffnet neues Tab auf Subdomain, + Delete-Button
 * v4.1: Start-Credits Default 10
 * Abhängig von: superadmin-core.js (MEMBER_TIERS, getTier, tierBadge, tierPrice, memberBadge)
 */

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

    const refLinkCell = (t) => {
        if (!t.promo_code) return '<span class="text-muted text-xs">—</span>';
        const url = `https://glulando.de/ref/${t.promo_code}`;
        return `<div style="display:flex;align-items:center;gap:4px;">
            <span class="text-xs" style="font-family:monospace;color:var(--text-muted);max-width:110px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;" title="${url}">/ref/${t.promo_code}</span>
            <button class="btn btn-ghost btn-sm copy-ref-btn" data-url="${url}" title="Link kopieren" style="padding:2px 6px;font-size:12px;">📋</button>
        </div>`;
    };

    area.innerHTML = `
    <div class="flex justify-between items-center mb-4" style="flex-wrap:wrap;gap:8px;">
        <div class="flex gap-2 items-center flex-wrap">
            <input class="form-input" id="tenant-search" placeholder="Suche…" style="max-width:240px;">
            <select class="form-select" id="tenant-filter-status" style="max-width:140px;">
                <option value="">Alle Status</option><option value="active">Aktiv</option><option value="suspended">Gesperrt</option>
            </select>
        </div>
        <div class="flex items-center gap-3">
            <span class="text-sm text-muted">${tenants.length} Kunden</span>
            <button class="btn btn-primary btn-sm" id="add-tenant-btn">+ Anlegen</button>
        </div>
    </div>
    <div class="card"><div class="table-wrap"><table>
        <thead><tr><th>Kunde</th><th>Subdomain</th><th>Tier</th><th>Members</th><th>Credits</th><th>Referral-Link</th><th>Vertrag</th><th style="min-width:120px;">Aktionen</th></tr></thead>
        <tbody id="tenant-tbody">${tenants.map(t => {
            const mc = t.member_count ?? 0;
            return `<tr data-search="${((t.name||'')+(t.subdomain||'')+(t.email||'')).toLowerCase()}" data-status="${t.status||''}">
                <td><div class="font-semibold">${H.esc(t.first_name||t.name||'')} ${H.esc(t.last_name||'')}</div><div class="text-sm text-muted">${H.esc(t.email||'')}</div></td>
                <td>${t.subdomain ? `<a href="https://${H.esc(t.subdomain)}.glulando.de" target="_blank" class="badge badge-info" style="text-decoration:none;">${H.esc(t.subdomain)} ↗</a>` : '—'}</td>
                <td>${tierBadge(mc)}</td>
                <td>${memberBadge(mc)}</td>
                <td class="text-sm">${t.total_credits??0}</td>
                <td>${refLinkCell(t)}</td>
                <td>${contractBadge(t)}</td>
                <td><div class="flex gap-1">
                    <button class="btn btn-ghost btn-sm impersonate-btn" data-id="${t.id}" data-sub="${H.esc(t.subdomain||'')}" title="Als Kunde einloggen">👤</button>
                    <button class="btn btn-ghost btn-sm toggle-btn" data-id="${t.id}" data-status="${t.status}" title="${t.status==='active'?'Sperren':'Aktivieren'}">${t.status==='active'?'🔒':'🔓'}</button>
                    <button class="btn btn-ghost btn-sm delete-btn" data-id="${t.id}" data-name="${H.esc(t.name||t.subdomain||'')}" title="Löschen" style="color:var(--danger,#ef4444);">🗑️</button>
                </div></td>
            </tr>`}).join('')||'<tr><td colspan="8" class="text-muted" style="text-align:center;padding:32px;">Keine Kunden</td></tr>'}</tbody>
    </table></div></div>`;

    // Filter
    function applyFilter() {
        const q = document.getElementById('tenant-search').value.toLowerCase();
        const status = document.getElementById('tenant-filter-status').value;
        document.querySelectorAll('#tenant-tbody tr').forEach(row => {
            row.style.display = (!q||(row.dataset.search||'').includes(q))&&(!status||row.dataset.status===status)?'':'none';
        });
    }
    document.getElementById('tenant-search')?.addEventListener('input', applyFilter);
    document.getElementById('tenant-filter-status')?.addEventListener('change', applyFilter);

    // Copy Referral-Link
    el.querySelectorAll('.copy-ref-btn').forEach(b => {
        b.addEventListener('click', async () => {
            const url = b.dataset.url;
            try {
                await navigator.clipboard.writeText(url);
                b.textContent = '✅';
                setTimeout(() => { b.textContent = '📋'; }, 1500);
            } catch {
                Toast.error('Kopieren fehlgeschlagen');
            }
        });
    });

    // Impersonierung
    el.querySelectorAll('.impersonate-btn').forEach(b => {
        b.addEventListener('click', async () => {
            const sub = b.dataset.sub;
            if (!sub) { Toast.error('Keine Subdomain vorhanden'); return; }
            if (!confirm(`Als Kunde "${sub}" einloggen? Öffnet neues Tab.`)) return;
            b.disabled = true; b.textContent = '⏳';
            const res = await API.post(`/superadmin/tenants/${b.dataset.id}/impersonate`);
            if (res?.token) {
                const url = `https://${sub}.glulando.de/?gl_impersonate=${encodeURIComponent(res.token)}`;
                window.open(url, '_blank');
                Toast.success(`Tab geöffnet: ${sub}.glulando.de`);
            }
            b.disabled = false; b.textContent = '👤';
        });
    });

    // Status-Toggle
    el.querySelectorAll('.toggle-btn').forEach(b => {
        b.addEventListener('click', async () => {
            const ns = b.dataset.status==='active'?'suspended':'active';
            if(!confirm(`Kunde ${ns==='active'?'aktivieren':'sperren'}?`)) return;
            const res=await API.patch(`/superadmin/tenants/${b.dataset.id}`,{status:ns});
            if(res){Toast.success('Status geändert!');Router.navigate('/superadmin/tenants');}
        });
    });

    // Delete
    el.querySelectorAll('.delete-btn').forEach(b => {
        b.addEventListener('click', async () => {
            const name = b.dataset.name;
            if (!confirm(`⚠️ "${name}" UNWIDERRUFLICH löschen?\n\nAlle Daten (Users, Credits, Webapps) werden entfernt!`)) return;
            if (!confirm(`Wirklich sicher? Letzte Chance!`)) return;
            b.disabled = true; b.textContent = '⏳';
            const res = await API.del(`/superadmin/tenants/${b.dataset.id}`);
            if (res) { Toast.success('Kunde gelöscht!'); Router.navigate('/superadmin/tenants'); }
            else { b.disabled = false; b.textContent = '🗑️'; }
        });
    });

    // ── Kunden-anlegen Modal ──
    document.getElementById('add-tenant-btn')?.addEventListener('click', () => {
        const modal = document.createElement('div'); modal.className = 'modal-overlay';
        modal.innerHTML = `<div class="modal"><div class="modal-header"><h3>Kunden anlegen</h3><button class="btn btn-ghost btn-sm" id="close-modal">✕</button></div><div class="modal-body">
            <div class="form-row"><div class="form-group"><label class="form-label">Vorname *</label><input class="form-input" id="nt-firstname" placeholder="Max"></div><div class="form-group"><label class="form-label">Nachname</label><input class="form-input" id="nt-lastname" placeholder="Mustermann"></div></div>
            <div class="form-group"><label class="form-label">E-Mail *</label><input class="form-input" type="email" id="nt-email" placeholder="max@beispiel.de"></div>
            <div class="form-group"><label class="form-label">Subdomain *</label><div style="display:flex;align-items:center;gap:4px;"><input class="form-input" id="nt-subdomain" placeholder="max-mustermann" style="flex:1;"><span class="text-sm text-muted">.glulando.de</span></div></div>
            <div class="form-group"><label class="form-label">Start-Credits &#x1F48E;</label><input class="form-input" type="number" id="nt-credits" value="10" min="0" max="10000"></div>
            <div class="form-group"><label class="form-label">Passwort (leer=auto)</label><input class="form-input" type="password" id="nt-password"></div>
            <div style="background:var(--bg-secondary);padding:14px;border-radius:10px;margin-bottom:12px;">
                <div class="font-semibold text-sm mb-2">&#x1F4CA; Staffelpreis-Modell</div>
                ${renderTierTable()}
            </div>
            <div class="form-group" style="background:#F0FDF4;padding:12px;border-radius:8px;border:1px solid #BBF7D0;"><label style="display:flex;align-items:center;gap:8px;cursor:pointer;font-size:14px;"><input type="checkbox" id="nt-send-email" checked> Willkommens-E-Mail</label></div>
        </div><div class="modal-footer"><button class="btn btn-secondary" id="cancel-modal">Abbrechen</button><button class="btn btn-primary" id="submit-new-tenant">Anlegen</button></div></div>`;
        document.body.appendChild(modal);

        document.getElementById('nt-email').addEventListener('blur',()=>{const e=document.getElementById('nt-email').value;const s=document.getElementById('nt-subdomain');if(e&&!s.value)s.value=e.split('@')[0].toLowerCase().replace(/[^a-z0-9]/g,'-').replace(/-+/g,'-').replace(/^-|-$/g,'');});
        const closeModal=()=>document.body.removeChild(modal);
        document.getElementById('close-modal').addEventListener('click',closeModal);
        document.getElementById('cancel-modal').addEventListener('click',closeModal);
        modal.addEventListener('click',(e)=>{if(e.target===modal)closeModal();});

        document.getElementById('submit-new-tenant').addEventListener('click', async () => {
            const fn=document.getElementById('nt-firstname').value.trim();
            const ln=document.getElementById('nt-lastname').value.trim();
            const em=document.getElementById('nt-email').value.trim();
            const sd=document.getElementById('nt-subdomain').value.trim().toLowerCase();
            const credits=parseInt(document.getElementById('nt-credits').value)||10;
            if(!fn||!em||!sd){Toast.error('Pflichtfelder ausfüllen.');return;}
            if(!/^[a-z0-9][a-z0-9-]{1,30}[a-z0-9]$/.test(sd)){Toast.error('Subdomain: 3-32 Zeichen, nur a-z, 0-9, Bindestriche.');return;}
            const btn=document.getElementById('submit-new-tenant');btn.disabled=true;btn.innerHTML='<span class="spinner-sm"></span>';
            const pl={first_name:fn,last_name:ln,email:em,subdomain:sd,start_credits:credits,send_welcome_email:document.getElementById('nt-send-email').checked};
            const pw=document.getElementById('nt-password').value;if(pw)pl.password=pw;
            const res=await API.post('/superadmin/tenants',pl);
            if(res){Toast.success(`Kunde ${fn} angelegt!`);closeModal();Router.navigate('/superadmin/tenants');}
            else{btn.disabled=false;btn.textContent='Anlegen';}
        });
    });
}

async function PageSAWebApps(_, el) {
    Layout.setTitle('WebApps');
    el.innerHTML = '<h1 class="page-title">&#x1F310; WebApp-Verwaltung</h1><div id="sa-webapps"><div class="skeleton" style="height:400px"></div></div>';
    const data = await API.get('/superadmin/webapps');
    const area = document.getElementById('sa-webapps');
    const webapps = data?.webapps || [];
    area.innerHTML = `<div class="card"><div class="table-wrap"><table>
        <thead><tr><th>Name</th><th>Tenant</th><th>Subdomain</th><th>Tier</th><th>Status</th><th>Members</th><th>Credits</th></tr></thead>
        <tbody>${webapps.map(w=>{const mc=w.member_count??0;return `<tr>
            <td class="font-semibold">${H.esc(w.name||'')}</td>
            <td class="text-sm">${H.esc(w.tenant_name||'')}</td>
            <td>${w.subdomain||w.slug?`<a href="https://${H.esc(w.subdomain||w.slug)}.glulando.de" target="_blank" class="badge badge-info" style="text-decoration:none;">${H.esc(w.subdomain||w.slug)} &#x2197;</a>`:'&#x2014;'}</td>
            <td>${tierBadge(mc)}</td>
            <td><span class="badge badge-${w.status==='active'?'success':'danger'}">${w.status}</span></td>
            <td class="text-sm">${mc}</td>
            <td class="text-sm">${w.credit_balance??0}</td>
        </tr>`}).join('')||'<tr><td colspan="7" class="text-muted" style="text-align:center;padding:32px;">Keine WebApps</td></tr>'}</tbody>
    </table></div></div>`;
}

Router.add('/superadmin/tenants', PageSATenants, { auth: true, superadmin: true });
Router.add('/superadmin/webapps', PageSAWebApps, { auth: true, superadmin: true });
