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
                        <td class="font-semibold">${H.esc(H.fullName(m))}</td>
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

async function showAddMemberModal() {
    document.getElementById('add-member-modal')?.remove();

    // Subdomain + Default-Credits laden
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
        closeModal();
        const d = await loadMembers();
        renderTable(d);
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

        const res = await API.post('/admin/members', {
            first_name: firstName,
            last_name: lastName,
            email: email,
            access_level: level,
            initial_credits: credits,
        });

        if (res) {
            document.getElementById('add-member-form-area').classList.add('hidden');
            document.getElementById('add-member-success').classList.remove('hidden');
            document.getElementById('success-email-info').textContent = 'Zugangsdaten wurden an ' + email + ' gesendet.';
            document.getElementById('temp-pw-display').textContent = res.temp_password || '(siehe E-Mail)';
            const granted = res.credits_granted ?? credits;
            document.getElementById('success-credits-info').textContent = granted > 0 ? granted + ' Credits wurden gutgeschrieben.' : 'Keine Start-Credits vergeben.';
        } else {
            btn.disabled = false;
            btn.textContent = 'Mitglied anlegen & E-Mail senden';
        }
    });

    ['add-first-name', 'add-last-name', 'add-email'].forEach(id => {
        document.getElementById(id)?.addEventListener('keydown', (e) => {
            if (e.key === 'Enter') document.getElementById('submit-add-member')?.click();
        });
    });
}

window.PageAdminMembers = async function(_, el) {
    Layout.setTitle('Mitglieder');
    searchTerm = '';
    levelFilter = '';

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
