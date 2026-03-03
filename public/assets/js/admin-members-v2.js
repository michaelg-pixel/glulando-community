/**
 * glulando SPA — Admin Members v2
 * Ersetzt PageAdminMembers aus app.js
 * Features:
 * - Mitglied manuell hinzufuegen (Zugangsdaten per Email)
 * - Suche + Level-Filter
 * - Inline Edit (Level, Status)
 * - Delete mit Bestaetigung
 * - Temp-Passwort-Anzeige nach Erstellung
 * - Subdomain-Anzeige + Start-Credits im Modal
 * - Member Detail Modal (Signup-Source, Consents, Credits, Activity)
 */

(function() {

let membersData = [];
let searchTerm = '';
let levelFilter = '';

async function loadMembers() {
    let url = '/admin/members?limit=50';
    if (searchTerm) url += '&search=' + encodeURIComponent(searchTerm);
    if (levelFilter) url += '&level=' + encodeURIComponent(levelFilter);
    const data = await API.get(url);
    membersData = data?.members || [];
    return data;
}

// ═══════════════════════════════════════════
// MEMBER DETAIL MODAL
// ═══════════════════════════════════════════

const sourceLabels = { webinar: 'Webinar', vsl: 'VSL', landing_page: 'Landing Page', direct: 'Direkt', admin: 'Admin' };
const consentLabels = { tos: 'AGB', datenschutz: 'Datenschutz', avv: 'AVV', marketing_email: 'Marketing E-Mail', cookie_analytics: 'Analytics Cookies', cookie_marketing: 'Marketing Cookies' };

function fmtDate(d) { return d ? new Date(d).toLocaleString('de-DE', { day:'2-digit', month:'2-digit', year:'numeric', hour:'2-digit', minute:'2-digit' }) : '–'; }

async function showMemberDetail(id) {
    document.getElementById('member-detail-modal')?.remove();
    const data = await API.get(`/admin/members/${id}/detail`);
    if (!data?.member) { Toast.error('Mitglied nicht gefunden'); return; }
    const m = data.member, src = data.signup_source, cr = data.credits, act = data.activity;

    const modal = document.createElement('div');
    modal.id = 'member-detail-modal';
    modal.style.cssText = 'position:fixed;inset:0;z-index:9999;display:flex;align-items:center;justify-content:center;background:rgba(0,0,0,0.5);padding:16px;';
    modal.innerHTML = `
    <div style="background:var(--card-bg,#fff);border-radius:12px;width:100%;max-width:600px;max-height:90vh;overflow-y:auto;box-shadow:0 20px 60px rgba(0,0,0,0.3);">
        <div style="padding:20px 24px;border-bottom:1px solid var(--border-color,#e2e8f0);display:flex;justify-content:space-between;align-items:center;position:sticky;top:0;background:var(--card-bg,#fff);z-index:1;border-radius:12px 12px 0 0;">
            <div>
                <h2 style="margin:0;font-size:18px;">${H.esc(m.first_name||'')} ${H.esc(m.last_name||'')}</h2>
                <p class="text-sm text-muted" style="margin:2px 0 0;">${H.esc(m.email)}</p>
            </div>
            <button class="btn btn-ghost btn-sm close-detail" style="font-size:20px;">✕</button>
        </div>
        <div style="padding:20px 24px;">

            <!-- Basis-Info -->
            <div style="display:grid;grid-template-columns:1fr 1fr;gap:12px;margin-bottom:20px;">
                <div class="card" style="padding:12px;margin:0;">
                    <p class="text-xs text-muted" style="margin:0 0 2px;">Status</p>
                    <span class="badge ${m.status==='active'?'badge-success':m.status==='banned'?'badge-danger':'badge-warning'}">${m.status||'active'}</span>
                </div>
                <div class="card" style="padding:12px;margin:0;">
                    <p class="text-xs text-muted" style="margin:0 0 2px;">Access-Level</p>
                    <strong>${m.access_level||'free'}</strong>
                </div>
                <div class="card" style="padding:12px;margin:0;">
                    <p class="text-xs text-muted" style="margin:0 0 2px;">Registriert</p>
                    <span class="text-sm">${fmtDate(m.created_at)}</span>
                </div>
                <div class="card" style="padding:12px;margin:0;">
                    <p class="text-xs text-muted" style="margin:0 0 2px;">Letzter Login</p>
                    <span class="text-sm">${fmtDate(m.last_login_at)}</span>
                </div>
            </div>

            <!-- Signup Source -->
            <div class="card" style="padding:14px;margin:0 0 16px;">
                <h4 style="margin:0 0 8px;font-size:14px;">📍 Herkunft / Signup-Source</h4>
                <div style="display:flex;flex-wrap:wrap;gap:8px 16px;">
                    <div><span class="text-xs text-muted">Quelle:</span> <strong>${sourceLabels[src?.type]||src?.type||'Direkt'}</strong></div>
                    ${src?.name ? `<div><span class="text-xs text-muted">Name:</span> ${H.esc(src.name)}</div>` : ''}
                    ${src?.utm?.source ? `<div><span class="text-xs text-muted">UTM Source:</span> ${H.esc(src.utm.source)}</div>` : ''}
                    ${src?.utm?.medium ? `<div><span class="text-xs text-muted">UTM Medium:</span> ${H.esc(src.utm.medium)}</div>` : ''}
                    ${src?.utm?.campaign ? `<div><span class="text-xs text-muted">UTM Campaign:</span> ${H.esc(src.utm.campaign)}</div>` : ''}
                </div>
            </div>

            <!-- Credits -->
            <div class="card" style="padding:14px;margin:0 0 16px;">
                <h4 style="margin:0 0 8px;font-size:14px;">💰 Credits</h4>
                <div style="display:grid;grid-template-columns:1fr 1fr 1fr;gap:8px;text-align:center;">
                    <div><p class="text-xs text-muted" style="margin:0;">Guthaben</p><strong style="font-size:18px;color:var(--primary,#1E40AF);">${cr?.balance??0}</strong></div>
                    <div><p class="text-xs text-muted" style="margin:0;">Gekauft</p><strong style="font-size:18px;">${cr?.total_purchased??0}</strong></div>
                    <div><p class="text-xs text-muted" style="margin:0;">Verbraucht</p><strong style="font-size:18px;">${cr?.total_used??0}</strong></div>
                </div>
            </div>

            <!-- Aktivitaet -->
            <div class="card" style="padding:14px;margin:0 0 16px;">
                <h4 style="margin:0 0 8px;font-size:14px;">📊 Aktivitaet</h4>
                <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(80px,1fr));gap:8px;text-align:center;">
                    <div><p class="text-xs text-muted" style="margin:0;">Posts</p><strong>${act?.posts_count??0}</strong></div>
                    <div><p class="text-xs text-muted" style="margin:0;">Kommentare</p><strong>${act?.comments_count??0}</strong></div>
                    <div><p class="text-xs text-muted" style="margin:0;">Chats</p><strong>${act?.chat_messages??0}</strong></div>
                    <div><p class="text-xs text-muted" style="margin:0;">Kurse</p><strong>${act?.courses_enrolled??0}</strong></div>
                    <div><p class="text-xs text-muted" style="margin:0;">Abgeschl.</p><strong>${act?.courses_completed??0}</strong></div>
                </div>
            </div>

            <!-- Webinare -->
            ${(data.webinars?.length) ? `
            <div class="card" style="padding:14px;margin:0 0 16px;">
                <h4 style="margin:0 0 8px;font-size:14px;">🎥 Webinar-Registrierungen</h4>
                ${data.webinars.map(w => `
                    <div style="display:flex;justify-content:space-between;padding:6px 0;border-bottom:1px solid var(--border-color,#e2e8f0);">
                        <span class="text-sm">${H.esc(w.title)}</span>
                        <div class="text-sm">
                            <span class="text-muted">${fmtDate(w.registered_at)}</span>
                            ${w.attended ? '<span class="badge badge-success" style="margin-left:6px;">Teilgenommen</span>' : '<span class="badge badge-warning" style="margin-left:6px;">Nicht teilgenommen</span>'}
                        </div>
                    </div>
                `).join('')}
            </div>` : ''}

            <!-- Rechtliche Nachweise / Consents -->
            <div class="card" style="padding:14px;margin:0 0 16px;">
                <h4 style="margin:0 0 8px;font-size:14px;">📜 Rechtliche Nachweise (Consents)</h4>
                ${(data.consents?.length) ? `
                <div style="overflow-x:auto;">
                    <table style="width:100%;font-size:13px;">
                        <thead><tr>
                            <th style="padding:6px 8px;text-align:left;">Typ</th>
                            <th style="padding:6px 8px;">Aktion</th>
                            <th style="padding:6px 8px;">Version</th>
                            <th style="padding:6px 8px;">IP</th>
                            <th style="padding:6px 8px;">Datum</th>
                        </tr></thead>
                        <tbody>
                        ${data.consents.map(c => `
                            <tr>
                                <td style="padding:6px 8px;"><strong>${consentLabels[c.consent_type]||c.consent_type}</strong></td>
                                <td style="padding:6px 8px;text-align:center;">
                                    <span class="badge ${c.action==='accepted'?'badge-success':'badge-danger'}">${c.action==='accepted'?'Akzeptiert':'Widerrufen'}</span>
                                </td>
                                <td style="padding:6px 8px;text-align:center;" class="text-muted">${H.esc(c.version||'–')}</td>
                                <td style="padding:6px 8px;" class="text-muted text-xs">${H.esc(c.ip_address||'–')}</td>
                                <td style="padding:6px 8px;" class="text-muted">${fmtDate(c.created_at)}</td>
                            </tr>
                        `).join('')}
                        </tbody>
                    </table>
                </div>
                ` : '<p class="text-sm text-muted" style="margin:4px 0 0;">Keine Consent-Eintraege vorhanden.</p>'}
            </div>

            <!-- Email Opt-Ins -->
            ${(data.opt_ins?.length) ? `
            <div class="card" style="padding:14px;margin:0;">
                <h4 style="margin:0 0 8px;font-size:14px;">📧 E-Mail Opt-Ins</h4>
                ${data.opt_ins.map(o => `
                    <div style="display:flex;justify-content:space-between;padding:6px 0;border-bottom:1px solid var(--border-color,#e2e8f0);">
                        <span class="text-sm">${H.esc(o.opt_in_type)}</span>
                        <div class="text-sm">
                            ${o.confirmed ? `<span class="badge badge-success">Bestaetigt ${fmtDate(o.confirmed_at)}</span>` : '<span class="badge badge-warning">Unbestaetigt</span>'}
                        </div>
                    </div>
                `).join('')}
            </div>` : ''}

        </div>
    </div>`;
    document.body.appendChild(modal);
    modal.querySelector('.close-detail').addEventListener('click', () => modal.remove());
    modal.addEventListener('click', (e) => { if (e.target === modal) modal.remove(); });
}

// ═══════════════════════════════════════════
// TABLE RENDER
// ═══════════════════════════════════════════

function renderTable(data) {
    const members = data?.members || [];
    const total = data?.pagination?.total || members.length;
    const list = document.getElementById('members-list');
    if (!list) return;

    list.innerHTML = `
    <div class="card">
        <div class="card-body" style="padding:12px 16px;">
            <div class="flex gap-3 items-center" style="flex-wrap:wrap;">
                <input class="form-input" id="member-search" type="search"
                    placeholder="Name oder Email suchen..."
                    value="${H.esc(searchTerm)}"
                    style="flex:1;min-width:200px;">
                <select class="form-input" id="member-level-filter" style="width:auto;min-width:120px;">
                    <option value="">Alle Level</option>
                    <option value="free" ${levelFilter==='free'?'selected':''}>Free</option>
                    <option value="member" ${levelFilter==='member'?'selected':''}>Member</option>
                    <option value="premium" ${levelFilter==='premium'?'selected':''}>Premium</option>
                </select>
                <span class="text-sm text-muted">${total} Mitglieder</span>
            </div>
        </div>
        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>Name</th>
                        <th>E-Mail</th>
                        <th>Level</th>
                        <th>Status</th>
                        <th>Registriert</th>
                        <th style="width:120px;">Aktionen</th>
                    </tr>
                </thead>
                <tbody>
                    ${members.map(m => `
                    <tr>
                        <td><a href="#" class="member-detail-link font-semibold" data-id="${m.id}" style="color:var(--primary,#1E40AF);text-decoration:none;">${H.esc(H.fullName(m))}</a></td>
                        <td>${H.esc(m.email)}</td>
                        <td>
                            <select class="form-input member-level-select" data-id="${m.id}" style="padding:4px 8px;font-size:13px;width:auto;">
                                <option value="free" ${m.access_level==='free'?'selected':''}>Free</option>
                                <option value="member" ${m.access_level==='member'?'selected':''}>Member</option>
                                <option value="premium" ${m.access_level==='premium'?'selected':''}>Premium</option>
                            </select>
                        </td>
                        <td>
                            <span class="badge ${m.status==='active'?'badge-success':m.status==='banned'?'badge-danger':'badge-warning'}">${m.status||'active'}</span>
                        </td>
                        <td class="text-muted text-sm">${m.created_at ? new Date(m.created_at).toLocaleDateString('de-DE') : '-'}</td>
                        <td>
                            <div class="flex gap-1">
                                <button class="btn btn-ghost btn-sm member-detail-btn" data-id="${m.id}" title="Details">👁️</button>
                                <button class="btn btn-ghost btn-sm member-ban" data-id="${m.id}" data-status="${m.status||'active'}" title="${m.status==='banned'?'Entsperren':'Sperren'}">
                                    ${m.status==='banned'?'🔓':'🔒'}
                                </button>
                                <button class="btn btn-ghost btn-sm member-delete" data-id="${m.id}" data-name="${H.esc(H.fullName(m))}" title="Loeschen">🗑️</button>
                            </div>
                        </td>
                    </tr>`).join('') || '<tr><td colspan="6" style="text-align:center;padding:32px;" class="text-muted">Keine Mitglieder gefunden</td></tr>'}
                </tbody>
            </table>
        </div>
    </div>`;

    let searchTimer;
    document.getElementById('member-search')?.addEventListener('input', (e) => {
        clearTimeout(searchTimer);
        searchTimer = setTimeout(async () => {
            searchTerm = e.target.value.trim();
            const d = await loadMembers();
            renderTable(d);
        }, 400);
    });

    document.getElementById('member-level-filter')?.addEventListener('change', async (e) => {
        levelFilter = e.target.value;
        const d = await loadMembers();
        renderTable(d);
    });

    // Detail links + buttons
    document.querySelectorAll('.member-detail-link, .member-detail-btn').forEach(el => {
        el.addEventListener('click', (e) => { e.preventDefault(); showMemberDetail(el.dataset.id); });
    });

    document.querySelectorAll('.member-level-select').forEach(sel => {
        sel.addEventListener('change', async (e) => {
            const res = await API.patch(`/admin/members/${e.target.dataset.id}`, { access_level: e.target.value });
            if (res) Toast.success('Level aktualisiert');
        });
    });

    document.querySelectorAll('.member-ban').forEach(btn => {
        btn.addEventListener('click', async () => {
            const newStatus = btn.dataset.status === 'banned' ? 'active' : 'banned';
            const res = await API.patch(`/admin/members/${btn.dataset.id}`, { status: newStatus });
            if (res) { Toast.success(newStatus === 'banned' ? 'Gesperrt' : 'Entsperrt'); const d = await loadMembers(); renderTable(d); }
        });
    });

    document.querySelectorAll('.member-delete').forEach(btn => {
        btn.addEventListener('click', async () => {
            if (!confirm(`"${btn.dataset.name}" wirklich loeschen? Diese Aktion kann nicht rueckgaengig gemacht werden.`)) return;
            const res = await API.del(`/admin/members/${btn.dataset.id}`);
            if (res) { Toast.success('Mitglied geloescht'); const d = await loadMembers(); renderTable(d); }
        });
    });
}

// ═══════════════════════════════════════════
// ADD MEMBER MODAL
// ═══════════════════════════════════════════

async function showAddMemberModal() {
    document.getElementById('add-member-modal')?.remove();
    const info = await API.get('/admin/members/add-info') || {};
    const subdomain = info.subdomain || location.hostname.split('.')[0];
    const defaultCredits = info.default_credits ?? 10;
    const loginDomain = subdomain + '.glulando.de';

    const modal = document.createElement('div');
    modal.id = 'add-member-modal';
    modal.style.cssText = 'position:fixed;inset:0;z-index:9999;display:flex;align-items:center;justify-content:center;background:rgba(0,0,0,0.5);padding:16px;';
    modal.innerHTML = `
    <div style="background:var(--card-bg,#fff);border-radius:12px;padding:24px;width:100%;max-width:480px;box-shadow:0 20px 60px rgba(0,0,0,0.3);max-height:90vh;overflow-y:auto;">
        <div class="flex justify-between items-center mb-3">
            <h2 style="margin:0;font-size:20px;">Mitglied hinzufuegen</h2>
            <button class="btn btn-ghost btn-sm" id="close-add-modal" style="font-size:20px;">✕</button>
        </div>
        <div style="background:var(--bg-secondary,#f1f5f9);border-radius:8px;padding:10px 14px;margin-bottom:16px;">
            <p class="text-sm text-muted" style="margin:0;">Community: <strong>${H.esc(loginDomain)}</strong></p>
        </div>
        <div id="add-member-form-area">
            <div class="form-group">
                <label class="form-label">Vorname *</label>
                <input class="form-input" id="add-first-name" placeholder="Max" autofocus>
            </div>
            <div class="form-group">
                <label class="form-label">Nachname</label>
                <input class="form-input" id="add-last-name" placeholder="Mustermann">
            </div>
            <div class="form-group">
                <label class="form-label">E-Mail *</label>
                <input class="form-input" type="email" id="add-email" placeholder="max@beispiel.de">
            </div>
            <div style="display:flex;gap:12px;">
                <div class="form-group" style="flex:1;">
                    <label class="form-label">Access-Level</label>
                    <select class="form-input" id="add-level">
                        <option value="free">Free</option>
                        <option value="member">Member</option>
                        <option value="premium">Premium</option>
                    </select>
                </div>
                <div class="form-group" style="flex:1;">
                    <label class="form-label">Start-Credits</label>
                    <input class="form-input" type="number" id="add-credits" min="0" max="99999" value="${defaultCredits}">
                </div>
            </div>
            <p class="text-sm text-muted" style="margin:8px 0 16px;">
                Zugangsdaten werden per E-Mail an <strong>${H.esc(loginDomain)}/login</strong> gesendet.
            </p>
            <button class="btn btn-primary btn-block btn-lg" id="submit-add-member">
                Mitglied anlegen & E-Mail senden
            </button>
        </div>
        <div id="add-member-success" class="hidden" style="text-align:center;padding:16px 0;">
            <div style="font-size:48px;margin-bottom:12px;">✅</div>
            <h3 style="margin:0 0 8px;">Mitglied angelegt!</h3>
            <p class="text-muted" id="success-email-info"></p>
            <div style="background:var(--bg-secondary,#f1f5f9);border-radius:8px;padding:16px;margin:16px 0;">
                <p class="text-sm text-muted" style="margin:0 0 4px;">Temporaeres Passwort (Backup):</p>
                <code id="temp-pw-display" style="font-size:18px;letter-spacing:2px;color:var(--primary,#1E40AF);"></code>
            </div>
            <p class="text-sm text-muted" id="success-credits-info"></p>
            <button class="btn btn-primary btn-block mt-4" id="close-success-modal">Fertig</button>
        </div>
    </div>`;
    document.body.appendChild(modal);

    const closeModal = () => modal.remove();
    document.getElementById('close-add-modal').addEventListener('click', closeModal);
    document.getElementById('close-success-modal')?.addEventListener('click', async () => {
        closeModal(); const d = await loadMembers(); renderTable(d);
    });
    modal.addEventListener('click', (e) => { if (e.target === modal) closeModal(); });

    document.getElementById('submit-add-member').addEventListener('click', async () => {
        const firstName = document.getElementById('add-first-name').value.trim();
        const lastName = document.getElementById('add-last-name').value.trim();
        const email = document.getElementById('add-email').value.trim();
        const level = document.getElementById('add-level').value;
        const credits = parseInt(document.getElementById('add-credits').value) || 0;
        if (!firstName) { Toast.error('Vorname ist erforderlich'); return; }
        if (!email) { Toast.error('E-Mail ist erforderlich'); return; }
        const btn = document.getElementById('submit-add-member');
        btn.disabled = true;
        btn.innerHTML = '<span class="spinner-sm"></span> Wird angelegt...';
        const res = await API.post('/admin/members', { first_name: firstName, last_name: lastName, email, access_level: level, initial_credits: credits });
        if (res) {
            document.getElementById('add-member-form-area').classList.add('hidden');
            document.getElementById('add-member-success').classList.remove('hidden');
            document.getElementById('success-email-info').textContent = 'Zugangsdaten wurden an ' + email + ' gesendet.';
            document.getElementById('temp-pw-display').textContent = res.temp_password || '(siehe E-Mail)';
            const granted = res.credits_granted ?? credits;
            document.getElementById('success-credits-info').textContent = granted > 0 ? granted + ' Credits wurden gutgeschrieben.' : 'Keine Start-Credits vergeben.';
        } else { btn.disabled = false; btn.textContent = 'Mitglied anlegen & E-Mail senden'; }
    });

    ['add-first-name', 'add-last-name', 'add-email'].forEach(id => {
        document.getElementById(id)?.addEventListener('keydown', (e) => {
            if (e.key === 'Enter') document.getElementById('submit-add-member')?.click();
        });
    });
}

// ═══════════════════════════════════════════
// PAGE INIT
// ═══════════════════════════════════════════

window.PageAdminMembers = async function(_, el) {
    Layout.setTitle('Mitglieder');
    searchTerm = ''; levelFilter = '';
    el.innerHTML = `
        <div class="flex justify-between items-center mb-4">
            <h1 class="page-title" style="margin:0">Mitglieder</h1>
            <div class="flex gap-2">
                <button class="btn btn-secondary btn-sm" id="export-members-btn">📥 Export</button>
                <button class="btn btn-primary" id="add-member-btn">${icon('plus')} Mitglied hinzufuegen</button>
            </div>
        </div>
        <div id="members-list"><div class="skeleton" style="height:300px"></div></div>`;
    if (typeof initAdminTutorialBanner === 'function') await initAdminTutorialBanner(el);
    const data = await loadMembers();
    renderTable(data);
    document.getElementById('add-member-btn')?.addEventListener('click', showAddMemberModal);
    document.getElementById('export-members-btn')?.addEventListener('click', async () => {
        const res = await API.get('/admin/members/export');
        if (!res?.members) return;
        const rows = [['Email','Name','Vorname','Nachname','Level','Status','Letzter Login','Registriert']];
        res.members.forEach(m => rows.push([m.email, m.name, m.first_name||'', m.last_name||'', m.access_level, m.status, m.last_login_at||'', m.created_at]));
        const csv = rows.map(r => r.map(c => '"' + String(c||'').replace(/"/g,'""') + '"').join(',')).join('\n');
        const blob = new Blob(['\uFEFF' + csv], { type: 'text/csv;charset=utf-8;' });
        const url = URL.createObjectURL(blob);
        const a = document.createElement('a'); a.href = url; a.download = 'mitglieder_' + new Date().toISOString().slice(0,10) + '.csv';
        a.click(); URL.revokeObjectURL(url);
        Toast.success('CSV exportiert!');
    });
};

if (typeof Router !== 'undefined') {
    Router.add('/admin/members', window.PageAdminMembers, { auth: true, admin: true });
}

})();
