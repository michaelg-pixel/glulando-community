/**
 * glulando SPA — Admin Members v2
 * Features: Extended table, Credits, AVV + Download, Login-As, Detail Modal
 */

(function() {

let membersData = [];
let searchTerm = '';
let levelFilter = '';

async function loadMembers() {
    let url = '/admin/members/extended?limit=50';
    if (searchTerm) url += '&search=' + encodeURIComponent(searchTerm);
    if (levelFilter) url += '&level=' + encodeURIComponent(levelFilter);
    const data = await API.get(url);
    membersData = data?.members || [];
    return data;
}

const sourceLabels = { webinar: 'Webinar', vsl: 'VSL', landing_page: 'Landing Page', direct: 'Direkt', admin: 'Admin' };
const consentLabels = { tos: 'AGB', datenschutz: 'Datenschutz', avv: 'AVV', marketing_email: 'Marketing E-Mail', cookie_analytics: 'Analytics Cookies', cookie_marketing: 'Marketing Cookies' };
function fmtDate(d) { return d ? new Date(d).toLocaleString('de-DE', { day:'2-digit', month:'2-digit', year:'numeric', hour:'2-digit', minute:'2-digit' }) : '–'; }

// Dark-Mode-aware box style für Modal-Sections
const boxStyle = 'padding:12px 14px;margin:0;border-radius:8px;border:1px solid var(--border-color,#e2e8f0);background:var(--bg-secondary,#f8fafc);';
const sectionStyle = 'padding:14px 16px;margin:0 0 16px;border-radius:10px;border:1px solid var(--border-color,#e2e8f0);background:var(--bg-secondary,#f8fafc);';

// ═══════════════════════════════════════════
// AVV DOWNLOAD (Print-to-PDF)
// ═══════════════════════════════════════════

async function downloadAvv(memberId) {
    const res = await API.get(`/admin/members/${memberId}/avv-download`);
    if (!res) { Toast.error('AVV-Daten nicht gefunden'); return; }
    if (!res.consent_exists) { Toast.error('Dieser Member hat den AVV noch nicht akzeptiert.'); return; }
    const html = `<!DOCTYPE html><html lang="de"><head><meta charset="utf-8">
<title>AVV – ${res.member_name}</title>
<style>
    @media print { body{margin:0} .no-print{display:none!important} }
    body{font-family:-apple-system,BlinkMacSystemFont,"Segoe UI",sans-serif;max-width:800px;margin:0 auto;padding:40px 32px;color:#1e293b;line-height:1.6;font-size:14px}
    .header{border-bottom:3px solid #1E40AF;padding-bottom:20px;margin-bottom:30px}
    .header h1{margin:0;font-size:22px;color:#1E40AF} .header p{margin:4px 0 0;color:#64748b;font-size:13px}
    .meta-box{background:#f8fafc;border:1px solid #e2e8f0;border-radius:8px;padding:16px 20px;margin-bottom:24px}
    .meta-row{display:flex;justify-content:space-between;padding:4px 0} .meta-label{color:#64748b;font-size:13px} .meta-value{font-weight:600}
    .avv-content{margin:24px 0} .consent-proof{margin-top:40px;border-top:2px solid #e2e8f0;padding-top:20px}
    .consent-proof h3{color:#1E40AF;margin:0 0 12px}
    .stamp{display:inline-block;border:2px solid #22c55e;color:#22c55e;padding:8px 20px;border-radius:6px;font-weight:700;font-size:16px;text-transform:uppercase;margin-top:16px}
    .btn-print{position:fixed;bottom:24px;right:24px;background:#1E40AF;color:#fff;border:none;padding:12px 24px;border-radius:8px;font-size:15px;cursor:pointer;box-shadow:0 4px 12px rgba(0,0,0,0.2)}
</style></head><body>
<div class="header"><h1>${res.avv_title}</h1><p>${res.company_name} – ${new Date().toLocaleDateString('de-DE')}</p></div>
<div class="meta-box">
    <div class="meta-row"><span class="meta-label">Member:</span><span class="meta-value">${res.member_name}</span></div>
    <div class="meta-row"><span class="meta-label">E-Mail:</span><span class="meta-value">${res.member_email}</span></div>
    <div class="meta-row"><span class="meta-label">Mitglied seit:</span><span class="meta-value">${res.member_since}</span></div>
    <div class="meta-row"><span class="meta-label">AVV Version:</span><span class="meta-value">${res.avv_version}</span></div>
</div>
<div class="avv-content">${res.avv_content}</div>
<div class="consent-proof"><h3>Nachweis der elektronischen Zustimmung</h3>
<div class="meta-box">
    <div class="meta-row"><span class="meta-label">Akzeptiert am:</span><span class="meta-value">${res.consent_date||'–'}</span></div>
    <div class="meta-row"><span class="meta-label">IP-Adresse:</span><span class="meta-value">${res.consent_ip}</span></div>
    <div class="meta-row"><span class="meta-label">Version:</span><span class="meta-value">${res.avv_version}</span></div>
</div><div class="stamp">✓ Elektronisch akzeptiert</div></div>
<button class="btn-print no-print" onclick="window.print()">📄 Als PDF drucken</button>
</body></html>`;
    const w = window.open('', '_blank'); w.document.write(html); w.document.close();
}

// ═══════════════════════════════════════════
// MEMBER DETAIL MODAL (Dark-Mode optimiert)
// ═══════════════════════════════════════════

async function showMemberDetail(id) {
    document.getElementById('member-detail-modal')?.remove();
    const data = await API.get(`/admin/members/${id}/detail`);
    if (!data?.member) { Toast.error('Mitglied nicht gefunden'); return; }
    const m = data.member, src = data.signup_source, cr = data.credits, act = data.activity;

    const modal = document.createElement('div');
    modal.id = 'member-detail-modal';
    modal.style.cssText = 'position:fixed;inset:0;z-index:9999;display:flex;align-items:center;justify-content:center;background:rgba(0,0,0,0.6);padding:16px;';
    modal.innerHTML = `
    <div style="background:var(--card-bg,#fff);border-radius:12px;width:100%;max-width:600px;max-height:90vh;overflow-y:auto;box-shadow:0 20px 60px rgba(0,0,0,0.4);color:var(--text-color,#1e293b);">
        <div style="padding:20px 24px;border-bottom:1px solid var(--border-color,#e2e8f0);display:flex;justify-content:space-between;align-items:center;position:sticky;top:0;background:var(--card-bg,#fff);z-index:1;border-radius:12px 12px 0 0;">
            <div>
                <h2 style="margin:0;font-size:18px;color:var(--text-color,#1e293b);">${H.esc(m.first_name||'')} ${H.esc(m.last_name||'')}</h2>
                <p style="margin:2px 0 0;font-size:13px;color:var(--text-muted,#94a3b8);">${H.esc(m.email)}</p>
            </div>
            <button class="btn btn-ghost btn-sm close-detail" style="font-size:20px;">✕</button>
        </div>
        <div style="padding:20px 24px;">
            <div style="display:grid;grid-template-columns:1fr 1fr;gap:10px;margin-bottom:16px;">
                <div style="${boxStyle}"><p style="margin:0 0 4px;font-size:11px;color:var(--text-muted,#94a3b8);text-transform:uppercase;letter-spacing:0.5px;">Status</p><span class="badge ${m.status==='active'?'badge-success':m.status==='banned'?'badge-danger':'badge-warning'}">${m.status||'active'}</span></div>
                <div style="${boxStyle}"><p style="margin:0 0 4px;font-size:11px;color:var(--text-muted,#94a3b8);text-transform:uppercase;letter-spacing:0.5px;">Level</p><strong style="color:var(--text-color,#1e293b);">${m.access_level||'free'}</strong></div>
                <div style="${boxStyle}"><p style="margin:0 0 4px;font-size:11px;color:var(--text-muted,#94a3b8);text-transform:uppercase;letter-spacing:0.5px;">Registriert</p><span style="font-size:13px;color:var(--text-color,#1e293b);">${fmtDate(m.created_at)}</span></div>
                <div style="${boxStyle}"><p style="margin:0 0 4px;font-size:11px;color:var(--text-muted,#94a3b8);text-transform:uppercase;letter-spacing:0.5px;">Letzter Login</p><span style="font-size:13px;color:var(--text-color,#1e293b);">${fmtDate(m.last_login_at)}</span></div>
            </div>

            <div style="${sectionStyle}">
                <h4 style="margin:0 0 8px;font-size:14px;color:var(--text-color,#1e293b);">📍 Herkunft</h4>
                <div style="display:flex;flex-wrap:wrap;gap:8px 16px;">
                    <div><span style="font-size:12px;color:var(--text-muted,#94a3b8);">Quelle:</span> <strong style="color:var(--text-color,#1e293b);">${sourceLabels[src?.type]||src?.type||'Direkt'}</strong></div>
                    ${src?.utm?.source?`<div><span style="font-size:12px;color:var(--text-muted,#94a3b8);">UTM:</span> <span style="color:var(--text-color,#1e293b);">${H.esc(src.utm.source)}</span></div>`:''}
                </div>
            </div>

            <div style="${sectionStyle}">
                <h4 style="margin:0 0 10px;font-size:14px;color:var(--text-color,#1e293b);">💰 Credits</h4>
                <div style="display:grid;grid-template-columns:1fr 1fr 1fr;gap:8px;text-align:center;">
                    <div><p style="margin:0;font-size:11px;color:var(--text-muted,#94a3b8);text-transform:uppercase;">Guthaben</p><strong style="font-size:20px;color:var(--primary,#3b82f6);">${cr?.balance??0}</strong></div>
                    <div><p style="margin:0;font-size:11px;color:var(--text-muted,#94a3b8);text-transform:uppercase;">Gekauft</p><strong style="font-size:20px;color:var(--text-color,#1e293b);">${cr?.total_purchased??0}</strong></div>
                    <div><p style="margin:0;font-size:11px;color:var(--text-muted,#94a3b8);text-transform:uppercase;">Verbraucht</p><strong style="font-size:20px;color:var(--text-color,#1e293b);">${cr?.total_used??0}</strong></div>
                </div>
            </div>

            <div style="${sectionStyle}">
                <h4 style="margin:0 0 10px;font-size:14px;color:var(--text-color,#1e293b);">📊 Aktivität</h4>
                <div style="display:grid;grid-template-columns:repeat(4,1fr);gap:8px;text-align:center;">
                    <div><p style="margin:0;font-size:11px;color:var(--text-muted,#94a3b8);">Posts</p><strong style="font-size:18px;color:var(--text-color,#1e293b);">${act?.posts_count??0}</strong></div>
                    <div><p style="margin:0;font-size:11px;color:var(--text-muted,#94a3b8);">Kommentare</p><strong style="font-size:18px;color:var(--text-color,#1e293b);">${act?.comments_count??0}</strong></div>
                    <div><p style="margin:0;font-size:11px;color:var(--text-muted,#94a3b8);">Chats</p><strong style="font-size:18px;color:var(--text-color,#1e293b);">${act?.chat_messages??0}</strong></div>
                    <div><p style="margin:0;font-size:11px;color:var(--text-muted,#94a3b8);">Kurse</p><strong style="font-size:18px;color:var(--text-color,#1e293b);">${act?.courses_enrolled??0}</strong></div>
                </div>
            </div>

            ${(data.consents?.length)?`
            <div style="${sectionStyle}">
                <h4 style="margin:0 0 8px;font-size:14px;color:var(--text-color,#1e293b);">📜 Consents</h4>
                <div style="overflow-x:auto;">
                    <table style="width:100%;font-size:13px;border-collapse:collapse;">
                        <thead><tr>
                            <th style="padding:6px 8px;text-align:left;color:var(--text-muted,#94a3b8);font-weight:500;border-bottom:1px solid var(--border-color,#e2e8f0);">Typ</th>
                            <th style="padding:6px 8px;text-align:center;color:var(--text-muted,#94a3b8);font-weight:500;border-bottom:1px solid var(--border-color,#e2e8f0);">Status</th>
                            <th style="padding:6px 8px;text-align:right;color:var(--text-muted,#94a3b8);font-weight:500;border-bottom:1px solid var(--border-color,#e2e8f0);">Datum</th>
                        </tr></thead>
                        <tbody>${data.consents.map(c=>`<tr>
                            <td style="padding:6px 8px;color:var(--text-color,#1e293b);"><strong>${consentLabels[c.consent_type]||c.consent_type}</strong></td>
                            <td style="padding:6px 8px;text-align:center;"><span class="badge ${c.action==='accepted'?'badge-success':'badge-danger'}">${c.action==='accepted'?'✓':'✗'}</span></td>
                            <td style="padding:6px 8px;text-align:right;color:var(--text-muted,#94a3b8);">${fmtDate(c.created_at)}</td>
                        </tr>`).join('')}</tbody>
                    </table>
                </div>
            </div>`:''}

            <button class="btn btn-secondary btn-sm btn-block avv-dl-modal" data-id="${m.id}" style="margin-top:4px;">📄 AVV herunterladen</button>
        </div>
    </div>`;
    document.body.appendChild(modal);
    modal.querySelector('.close-detail').addEventListener('click', () => modal.remove());
    modal.addEventListener('click', (e) => { if (e.target === modal) modal.remove(); });
    modal.querySelector('.avv-dl-modal')?.addEventListener('click', () => downloadAvv(m.id));
}

// ═══════════════════════════════════════════
// LOGIN AS MEMBER
// ═══════════════════════════════════════════

async function loginAsMember(id, name) {
    const res = await API.post(`/admin/members/${id}/login-as`);
    if (!res?.token) { Toast.error('Login fehlgeschlagen'); return; }
    window.open(res.url + '?imp_token=' + encodeURIComponent(res.token), '_blank');
    Toast.success(`Als ${res.member} eingeloggt (neuer Tab)`);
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
                <input class="form-input" id="member-search" type="search" placeholder="Name oder Email suchen..." value="${H.esc(searchTerm)}" style="flex:1;min-width:200px;">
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
                <thead><tr>
                    <th>Name</th><th class="hide-mobile">E-Mail</th><th>Level</th><th>Status</th>
                    <th class="hide-mobile">AVV</th><th class="hide-mobile">Credits</th>
                    <th class="hide-mobile">Registriert</th><th style="width:150px;">Aktionen</th>
                </tr></thead>
                <tbody>
                    ${members.map(m => {
                        const avvOk = parseInt(m.avv_accepted) > 0;
                        return `<tr>
                        <td>
                            <a href="#" class="member-detail-link font-semibold" data-id="${m.id}" style="color:inherit;text-decoration:none;">${H.esc(H.fullName(m))}</a>
                            <div class="text-xs text-muted show-mobile">${H.esc(m.email)}</div>
                        </td>
                        <td class="hide-mobile text-sm">${H.esc(m.email)}</td>
                        <td><select class="form-input member-level-select" data-id="${m.id}" style="padding:4px 8px;font-size:13px;width:auto;"><option value="free" ${m.access_level==='free'?'selected':''}>Free</option><option value="member" ${m.access_level==='member'?'selected':''}>Member</option><option value="premium" ${m.access_level==='premium'?'selected':''}>Premium</option></select></td>
                        <td><span class="badge ${m.status==='active'?'badge-success':m.status==='banned'?'badge-danger':'badge-warning'}">${m.status||'active'}</span></td>
                        <td class="hide-mobile" style="text-align:center;">
                            ${avvOk
                                ? `<button class="btn btn-ghost btn-sm member-avv-dl" data-id="${m.id}" title="AVV herunterladen" style="color:#22c55e;">📄✓</button>`
                                : '<span title="AVV ausstehend" style="color:#ef4444;">✗</span>'}
                        </td>
                        <td class="hide-mobile" style="text-align:center;"><span class="badge" style="font-variant-numeric:tabular-nums;">${parseInt(m.credit_balance)||0}</span></td>
                        <td class="hide-mobile text-muted text-sm">${m.created_at ? new Date(m.created_at).toLocaleDateString('de-DE') : '-'}</td>
                        <td>
                            <div class="flex gap-1">
                                <button class="btn btn-ghost btn-sm member-detail-btn" data-id="${m.id}" title="Details">👁️</button>
                                <button class="btn btn-ghost btn-sm member-login-as" data-id="${m.id}" data-name="${H.esc(H.fullName(m))}" title="Als Member einloggen">🔑</button>
                                <button class="btn btn-ghost btn-sm member-ban" data-id="${m.id}" data-status="${m.status||'active'}" title="${m.status==='banned'?'Entsperren':'Sperren'}">${m.status==='banned'?'🔓':'🔒'}</button>
                                <button class="btn btn-ghost btn-sm member-delete" data-id="${m.id}" data-name="${H.esc(H.fullName(m))}" title="Loeschen">🗑️</button>
                            </div>
                        </td>
                    </tr>`;}).join('') || '<tr><td colspan="8" style="text-align:center;padding:32px;" class="text-muted">Keine Mitglieder gefunden</td></tr>'}
                </tbody>
            </table>
        </div>
    </div>
    <style>@media(max-width:768px){.hide-mobile{display:none!important}.show-mobile{display:block!important}}@media(min-width:769px){.show-mobile{display:none!important}}</style>`;

    let searchTimer;
    document.getElementById('member-search')?.addEventListener('input', (e) => {
        clearTimeout(searchTimer);
        searchTimer = setTimeout(async () => { searchTerm = e.target.value.trim(); renderTable(await loadMembers()); }, 400);
    });
    document.getElementById('member-level-filter')?.addEventListener('change', async (e) => { levelFilter = e.target.value; renderTable(await loadMembers()); });
    document.querySelectorAll('.member-detail-link, .member-detail-btn').forEach(el => {
        el.addEventListener('click', (e) => { e.preventDefault(); showMemberDetail(el.dataset.id); });
    });
    document.querySelectorAll('.member-avv-dl').forEach(btn => { btn.addEventListener('click', () => downloadAvv(btn.dataset.id)); });
    document.querySelectorAll('.member-login-as').forEach(btn => { btn.addEventListener('click', () => loginAsMember(btn.dataset.id, btn.dataset.name)); });
    document.querySelectorAll('.member-level-select').forEach(sel => {
        sel.addEventListener('change', async (e) => { if (await API.patch(`/admin/members/${e.target.dataset.id}`, { access_level: e.target.value })) Toast.success('Level aktualisiert'); });
    });
    document.querySelectorAll('.member-ban').forEach(btn => {
        btn.addEventListener('click', async () => {
            const s = btn.dataset.status === 'banned' ? 'active' : 'banned';
            if (await API.patch(`/admin/members/${btn.dataset.id}`, { status: s })) { Toast.success(s === 'banned' ? 'Gesperrt' : 'Entsperrt'); renderTable(await loadMembers()); }
        });
    });
    document.querySelectorAll('.member-delete').forEach(btn => {
        btn.addEventListener('click', async () => {
            if (!confirm(`"${btn.dataset.name}" wirklich loeschen?`)) return;
            if (await API.del(`/admin/members/${btn.dataset.id}`)) { Toast.success('Geloescht'); renderTable(await loadMembers()); }
        });
    });
}

// ═══════════════════════════════════════════
// ADD MEMBER MODAL
// ═══════════════════════════════════════════

async function showAddMemberModal() {
    document.getElementById('add-member-modal')?.remove();
    const info = await API.get('/admin/members/add-info') || {};
    const sub = info.subdomain || location.hostname.split('.')[0];
    const defCr = info.default_credits ?? 10;
    const dom = sub + '.glulando.de';
    const modal = document.createElement('div');
    modal.id = 'add-member-modal';
    modal.style.cssText = 'position:fixed;inset:0;z-index:9999;display:flex;align-items:center;justify-content:center;background:rgba(0,0,0,0.6);padding:16px;';
    modal.innerHTML = `
    <div style="background:var(--card-bg,#fff);border-radius:12px;padding:24px;width:100%;max-width:480px;box-shadow:0 20px 60px rgba(0,0,0,0.4);max-height:90vh;overflow-y:auto;color:var(--text-color,#1e293b);">
        <div class="flex justify-between items-center mb-3">
            <h2 style="margin:0;font-size:20px;color:var(--text-color,#1e293b);">Mitglied hinzufügen</h2>
            <button class="btn btn-ghost btn-sm" id="close-add-modal" style="font-size:20px;">✕</button>
        </div>
        <div style="background:var(--bg-secondary,#f1f5f9);border-radius:8px;padding:10px 14px;margin-bottom:16px;border:1px solid var(--border-color,#e2e8f0);">
            <p style="margin:0;font-size:13px;color:var(--text-muted,#94a3b8);">Community: <strong style="color:var(--text-color,#1e293b);">${H.esc(dom)}</strong></p>
        </div>
        <div id="add-member-form-area">
            <div class="form-group"><label class="form-label">Vorname *</label><input class="form-input" id="add-first-name" placeholder="Max" autofocus></div>
            <div class="form-group"><label class="form-label">Nachname</label><input class="form-input" id="add-last-name" placeholder="Mustermann"></div>
            <div class="form-group"><label class="form-label">E-Mail *</label><input class="form-input" type="email" id="add-email" placeholder="max@beispiel.de"></div>
            <div style="display:flex;gap:12px;">
                <div class="form-group" style="flex:1;"><label class="form-label">Level</label><select class="form-input" id="add-level"><option value="free">Free</option><option value="member">Member</option><option value="premium">Premium</option></select></div>
                <div class="form-group" style="flex:1;"><label class="form-label">Credits</label><input class="form-input" type="number" id="add-credits" min="0" max="99999" value="${defCr}"></div>
            </div>
            <p style="margin:8px 0 16px;font-size:13px;color:var(--text-muted,#94a3b8);">Zugangsdaten per E-Mail.</p>
            <button class="btn btn-primary btn-block btn-lg" id="submit-add-member">Anlegen & E-Mail senden</button>
        </div>
        <div id="add-member-success" class="hidden" style="text-align:center;padding:16px 0;">
            <div style="font-size:48px;margin-bottom:12px;">✅</div>
            <h3 style="margin:0 0 8px;color:var(--text-color,#1e293b);">Angelegt!</h3>
            <p style="color:var(--text-muted,#94a3b8);" id="success-email-info"></p>
            <div style="background:var(--bg-secondary,#f1f5f9);border:1px solid var(--border-color,#e2e8f0);border-radius:8px;padding:16px;margin:16px 0;">
                <p style="margin:0 0 4px;font-size:13px;color:var(--text-muted,#94a3b8);">Temp. Passwort:</p>
                <code id="temp-pw-display" style="font-size:18px;letter-spacing:2px;color:var(--primary,#3b82f6);"></code>
            </div>
            <p style="font-size:13px;color:var(--text-muted,#94a3b8);" id="success-credits-info"></p>
            <button class="btn btn-primary btn-block mt-4" id="close-success-modal">Fertig</button>
        </div>
    </div>`;
    document.body.appendChild(modal);
    const closeModal = () => modal.remove();
    document.getElementById('close-add-modal').addEventListener('click', closeModal);
    document.getElementById('close-success-modal')?.addEventListener('click', async () => { closeModal(); renderTable(await loadMembers()); });
    modal.addEventListener('click', (e) => { if (e.target === modal) closeModal(); });
    document.getElementById('submit-add-member').addEventListener('click', async () => {
        const fn = document.getElementById('add-first-name').value.trim();
        const em = document.getElementById('add-email').value.trim();
        if (!fn) { Toast.error('Vorname erforderlich'); return; }
        if (!em) { Toast.error('E-Mail erforderlich'); return; }
        const btn = document.getElementById('submit-add-member');
        btn.disabled = true; btn.innerHTML = '<span class="spinner-sm"></span> ...';
        const res = await API.post('/admin/members', { first_name: fn, last_name: document.getElementById('add-last-name').value.trim(), email: em, access_level: document.getElementById('add-level').value, initial_credits: parseInt(document.getElementById('add-credits').value) || 0 });
        if (res) {
            document.getElementById('add-member-form-area').classList.add('hidden');
            document.getElementById('add-member-success').classList.remove('hidden');
            document.getElementById('success-email-info').textContent = 'An ' + em + ' gesendet.';
            document.getElementById('temp-pw-display').textContent = res.temp_password || '(E-Mail)';
            document.getElementById('success-credits-info').textContent = (res.credits_granted ?? 0) > 0 ? res.credits_granted + ' Credits.' : '';
        } else { btn.disabled = false; btn.textContent = 'Anlegen & E-Mail senden'; }
    });
    ['add-first-name','add-last-name','add-email'].forEach(id => {
        document.getElementById(id)?.addEventListener('keydown', (e) => { if (e.key === 'Enter') document.getElementById('submit-add-member')?.click(); });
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
                <button class="btn btn-primary" id="add-member-btn">${icon('plus')} Hinzufügen</button>
            </div>
        </div>
        <div id="members-list"><div class="skeleton" style="height:300px"></div></div>`;
    if (typeof initAdminTutorialBanner === 'function') await initAdminTutorialBanner(el);
    renderTable(await loadMembers());
    document.getElementById('add-member-btn')?.addEventListener('click', showAddMemberModal);
    document.getElementById('export-members-btn')?.addEventListener('click', async () => {
        const res = await API.get('/admin/members/export');
        if (!res?.members) return;
        const rows = [['Email','Name','Level','Status','Letzter Login','Registriert']];
        res.members.forEach(m => rows.push([m.email, m.name, m.access_level, m.status, m.last_login_at||'', m.created_at]));
        const csv = rows.map(r => r.map(c => '"'+String(c||'').replace(/"/g,'""')+'"').join(',')).join('\n');
        const a = document.createElement('a'); a.href = URL.createObjectURL(new Blob(['\uFEFF'+csv], {type:'text/csv;charset=utf-8;'}));
        a.download = 'mitglieder_'+new Date().toISOString().slice(0,10)+'.csv'; a.click();
        Toast.success('CSV exportiert!');
    });
};

if (typeof Router !== 'undefined') Router.add('/admin/members', window.PageAdminMembers, { auth: true, admin: true });

})();
