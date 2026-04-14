/**
 * glulando SPA — Admin Members v3.2
 * v3.2: Light-Mode Modal, Push-Hinweis nach Anlegen
 */
(function() {

let membersData = [], searchTerm = '', levelFilter = '', subdomainFilter = '', availableSubdomains = [];
const isSA = () => State.user?.role === 'superadmin';
function fmtDate(d) { return d ? new Date(d).toLocaleString('de-DE', { day:'2-digit', month:'2-digit', year:'numeric', hour:'2-digit', minute:'2-digit' }) : '\u2013'; }

// Modal input style — immer hell
var IS = 'background:#fff;color:#1e293b;border:1px solid #e2e8f0;border-radius:8px;padding:10px 14px;font-size:14px;width:100%;box-sizing:border-box;outline:none;';
var ISF = IS + 'box-shadow:0 0 0 2px rgba(99,102,241,.15);border-color:#6366f1;';

async function loadMembers() {
    let url = '/admin/members/extended?limit=50';
    if (searchTerm) url += '&search=' + encodeURIComponent(searchTerm);
    if (levelFilter) url += '&level=' + encodeURIComponent(levelFilter);
    if (subdomainFilter && isSA()) url += '&subdomain=' + encodeURIComponent(subdomainFilter);
    const data = await API.get(url);
    membersData = data?.members || [];
    if (data?.subdomains) availableSubdomains = data.subdomains;
    return data;
}

function renderTable(data) {
    const members = data?.members || [];
    const total = data?.pagination?.total || members.length;
    const list = document.getElementById('members-list');
    if (!list) return;
    const sa = isSA();

    const subSelect = sa ? '<select class="form-input" id="member-sub-filter" style="width:auto;min-width:140px;"><option value="">Alle Communities</option>' +
        availableSubdomains.map(s => '<option value="' + H.esc(s.subdomain) + '"' + (subdomainFilter === s.subdomain ? ' selected' : '') + '>' + H.esc(s.subdomain) + '</option>').join('') + '</select>' : '';

    list.innerHTML =
    '<div class="card"><div class="card-body" style="padding:12px 16px;">' +
        '<div class="flex gap-3 items-center" style="flex-wrap:wrap;">' +
            '<input class="form-input" id="member-search" type="search" placeholder="Name oder E-Mail..." value="' + H.esc(searchTerm) + '" style="flex:1;min-width:160px;">' +
            '<select class="form-input" id="member-level-filter" style="width:auto;min-width:90px;">' +
                '<option value="">Alle</option><option value="free"' + (levelFilter === 'free' ? ' selected' : '') + '>Free</option>' +
                '<option value="member"' + (levelFilter === 'member' ? ' selected' : '') + '>Member</option>' +
                '<option value="premium"' + (levelFilter === 'premium' ? ' selected' : '') + '>Premium</option></select>' +
            subSelect + '<span class="text-sm text-muted">' + total + ' Mitglieder</span></div></div>' +
    '<div class="table-wrap"><table><thead><tr>' +
        '<th>Name</th>' + (sa ? '<th>Community</th>' : '') +
        '<th class="hide-mobile">E-Mail</th><th>Level</th><th>Status</th>' +
        '<th class="hide-mobile">IP</th><th class="hide-mobile">Registriert</th>' +
        '<th style="width:110px;">Aktionen</th></tr></thead><tbody>' +
    (members.length ? members.map(function(m) {
        var name = H.fullName(m);
        return '<tr>' +
            '<td><a href="#" class="member-detail-link font-semibold" data-id="' + m.id + '" style="color:inherit;text-decoration:none;">' + H.esc(name) + '</a>' +
                '<div class="text-xs text-muted show-mobile">' + H.esc(m.email) + '</div>' +
                (sa ? '<div class="text-xs show-mobile" style="color:var(--primary,#3b82f6);">' + H.esc(m.subdomain || '') + '</div>' : '') + '</td>' +
            (sa ? '<td class="text-sm">' + H.esc(m.subdomain || '\u2013') + '</td>' : '') +
            '<td class="hide-mobile text-sm">' + H.esc(m.email) + '</td>' +
            '<td><select class="form-input member-level-sel" data-id="' + m.id + '" style="padding:4px 8px;font-size:12px;width:auto;">' +
                '<option value="free"' + (m.access_level === 'free' ? ' selected' : '') + '>Free</option>' +
                '<option value="member"' + (m.access_level === 'member' ? ' selected' : '') + '>Member</option>' +
                '<option value="premium"' + (m.access_level === 'premium' ? ' selected' : '') + '>Premium</option></select></td>' +
            '<td><span class="badge ' + (m.status === 'active' ? 'badge-success' : m.status === 'banned' ? 'badge-danger' : 'badge-warning') + '">' + (m.status || 'active') + '</span></td>' +
            '<td class="hide-mobile text-sm text-muted" style="font-family:monospace;font-size:11px;">' + H.esc(m.registration_ip || '\u2013') + '</td>' +
            '<td class="hide-mobile text-sm text-muted">' + fmtDate(m.created_at) + '</td>' +
            '<td><div class="flex gap-1">' +
                '<button class="btn btn-ghost btn-sm member-detail-btn" data-id="' + m.id + '" title="Details">\uD83D\uDC41\uFE0F</button>' +
                '<button class="btn btn-ghost btn-sm member-ban" data-id="' + m.id + '" data-status="' + (m.status || 'active') + '" title="' + (m.status === 'banned' ? 'Entsperren' : 'Sperren') + '">' + (m.status === 'banned' ? '\uD83D\uDD13' : '\uD83D\uDD12') + '</button>' +
                '<button class="btn btn-ghost btn-sm member-del" data-id="' + m.id + '" data-name="' + H.esc(name) + '" title="L\u00f6schen">\uD83D\uDDD1\uFE0F</button>' +
            '</div></td></tr>';
    }).join('') : '<tr><td colspan="' + (sa ? 8 : 7) + '" style="text-align:center;padding:32px;" class="text-muted">Keine Mitglieder gefunden</td></tr>') +
    '</tbody></table></div></div>' +
    '<style>@media(max-width:768px){.hide-mobile{display:none!important}.show-mobile{display:block!important}}@media(min-width:769px){.show-mobile{display:none!important}}</style>';

    var st;
    document.getElementById('member-search')?.addEventListener('input', function(e) {
        clearTimeout(st); st = setTimeout(async function() { searchTerm = e.target.value.trim(); renderTable(await loadMembers()); }, 400);
    });
    document.getElementById('member-level-filter')?.addEventListener('change', async function(e) { levelFilter = e.target.value; renderTable(await loadMembers()); });
    document.getElementById('member-sub-filter')?.addEventListener('change', async function(e) { subdomainFilter = e.target.value; renderTable(await loadMembers()); });
    list.querySelectorAll('.member-detail-link,.member-detail-btn').forEach(function(el) {
        el.addEventListener('click', function(e) { e.preventDefault(); if (typeof showMemberDetailV2 === 'function') showMemberDetailV2(el.dataset.id); });
    });
    list.querySelectorAll('.member-level-sel').forEach(function(s) {
        s.addEventListener('change', async function(e) { if (await API.patch('/admin/members/' + e.target.dataset.id, { access_level: e.target.value })) Toast.success('Level aktualisiert'); });
    });
    list.querySelectorAll('.member-ban').forEach(function(b) {
        b.addEventListener('click', async function() {
            var s = b.dataset.status === 'banned' ? 'active' : 'banned';
            if (await API.patch('/admin/members/' + b.dataset.id, { status: s })) { Toast.success(s === 'banned' ? 'Gesperrt' : 'Entsperrt'); renderTable(await loadMembers()); }
        });
    });
    list.querySelectorAll('.member-del').forEach(function(b) {
        b.addEventListener('click', async function() {
            if (!confirm('"' + b.dataset.name + '" wirklich l\u00f6schen?')) return;
            if (await API.del('/admin/members/' + b.dataset.id)) { Toast.success('Gel\u00f6scht'); renderTable(await loadMembers()); }
        });
    });
}

async function showAddMemberModal() {
    document.getElementById('add-member-modal')?.remove();
    var info = await API.get('/admin/members/add-info') || {};
    var sub = info.subdomain || location.hostname.split('.')[0];
    var defCr = info.default_credits ?? 10;
    var dom = sub ? sub + '.glulando.de' : 'glulando.de';
    var modal = document.createElement('div');
    modal.id = 'add-member-modal';
    modal.style.cssText = 'position:fixed;inset:0;z-index:9999;display:flex;align-items:center;justify-content:center;background:rgba(0,0,0,0.5);padding:16px;';
    modal.innerHTML =
    '<div style="background:#fff;border-radius:14px;padding:28px;width:100%;max-width:460px;box-shadow:0 20px 60px rgba(0,0,0,0.25);max-height:90vh;overflow-y:auto;color:#1e293b;">' +
        '<div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:20px;">' +
            '<h2 style="margin:0;font-size:20px;font-weight:700;color:#1e293b;">Mitglied hinzuf\u00fcgen</h2>' +
            '<button id="close-add-modal" style="background:none;border:none;font-size:22px;cursor:pointer;color:#94a3b8;padding:4px 8px;border-radius:6px;line-height:1;" onmouseover="this.style.color=\'#475569\'" onmouseout="this.style.color=\'#94a3b8\'">\u2715</button></div>' +
        '<div style="background:#f1f5f9;border-radius:8px;padding:10px 14px;margin-bottom:20px;border:1px solid #e2e8f0;">' +
            '<p style="margin:0;font-size:13px;color:#64748b;">Community: <strong style="color:#1e293b;">' + H.esc(dom) + '</strong></p></div>' +
        '<div id="add-form">' +
            '<div style="margin-bottom:14px;"><label style="display:block;font-size:13px;font-weight:600;color:#475569;margin-bottom:5px;">Vorname *</label>' +
                '<input id="add-fn" placeholder="Max" autofocus style="' + IS + '" onfocus="this.style.cssText=\'' + ISF + '\'" onblur="this.style.cssText=\'' + IS + '\'"></div>' +
            '<div style="margin-bottom:14px;"><label style="display:block;font-size:13px;font-weight:600;color:#475569;margin-bottom:5px;">Nachname</label>' +
                '<input id="add-ln" placeholder="Mustermann" style="' + IS + '" onfocus="this.style.cssText=\'' + ISF + '\'" onblur="this.style.cssText=\'' + IS + '\'"></div>' +
            '<div style="margin-bottom:14px;"><label style="display:block;font-size:13px;font-weight:600;color:#475569;margin-bottom:5px;">E-Mail *</label>' +
                '<input id="add-em" type="email" placeholder="max@beispiel.de" style="' + IS + '" onfocus="this.style.cssText=\'' + ISF + '\'" onblur="this.style.cssText=\'' + IS + '\'"></div>' +
            '<div style="display:flex;gap:12px;margin-bottom:20px;">' +
                '<div style="flex:1;"><label style="display:block;font-size:13px;font-weight:600;color:#475569;margin-bottom:5px;">Level</label>' +
                    '<select id="add-lv" style="' + IS + '"><option value="free">Free</option><option value="member">Member</option><option value="premium">Premium</option></select></div>' +
                '<div style="flex:1;"><label style="display:block;font-size:13px;font-weight:600;color:#475569;margin-bottom:5px;">Credits</label>' +
                    '<input id="add-cr" type="number" min="0" value="' + defCr + '" style="' + IS + '"></div></div>' +
            '<button id="submit-add" style="width:100%;padding:14px;border:none;border-radius:10px;background:linear-gradient(135deg,#6366f1,#8b5cf6);color:#fff;font-size:15px;font-weight:700;cursor:pointer;transition:all .15s;" onmouseover="this.style.transform=\'translateY(-1px)\'" onmouseout="this.style.transform=\'none\'">Anlegen & E-Mail senden</button>' +
            '<p style="margin:10px 0 0;font-size:12px;color:#94a3b8;text-align:center;">\u2709\uFE0F Zugangsdaten werden per E-Mail gesendet</p></div>' +
        '<div id="add-ok" class="hidden" style="text-align:center;padding:20px 0;">' +
            '<div style="font-size:48px;margin-bottom:12px;">\u2705</div>' +
            '<h3 style="margin:0 0 8px;color:#1e293b;">Mitglied angelegt!</h3>' +
            '<p style="color:#64748b;margin:0 0 16px;" id="ok-email"></p>' +
            '<div style="background:#f8fafc;border:1px solid #e2e8f0;border-radius:10px;padding:16px;margin-bottom:16px;">' +
                '<p style="margin:0 0 6px;font-size:12px;color:#94a3b8;text-transform:uppercase;letter-spacing:.5px;">Tempor\u00e4res Passwort</p>' +
                '<code id="ok-pw" style="font-size:20px;letter-spacing:3px;color:#6366f1;font-weight:700;"></code></div>' +
            '<div style="background:#eff6ff;border:1px solid #bfdbfe;border-radius:10px;padding:14px;margin-bottom:16px;text-align:left;">' +
                '<p style="margin:0 0 4px;font-size:13px;font-weight:600;color:#1e40af;">\uD83D\uDD14 Push-Benachrichtigungen</p>' +
                '<p style="margin:0;font-size:12px;color:#3b82f6;line-height:1.5;">Das Mitglied erh\u00e4lt eine E-Mail mit Zugangsdaten. Beim ersten Login in der Community wird es aufgefordert, Push-Benachrichtigungen zu aktivieren.</p></div>' +
            '<button id="close-ok" style="width:100%;padding:14px;border:none;border-radius:10px;background:linear-gradient(135deg,#6366f1,#8b5cf6);color:#fff;font-size:15px;font-weight:700;cursor:pointer;">Fertig</button></div></div>';
    document.body.appendChild(modal);
    var close = function() { modal.remove(); };
    document.getElementById('close-add-modal').addEventListener('click', close);
    document.getElementById('close-ok')?.addEventListener('click', async function() { close(); renderTable(await loadMembers()); });
    modal.addEventListener('click', function(e) { if (e.target === modal) close(); });
    document.getElementById('submit-add').addEventListener('click', async function() {
        var fn = document.getElementById('add-fn').value.trim();
        var em = document.getElementById('add-em').value.trim();
        if (!fn) { Toast.error('Vorname erforderlich'); return; }
        if (!em) { Toast.error('E-Mail erforderlich'); return; }
        var btn = document.getElementById('submit-add');
        btn.disabled = true; btn.style.opacity = '0.6'; btn.textContent = 'Wird angelegt...';
        var res = await API.post('/admin/members', { first_name: fn, last_name: document.getElementById('add-ln').value.trim(), email: em, access_level: document.getElementById('add-lv').value, initial_credits: parseInt(document.getElementById('add-cr').value) || 0 });
        if (res) {
            document.getElementById('add-form').classList.add('hidden');
            document.getElementById('add-ok').classList.remove('hidden');
            document.getElementById('ok-email').textContent = 'Zugangsdaten an ' + em + ' gesendet.';
            document.getElementById('ok-pw').textContent = res.temp_password || '(per E-Mail)';
        } else { btn.disabled = false; btn.style.opacity = '1'; btn.textContent = 'Anlegen & E-Mail senden'; }
    });
    // Enter-Key
    ['add-fn','add-ln','add-em'].forEach(function(id) {
        document.getElementById(id)?.addEventListener('keydown', function(e) { if (e.key === 'Enter') document.getElementById('submit-add')?.click(); });
    });
}

window.PageAdminMembers = async function(_, el) {
    Layout.setTitle('Mitglieder');
    searchTerm = ''; levelFilter = ''; subdomainFilter = '';
    el.innerHTML =
        '<div class="flex justify-between items-center mb-4">' +
            '<h1 class="page-title" style="margin:0">Mitglieder</h1>' +
            '<div class="flex gap-2">' +
                '<button class="btn btn-secondary btn-sm" id="export-btn">\uD83D\uDCE5 Export</button>' +
                '<button class="btn btn-primary" id="add-btn">' + icon('plus') + ' Hinzuf\u00fcgen</button></div></div>' +
        '<div id="members-list"><div class="skeleton" style="height:300px"></div></div>';
    if (typeof initAdminTutorialBanner === 'function') await initAdminTutorialBanner(el);
    renderTable(await loadMembers());
    document.getElementById('add-btn')?.addEventListener('click', showAddMemberModal);
    document.getElementById('export-btn')?.addEventListener('click', async function() {
        var res = await API.get('/admin/members/export');
        if (!res?.members) return;
        var rows = [['Email','Name','Level','Status','IP','Registriert']];
        res.members.forEach(function(m) { rows.push([m.email, m.name, m.access_level, m.status, m.registration_ip || '', m.created_at]); });
        var csv = rows.map(function(r) { return r.map(function(c) { return '"' + String(c || '').replace(/"/g, '""') + '"'; }).join(','); }).join('\n');
        var a = document.createElement('a'); a.href = URL.createObjectURL(new Blob(['\uFEFF' + csv], { type: 'text/csv;charset=utf-8;' }));
        a.download = 'mitglieder_' + new Date().toISOString().slice(0, 10) + '.csv'; a.click();
        Toast.success('CSV exportiert!');
    });
};

if (typeof Router !== 'undefined') Router.add('/admin/members', window.PageAdminMembers, { auth: true, admin: true });
})();
