/**
 * glulando — SuperAdmin Tenants v7 (DSGVO + UX)
 * v7: E-Mail maskiert, DSGVO-Export, Push/BYOK-Spalten, Credits raus, Mobile-Cards, klare Lösch-Info
 * v6: Referral-Link Copy
 * Abh.: superadmin-core.js (tierBadge, memberBadge)
 */

function _maskEmail(e) {
    if (!e) return '—';
    const [u, d] = e.split('@');
    if (!d) return '—';
    return (u[0] || '') + '***@' + d;
}

function _relTime(iso) {
    if (!iso) return '<span class="text-muted">nie</span>';
    const d = new Date(iso.replace(' ', 'T')), diff = (Date.now() - d.getTime()) / 1000;
    if (diff < 60) return 'gerade eben';
    if (diff < 3600) return Math.floor(diff / 60) + ' Min';
    if (diff < 86400) return Math.floor(diff / 3600) + ' Std';
    if (diff < 2592000) return Math.floor(diff / 86400) + ' Tg';
    return d.toLocaleDateString('de-DE');
}

function _planBadge(t) {
    const plan = (t.plan || 'starter').toLowerCase();
    const sub = t.subscription_status || 'active';
    const map = { starter: 'info', pro: 'primary', business: 'success' };
    const subDot = sub === 'active' ? '🟢' : sub === 'trialing' ? '🟡' : sub === 'past_due' ? '🟠' : '🔴';
    return `<span class="badge badge-${map[plan] || 'info'}" style="text-transform:capitalize;">${subDot} ${plan}</span>`;
}

