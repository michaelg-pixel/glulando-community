/**
 * glulando SPA — SuperAdmin Pages
 * UPDATE 28.02.2026 #4:
 * - PageSATenants: Kunden manuell anlegen (Modal)
 * - PageSATenants: Spalten WebApps, Vertrag, Letzter Login
 * - PageSATenants: Upgrade-Warnung ab 400 Kunden, Limit ab 500
 * - PageSATenants: Subdomain klickbar (Link zur WebApp)
 */

// ═══════════════════════════════════════════════════
// SUPERADMIN: DASHBOARD
// ═══════════════════════════════════════════════════
async function PageSADashboard(_, el) {
    Layout.setTitle('Plattform-Dashboard');
    el.innerHTML = '<h1 class="page-title">⚡ Plattform-Dashboard</h1><div id="sa-dash"><div class="skeleton" style="height:400px"></div></div>';

    const data = await API.get('/superadmin/dashboard');
    const area = document.getElementById('sa-dash');
    if (!data) { area.innerHTML = '<div class="empty-state"><div class="icon">⚠️</div><h3>Daten konnten nicht geladen werden</h3></div>'; return; }

    const t = data.tenants || {};
    const u = data.users || {};
    const r = data.revenue || {};
    const eng = data.engagement || {};
    const cr = data.credits || {};

    area.innerHTML = `
    <div class="kpi-grid mb-4">
        <div class="card kpi-card"><div class="kpi-label">Kunden (Tenants)</div><div class="kpi-value">${t.total ?? 0}</div>
            <div class="text-sm text-muted">${t.active ?? 0} aktiv / ${t.suspended ?? 0} gesperrt</div></div>
        <div class="card kpi-card"><div class="kpi-label">Nutzer gesamt</div><div class="kpi-value">${u.total ?? 0}</div>
            <div class="text-sm text-muted">${u.active_7d ?? 0} aktiv (7d)</div></div>
        <div class="card kpi-card"><div class="kpi-label">MRR</div><div class="kpi-value">${H.formatEur(r.mrr ?? 0)}</div>
            <div class="text-sm text-muted">ARR: ${H.formatEur(r.arr ?? 0)}</div></div>
        <div class="card kpi-card"><div class="kpi-label">Lifetime-Umsatz</div><div class="kpi-value">${H.formatEur(r.lifetime_total ?? 0)}</div></div>
    </div>
    <div class="kpi-grid mb-4">
        <div class="card kpi-card"><div class="kpi-label">WebApps</div><div class="kpi-value">${data.webapps ?? 0}</div></div>
        <div class="card kpi-card"><div class="kpi-label">Chats (24h)</div><div class="kpi-value">${eng.messages_24h ?? 0}</div>
            <div class="text-sm text-muted">${eng.posts_24h ?? 0} Posts / ${eng.comments_24h ?? 0} Kommentare</div></div>
        <div class="card kpi-card"><div class="kpi-label">Credits im Umlauf</div><div class="kpi-value">${cr.total_balance ?? 0}</div>
            <div class="text-sm text-muted">${cr.low_credit_webapps ?? 0} WebApps unter 50</div></div>
        <div class="card kpi-card"><div class="kpi-label">Offene Tickets</div><div class="kpi-value">${data.open_tickets ?? 0}</div></div>
    </div>
    <h2 class="font-semibold mb-3">Schnellzugriff</h2>
    <div class="kpi-grid">
        <a href="/superadmin/tenants" data-link class="card" style="text-decoration:none;">
            <div class="card-body flex items-center gap-3">${icon('users')} <div><div class="font-semibold">Kunden verwalten</div><div class="text-sm text-muted">${t.total ?? 0} Tenants</div></div></div></a>
        <a href="/superadmin/credits" data-link class="card" style="text-decoration:none;">
            <div class="card-body flex items-center gap-3">${icon('credit')} <div><div class="font-semibold">Credit-Verwaltung</div><div class="text-sm text-muted">${cr.zero_credit_webapps ?? 0} ohne Credits</div></div></div></a>
        <a href="/superadmin/settings" data-link class="card" style="text-decoration:none;">
            <div class="card-body flex items-center gap-3">${icon('settings')} <div><div class="font-semibold">System-Settings</div><div class="text-sm text-muted">Preise, Maintenance</div></div></div></a>
        <a href="/superadmin/audit" data-link class="card" style="text-decoration:none;">
            <div class="card-body flex items-center gap-3">${icon('list')} <div><div class="font-semibold">Audit-Log</div><div class="text-sm text-muted">Alle Aktionen</div></div></div></a>
    </div>`;
}

