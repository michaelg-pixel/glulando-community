/**
 * glulando — Missing Routes Patch v1.0
 * 04.03.2026
 * Fixes:
 * 1. /profile — Seite fehlte (Sidebar-Link ins Leere)
 * 2. /webinars — Member-Liste fehlte (nur Detail vorhanden)
 * 3. /vsl/:id — auth: false (für öffentlichen Funnel-Flow)
 * 4. /superadmin/audit — Seite fehlte komplett
 */

// ═══════════════════════════════════════════════════
// 1. PROFIL-SEITE (/profile)
// ═══════════════════════════════════════════════════
async function PageProfile(_, el) {
    Layout.setTitle('Mein Profil');
    const u = State.user;
    el.innerHTML = `
    <div style="max-width:640px;margin:0 auto;padding:24px 16px;">
        <h1 style="font-size:22px;margin:0 0 24px;">👤 Mein Profil</h1>

        <div class="card" style="margin-bottom:16px;">
            <div class="card-body">
                <div style="display:flex;align-items:center;gap:16px;margin-bottom:24px;">
                    <div class="avatar" style="width:56px;height:56px;font-size:22px;flex-shrink:0;">${H.initials(u)}</div>
                    <div>
                        <div style="font-size:18px;font-weight:700;">${H.esc(H.fullName(u))}</div>
                        <div style="color:var(--text-muted);font-size:14px;">${H.esc(u?.email || '')}</div>
                        <span class="badge badge-info" style="margin-top:4px;">${u?.role || 'member'}</span>
                    </div>
                </div>
                <div style="display:grid;gap:12px;">
                    <div class="form-group">
                        <label class="form-label">Vorname</label>
                        <input class="form-input" id="prof-first" value="${H.esc(u?.first_name || '')}">
                    </div>
                    <div class="form-group">
                        <label class="form-label">Nachname</label>
                        <input class="form-input" id="prof-last" value="${H.esc(u?.last_name || '')}">
                    </div>
                    <div class="form-group">
                        <label class="form-label">E-Mail</label>
                        <input class="form-input" value="${H.esc(u?.email || '')}" disabled style="opacity:.6;">
                    </div>
                    <div class="form-group">
                        <label class="form-label">Avatar-URL</label>
                        <input class="form-input" id="prof-avatar" value="${H.esc(u?.avatar_url || '')}" placeholder="https://...">
                    </div>
                </div>
                <div style="display:flex;justify-content:flex-end;margin-top:16px;">
                    <button class="btn btn-primary" id="prof-save">💾 Speichern</button>
                </div>
            </div>
        </div>

        <div class="card" style="margin-bottom:16px;">
            <div class="card-body">
                <h3 style="font-size:16px;margin:0 0 16px;">🔒 Passwort ändern</h3>
                <div style="display:grid;gap:12px;">
                    <div class="form-group">
                        <label class="form-label">Aktuelles Passwort</label>
                        <input class="form-input" type="password" id="prof-pw-current" placeholder="••••••••">
                    </div>
                    <div class="form-group">
                        <label class="form-label">Neues Passwort</label>
                        <input class="form-input" type="password" id="prof-pw-new" placeholder="Mind. 8 Zeichen">
                    </div>
                </div>
                <div style="display:flex;justify-content:flex-end;margin-top:16px;">
                    <button class="btn btn-secondary" id="prof-pw-save">🔑 Passwort ändern</button>
                </div>
            </div>
        </div>

        <div class="card">
            <div class="card-body">
                <h3 style="font-size:16px;margin:0 0 12px;">⚙️ Einstellungen</h3>
                <label style="display:flex;align-items:center;justify-content:space-between;padding:8px 0;">
                    <span>Dark Mode</span>
                    <input type="checkbox" id="prof-dark" ${State.darkMode ? 'checked' : ''} style="width:20px;height:20px;accent-color:#1E40AF;cursor:pointer;">
                </label>
            </div>
        </div>
    </div>`;

    document.getElementById('prof-save').addEventListener('click', async () => {
        const btn = document.getElementById('prof-save');
        btn.disabled = true;
        const res = await API.patch('/users/me', {
            first_name: document.getElementById('prof-first').value.trim(),
            last_name:  document.getElementById('prof-last').value.trim(),
            avatar_url: document.getElementById('prof-avatar').value.trim(),
        });
        btn.disabled = false;
        if (res?.user) { State.user = res.user; Toast.success('Profil gespeichert!'); }
    });

    document.getElementById('prof-pw-save').addEventListener('click', async () => {
        const current = document.getElementById('prof-pw-current').value;
        const newPw   = document.getElementById('prof-pw-new').value;
        if (!current || !newPw) { Toast.error('Beide Felder ausfüllen'); return; }
        if (newPw.length < 8) { Toast.error('Min. 8 Zeichen'); return; }
        const btn = document.getElementById('prof-pw-save');
        btn.disabled = true;
        const res = await API.patch('/users/me', { current_password: current, new_password: newPw });
        btn.disabled = false;
        if (res) { Toast.success('Passwort geändert!'); document.getElementById('prof-pw-current').value = ''; document.getElementById('prof-pw-new').value = ''; }
    });

    document.getElementById('prof-dark').addEventListener('change', (e) => {
        State.darkMode = e.target.checked;
        document.body.classList.toggle('dark', State.darkMode);
        document.documentElement.classList.toggle('dark', State.darkMode);
        localStorage.setItem('gl_dark', State.darkMode ? '1' : '0');
        API.patch('/users/me', { dark_mode: State.darkMode });
    });
}