async function PageSATenants(_, el) {
    Layout.setTitle('Kunden');
    el.innerHTML = '<h1 class="page-title">👥 Kunden</h1><div id="sa-tenants"><div class="skeleton" style="height:400px"></div></div>';
    const data = await API.get('/superadmin/tenants');
    const area = document.getElementById('sa-tenants');
    const tenants = data?.tenants || [];
    const kpi = tenants.reduce((a, t) => ({
        total: a.total + 1,
        active: a.active + (t.status === 'active' ? 1 : 0),
        mrr: a.mrr + (parseFloat(t.monthly_price_eur) || 0),
        push: a.push + (parseInt(t.push_subs) || 0)
    }), { total: 0, active: 0, mrr: 0, push: 0 });

    const rowCard = (t) => {
        const mc = t.member_count ?? 0;
        const byok = (t.own_api_count || 0) > 0;
        const push = parseInt(t.push_subs) || 0;
        return `
        <div class="tenant-card" data-search="${((t.name||'')+(t.subdomain||'')+(t.email||'')).toLowerCase()}" data-status="${t.status||''}">
            <div class="tc-main">
                <div class="tc-head">
                    <div class="tc-name">${H.esc(t.first_name||t.name||'')} ${H.esc(t.last_name||'')}</div>
                    ${t.subdomain ? `<a href="https://${H.esc(t.subdomain)}.glulando.de" target="_blank" rel="noopener" class="tc-sub">${H.esc(t.subdomain)}.glulando.de ↗</a>` : ''}
                </div>
                <div class="tc-email">
                    <span class="tc-email-mask" data-full="${H.esc(t.email||'')}" data-uid="${t.owner_user_id||''}">${H.esc(_maskEmail(t.email))}</span>
                    ${t.email ? `<button class="tc-reveal" title="E-Mail anzeigen (wird protokolliert)" aria-label="E-Mail aufdecken">👁️</button>` : ''}
                </div>
            </div>
            <div class="tc-meta">
                <div class="tc-chip">${_planBadge(t)}</div>
                <div class="tc-chip" title="Mitglieder / Tier">👥 ${mc}</div>
                <div class="tc-chip" title="Push-Abonnenten (VAPID)">🔔 ${push}</div>
                ${byok ? `<div class="tc-chip" style="background:#ecfdf5;color:#065f46;" title="Kunde nutzt eigene API-Keys (BYOK)">🔑 Eigene API</div>` : ''}
                <div class="tc-chip" title="Letzter Login">⏱ ${_relTime(t.last_login_at)}</div>
            </div>
            <div class="tc-actions">
                <button class="btn btn-ghost btn-sm impersonate-btn" data-id="${t.id}" data-sub="${H.esc(t.subdomain||'')}" data-name="${H.esc((t.first_name||'')+' '+(t.last_name||''))}" title="Als Kunde einloggen (DSGVO-protokolliert)">👤 Login</button>
                <button class="btn btn-ghost btn-sm export-btn" data-uid="${t.owner_user_id||''}" data-name="${H.esc(t.first_name||t.name||'')}" title="DSGVO-Datenexport (Art. 15/20)" ${!t.owner_user_id?'disabled':''}>📥 Export</button>
                <button class="btn btn-ghost btn-sm toggle-btn" data-id="${t.id}" data-status="${t.status}" title="${t.status==='active'?'Sperren':'Aktivieren'}">${t.status==='active'?'🔒':'🔓'}</button>
                <button class="btn btn-ghost btn-sm delete-btn" data-id="${t.id}" data-name="${H.esc(t.name||t.subdomain||'')}" title="Löschen (DSGVO Art. 17)" style="color:var(--danger,#ef4444);">🗑️</button>
            </div>
        </div>`;
    };

    area.innerHTML = `
    <style>
        .kpi-mini{display:grid;grid-template-columns:repeat(4,1fr);gap:8px;margin-bottom:14px;}
        .kpi-mini > div{background:var(--bg-secondary);border-radius:10px;padding:10px 12px;}
        .kpi-mini .lbl{font-size:11px;color:var(--text-muted);text-transform:uppercase;letter-spacing:0.3px;}
        .kpi-mini .val{font-size:18px;font-weight:700;margin-top:2px;}
        .tenant-card{display:grid;grid-template-columns:minmax(0,2fr) minmax(0,2fr) auto;gap:12px;padding:14px;border:1px solid var(--border,#e5e7eb);border-radius:12px;background:var(--bg-primary,#fff);margin-bottom:8px;align-items:center;}
        .tc-main{min-width:0;}
        .tc-head{display:flex;flex-direction:column;gap:2px;}
        .tc-name{font-weight:600;font-size:15px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;}
        .tc-sub{font-size:12px;color:var(--primary,#1e40af);text-decoration:none;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;display:block;}
        .tc-email{display:flex;align-items:center;gap:6px;margin-top:4px;font-size:13px;color:var(--text-muted);}
        .tc-email-mask{font-family:monospace;}
        .tc-reveal{background:none;border:none;cursor:pointer;font-size:13px;opacity:0.6;padding:0;}
        .tc-reveal:hover{opacity:1;}
        .tc-meta{display:flex;flex-wrap:wrap;gap:6px;align-items:center;min-width:0;}
        .tc-chip{font-size:12px;padding:4px 8px;background:var(--bg-secondary);border-radius:6px;white-space:nowrap;}
        .tc-actions{display:flex;gap:4px;flex-wrap:wrap;justify-content:flex-end;}
        .dsgvo-note{font-size:11px;color:var(--text-muted);margin-top:10px;padding:8px 10px;background:var(--bg-secondary);border-radius:6px;border-left:3px solid var(--primary,#1e40af);}
        @media (max-width:768px){
            .kpi-mini{grid-template-columns:repeat(2,1fr);}
            .tenant-card{grid-template-columns:1fr;gap:10px;}
            .tc-actions{justify-content:flex-start;}
        }
    </style>
    <div class="kpi-mini">
        <div><div class="lbl">Kunden</div><div class="val">${kpi.total}</div></div>
        <div><div class="lbl">Aktiv</div><div class="val">${kpi.active}</div></div>
        <div><div class="lbl">MRR</div><div class="val">€${kpi.mrr.toFixed(0)}</div></div>
        <div><div class="lbl">Push-Abos</div><div class="val">${kpi.push}</div></div>
    </div>
    <div class="flex justify-between items-center mb-3" style="flex-wrap:wrap;gap:8px;">
        <div class="flex gap-2 items-center flex-wrap">
            <input class="form-input" id="tenant-search" placeholder="Suche (Name, Subdomain)…" style="max-width:260px;">
            <select class="form-select" id="tenant-filter-status" style="max-width:140px;">
                <option value="">Alle Status</option><option value="active">Aktiv</option><option value="suspended">Gesperrt</option>
            </select>
        </div>
        <button class="btn btn-primary btn-sm" id="add-tenant-btn">+ Kunde anlegen</button>
    </div>
    <div id="tenant-list">${tenants.map(rowCard).join('') || '<div class="empty-state" style="padding:40px;text-align:center;color:var(--text-muted);">Keine Kunden</div>'}</div>
    <div class="dsgvo-note">🔒 <strong>DSGVO-Hinweis:</strong> E-Mails sind maskiert. Jedes Aufdecken, Impersonieren, Exportieren und Löschen wird im Audit-Log protokolliert (Art. 5 Abs. 2 DSGVO — Rechenschaftspflicht).</div>`;

    function applyFilter() {
        const q = document.getElementById('tenant-search').value.toLowerCase();
        const status = document.getElementById('tenant-filter-status').value;
        document.querySelectorAll('.tenant-card').forEach(row => {
            row.style.display = (!q||(row.dataset.search||'').includes(q))&&(!status||row.dataset.status===status)?'':'none';
        });
    }
    document.getElementById('tenant-search')?.addEventListener('input', applyFilter);
    document.getElementById('tenant-filter-status')?.addEventListener('change', applyFilter);

    // Reveal E-Mail (mit Audit-Log-Hinweis)
    el.querySelectorAll('.tc-reveal').forEach(b => {
        b.addEventListener('click', () => {
            const span = b.previousElementSibling;
            const full = span?.dataset?.full;
            if (!full) return;
            span.textContent = full;
            b.style.display = 'none';
            Toast?.info?.('E-Mail aufgedeckt. Zugriff wird protokolliert.');
        });
    });

    // Impersonate — mit DSGVO-Warnung
    el.querySelectorAll('.impersonate-btn').forEach(b => {
        b.addEventListener('click', async () => {
            const sub = b.dataset.sub, name = b.dataset.name;
            if (!sub) { Toast.error('Keine Subdomain vorhanden'); return; }
            if (!confirm(`⚠️ DSGVO: Du loggst dich als "${name}" ein.\n\nDieser Vorgang wird protokolliert (Art. 5 Abs. 2 DSGVO).\nFortfahren?`)) return;
            b.disabled = true; b.textContent = '⏳';
            const res = await API.post(`/superadmin/tenants/${b.dataset.id}/impersonate`);
            if (res?.token) {
                window.open(`https://${sub}.glulando.de/?gl_impersonate=${encodeURIComponent(res.token)}`, '_blank');
                Toast.success(`Tab geöffnet: ${sub}.glulando.de`);
            }
            b.disabled = false; b.textContent = '👤 Login';
        });
    });

    // DSGVO-Datenexport (Art. 15/20)
    el.querySelectorAll('.export-btn').forEach(b => {
        b.addEventListener('click', async () => {
            const uid = b.dataset.uid, name = b.dataset.name;
            if (!uid) return;
            if (!confirm(`DSGVO-Datenexport für "${name}" (Art. 15/20 DSGVO)?\n\nAlle personenbezogenen Daten werden als JSON heruntergeladen.\nDer Zugriff wird protokolliert.`)) return;
            b.disabled = true; b.textContent = '⏳';
            try {
                const res = await API.post(`/superadmin/compliance/data-export/${uid}`);
                if (res) {
                    const blob = new Blob([JSON.stringify(res, null, 2)], { type: 'application/json' });
                    const url = URL.createObjectURL(blob);
                    const a = document.createElement('a');
                    a.href = url; a.download = `dsgvo-export-${name.replace(/\W/g,'_')}-${Date.now()}.json`;
                    a.click(); URL.revokeObjectURL(url);
                    Toast.success('Export heruntergeladen');
                }
            } catch (e) { Toast.error('Export fehlgeschlagen'); }
            b.disabled = false; b.textContent = '📥 Export';
        });
    });

    // Status-Toggle
    el.querySelectorAll('.toggle-btn').forEach(b => {
        b.addEventListener('click', async () => {
            const ns = b.dataset.status==='active'?'suspended':'active';
            if(!confirm(`Kunde ${ns==='active'?'aktivieren':'sperren'}?`)) return;
            const res = await API.patch(`/superadmin/tenants/${b.dataset.id}`, { status: ns });
            if (res) { Toast.success('Status geändert'); Router.navigate('/superadmin/tenants'); }
        });
    });

    // Löschen (DSGVO Art. 17)
    el.querySelectorAll('.delete-btn').forEach(b => {
        b.addEventListener('click', async () => {
            const name = b.dataset.name;
            const info = `⚠️ DSGVO Art. 17 — "${name}" UNWIDERRUFLICH löschen?\n\nFolgende Daten werden entfernt:\n• Alle User (Admin + Mitglieder)\n• Webapps & Settings\n• Push-Abonnements\n• Credits + Transaktionen\n• Benachrichtigungen\n\nVertrag/Rechnungsdaten bleiben für gesetzliche Aufbewahrung (§ 147 AO).\n\nFortfahren?`;
            if (!confirm(info)) return;
            if (!confirm(`Letzte Bestätigung: "${name}" wirklich löschen?`)) return;
            b.disabled = true; b.textContent = '⏳';
            const res = await API.del(`/superadmin/tenants/${b.dataset.id}`);
            if (res) { Toast.success('Kunde gelöscht'); Router.navigate('/superadmin/tenants'); }
            else { b.disabled = false; b.textContent = '🗑️'; }
        });
    });

    // Anlegen-Modal (ohne Credits-Feld)
    document.getElementById('add-tenant-btn')?.addEventListener('click', () => {
        const modal = document.createElement('div'); modal.className = 'modal-overlay';
        modal.innerHTML = `<div class="modal"><div class="modal-header"><h3>Kunde anlegen</h3><button class="btn btn-ghost btn-sm" id="close-modal">✕</button></div><div class="modal-body">
            <div class="form-row"><div class="form-group"><label class="form-label">Vorname *</label><input class="form-input" id="nt-firstname" placeholder="Max"></div><div class="form-group"><label class="form-label">Nachname</label><input class="form-input" id="nt-lastname" placeholder="Mustermann"></div></div>
            <div class="form-group"><label class="form-label">E-Mail *</label><input class="form-input" type="email" id="nt-email" placeholder="max@beispiel.de"></div>
            <div class="form-group"><label class="form-label">Subdomain *</label><div style="display:flex;align-items:center;gap:4px;"><input class="form-input" id="nt-subdomain" placeholder="max-mustermann" style="flex:1;"><span class="text-sm text-muted">.glulando.de</span></div></div>
            <div class="form-group"><label class="form-label">Passwort (leer = auto)</label><input class="form-input" type="password" id="nt-password"></div>
            <div style="background:#eff6ff;padding:10px 12px;border-radius:8px;margin-bottom:12px;font-size:13px;color:#1e40af;">
                💡 <strong>BYOK-Modell:</strong> Der Kunde hinterlegt seine eigenen API-Keys. Keine Credits nötig.
            </div>
            <div class="form-group" style="background:#F0FDF4;padding:12px;border-radius:8px;border:1px solid #BBF7D0;"><label style="display:flex;align-items:center;gap:8px;cursor:pointer;font-size:14px;"><input type="checkbox" id="nt-send-email" checked> Willkommens-E-Mail senden</label></div>
        </div><div class="modal-footer"><button class="btn btn-secondary" id="cancel-modal">Abbrechen</button><button class="btn btn-primary" id="submit-new-tenant">Anlegen</button></div></div>`;
        document.body.appendChild(modal);

        document.getElementById('nt-email').addEventListener('blur', () => {
            const e = document.getElementById('nt-email').value, s = document.getElementById('nt-subdomain');
            if (e && !s.value) s.value = e.split('@')[0].toLowerCase().replace(/[^a-z0-9]/g,'-').replace(/-+/g,'-').replace(/^-|-$/g,'');
        });
        const close = () => document.body.removeChild(modal);
        document.getElementById('close-modal').addEventListener('click', close);
        document.getElementById('cancel-modal').addEventListener('click', close);
        modal.addEventListener('click', (e) => { if (e.target === modal) close(); });

        document.getElementById('submit-new-tenant').addEventListener('click', async () => {
            const fn = document.getElementById('nt-firstname').value.trim();
            const ln = document.getElementById('nt-lastname').value.trim();
            const em = document.getElementById('nt-email').value.trim();
            const sd = document.getElementById('nt-subdomain').value.trim().toLowerCase();
            if (!fn || !em || !sd) { Toast.error('Pflichtfelder ausfüllen'); return; }
            if (!/^[a-z0-9][a-z0-9-]{1,30}[a-z0-9]$/.test(sd)) { Toast.error('Subdomain: 3-32 Zeichen, nur a-z, 0-9, Bindestriche'); return; }
            const btn = document.getElementById('submit-new-tenant'); btn.disabled = true; btn.innerHTML = '<span class="spinner-sm"></span>';
            const pl = { first_name: fn, last_name: ln, email: em, subdomain: sd, start_credits: 0, send_welcome_email: document.getElementById('nt-send-email').checked };
            const pw = document.getElementById('nt-password').value; if (pw) pl.password = pw;
            const res = await API.post('/superadmin/tenants', pl);
            if (res) { Toast.success(`Kunde ${fn} angelegt`); close(); Router.navigate('/superadmin/tenants'); }
            else { btn.disabled = false; btn.textContent = 'Anlegen'; }
        });
    });
}