// ═══════════════════════════════════════════════════
// SUPERADMIN: KUNDEN (TENANTS)
// FIXES: Icon-Größe, manuelles Anlegen, erweiterte Spalten,
//        Upgrade-Grenze 500 Kunden, Subdomain als Link
// ═══════════════════════════════════════════════════
async function PageSATenants(_, el) {
    Layout.setTitle('Kunden');
    el.innerHTML = '<h1 class="page-title">👥 Kunden-Verwaltung</h1><div id="sa-tenants"><div class="skeleton" style="height:400px"></div></div>';

    const data = await API.get('/superadmin/tenants');
    const area = document.getElementById('sa-tenants');
    const tenants = data?.tenants || [];

    // Helper: Member-Anzahl-Badge mit Upgrade-Grenze
    const memberBadge = (count) => {
        const n = count ?? 0;
        if (n >= 500) return `<span class="badge badge-danger" title="Upgrade erforderlich! Limit 500 erreicht">🔴 ${n} — Upgrade!</span>`;
        if (n >= 400) return `<span class="badge badge-warning" title="Bald Upgrade nötig (Limit: 500)">⚠️ ${n} / 500</span>`;
        return `<span class="text-sm">${n} <span class="text-muted">/ 500</span></span>`;
    };

    // Helper: Vertrag-Status-Badge
    const contractBadge = (t) => {
        if (t.contract_signed_at) return `<span class="badge badge-success">✓ Signed</span>`;
        if (t.tos_accepted_at) return `<span class="badge badge-warning">AVV offen</span>`;
        return `<span class="badge badge-danger">Fehlt</span>`;
    };

    // Helper: Zeile CSS-Klasse für Upgrade-Warnung
    const rowClass = (count) => {
        const n = count ?? 0;
        if (n >= 500) return 'upgrade-limit';
        if (n >= 400) return 'upgrade-warn';
        return '';
    };

    area.innerHTML = `
    <div class="flex justify-between items-center mb-4">
        <div class="flex gap-2 items-center">
            <input class="form-input" id="tenant-search" placeholder="Suche Name, E-Mail, Subdomain…" style="max-width:280px;">
            <select class="form-select" id="tenant-filter-plan" style="max-width:160px;">
                <option value="">Alle Pläne</option>
                <option value="starter">Starter</option>
                <option value="professional">Professional</option>
                <option value="enterprise">Enterprise</option>
            </select>
            <select class="form-select" id="tenant-filter-status" style="max-width:140px;">
                <option value="">Alle Status</option>
                <option value="active">Aktiv</option>
                <option value="suspended">Gesperrt</option>
            </select>
        </div>
        <div class="flex items-center gap-3">
            <span class="text-sm text-muted">${tenants.length} Kunden</span>
            <button class="btn btn-primary btn-sm" id="add-tenant-btn">+ Kunden anlegen</button>
        </div>
    </div>

    <div class="card mb-4" style="padding:12px 16px;background:#EFF6FF;border-color:#BFDBFE;">
        <div class="text-sm" style="color:#1E40AF;">
            <strong>Upgrade-Grenzen:</strong> Ab <strong>400 Kunden</strong> ⚠️ Vorwarnung — ab <strong>500 Kunden</strong> 🔴 Upgrade auf nächst-höheren Plan erforderlich.
        </div>
    </div>

    <div class="card"><div class="table-wrap"><table>
        <thead><tr>
            <th>Kunde</th>
            <th>Subdomain</th>
            <th>Plan</th>
            <th>Status</th>
            <th>WebApps</th>
            <th>Mitglieder</th>
            <th>Vertrag</th>
            <th>Letzter Login</th>
            <th>Credits</th>
            <th>Registriert</th>
            <th>Aktionen</th>
        </tr></thead>
        <tbody id="tenant-tbody">
            ${tenants.map(t => `
                <tr class="${rowClass(t.member_count)}" data-search="${((t.name||'') + (t.subdomain||'') + (t.email||'')).toLowerCase()}" data-plan="${t.plan||''}" data-status="${t.status||''}">
                    <td>
                        <div class="font-semibold">${H.esc(t.first_name || t.name || '')} ${H.esc(t.last_name || '')}</div>
                        <div class="text-sm text-muted">${H.esc(t.email || '')}</div>
                    </td>
                    <td>
                        ${t.subdomain
                            ? `<a href="https://${H.esc(t.subdomain)}.glulando.de" target="_blank" class="badge badge-info" style="text-decoration:none;" title="WebApp öffnen">
                                ${H.esc(t.subdomain)}.glulando.de ↗
                               </a>`
                            : '<span class="text-muted text-sm">—</span>'}
                    </td>
                    <td><span class="badge badge-${t.plan === 'enterprise' ? 'warning' : t.plan === 'professional' ? 'info' : 'neutral'}">${t.plan || 'starter'}</span></td>
                    <td><span class="badge badge-${t.status === 'active' ? 'success' : 'danger'}">${t.status === 'active' ? 'Aktiv' : 'Gesperrt'}</span></td>
                    <td class="text-sm" style="text-align:center;">${t.webapp_count ?? t.webapps_count ?? '—'}</td>
                    <td>${memberBadge(t.member_count)}</td>
                    <td>${contractBadge(t)}</td>
                    <td class="text-sm text-muted">${t.last_login_at ? H.ago(t.last_login_at) : '—'}</td>
                    <td class="text-sm">${t.total_credits ?? 0}</td>
                    <td class="text-sm text-muted">${t.created_at ? new Date(t.created_at).toLocaleDateString('de-DE') : '—'}</td>
                    <td>
                        <div class="flex gap-2">
                            <button class="btn btn-ghost btn-sm impersonate-btn" data-id="${t.id}" title="Als Kunde einloggen">👤</button>
                            <button class="btn btn-ghost btn-sm toggle-btn" data-id="${t.id}" data-status="${t.status}" title="${t.status === 'active' ? 'Sperren' : 'Aktivieren'}">
                                ${t.status === 'active' ? '🔒' : '🔓'}
                            </button>
                        </div>
                    </td>
                </tr>
            `).join('') || '<tr><td colspan="11" class="text-muted" style="text-align:center;padding:32px;">Keine Kunden</td></tr>'}
        </tbody>
    </table></div></div>`;

    // ─── Filter & Suche ───────────────────────────────
    function applyFilter() {
        const q = document.getElementById('tenant-search').value.toLowerCase();
        const plan = document.getElementById('tenant-filter-plan').value;
        const status = document.getElementById('tenant-filter-status').value;
        document.querySelectorAll('#tenant-tbody tr').forEach(row => {
            const matchQ = !q || (row.dataset.search || '').includes(q);
            const matchPlan = !plan || row.dataset.plan === plan;
            const matchStatus = !status || row.dataset.status === status;
            row.style.display = matchQ && matchPlan && matchStatus ? '' : 'none';
        });
    }
    document.getElementById('tenant-search')?.addEventListener('input', applyFilter);
    document.getElementById('tenant-filter-plan')?.addEventListener('change', applyFilter);
    document.getElementById('tenant-filter-status')?.addEventListener('change', applyFilter);

    // ─── Impersonieren ────────────────────────────────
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

    // ─── Status-Toggle ────────────────────────────────
    el.querySelectorAll('.toggle-btn').forEach(b => {
        b.addEventListener('click', async () => {
            const newStatus = b.dataset.status === 'active' ? 'suspended' : 'active';
            if (!confirm(`Kunde wirklich ${newStatus === 'active' ? 'aktivieren' : 'sperren'}?`)) return;
            const res = await API.patch(`/superadmin/tenants/${b.dataset.id}`, { status: newStatus });
            if (res) { Toast.success('Status geändert!'); Router.navigate('/superadmin/tenants'); }
        });
    });

    // ─── Kunden manuell anlegen ───────────────────────
    document.getElementById('add-tenant-btn')?.addEventListener('click', () => {
        // Subdomain-Vorschlag aus Email ableiten
        const modal = document.createElement('div');
        modal.className = 'modal-overlay';
        modal.innerHTML = `
        <div class="modal">
            <div class="modal-header">
                <h3>Kunden anlegen</h3>
                <button class="btn btn-ghost btn-sm" id="close-modal">✕</button>
            </div>
            <div class="modal-body">
                <div class="form-row">
                    <div class="form-group">
                        <label class="form-label">Vorname *</label>
                        <input class="form-input" id="nt-firstname" placeholder="Max" required>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Nachname *</label>
                        <input class="form-input" id="nt-lastname" placeholder="Mustermann">
                    </div>
                </div>
                <div class="form-group">
                    <label class="form-label">E-Mail *</label>
                    <input class="form-input" type="email" id="nt-email" placeholder="max@beispiel.de" required>
                </div>
                <div class="form-group">
                    <label class="form-label">Subdomain *
                        <span class="text-muted" style="font-weight:400;"> → [subdomain].glulando.de</span>
                    </label>
                    <input class="form-input" id="nt-subdomain" placeholder="max-mustermann" required>
                    <div class="form-hint">Nur Kleinbuchstaben, Zahlen und Bindestriche. Wird nach E-Mail-Eingabe vorgeschlagen.</div>
                </div>
                <div class="form-row">
                    <div class="form-group">
                        <label class="form-label">Plan</label>
                        <select class="form-select" id="nt-plan">
                            <option value="starter">Starter</option>
                            <option value="professional">Professional</option>
                            <option value="enterprise">Enterprise</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Abrechnung</label>
                        <select class="form-select" id="nt-billing">
                            <option value="lifetime">Lifetime-Deal</option>
                            <option value="monthly">Monatlich</option>
                        </select>
                    </div>
                </div>
                <div class="form-group">
                    <label class="form-label">Passwort
                        <span class="text-muted" style="font-weight:400;"> (leer = automatisch generiert)</span>
                    </label>
                    <input class="form-input" type="password" id="nt-password" placeholder="Mindestens 8 Zeichen">
                </div>
                <div class="form-group" style="background:#F0FDF4;padding:12px;border-radius:8px;border:1px solid #BBF7D0;">
                    <label style="display:flex;align-items:center;gap:8px;cursor:pointer;font-size:14px;">
                        <input type="checkbox" id="nt-send-email" checked>
                        Willkommens-E-Mail mit Zugangsdaten senden
                    </label>
                </div>
            </div>
            <div class="modal-footer">
                <button class="btn btn-secondary" id="cancel-modal">Abbrechen</button>
                <button class="btn btn-primary" id="submit-new-tenant">Kunden anlegen</button>
            </div>
        </div>`;
        document.body.appendChild(modal);

        // Subdomain-Vorschlag automatisch aus E-Mail
        document.getElementById('nt-email').addEventListener('blur', () => {
            const email = document.getElementById('nt-email').value;
            const subInput = document.getElementById('nt-subdomain');
            if (email && !subInput.value) {
                const suggestion = email.split('@')[0].toLowerCase().replace(/[^a-z0-9]/g, '-').replace(/-+/g, '-').replace(/^-|-$/g, '');
                subInput.value = suggestion;
            }
        });

        const closeModal = () => document.body.removeChild(modal);
        document.getElementById('close-modal').addEventListener('click', closeModal);
        document.getElementById('cancel-modal').addEventListener('click', closeModal);
        modal.addEventListener('click', (e) => { if (e.target === modal) closeModal(); });

        document.getElementById('submit-new-tenant').addEventListener('click', async () => {
            const firstName = document.getElementById('nt-firstname').value.trim();
            const lastName = document.getElementById('nt-lastname').value.trim();
            const email = document.getElementById('nt-email').value.trim();
            const subdomain = document.getElementById('nt-subdomain').value.trim().toLowerCase();
            const plan = document.getElementById('nt-plan').value;
            const billing = document.getElementById('nt-billing').value;
            const password = document.getElementById('nt-password').value;
            const sendEmail = document.getElementById('nt-send-email').checked;

            if (!firstName || !email || !subdomain) {
                Toast.error('Bitte Vorname, E-Mail und Subdomain ausfüllen.'); return;
            }
            if (!/^[a-z0-9][a-z0-9-]*[a-z0-9]$/.test(subdomain)) {
                Toast.error('Subdomain: nur Kleinbuchstaben, Zahlen, Bindestriche. Nicht am Anfang/Ende.'); return;
            }

            const btn = document.getElementById('submit-new-tenant');
            btn.disabled = true; btn.innerHTML = '<span class="spinner-sm"></span> Wird angelegt…';

            const payload = { first_name: firstName, last_name: lastName, email, subdomain, plan, billing_type: billing, send_welcome_email: sendEmail };
            if (password) payload.password = password;

            const res = await API.post('/superadmin/tenants', payload);
            if (res) {
                Toast.success(`Kunde ${firstName} ${lastName} angelegt!`);
                closeModal();
                Router.navigate('/superadmin/tenants');
            } else {
                btn.disabled = false; btn.textContent = 'Kunden anlegen';
            }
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

    area.innerHTML = `
    <div class="card"><div class="table-wrap"><table>
        <thead><tr><th>Name</th><th>Tenant</th><th>Subdomain</th><th>Status</th><th>Members</th><th>Credits</th><th>Features</th></tr></thead>
        <tbody>
            ${webapps.map(w => `
                <tr>
                    <td class="font-semibold">${H.esc(w.name || '')}</td>
                    <td class="text-sm">${H.esc(w.tenant_name || '')}</td>
                    <td>
                        ${w.subdomain || w.slug
                            ? `<a href="https://${H.esc(w.subdomain || w.slug)}.glulando.de" target="_blank" class="badge badge-info" style="text-decoration:none;">${H.esc(w.subdomain || w.slug)} ↗</a>`
                            : '—'}
                    </td>
                    <td><span class="badge badge-${w.status === 'active' ? 'success' : 'danger'}">${w.status}</span></td>
                    <td class="text-sm">${w.member_count ?? 0}</td>
                    <td class="text-sm">${w.credit_balance ?? 0}</td>
                    <td class="text-sm">${w.feature_count ?? 0}</td>
                </tr>
            `).join('') || '<tr><td colspan="7" class="text-muted" style="text-align:center;padding:32px;">Keine WebApps</td></tr>'}
        </tbody>
    </table></div></div>`;
}

// ═══════════════════════════════════════════════════
// SUPERADMIN: VERTRAEGE
// ═══════════════════════════════════════════════════
async function PageSAContracts(_, el) {
    Layout.setTitle('Vertraege');
    el.innerHTML = '<h1 class="page-title">📄 Vertraege & Compliance</h1><div id="sa-contracts"><div class="skeleton" style="height:400px"></div></div>';

    const data = await API.get('/superadmin/contracts');
    const area = document.getElementById('sa-contracts');
    const contracts = data?.contracts || [];
    const unsigned = data?.unsigned_tenants || [];

    area.innerHTML = `
    <div class="kpi-grid mb-4">
        <div class="card kpi-card"><div class="kpi-label">Vertraege</div><div class="kpi-value">${contracts.length}</div></div>
        <div class="card kpi-card"><div class="kpi-label">Ohne Vertrag</div><div class="kpi-value" style="color:#EF4444;">${unsigned.length}</div></div>
    </div>
    ${unsigned.length ? `
    <div class="card mb-4" style="border-left:4px solid #F59E0B;">
        <div class="card-header"><h3>⚠️ Kunden ohne Vertrag</h3></div>
        <div class="card-body">
            ${unsigned.map(u => `<div class="flex justify-between items-center mb-2">
                <span>${H.esc(u.name)} — ${H.esc(u.owner_email || '')}</span>
                <span class="badge badge-warning">${u.status}</span>
            </div>`).join('')}
        </div>
    </div>` : ''}
    <div class="card"><div class="table-wrap"><table>
        <thead><tr><th>Kunde</th><th>Typ</th><th>Status</th><th>Unterschrieben von</th><th>Erstellt</th></tr></thead>
        <tbody>
            ${contracts.map(c => `
                <tr>
                    <td class="font-semibold">${H.esc(c.tenant_name || '')}</td>
                    <td><span class="badge badge-neutral">${c.type || '-'}</span></td>
                    <td><span class="badge badge-${c.signed_at ? 'success' : 'warning'}">${c.signed_at ? 'Unterschrieben' : 'Offen'}</span></td>
                    <td class="text-sm">${H.esc(c.first_name || c.signed_by_email || '-')}</td>
                    <td class="text-sm text-muted">${c.created_at ? new Date(c.created_at).toLocaleDateString('de-DE') : '-'}</td>
                </tr>
            `).join('') || '<tr><td colspan="5" class="text-muted" style="text-align:center;padding:32px;">Keine Vertraege</td></tr>'}
        </tbody>
    </table></div></div>`;
}

// ═══════════════════════════════════════════════════
// SUPERADMIN: CREDITS
// ═══════════════════════════════════════════════════
async function PageSACredits(_, el) {
    Layout.setTitle('Credits');
    el.innerHTML = '<h1 class="page-title">💰 Credit-Verwaltung</h1><div id="sa-credits"><div class="skeleton" style="height:400px"></div></div>';

    const data = await API.get('/superadmin/credits');
    const area = document.getElementById('sa-credits');
    const stats = data?.stats || {};
    const credits = data?.credits || [];

    area.innerHTML = `
    <div class="kpi-grid mb-4">
        <div class="card kpi-card"><div class="kpi-label">Credits gesamt</div><div class="kpi-value">${stats.total_balance ?? 0}</div></div>
        <div class="card kpi-card"><div class="kpi-label">WebApps</div><div class="kpi-value">${stats.total_webapps ?? 0}</div></div>
        <div class="card kpi-card"><div class="kpi-label">Unter 50 Credits</div><div class="kpi-value" style="color:#F59E0B;">${stats.low_count ?? 0}</div></div>
        <div class="card kpi-card"><div class="kpi-label">Leer (0)</div><div class="kpi-value" style="color:#EF4444;">${stats.zero_count ?? 0}</div></div>
    </div>
    <div class="card"><div class="table-wrap"><table>
        <thead><tr><th>WebApp</th><th>Tenant</th><th>Balance</th><th>Verbrauch (30d)</th><th>Gekauft (30d)</th><th>Aktion</th></tr></thead>
        <tbody>
            ${credits.map(w => `
                <tr>
                    <td class="font-semibold">${H.esc(w.webapp_name || w.slug || '')}</td>
                    <td class="text-sm">${H.esc(w.tenant_name || '')}</td>
                    <td><span class="badge badge-${(w.balance??0) > 100 ? 'success' : (w.balance??0) > 0 ? 'warning' : 'danger'}">${w.balance ?? 0}</span></td>
                    <td class="text-muted">${w.usage_30d ?? 0}</td>
                    <td class="text-muted">${w.purchased_30d ?? 0}</td>
                    <td><button class="btn btn-ghost btn-sm adjust-credits" data-id="${w.webapp_id}">+/-</button></td>
                </tr>
            `).join('') || '<tr><td colspan="6" class="text-muted" style="text-align:center;padding:32px;">Keine Daten</td></tr>'}
        </tbody>
    </table></div></div>`;

    el.querySelectorAll('.adjust-credits').forEach(b => {
        b.addEventListener('click', async () => {
            const amount = prompt('Credits anpassen (positiv = hinzufuegen, negativ = abziehen):');
            if (!amount || isNaN(amount)) return;
            const reason = prompt('Grund:', 'Manuelle Anpassung');
            if (!reason) return;
            await API.post('/superadmin/credits/adjust', { webapp_id: parseInt(b.dataset.id), amount: parseInt(amount), reason });
            Toast.success('Credits angepasst!');
            Router.navigate('/superadmin/credits');
        });
    });
}

// ═══════════════════════════════════════════════════
// SUPERADMIN: REVENUE — API: /superadmin/billing/revenue
// ═══════════════════════════════════════════════════
async function PageSARevenue(_, el) {
    Layout.setTitle('Revenue');
    el.innerHTML = '<h1 class="page-title">💵 Revenue Dashboard</h1><div id="sa-revenue"><div class="skeleton" style="height:400px"></div></div>';

    const data = await API.get('/superadmin/billing/revenue');
    const area = document.getElementById('sa-revenue');

    if (!data) {
        area.innerHTML = '<div class="empty-state"><div class="icon">💵</div><h3>Revenue-Daten nicht verfuegbar</h3><p class="text-muted">Wird nach den ersten Zahlungen angezeigt.</p></div>';
        return;
    }

    area.innerHTML = `
    <div class="kpi-grid mb-4">
        <div class="card kpi-card"><div class="kpi-label">MRR</div><div class="kpi-value">${H.formatEur(data.mrr ?? 0)}</div></div>
        <div class="card kpi-card"><div class="kpi-label">ARR</div><div class="kpi-value">${H.formatEur(data.arr ?? 0)}</div></div>
        <div class="card kpi-card"><div class="kpi-label">Lifetime-Umsatz</div><div class="kpi-value">${H.formatEur(data.lifetime_revenue ?? data.lifetime_total ?? 0)}</div></div>
        <div class="card kpi-card"><div class="kpi-label">Kunden</div><div class="kpi-value">${data.total_customers ?? data.paying_customers ?? 0}</div></div>
    </div>
    <h2 class="font-semibold mb-3">Letzte Transaktionen</h2>
    <div class="card"><div class="table-wrap"><table>
        <thead><tr><th>Datum</th><th>Kunde</th><th>Typ</th><th>Betrag</th><th>Status</th></tr></thead>
        <tbody>
            ${(data.transactions || data.recent_transactions || []).map(t => `
                <tr>
                    <td class="text-sm">${t.created_at ? new Date(t.created_at).toLocaleDateString('de-DE') : '-'}</td>
                    <td class="font-semibold">${H.esc(t.tenant_name || t.email || '')}</td>
                    <td><span class="badge badge-neutral">${t.type || '-'}</span></td>
                    <td class="font-semibold">${H.formatEur(t.amount ?? t.amount_eur ?? 0)}</td>
                    <td><span class="badge badge-${t.status === 'completed' ? 'success' : t.status === 'pending' ? 'warning' : 'neutral'}">${t.status || '-'}</span></td>
                </tr>
            `).join('') || '<tr><td colspan="5" class="text-muted" style="text-align:center;padding:32px;">Keine Transaktionen</td></tr>'}
        </tbody>
    </table></div></div>`;
}

// ═══════════════════════════════════════════════════
// SUPERADMIN: SYSTEM-EINSTELLUNGEN
// ═══════════════════════════════════════════════════
async function PageSASettings(_, el) {
    Layout.setTitle('System');
    el.innerHTML = '<h1 class="page-title">⚙️ System-Einstellungen</h1><div id="sa-settings"><div class="skeleton" style="height:400px"></div></div>';

    const data = await API.get('/superadmin/settings');
    const area = document.getElementById('sa-settings');
    const s = data?.settings || {};

    area.innerHTML = `
    <div class="grid-2 mb-4">
        <div class="card">
            <div class="card-header"><h3>Plattform</h3></div>
            <div class="card-body">
                <div class="form-group"><label class="form-label">Plattform-Name</label>
                    <input class="form-input" id="ss-name" value="${H.esc(s.platform_name || 'glulando')}"></div>
                <div class="form-group"><label class="form-label">Support-E-Mail</label>
                    <input class="form-input" type="email" id="ss-email" value="${H.esc(s.support_email || '')}"></div>
                <div class="form-group"><label class="form-label">Maintenance Mode</label>
                    <label style="display:flex;align-items:center;gap:8px;">
                        <input type="checkbox" id="ss-maint" ${s.maintenance_mode === 'true' ? 'checked' : ''}> Aktiv
                    </label></div>
                <button class="btn btn-primary" id="save-sa-settings">Speichern</button>
            </div>
        </div>
        <div class="card">
            <div class="card-header"><h3>Credit-Preise</h3></div>
            <div class="card-body">
                <div class="form-group"><label class="form-label">Preis pro Credit (EUR)</label>
                    <input class="form-input" type="number" step="0.01" id="ss-credit-price" value="${s.credit_price_eur ?? '0.09'}"></div>
                <div class="form-group"><label class="form-label">Gratis-Credits bei Registrierung</label>
                    <input class="form-input" type="number" id="ss-free-credits" value="${s.signup_credits ?? s.free_credits_on_signup ?? '10'}"></div>
                <div class="form-group"><label class="form-label">Kunden-Limit pro Plan (Upgrade-Grenze)</label>
                    <input class="form-input" type="number" id="ss-member-limit" value="${s.member_upgrade_limit ?? '500'}" readonly style="background:#f9fafb;cursor:not-allowed;">
                    <div class="form-hint">Aktuell fest: 500 Kunden → Upgrade erforderlich</div>
                </div>
                <button class="btn btn-primary" id="save-credit-prices">Preise speichern</button>
            </div>
        </div>
    </div>`;

    document.getElementById('save-sa-settings')?.addEventListener('click', async () => {
        await API.patch('/superadmin/settings', {
            platform_name: document.getElementById('ss-name').value,
            support_email: document.getElementById('ss-email').value,
            maintenance_mode: document.getElementById('ss-maint').checked ? 'true' : 'false',
        });
        Toast.success('Einstellungen gespeichert!');
    });

    document.getElementById('save-credit-prices')?.addEventListener('click', async () => {
        await API.patch('/superadmin/settings', {
            credit_price_eur: document.getElementById('ss-credit-price').value,
            signup_credits: document.getElementById('ss-free-credits').value,
        });
        Toast.success('Credit-Preise gespeichert!');
    });
}

// ═══════════════════════════════════════════════════
// SUPERADMIN: AUDIT-LOG — API: /superadmin/audit-log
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

        area.innerHTML = `
        <div class="flex justify-between items-center mb-4">
            <span class="text-sm text-muted">Seite ${page} | ${pagination.total ?? logs.length} Eintraege</span>
            <div class="flex gap-2">
                <button class="btn btn-secondary btn-sm" id="audit-prev" ${page <= 1 ? 'disabled' : ''}>← Zurueck</button>
                <button class="btn btn-secondary btn-sm" id="audit-next" ${logs.length < 50 ? 'disabled' : ''}>Weiter →</button>
            </div>
        </div>
        <div class="card"><div class="table-wrap"><table>
            <thead><tr><th>Datum</th><th>Admin</th><th>Aktion</th><th>Entity</th><th>Details</th></tr></thead>
            <tbody>
                ${logs.map(e => `
                    <tr>
                        <td class="text-sm">${e.created_at ? new Date(e.created_at).toLocaleString('de-DE') : '-'}</td>
                        <td class="text-sm">${H.esc(e.admin_email || e.admin_name || 'System')}</td>
                        <td><span class="badge badge-neutral">${H.esc(e.action || '')}</span></td>
                        <td class="text-sm">${H.esc(e.entity_type || '')} ${e.entity_id ? '#' + e.entity_id : ''}</td>
                        <td class="text-sm text-muted">${H.truncate(typeof e.new_value === 'string' ? e.new_value : JSON.stringify(e.new_value || ''), 60)}</td>
                    </tr>
                `).join('') || '<tr><td colspan="5" class="text-muted" style="text-align:center;padding:32px;">Keine Log-Eintraege</td></tr>'}
            </tbody>
        </table></div></div>`;

        document.getElementById('audit-prev')?.addEventListener('click', () => { page = Math.max(1, page - 1); loadAudit(); });
        document.getElementById('audit-next')?.addEventListener('click', () => { page++; loadAudit(); });
    }
    loadAudit();
}

// ═══════════════════════════════════════════════════
// REGISTER SUPERADMIN ROUTES
// ═══════════════════════════════════════════════════
Router.add('/superadmin', PageSADashboard, { auth: true, superadmin: true });
Router.add('/superadmin/tenants', PageSATenants, { auth: true, superadmin: true });
Router.add('/superadmin/webapps', PageSAWebApps, { auth: true, superadmin: true });
Router.add('/superadmin/contracts', PageSAContracts, { auth: true, superadmin: true });
Router.add('/superadmin/credits', PageSACredits, { auth: true, superadmin: true });
Router.add('/superadmin/revenue', PageSARevenue, { auth: true, superadmin: true });
Router.add('/superadmin/settings', PageSASettings, { auth: true, superadmin: true });
Router.add('/superadmin/audit', PageSAAudit, { auth: true, superadmin: true });