// ═══════════════════════════════════════════════════
// 2. WEBINAR-LISTE (/webinars) — Member-Übersicht
// ═══════════════════════════════════════════════════
async function PageWebinarList(_, el) {
    Layout.setTitle('Webinare');
    el.innerHTML = `<h1 class="page-title">🎥 Webinare</h1><div id="webinar-list"><div class="skeleton" style="height:300px"></div></div>`;

    const data = await API.get('/webinars');
    const list = document.getElementById('webinar-list');
    const webinars = data?.webinars || data || [];

    if (!webinars.length) {
        list.innerHTML = '<div class="empty-state"><div class="icon">🎥</div><h3>Noch keine Webinare</h3><p class="text-muted">Dein Coach hat noch kein Webinar veröffentlicht.</p></div>';
        return;
    }

    const statusBadge = (s) => s === 'live'
        ? '<span class="badge badge-danger">🔴 LIVE</span>'
        : s === 'upcoming'
        ? '<span class="badge badge-warning">📅 Demnächst</span>'
        : '<span class="badge badge-neutral">✅ Aufzeichnung</span>';

    list.innerHTML = '<div class="kpi-grid">' + webinars.map(w => `
        <div class="card" style="cursor:pointer;transition:transform .15s;" onclick="Router.navigate('/webinars/${w.id}')"
             onmouseenter="this.style.transform='translateY(-2px)'" onmouseleave="this.style.transform=''">
            <div style="position:relative;">
                ${w.thumbnail_url
                    ? `<img src="${H.esc(w.thumbnail_url)}" style="width:100%;height:140px;object-fit:cover;border-radius:12px 12px 0 0;">`
                    : `<div style="width:100%;height:140px;background:linear-gradient(135deg,#1E40AF,#7C3AED);border-radius:12px 12px 0 0;display:flex;align-items:center;justify-content:center;font-size:48px;">🎥</div>`}
                <div style="position:absolute;top:10px;left:10px;">${statusBadge(w.status)}</div>
            </div>
            <div class="card-body">
                <h3 style="font-size:15px;margin:0 0 6px;">${H.esc(w.title)}</h3>
                ${w.description ? `<p style="font-size:13px;color:var(--text-muted);margin:0 0 10px;">${H.truncate(w.description, 80)}</p>` : ''}
                <div style="display:flex;gap:6px;flex-wrap:wrap;">
                    ${w.duration_minutes ? `<span class="badge badge-neutral">⏱ ${w.duration_minutes} Min.</span>` : ''}
                    ${w.chat_enabled ? `<span class="badge badge-neutral">💬 Live-Chat</span>` : ''}
                </div>
            </div>
        </div>`).join('') + '</div>';
}