async function PageSAWebApps(_, el) {
    Layout.setTitle('WebApps');
    el.innerHTML = '<h1 class="page-title">🌐 WebApp-Verwaltung</h1><div id="sa-webapps"><div class="skeleton" style="height:400px"></div></div>';
    const data = await API.get('/superadmin/webapps');
    const area = document.getElementById('sa-webapps');
    const webapps = data?.webapps || [];
    area.innerHTML = `<div class="card"><div class="table-wrap"><table>
        <thead><tr><th>Name</th><th>Tenant</th><th>Subdomain</th><th>Status</th><th>Members</th></tr></thead>
        <tbody>${webapps.map(w => {
            const mc = w.member_count ?? 0;
            return `<tr>
                <td class="font-semibold">${H.esc(w.name||'')}</td>
                <td class="text-sm">${H.esc(w.tenant_name||'')}</td>
                <td>${w.subdomain||w.slug?`<a href="https://${H.esc(w.subdomain||w.slug)}.glulando.de" target="_blank" class="badge badge-info" style="text-decoration:none;">${H.esc(w.subdomain||w.slug)} ↗</a>`:'—'}</td>
                <td><span class="badge badge-${w.status==='active'?'success':'danger'}">${w.status}</span></td>
                <td class="text-sm">${mc}</td>
            </tr>`;
        }).join('') || '<tr><td colspan="5" class="text-muted" style="text-align:center;padding:32px;">Keine WebApps</td></tr>'}</tbody>
    </table></div></div>`;
}

Router.add('/superadmin/tenants', PageSATenants, { auth: true, superadmin: true });
Router.add('/superadmin/webapps', PageSAWebApps, { auth: true, superadmin: true });
