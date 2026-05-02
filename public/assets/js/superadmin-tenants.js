/**
 * glulando — SuperAdmin Tenants v11 (IIFE)
 * v11: Tabs (Alle / Hauptkunden / Zusatz-Communities) + Type-Badges.
 *      Server-Filter via ?type=primary|additional, KPIs basieren auf counts.
 *      Card zeigt bei "additional" Hinweis auf Parent-Subdomain.
 * v10: Browser-Autofill Fix
 * v9 : IIFE
 */
(function() {
    console.log('[sa-tenants v11] Loading…');

    const esc = (s) => String(s ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'})[c]);
    const maskEmail = (e) => { if (!e) return '—'; const [u, d] = String(e).split('@'); if (!d) return '—'; return (u[0] || '') + '***@' + d; };
    const sanitizeSub = (v) => String(v||'').toLowerCase().replace(/[^a-z0-9-]/g,'-').replace(/-+/g,'-').replace(/^-|-$/g,'').slice(0,32);
    const relTime = (iso) => {
        if (!iso) return '<span class="text-muted">nie</span>';
        try {
            const d = new Date(String(iso).replace(' ', 'T')); if (isNaN(d.getTime())) return '—';
            const diff = (Date.now() - d.getTime()) / 1000;
            if (diff < 60) return 'gerade eben'; if (diff < 3600) return Math.floor(diff/60)+' Min';
            if (diff < 86400) return Math.floor(diff/3600)+' Std'; if (diff < 2592000) return Math.floor(diff/86400)+' Tg';
            return d.toLocaleDateString('de-DE');
        } catch(e) { return '—'; }
    };
    const planBadge = (t) => {
        const plan = String(t.plan || 'starter').toLowerCase();
        const sub = t.subscription_status || 'active';
        const map = { starter: 'info', pro: 'primary', business: 'success', enterprise: 'success' };
        const dot = sub === 'active' ? '🟢' : sub === 'trialing' ? '🟡' : sub === 'past_due' ? '🟠' : '🔴';
        return `<span class="badge badge-${map[plan] || 'info'}" style="text-transform:capitalize;">${dot} ${esc(plan)}</span>`;
    };

    // State
    let currentType = 'all'; // all | primary | additional

    async function fetchTenants(type) {
        const qs = (type && type !== 'all') ? '?type=' + encodeURIComponent(type) : '';
        return await API.get('/superadmin/tenants' + qs);
    }

    function rowCard(t) {
        const mc = t.member_count ?? 0;
        const byok = (t.own_api_count || 0) > 0;
        const push = parseInt(t.push_subs) || 0;
        const isAdditional = t.tenant_type === 'additional';
        const addCount = parseInt(t.additional_count) || 0;

        // Type-Badge (primary = Hauptkunde, additional = Zusatz)
        const typeBadge = isAdditional
            ? `<div class="satc-chip satc-type-add" title="Zusatz-Community (Upsell, kein eigener DS24-Kauf)">➕ Zusatz</div>`
            : `<div class="satc-chip satc-type-prim" title="Hauptkunde (eigene Subscription)">🏠 Hauptkunde${addCount > 0 ? ` · +${addCount}` : ''}</div>`;

        const parentLine = isAdditional && t.parent_subdomain
            ? `<div class="satc-parent">↳ unter <a href="https://${esc(t.parent_subdomain)}.glulando.de" target="_blank" rel="noopener">${esc(t.parent_subdomain)}.glulando.de</a></div>`
            : '';

        const digi = t.digistore_order_id ? `<div class="satc-chip" style="background:#fef3c7;color:#92400e;" title="Digistore: ${esc(t.digistore_order_id)}">💳 DS24</div>` : '';

        return `<div class="satc-card ${isAdditional ? 'satc-card-add' : ''}" data-search="${esc(((t.name||'')+(t.subdomain||'')+(t.email||'')).toLowerCase())}" data-status="${esc(t.status||'')}">
            <div class="satc-main">
                <div class="satc-name">${esc(t.first_name||t.name||'—')} ${esc(t.last_name||'')}</div>
                ${t.subdomain ? `<a href="https://${esc(t.subdomain)}.glulando.de" target="_blank" rel="noopener" class="satc-sub">${esc(t.subdomain)}.glulando.de ↗</a>` : ''}
                ${parentLine}
                <div class="satc-email">
                    <span class="satc-mask" data-full="${esc(t.email||'')}">${esc(maskEmail(t.email))}</span>
                    ${t.email ? `<button class="satc-reveal" title="E-Mail anzeigen (wird protokolliert)">👁️</button>` : ''}
                </div>
            </div>
            <div class="satc-meta">
                ${typeBadge}
                <div class="satc-chip">${planBadge(t)}</div>
                <div class="satc-chip" title="Mitglieder">👥 ${mc}</div>
                <div class="satc-chip" title="Push-Abonnenten">🔔 ${push}</div>
                ${byok ? `<div class="satc-chip" style="background:#ecfdf5;color:#065f46;" title="BYOK">🔑 API</div>` : ''}
                ${digi}
                <div class="satc-chip" title="Letzter Login">⏱ ${relTime(t.last_login_at)}</div>
            </div>
            <div class="satc-actions">
                <button class="btn btn-ghost btn-sm satc-imp" data-id="${t.id}" data-sub="${esc(t.subdomain||'')}" data-name="${esc((t.first_name||'')+' '+(t.last_name||''))}" title="Als Kunde einloggen">👤</button>
                <button class="btn btn-ghost btn-sm satc-exp" data-uid="${t.owner_user_id||''}" data-name="${esc(t.first_name||t.name||'')}" title="DSGVO-Export" ${!t.owner_user_id?'disabled':''}>📥</button>
                <button class="btn btn-ghost btn-sm satc-tog" data-id="${t.id}" data-status="${esc(t.status)}" title="${t.status==='active'?'Sperren':'Aktivieren'}">${t.status==='active'?'🔒':'🔓'}</button>
                <button class="btn btn-ghost btn-sm satc-del" data-id="${t.id}" data-name="${esc(t.name||t.subdomain||'')}" title="Löschen" style="color:var(--danger,#ef4444);">🗑️</button>
            </div>
        </div>`;
    }

    function renderTabs(counts, active) {
        const tab = (key, label, count) => `
            <button class="satc-tab ${active === key ? 'is-active' : ''}" data-tab="${key}">
                ${label} <span class="satc-tab-count">${count}</span>
            </button>`;
        return `<div class="satc-tabs" role="tablist">
            ${tab('all', 'Alle', counts.total ?? 0)}
            ${tab('primary', '🏠 Hauptkunden', counts.primary ?? 0)}
            ${tab('additional', '➕ Zusatz-Communities', counts.additional ?? 0)}
        </div>`;
    }

    async function loadAndRender(type, area, attachHandlers) {
        area.innerHTML = '<div class="skeleton" style="height:200px"></div>';
        let data;
        try { data = await fetchTenants(type); }
        catch (e) {
            area.innerHTML = `<div class="empty-state"><div class="icon">⚠️</div><h3>API-Fehler</h3><div class="text-sm text-muted">${esc(e?.message||e)}</div></div>`;
            return;
        }
        if (!data || !data.tenants) {
            area.innerHTML = `<div class="empty-state"><div class="icon">⚠️</div><h3>Keine Daten</h3></div>`;
            return;
        }
        const tenants = data.tenants || [];
        const counts = data.counts || { total: 0, primary: 0, additional: 0 };

        // KPIs (basieren auf Gesamtmenge, nicht aktiv gefiltert)
        const kpiMrr = tenants.reduce((s, t) => s + (parseFloat(t.monthly_price_eur) || 0), 0);
        const kpiActive = tenants.filter(t => t.status === 'active').length;
        const kpiPush = tenants.reduce((s, t) => s + (parseInt(t.push_subs) || 0), 0);

        area.innerHTML = `
        <div class="satc-kpi">
            <div><div class="lbl">Gesamt</div><div class="val">${counts.total}</div></div>
            <div><div class="lbl">Hauptkunden</div><div class="val">${counts.primary}</div></div>
            <div><div class="lbl">Zusatz</div><div class="val">${counts.additional}</div></div>
            <div><div class="lbl">MRR</div><div class="val">€${kpiMrr.toFixed(0)}</div></div>
        </div>
        ${renderTabs(counts, type)}
        <div class="flex justify-between items-center mb-3" style="flex-wrap:wrap;gap:8px;">
            <div class="flex gap-2 items-center flex-wrap">
                <input class="form-input" id="satc-search" placeholder="Suche…" style="max-width:260px;">
                <select class="form-select" id="satc-filter" style="max-width:140px;">
                    <option value="">Alle Status</option><option value="active">Aktiv</option><option value="suspended">Gesperrt</option>
                </select>
            </div>
            <button class="btn btn-primary btn-sm" id="satc-add">+ Kunde anlegen</button>
        </div>
        <div id="satc-list">${tenants.map(rowCard).join('') || '<div class="empty-state" style="padding:40px;text-align:center;color:var(--text-muted);">Keine Einträge in dieser Ansicht</div>'}</div>
        <div class="satc-note">🔒 <strong>DSGVO:</strong> E-Mails maskiert. Aktionen werden protokolliert (Art. 5 Abs. 2 DSGVO).</div>`;

        attachHandlers(area, type);
    }

    async function PageSATenants(_, el) {
        if (typeof Layout !== 'undefined' && Layout.setTitle) Layout.setTitle('Kunden');
        el.innerHTML = `<style>
            .satc-kpi{display:grid;grid-template-columns:repeat(4,1fr);gap:8px;margin-bottom:14px;}
            .satc-kpi > div{background:var(--bg-secondary);border-radius:10px;padding:10px 12px;}
            .satc-kpi .lbl{font-size:11px;color:var(--text-muted);text-transform:uppercase;letter-spacing:0.3px;}
            .satc-kpi .val{font-size:18px;font-weight:700;margin-top:2px;}
            .satc-tabs{display:flex;gap:4px;margin-bottom:12px;border-bottom:1px solid var(--border,#e5e7eb);overflow-x:auto;-webkit-overflow-scrolling:touch;}
            .satc-tab{background:none;border:none;padding:10px 14px;font-size:13px;font-weight:500;color:var(--text-muted);cursor:pointer;border-bottom:2px solid transparent;white-space:nowrap;display:flex;align-items:center;gap:6px;}
            .satc-tab:hover{color:var(--text-primary);}
            .satc-tab.is-active{color:var(--primary,#1e40af);border-bottom-color:var(--primary,#1e40af);}
            .satc-tab-count{background:var(--bg-secondary);color:var(--text-muted);font-size:11px;padding:1px 7px;border-radius:10px;font-weight:600;}
            .satc-tab.is-active .satc-tab-count{background:var(--primary,#1e40af);color:#fff;}
            .satc-card{display:grid;grid-template-columns:minmax(0,2fr) minmax(0,2fr) auto;gap:12px;padding:14px;border:1px solid var(--border,#e5e7eb);border-radius:12px;background:var(--bg-primary,#fff);margin-bottom:8px;align-items:center;}
            .satc-card-add{border-left:3px solid #f59e0b;background:linear-gradient(to right, #fffbeb 0%, var(--bg-primary,#fff) 60%);}
            .satc-main{min-width:0;}
            .satc-name{font-weight:600;font-size:15px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;}
            .satc-sub{font-size:12px;color:var(--primary,#1e40af);text-decoration:none;display:block;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;}
            .satc-parent{font-size:11px;color:var(--text-muted);margin-top:2px;}
            .satc-parent a{color:var(--text-muted);text-decoration:underline;}
            .satc-email{display:flex;align-items:center;gap:6px;margin-top:4px;font-size:13px;color:var(--text-muted);}
            .satc-mask{font-family:monospace;}
            .satc-reveal{background:none;border:none;cursor:pointer;font-size:13px;opacity:0.6;padding:0;}
            .satc-reveal:hover{opacity:1;}
            .satc-meta{display:flex;flex-wrap:wrap;gap:6px;align-items:center;min-width:0;}
            .satc-chip{font-size:12px;padding:4px 8px;background:var(--bg-secondary);border-radius:6px;white-space:nowrap;}
            .satc-type-prim{background:#dbeafe;color:#1e40af;font-weight:600;}
            .satc-type-add{background:#fef3c7;color:#92400e;font-weight:600;}
            .satc-actions{display:flex;gap:4px;flex-wrap:wrap;justify-content:flex-end;}
            .satc-note{font-size:11px;color:var(--text-muted);margin-top:10px;padding:8px 10px;background:var(--bg-secondary);border-radius:6px;border-left:3px solid var(--primary,#1e40af);}
            @media (max-width:768px){
                .satc-kpi{grid-template-columns:repeat(2,1fr);}
                .satc-card{grid-template-columns:1fr;gap:10px;}
                .satc-actions{justify-content:flex-start;}
                .satc-tab{padding:8px 10px;font-size:12px;}
            }
        </style>
        <h1 class="page-title">👥 Kunden <span style="font-size:11px;color:#999;font-weight:normal;">(v11)</span></h1>
        <div id="sa-tenants-area"><div class="skeleton" style="height:400px"></div></div>`;

        const area = document.getElementById('sa-tenants-area');

        const attachHandlers = (root, type) => {
            // Tab-Switch
            root.querySelectorAll('.satc-tab').forEach(b => b.addEventListener('click', () => {
                const t = b.dataset.tab; if (t === currentType) return;
                currentType = t;
                loadAndRender(currentType, area, attachHandlers);
            }));

            // Filter
            const applyFilter = () => {
                const q = (document.getElementById('satc-search')?.value || '').toLowerCase();
                const st = document.getElementById('satc-filter')?.value || '';
                root.querySelectorAll('.satc-card').forEach(r => {
                    r.style.display = (!q||(r.dataset.search||'').includes(q))&&(!st||r.dataset.status===st)?'':'none';
                });
            };
            document.getElementById('satc-search')?.addEventListener('input', applyFilter);
            document.getElementById('satc-filter')?.addEventListener('change', applyFilter);

            // Reveal
            root.querySelectorAll('.satc-reveal').forEach(b => b.addEventListener('click', () => {
                const span = b.previousElementSibling, full = span?.dataset?.full;
                if (!full) return; span.textContent = full; b.style.display = 'none';
                if (typeof Toast !== 'undefined' && Toast.info) Toast.info('E-Mail aufgedeckt. Zugriff wird protokolliert.');
            }));

            // Impersonate
            root.querySelectorAll('.satc-imp').forEach(b => b.addEventListener('click', async () => {
                const sub = b.dataset.sub, name = b.dataset.name;
                if (!sub) { Toast.error('Keine Subdomain'); return; }
                if (!confirm(`⚠️ DSGVO: Login als "${name}".\nWird protokolliert. Fortfahren?`)) return;
                b.disabled = true; b.textContent = '⏳';
                const res = await API.post(`/superadmin/tenants/${b.dataset.id}/impersonate`);
                if (res?.token) { window.open(`https://${sub}.glulando.de/?gl_impersonate=${encodeURIComponent(res.token)}`, '_blank'); Toast.success(`Tab: ${sub}`); }
                b.disabled = false; b.textContent = '👤';
            }));

            // Export
            root.querySelectorAll('.satc-exp').forEach(b => b.addEventListener('click', async () => {
                const uid = b.dataset.uid, name = b.dataset.name; if (!uid) return;
                if (!confirm(`DSGVO-Export für "${name}" (Art. 15/20)?\nAls JSON herunterladen, wird protokolliert.`)) return;
                b.disabled = true; b.textContent = '⏳';
                try {
                    const res = await API.post(`/superadmin/compliance/data-export/${uid}`);
                    if (res) {
                        const blob = new Blob([JSON.stringify(res, null, 2)], { type: 'application/json' });
                        const url = URL.createObjectURL(blob);
                        const a = document.createElement('a');
                        a.href = url; a.download = `dsgvo-${String(name).replace(/\W/g,'_')}-${Date.now()}.json`;
                        a.click(); URL.revokeObjectURL(url);
                        Toast.success('Export heruntergeladen');
                    }
                } catch (e) { Toast.error('Export fehlgeschlagen'); }
                b.disabled = false; b.textContent = '📥';
            }));

            // Toggle
            root.querySelectorAll('.satc-tog').forEach(b => b.addEventListener('click', async () => {
                const ns = b.dataset.status==='active'?'suspended':'active';
                if (!confirm(`Kunde ${ns==='active'?'aktivieren':'sperren'}?`)) return;
                const res = await API.patch(`/superadmin/tenants/${b.dataset.id}`, { status: ns });
                if (res) { Toast.success('Status geändert'); loadAndRender(currentType, area, attachHandlers); }
            }));

            // Delete
            root.querySelectorAll('.satc-del').forEach(b => b.addEventListener('click', async () => {
                const name = b.dataset.name;
                if (!confirm(`⚠️ DSGVO Art. 17 — "${name}" UNWIDERRUFLICH löschen?\n\nEntfernt: Users, Webapps, Push-Abos, Credits, Notifications.\nVertrag/Rechnungen bleiben (\u00a7 147 AO).`)) return;
                if (!confirm(`Letzte Bestätigung: "${name}"?`)) return;
                b.disabled = true; b.textContent = '⏳';
                const res = await API.del(`/superadmin/tenants/${b.dataset.id}`);
                if (res) { Toast.success('Kunde gelöscht'); loadAndRender(currentType, area, attachHandlers); }
                else { b.disabled = false; b.textContent = '🗑️'; }
            }));

            // Add-Modal
            document.getElementById('satc-add')?.addEventListener('click', () => openAddModal(() => loadAndRender(currentType, area, attachHandlers)));
        };

        loadAndRender(currentType, area, attachHandlers);
    }

    function openAddModal(onSuccess) {
        const modal = document.createElement('div'); modal.className = 'modal-overlay';
        modal.innerHTML = `<div class="modal"><div class="modal-header"><h3>Kunde anlegen</h3><button class="btn btn-ghost btn-sm" id="satc-close">✕</button></div><div class="modal-body">
            <div class="form-row"><div class="form-group"><label class="form-label">Vorname *</label><input class="form-input" id="satc-fn" autocomplete="given-name"></div><div class="form-group"><label class="form-label">Nachname</label><input class="form-input" id="satc-ln" autocomplete="family-name"></div></div>
            <div class="form-group"><label class="form-label">E-Mail *</label><input class="form-input" type="email" id="satc-em" autocomplete="email"></div>
            <div class="form-group"><label class="form-label">Subdomain *</label><div style="display:flex;align-items:center;gap:4px;"><input class="form-input" id="satc-sd" style="flex:1;" autocomplete="off" autocorrect="off" autocapitalize="off" spellcheck="false" placeholder="z.B. mein-coach" maxlength="32"><span class="text-sm text-muted">.glulando.de</span></div><div class="text-xs text-muted" style="margin-top:4px;">3–32 Zeichen, nur a–z, 0–9 und Bindestrich</div></div>
            <div class="form-group"><label class="form-label">Passwort (leer=auto)</label><input class="form-input" type="password" id="satc-pw" autocomplete="new-password"></div>
            <div style="background:#dbeafe;padding:10px 12px;border-radius:8px;margin-bottom:12px;font-size:13px;color:#1e40af;">🏠 Wird als <strong>Hauptkunde</strong> angelegt. Zusatz-Communities entstehen später automatisch beim Upsell.</div>
            <label style="display:flex;align-items:center;gap:8px;cursor:pointer;font-size:14px;background:#F0FDF4;padding:10px;border-radius:8px;"><input type="checkbox" id="satc-mail" checked> Willkommens-E-Mail senden</label>
        </div><div class="modal-footer"><button class="btn btn-secondary" id="satc-cancel">Abbrechen</button><button class="btn btn-primary" id="satc-submit">Anlegen</button></div></div>`;
        document.body.appendChild(modal);

        const emEl = document.getElementById('satc-em');
        const sdEl = document.getElementById('satc-sd');
        emEl.addEventListener('blur', () => { if (emEl.value && !sdEl.value) sdEl.value = sanitizeSub(emEl.value.split('@')[0]); });
        const liveClean = () => {
            const c = sdEl.selectionStart; const before = sdEl.value; const after = sanitizeSub(before);
            if (before !== after) { sdEl.value = after; try { sdEl.setSelectionRange(c, c); } catch(_){} }
        };
        sdEl.addEventListener('input', liveClean);
        sdEl.addEventListener('change', liveClean);
        setTimeout(liveClean, 300);

        const close = () => document.body.removeChild(modal);
        document.getElementById('satc-close').addEventListener('click', close);
        document.getElementById('satc-cancel').addEventListener('click', close);
        modal.addEventListener('click', (e) => { if (e.target === modal) close(); });
        document.getElementById('satc-submit').addEventListener('click', async () => {
            const fn = document.getElementById('satc-fn').value.trim();
            const em = document.getElementById('satc-em').value.trim();
            const sd = sanitizeSub(sdEl.value.trim()); sdEl.value = sd;
            if (!fn || !em || !sd) { Toast.error('Pflichtfelder ausfüllen'); return; }
            if (!/^[a-z0-9][a-z0-9-]{1,30}[a-z0-9]$/.test(sd)) { Toast.error('Subdomain ungültig (3–32 Zeichen, a–z, 0–9, -)'); sdEl.focus(); return; }
            const btn = document.getElementById('satc-submit'); btn.disabled = true; btn.innerHTML = '<span class="spinner-sm"></span>';
            const pl = { first_name: fn, last_name: document.getElementById('satc-ln').value.trim(), email: em, subdomain: sd, start_credits: 0, send_welcome_email: document.getElementById('satc-mail').checked };
            const pw = document.getElementById('satc-pw').value; if (pw) pl.password = pw;
            const res = await API.post('/superadmin/tenants', pl);
            if (res) { Toast.success(`${fn} angelegt`); close(); if (onSuccess) onSuccess(); }
            else { btn.disabled = false; btn.textContent = 'Anlegen'; }
        });
    }

    async function PageSAWebApps(_, el) {
        if (typeof Layout !== 'undefined') Layout.setTitle('WebApps');
        el.innerHTML = '<h1 class="page-title">🌐 WebApps</h1><div id="saw-area"><div class="skeleton" style="height:400px"></div></div>';
        try {
            const data = await API.get('/superadmin/webapps');
            const area = document.getElementById('saw-area');
            const webapps = data?.webapps || [];
            area.innerHTML = `<div class="card"><div class="table-wrap"><table>
                <thead><tr><th>Name</th><th>Tenant</th><th>Subdomain</th><th>Status</th><th>Members</th></tr></thead>
                <tbody>${webapps.map(w => `<tr>
                    <td class="font-semibold">${esc(w.name||'')}</td>
                    <td class="text-sm">${esc(w.tenant_name||'')}</td>
                    <td>${w.subdomain||w.slug?`<a href="https://${esc(w.subdomain||w.slug)}.glulando.de" target="_blank" class="badge badge-info" style="text-decoration:none;">${esc(w.subdomain||w.slug)} ↗</a>`:'—'}</td>
                    <td><span class="badge badge-${w.status==='active'?'success':'danger'}">${esc(w.status)}</span></td>
                    <td class="text-sm">${w.member_count ?? 0}</td>
                </tr>`).join('') || '<tr><td colspan="5" class="text-muted" style="text-align:center;padding:32px;">Keine WebApps</td></tr>'}</tbody>
            </table></div></div>`;
        } catch (e) {
            document.getElementById('saw-area').innerHTML = `<div class="empty-state"><div class="icon">⚠️</div><h3>Fehler</h3><div class="text-sm text-muted">${esc(e?.message||e)}</div></div>`;
        }
    }

    if (typeof Router !== 'undefined') {
        Router.add('/superadmin/tenants', PageSATenants, { auth: true, superadmin: true });
        Router.add('/superadmin/webapps', PageSAWebApps, { auth: true, superadmin: true });
        console.log('[sa-tenants v11] Routes registered');
    } else {
        console.error('[sa-tenants v11] Router not available!');
    }
})();
