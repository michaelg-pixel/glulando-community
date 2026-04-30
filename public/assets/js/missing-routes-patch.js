/**
 * glulando — Missing Routes Patch v2.0 (Lite)
 * v2.0: VSL/Webinar/Course-Routes raus (Lite-Cleanup)
 * v1.3: Bio-Feld in PageProfile (Textarea + Zeichenzaehler + save)
 * v1.2: PageProfile — Avatar-Upload statt URL-Textfeld
 */

// ═══════════════════════════════════════════════════
// 1. PROFIL-SEITE (/profile)
// ═══════════════════════════════════════════════════
async function PageProfile(_, el) {
    Layout.setTitle('Mein Profil');
    const u = State.user;
    const hasAvatar = !!(u?.avatar_url && u.avatar_url.length > 4);
    const bioVal = u?.bio || '';

    el.innerHTML = `
    <div style="max-width:640px;margin:0 auto;padding:24px 16px;">
        <h1 style="font-size:22px;margin:0 0 24px;">&#128100; Mein Profil</h1>

        <!-- Karte 1: Avatar + Basisfelder -->
        <div class="card" style="margin-bottom:16px;">
            <div class="card-body">
                <div style="display:flex;align-items:center;gap:18px;margin-bottom:24px;padding-bottom:20px;border-bottom:1px solid var(--border);flex-wrap:wrap;">
                    <div style="position:relative;flex-shrink:0;">
                        <div id="pp-av-wrap" style="width:72px;height:72px;border-radius:50%;overflow:hidden;background:var(--primary,#1E40AF);display:flex;align-items:center;justify-content:center;border:3px solid var(--border);">
                            ${hasAvatar
                                ? `<img src="${H.esc(u.avatar_url)}" style="width:100%;height:100%;object-fit:cover;">`
                                : `<span style="font-size:24px;font-weight:700;color:#fff;">${H.initials(u)}</span>`
                            }
                        </div>
                        <label for="pp-av-file" style="position:absolute;bottom:-2px;right:-2px;width:24px;height:24px;border-radius:50%;background:var(--primary,#1E40AF);color:#fff;display:flex;align-items:center;justify-content:center;cursor:pointer;font-size:11px;border:2px solid var(--bg-card,#fff);" title="Foto aendern">&#9998;</label>
                        <input type="file" id="pp-av-file" accept="image/jpeg,image/png,image/webp,image/gif" style="display:none;">
                    </div>
                    <div style="flex:1;min-width:140px;">
                        <div style="font-size:16px;font-weight:700;margin-bottom:2px;">${H.esc(H.fullName(u))}</div>
                        <div style="font-size:13px;color:var(--text-muted);margin-bottom:6px;">${H.esc(u?.email || '')}</div>
                        <span class="badge badge-info">${u?.role || 'member'}</span>
                        <div style="margin-top:10px;display:flex;gap:8px;align-items:center;flex-wrap:wrap;">
                            <label for="pp-av-file" class="btn btn-primary btn-sm" style="cursor:pointer;margin:0;">&#128247; Foto hochladen</label>
                            <button id="pp-av-rm" class="btn btn-ghost btn-sm" style="${hasAvatar ? '' : 'display:none;'}margin:0;">Entfernen</button>
                        </div>
                        <div style="font-size:11px;color:var(--text-muted);margin-top:4px;">JPG, PNG, WebP &middot; Max 2 MB</div>
                    </div>
                </div>

                <div style="display:grid;gap:12px;">
                    <div class="form-group"><label class="form-label">Vorname</label><input class="form-input" id="prof-first" value="${H.esc(u?.first_name || '')}"></div>
                    <div class="form-group"><label class="form-label">Nachname</label><input class="form-input" id="prof-last" value="${H.esc(u?.last_name || '')}"></div>
                    <div class="form-group"><label class="form-label">E-Mail</label><input class="form-input" value="${H.esc(u?.email || '')}" disabled style="opacity:.6;"></div>
                    <div class="form-group"><label class="form-label">Bio</label>
                        <textarea class="form-textarea" id="prof-bio" maxlength="500" rows="3" placeholder="Erz&auml;hle etwas &uuml;ber dich..." style="resize:vertical;">${H.esc(bioVal)}</textarea>
                        <div style="text-align:right;font-size:12px;color:var(--text-muted);margin-top:4px;"><span id="prof-bio-cnt">${bioVal.length}</span>/500</div>
                    </div>
                </div>
                <div style="display:flex;justify-content:flex-end;margin-top:16px;">
                    <button class="btn btn-primary" id="prof-save">&#128190; Speichern</button>
                </div>
            </div>
        </div>

        <div class="card" style="margin-bottom:16px;">
            <div class="card-body">
                <h3 style="font-size:16px;margin:0 0 16px;">&#128274; Passwort &auml;ndern</h3>
                <div style="display:grid;gap:12px;">
                    <div class="form-group"><label class="form-label">Aktuelles Passwort</label><input class="form-input" type="password" id="prof-pw-current" placeholder="&middot;&middot;&middot;&middot;&middot;&middot;&middot;&middot;"></div>
                    <div class="form-group"><label class="form-label">Neues Passwort</label><input class="form-input" type="password" id="prof-pw-new" placeholder="Mind. 8 Zeichen"></div>
                </div>
                <div style="display:flex;justify-content:flex-end;margin-top:16px;">
                    <button class="btn btn-secondary" id="prof-pw-save">&#128273; Passwort &auml;ndern</button>
                </div>
            </div>
        </div>

        <div class="card"><div class="card-body">
            <h3 style="font-size:16px;margin:0 0 12px;">&#9881; Einstellungen</h3>
            <label style="display:flex;align-items:center;justify-content:space-between;padding:8px 0;">
                <span>Dark Mode</span>
                <input type="checkbox" id="prof-dark" ${State.darkMode ? 'checked' : ''} style="width:20px;height:20px;accent-color:#1E40AF;cursor:pointer;">
            </label>
        </div></div>
    </div>`;

    document.getElementById('prof-bio')?.addEventListener('input', function() {
        document.getElementById('prof-bio-cnt').textContent = this.value.length;
    });

    document.getElementById('pp-av-file').addEventListener('change', async function(e) {
        const file = e.target.files[0];
        if (!file) return;
        if (file.size > 2 * 1024 * 1024) { Toast.error('Max 2 MB'); e.target.value = ''; return; }
        Toast.info('Wird hochgeladen...');
        const fd = new FormData();
        fd.append('file', file);
        try {
            const res = await fetch(API.base + '/avatar/upload', {
                method: 'POST',
                headers: { 'Authorization': `Bearer ${State.token}` },
                credentials: 'include',
                body: fd
            });
            const d = await res.json();
            const url = d?.data?.avatar_url || d?.avatar_url;
            if (res.ok && url) {
                const wrap = document.getElementById('pp-av-wrap');
                if (wrap) wrap.innerHTML = `<img src="${H.esc(url)}" style="width:100%;height:100%;object-fit:cover;">`;
                const rmBtn = document.getElementById('pp-av-rm');
                if (rmBtn) rmBtn.style.display = 'inline-flex';
                if (State.user) State.user.avatar_url = url;
                Toast.success('Profilbild gespeichert!');
            } else {
                Toast.error(d?.message || 'Upload fehlgeschlagen');
            }
        } catch (ex) { Toast.error('Upload-Fehler'); }
        e.target.value = '';
    });

    document.getElementById('pp-av-rm')?.addEventListener('click', async function() {
        if (!confirm('Profilbild entfernen?')) return;
        await API.patch('/users/me', { avatar_url: '' });
        const wrap = document.getElementById('pp-av-wrap');
        if (wrap) wrap.innerHTML = `<span style="font-size:24px;font-weight:700;color:#fff;">${H.initials(State.user)}</span>`;
        this.style.display = 'none';
        if (State.user) State.user.avatar_url = null;
        Toast.success('Profilbild entfernt');
    });

    document.getElementById('prof-save').addEventListener('click', async () => {
        const btn = document.getElementById('prof-save'); btn.disabled = true;
        const payload = {
            first_name: document.getElementById('prof-first').value.trim(),
            last_name: document.getElementById('prof-last').value.trim(),
            bio: document.getElementById('prof-bio')?.value || ''
        };
        const res = await API.patch('/users/me', payload);
        btn.disabled = false;
        if (res) {
            if (State.user) {
                State.user.first_name = payload.first_name;
                State.user.last_name = payload.last_name;
                State.user.bio = payload.bio;
            }
            Toast.success('Profil gespeichert!');
        }
    });

    document.getElementById('prof-pw-save').addEventListener('click', async () => {
        const current = document.getElementById('prof-pw-current').value;
        const newPw = document.getElementById('prof-pw-new').value;
        if (!current || !newPw) { Toast.error('Beide Felder ausfuellen'); return; }
        if (newPw.length < 8) { Toast.error('Min. 8 Zeichen'); return; }
        const btn = document.getElementById('prof-pw-save'); btn.disabled = true;
        const res = await API.patch('/users/me', { current_password: current, new_password: newPw });
        btn.disabled = false;
        if (res) { Toast.success('Passwort geaendert!'); document.getElementById('prof-pw-current').value = ''; document.getElementById('prof-pw-new').value = ''; }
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
// 2. SUPERADMIN AUDIT-LOG (/superadmin/audit)
// ═══════════════════════════════════════════════════
async function PageSuperAdminAudit(_, el) {
    Layout.setTitle('Audit-Log');
    el.innerHTML = `
    <div style="max-width:960px;margin:0 auto;padding:24px 16px;">
        <h1 style="font-size:22px;margin:0 0 24px;">&#128203; Audit-Log</h1>
        <div class="card" style="margin-bottom:16px;padding:16px;">
            <div style="display:flex;gap:12px;flex-wrap:wrap;align-items:center;">
                <input class="form-input" id="audit-search" placeholder="Suche..." style="flex:1;min-width:200px;">
                <select class="form-select" id="audit-action" style="width:auto;">
                    <option value="">Alle Aktionen</option><option value="login">Login</option><option value="admin_signup">Admin-Signup</option>
                    <option value="tenant_suspend">Tenant gesperrt</option>
                </select>
                <button class="btn btn-secondary btn-sm" id="audit-load">&#128269; Laden</button>
            </div>
        </div>
        <div class="card"><div id="audit-table"><div class="skeleton" style="height:400px"></div></div></div>
    </div>`;
    async function loadAudit() {
        const search = document.getElementById('audit-search').value.trim(), action = document.getElementById('audit-action').value;
        let url = '/superadmin/audit?limit=50';
        if (action) url += '&action=' + encodeURIComponent(action);
        if (search) url += '&search=' + encodeURIComponent(search);
        const data = await API.get(url);
        const area = document.getElementById('audit-table'), entries = data?.entries || data?.audit || [];
        if (!entries.length) { area.innerHTML = '<div class="empty-state" style="padding:48px;"><div class="icon">&#128203;</div><h3>Keine Eintraege</h3></div>'; return; }
        area.innerHTML = `<div class="table-wrap"><table><thead><tr><th>Zeit</th><th>Aktion</th><th>User</th><th>Entity</th><th>Details</th></tr></thead><tbody>
            ${entries.map(e => `<tr><td style="white-space:nowrap;font-size:12px;color:var(--text-muted);">${H.ago(e.created_at)}</td><td><span class="badge badge-neutral" style="font-size:11px;">${H.esc(e.action || '-')}</span></td><td style="font-size:13px;">${H.esc(e.user_email || e.user_id || '-')}</td><td style="font-size:12px;">${H.esc(e.entity_type || '')} ${e.entity_id ? '#'+e.entity_id : ''}</td><td style="font-size:12px;max-width:200px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;">${e.new_value ? H.esc(typeof e.new_value === 'object' ? JSON.stringify(e.new_value) : e.new_value).substring(0, 80) : '-'}</td></tr>`).join('')}
        </tbody></table></div>`;
    }
    document.getElementById('audit-load').addEventListener('click', loadAudit);
    document.getElementById('audit-search').addEventListener('keydown', e => { if (e.key === 'Enter') loadAudit(); });
    loadAudit();
}

// ═══════════════════════════════════════════════════
// ROUTES — Lite (Webinar/Course/VSL Routes entfernt)
// ═══════════════════════════════════════════════════
Router.add('/profile',           PageProfile,           { auth: true });
Router.add('/superadmin/audit',  PageSuperAdminAudit,   { auth: true, superadmin: true });