// ═══════════════════════════════════════════════════
// 3. SUPERADMIN AUDIT-LOG (/superadmin/audit)
// ═══════════════════════════════════════════════════
async function PageSuperAdminAudit(_, el) {
    Layout.setTitle('Audit-Log');
    el.innerHTML = `
    <div style="max-width:960px;margin:0 auto;padding:24px 16px;">
        <h1 style="font-size:22px;margin:0 0 24px;">📋 Audit-Log</h1>
        <div class="card" style="margin-bottom:16px;padding:16px;">
            <div style="display:flex;gap:12px;flex-wrap:wrap;align-items:center;">
                <input class="form-input" id="audit-search" placeholder="Suche nach Aktion, User, Entity..." style="flex:1;min-width:200px;">
                <select class="form-select" id="audit-action" style="width:auto;">
                    <option value="">Alle Aktionen</option>
                    <option value="login">Login</option>
                    <option value="admin_signup">Admin-Signup</option>
                    <option value="tenant_suspend">Tenant gesperrt</option>
                    <option value="credit_adjust">Credit-Anpassung</option>
                    <option value="feature_toggle">Feature-Toggle</option>
                    <option value="settings_update">Einstellungen</option>
                </select>
                <button class="btn btn-secondary btn-sm" id="audit-load">🔍 Laden</button>
            </div>
        </div>
        <div class="card">
            <div id="audit-table"><div class="skeleton" style="height:400px"></div></div>
        </div>
    </div>`;

    async function loadAudit() {
        const search = document.getElementById('audit-search').value.trim();
        const action = document.getElementById('audit-action').value;
        let url = '/superadmin/audit?limit=50';
        if (action) url += '&action=' + encodeURIComponent(action);
        if (search) url += '&search=' + encodeURIComponent(search);

        const data = await API.get(url);
        const area = document.getElementById('audit-table');
        const entries = data?.entries || data?.audit || [];

        if (!entries.length) {
            area.innerHTML = '<div class="empty-state" style="padding:48px;"><div class="icon">📋</div><h3>Keine Einträge</h3></div>';
            return;
        }

        const actionColor = { login:'info', admin_signup:'success', tenant_suspend:'danger', credit_adjust:'warning', feature_toggle:'neutral', settings_update:'neutral' };

        area.innerHTML = `<div class="table-wrap"><table>
            <thead><tr><th>Zeit</th><th>Aktion</th><th>User</th><th>Entity</th><th>Details</th></tr></thead>
            <tbody>
                ${entries.map(e => `<tr>
                    <td style="white-space:nowrap;font-size:12px;color:var(--text-muted);">${H.ago(e.created_at)}</td>
                    <td><span class="badge badge-${actionColor[e.action] || 'neutral'}" style="font-size:11px;">${H.esc(e.action || '-')}</span></td>
                    <td style="font-size:13px;">${H.esc(e.user_email || e.user_id || '-')}</td>
                    <td style="font-size:12px;color:var(--text-muted);">${H.esc(e.entity_type || '')} ${e.entity_id ? '#'+e.entity_id : ''}</td>
                    <td style="font-size:12px;max-width:200px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;">${e.new_value ? H.esc(typeof e.new_value === 'object' ? JSON.stringify(e.new_value) : e.new_value).substring(0, 80) : '-'}</td>
                </tr>`).join('')}
            </tbody>
        </table></div>`;
    }

    document.getElementById('audit-load').addEventListener('click', loadAudit);
    document.getElementById('audit-search').addEventListener('keydown', e => { if (e.key === 'Enter') loadAudit(); });
    loadAudit();
}

// ═══════════════════════════════════════════════════
// ROUTES — Fixes + Overrides
// ═══════════════════════════════════════════════════
Router.add('/profile',           PageProfile,          { auth: true });
Router.add('/webinars',          PageWebinarList,       { auth: true });
Router.add('/vsl/:id',           PageVslViewer,         { auth: false }); // Override: VSL ist öffentlich
Router.add('/superadmin/audit',  PageSuperAdminAudit,   { auth: true, superadmin: true });
