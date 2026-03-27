/**
 * glulando — Missing Routes Patch v1.3
 * v1.3: Bio-Feld in PageProfile (Textarea + Zeichenzaehler + save)
 * v1.2: PageProfile — Avatar-Upload statt URL-Textfeld
 * v1.1: PageCourses Override — Thumbnail-Karten, Zugangs-Status, Kauf-Links
 * v1.0: Profile, Webinar-Liste, VSL public, Audit-Log
 */

// ═══════════════════════════════════════════════════
// 1. PROFIL-SEITE (/profile) — v1.3: + Bio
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

                <!-- Avatar-Upload -->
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

                <!-- Felder -->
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

        <!-- Karte 2: Passwort -->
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

        <!-- Karte 3: Einstellungen -->
        <div class="card"><div class="card-body">
            <h3 style="font-size:16px;margin:0 0 12px;">&#9881; Einstellungen</h3>
            <label style="display:flex;align-items:center;justify-content:space-between;padding:8px 0;">
                <span>Dark Mode</span>
                <input type="checkbox" id="prof-dark" ${State.darkMode ? 'checked' : ''} style="width:20px;height:20px;accent-color:#1E40AF;cursor:pointer;">
            </label>
        </div></div>
    </div>`;

    // Bio-Zeichenzaehler
    document.getElementById('prof-bio')?.addEventListener('input', function() {
        document.getElementById('prof-bio-cnt').textContent = this.value.length;
    });

    // ── Avatar Upload ──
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

    // ── Avatar Entfernen ──
    document.getElementById('pp-av-rm')?.addEventListener('click', async function() {
        if (!confirm('Profilbild entfernen?')) return;
        await API.patch('/users/me', { avatar_url: '' });
        const wrap = document.getElementById('pp-av-wrap');
        if (wrap) wrap.innerHTML = `<span style="font-size:24px;font-weight:700;color:#fff;">${H.initials(State.user)}</span>`;
        this.style.display = 'none';
        if (State.user) State.user.avatar_url = null;
        Toast.success('Profilbild entfernt');
    });

    // ── Profil Speichern (inkl. Bio) ──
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

    // ── Passwort ──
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

    // ── Dark Mode ──
    document.getElementById('prof-dark').addEventListener('change', (e) => {
        State.darkMode = e.target.checked;
        document.body.classList.toggle('dark', State.darkMode);
        document.documentElement.classList.toggle('dark', State.darkMode);
        localStorage.setItem('gl_dark', State.darkMode ? '1' : '0');
        API.patch('/users/me', { dark_mode: State.darkMode });
    });
}

// ═══════════════════════════════════════════════════
// 2. WEBINAR-LISTE (/webinars) — Member-Uebersicht
// ═══════════════════════════════════════════════════
async function PageWebinarList(_, el) {
    Layout.setTitle('Webinare');
    el.innerHTML = `<h1 class="page-title">&#127909; Webinare</h1><div id="webinar-list"><div class="skeleton" style="height:300px"></div></div>`;
    const data = await API.get('/webinars');
    const list = document.getElementById('webinar-list');
    const webinars = data?.webinars || data || [];
    if (!webinars.length) { list.innerHTML = '<div class="empty-state"><div class="icon">&#127909;</div><h3>Noch keine Webinare</h3><p class="text-muted">Dein Coach hat noch kein Webinar veroeffentlicht.</p></div>'; return; }
    const statusBadge = (s) => s === 'live' ? '<span class="badge badge-danger">&#128308; LIVE</span>' : s === 'upcoming' ? '<span class="badge badge-warning">&#128197; Demnaechst</span>' : '<span class="badge badge-neutral">&#9989; Aufzeichnung</span>';
    list.innerHTML = '<div class="kpi-grid">' + webinars.map(w => `
        <div class="card" style="cursor:pointer;transition:transform .15s;" onclick="Router.navigate('/webinars/${w.id}')" onmouseenter="this.style.transform='translateY(-2px)'" onmouseleave="this.style.transform=''">
            <div style="position:relative;">
                ${w.thumbnail_url ? `<img src="${H.esc(w.thumbnail_url)}" style="width:100%;height:140px;object-fit:cover;border-radius:12px 12px 0 0;">` : `<div style="width:100%;height:140px;background:linear-gradient(135deg,#1E40AF,#7C3AED);border-radius:12px 12px 0 0;display:flex;align-items:center;justify-content:center;font-size:48px;">&#127909;</div>`}
                <div style="position:absolute;top:10px;left:10px;">${statusBadge(w.status)}</div>
            </div>
            <div class="card-body">
                <h3 style="font-size:15px;margin:0 0 6px;">${H.esc(w.title)}</h3>
                ${w.description ? `<p style="font-size:13px;color:var(--text-muted);margin:0 0 10px;">${H.truncate(w.description, 80)}</p>` : ''}
                <div style="display:flex;gap:6px;flex-wrap:wrap;">
                    ${w.duration_minutes ? `<span class="badge badge-neutral">&#9201; ${w.duration_minutes} Min.</span>` : ''}
                    ${w.chat_enabled ? `<span class="badge badge-neutral">&#128172; Live-Chat</span>` : ''}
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
        <h1 style="font-size:22px;margin:0 0 24px;">&#128203; Audit-Log</h1>
        <div class="card" style="margin-bottom:16px;padding:16px;">
            <div style="display:flex;gap:12px;flex-wrap:wrap;align-items:center;">
                <input class="form-input" id="audit-search" placeholder="Suche..." style="flex:1;min-width:200px;">
                <select class="form-select" id="audit-action" style="width:auto;">
                    <option value="">Alle Aktionen</option><option value="login">Login</option><option value="admin_signup">Admin-Signup</option>
                    <option value="tenant_suspend">Tenant gesperrt</option><option value="credit_adjust">Credit-Anpassung</option>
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
// 4. KURSE — Verbesserte Uebersicht mit Thumbnails & Zugang
// ═══════════════════════════════════════════════════
async function PageCoursesV2(_, el) {
    Layout.setTitle('Kurse');
    el.innerHTML = `
    <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:20px;flex-wrap:wrap;gap:12px;">
        <h1 class="page-title" style="margin:0;">&#128218; Kurse</h1>
        <div style="display:flex;gap:8px;flex-wrap:wrap;">
            <button class="course-filter active" data-filter="all" style="padding:6px 14px;border-radius:20px;border:1px solid var(--border);background:var(--primary);color:#fff;font-size:13px;cursor:pointer;">Alle</button>
            <button class="course-filter" data-filter="available" style="padding:6px 14px;border-radius:20px;border:1px solid var(--border);background:transparent;color:var(--text);font-size:13px;cursor:pointer;">&#9989; Verfuegbar</button>
            <button class="course-filter" data-filter="locked" style="padding:6px 14px;border-radius:20px;border:1px solid var(--border);background:transparent;color:var(--text);font-size:13px;cursor:pointer;">&#128274; Premium</button>
        </div>
    </div>
    <div id="courses-grid"><div class="skeleton" style="height:400px;border-radius:12px;"></div></div>`;

    const data = await API.get('/courses');
    const courses = data?.courses || [];
    const grid = document.getElementById('courses-grid');

    if (!courses.length) {
        grid.innerHTML = '<div class="empty-state"><div class="icon">&#128218;</div><h3>Noch keine Kurse verfuegbar</h3><p class="text-muted">Dein Coach hat noch keine Kurse veroeffentlicht.</p></div>';
        return;
    }

    function renderCourses(filter) {
        let filtered = courses;
        if (filter === 'available') filtered = courses.filter(c => c.has_access);
        else if (filter === 'locked') filtered = courses.filter(c => !c.has_access);

        if (!filtered.length) {
            grid.innerHTML = `<div style="text-align:center;padding:48px;color:var(--text-muted);">Keine Kurse in dieser Kategorie.</div>`;
            return;
        }

        grid.innerHTML = `<div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(280px,1fr));gap:16px;">
            ${filtered.map(c => {
                const hasAccess = c.has_access;
                const videoCount = c.video_count || (c.video_ids ? (typeof c.video_ids === 'string' ? JSON.parse(c.video_ids) : c.video_ids).length : 0);
                const pct = c.progress_pct || 0;
                const price = c.price ? H.formatEur(c.price) : null;

                return `<div class="card" style="overflow:hidden;transition:transform .15s,box-shadow .15s;cursor:pointer;${!hasAccess ? 'opacity:.92;' : ''}"
                    onclick="${hasAccess ? `Router.navigate('/courses/${c.id}')` : ''}"
                    onmouseenter="this.style.transform='translateY(-3px)';this.style.boxShadow='0 8px 24px rgba(0,0,0,.15)'"
                    onmouseleave="this.style.transform='';this.style.boxShadow=''">
                    <div style="position:relative;overflow:hidden;">
                        ${c.thumbnail_url
                            ? `<img src="${H.esc(c.thumbnail_url)}" alt="${H.esc(c.title)}" style="width:100%;height:160px;object-fit:cover;display:block;" onerror="this.style.display='none';this.nextElementSibling.style.display='flex';">
                               <div style="width:100%;height:160px;background:linear-gradient(135deg,#1E40AF,#7C3AED);display:none;align-items:center;justify-content:center;font-size:48px;">&#128218;</div>`
                            : `<div style="width:100%;height:160px;background:linear-gradient(135deg,#1E40AF,#7C3AED);display:flex;align-items:center;justify-content:center;font-size:48px;">&#128218;</div>`}
                        <div style="position:absolute;top:10px;right:10px;">
                            ${hasAccess
                                ? (pct > 0 ? `<span style="background:#10B981;color:#fff;padding:4px 10px;border-radius:12px;font-size:11px;font-weight:600;">${pct}% erledigt</span>` : `<span style="background:#10B981;color:#fff;padding:4px 10px;border-radius:12px;font-size:11px;font-weight:600;">&#9989; Zugang</span>`)
                                : `<span style="background:#F59E0B;color:#fff;padding:4px 10px;border-radius:12px;font-size:11px;font-weight:600;">&#128274; Premium</span>`}
                        </div>
                        ${hasAccess && pct > 0 ? `<div style="position:absolute;bottom:0;left:0;right:0;height:4px;background:rgba(255,255,255,.2);"><div style="height:100%;width:${pct}%;background:#10B981;"></div></div>` : ''}
                    </div>
                    <div style="padding:14px 16px;">
                        <h3 style="font-size:16px;font-weight:700;margin:0 0 6px;line-height:1.3;">${H.esc(c.title)}</h3>
                        ${c.description ? `<p style="font-size:13px;color:var(--text-muted);margin:0 0 12px;display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical;overflow:hidden;">${H.esc(c.description)}</p>` : '<div style="margin-bottom:12px;"></div>'}
                        <div style="display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:6px;">
                            <span class="badge badge-neutral" style="font-size:11px;">&#127916; ${videoCount} Videos</span>
                            ${!hasAccess && price ? `<div style="font-size:16px;font-weight:700;color:var(--primary);">${price}</div>` : ''}
                        </div>
                        <div style="margin-top:12px;">
                            ${hasAccess
                                ? `<button class="btn btn-primary btn-block btn-sm" onclick="event.stopPropagation();Router.navigate('/courses/${c.id}')">${pct > 0 ? '&#9654; Fortsetzen' : '&#9654; Kurs starten'}</button>`
                                : `<button class="btn btn-sm btn-block course-buy-btn" data-id="${c.id}" data-provider="${c.payment_provider || 'none'}" style="background:linear-gradient(135deg,#F59E0B,#D97706);color:#fff;border:none;font-weight:600;" onclick="event.stopPropagation()">&#128275; Jetzt freischalten</button>`}
                        </div>
                    </div>
                </div>`;
            }).join('')}
        </div>`;

        grid.querySelectorAll('.course-buy-btn').forEach(btn => {
            btn.addEventListener('click', async () => {
                const cid = btn.dataset.id, provider = btn.dataset.provider;
                if (provider === 'stripe') {
                    btn.disabled = true; btn.innerHTML = '<span class="spinner-sm"></span>';
                    const res = await API.post('/credits/purchase', { course_id: cid });
                    if (res?.checkout_url) window.location.href = res.checkout_url;
                    else { btn.disabled = false; btn.textContent = '&#128275; Jetzt freischalten'; Toast.info('Checkout wird vorbereitet...'); }
                } else {
                    Toast.info('Kontaktiere den Admin fuer Zugang zu diesem Kurs.');
                }
            });
        });
    }

    renderCourses('all');

    el.querySelectorAll('.course-filter').forEach(btn => {
        btn.addEventListener('click', () => {
            el.querySelectorAll('.course-filter').forEach(b => { b.style.background = 'transparent'; b.style.color = 'var(--text)'; b.classList.remove('active'); });
            btn.style.background = 'var(--primary)'; btn.style.color = '#fff'; btn.classList.add('active');
            renderCourses(btn.dataset.filter);
        });
    });
}

// ═══════════════════════════════════════════════════
// ROUTES — Fixes + Overrides
// ═══════════════════════════════════════════════════
Router.add('/profile',           PageProfile,          { auth: true });
Router.add('/webinars',          PageWebinarList,       { auth: true });
Router.add('/courses',           PageCoursesV2,         { auth: true });
Router.add('/vsl/:id',           PageVslViewer,         { auth: false });
Router.add('/superadmin/audit',  PageSuperAdminAudit,   { auth: true, superadmin: true });
