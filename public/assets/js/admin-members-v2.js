/**
 * glulando SPA — Admin Members v3.4
 * v3.4 20.05.2026: + Sub-Cancel-Badge in Status-Spalte (paid_access_until)
 *      Zeigt sofort "Gekündigt · bis dd.mm.yyyy" wenn Member sein Monatsabo
 *      gekündigt hat — Admin sieht das ohne tiefer zu klicken.
 * v3.3: Force-Override fuer helle Input-Styles via !important CSS
 */
(function() {

let membersData = [], searchTerm = '', levelFilter = '', subdomainFilter = '', availableSubdomains = [];
const isSA = () => State.user?.role === 'superadmin';
function fmtDate(d) { return d ? new Date(d).toLocaleString('de-DE', { day:'2-digit', month:'2-digit', year:'numeric', hour:'2-digit', minute:'2-digit' }) : '\u2013'; }
function fmtDay(d) { return d ? new Date(d).toLocaleDateString('de-DE', { day:'2-digit', month:'2-digit', year:'numeric' }) : ''; }

// v3.4: Status-Badge mit Sub-Cancel-Hinweis
function renderStatusBadge(m) {
    if (m.status === 'active' && m.paid_access_until) {
        var until = new Date(m.paid_access_until);
        if (until > new Date()) {
            var d = fmtDay(m.paid_access_until);
            return '<span class="badge badge-warning" title="Monatsabo gek\u00fcndigt \u2014 Zugang l\u00e4uft bis ' + d + '" style="white-space:nowrap;">\u26A0 Gek\u00fcndigt \u00b7 bis ' + d + '</span>';
        }
    }
    var cls = m.status === 'active' ? 'badge-success' : (m.status === 'banned' ? 'badge-danger' : 'badge-warning');
    return '<span class="badge ' + cls + '">' + (m.status || 'active') + '</span>';
}

function injectAddModalCSS() {
    if (document.getElementById('add-modal-css')) return;
    var s = document.createElement('style'); s.id = 'add-modal-css';
    s.textContent = '#add-member-modal input,#add-member-modal select{background:#fff!important;color:#1e293b!important;border:1px solid #d1d5db!important;border-radius:8px!important;padding:10px 14px!important;font-size:14px!important;width:100%!important;box-sizing:border-box!important;outline:none!important;-webkit-appearance:none!important}' +
    '#add-member-modal input:focus,#add-member-modal select:focus{border-color:#6366f1!important;box-shadow:0 0 0 3px rgba(99,102,241,.12)!important}' +
    '#add-member-modal input::placeholder{color:#94a3b8!important}' +
    '#add-member-modal .amm-box{background:#fff;border-radius:14px;padding:28px;width:100%;max-width:460px;box-shadow:0 20px 60px rgba(0,0,0,.25);max-height:90vh;overflow-y:auto;color:#1e293b}' +
    '#add-member-modal .amm-lbl{display:block;font-size:13px;font-weight:600;color:#475569;margin-bottom:5px}' +
    '#add-member-modal .amm-btn{width:100%;padding:14px;border:none;border-radius:10px;background:linear-gradient(135deg,#6366f1,#8b5cf6);color:#fff;font-size:15px;font-weight:700;cursor:pointer;transition:all .15s}' +
    '#add-member-modal .amm-btn:hover{transform:translateY(-1px);box-shadow:0 4px 12px rgba(99,102,241,.3)}' +
    '#add-member-modal .amm-btn:disabled{opacity:.6;transform:none}';
    document.head.appendChild(s);
}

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
        return '<tr><td><a href="#" class="member-detail-link font-semibold" data-id="' + m.id + '" style="color:inherit;text-decoration:none;">' + H.esc(name) + '</a>' +
            '<div class="text-xs text-muted show-mobile">' + H.esc(m.email) + '</div>' +
            (sa ? '<div class="text-xs show-mobile" style="color:var(--primary,#3b82f6);">' + H.esc(m.subdomain || '') + '</div>' : '') + '</td>' +
            (sa ? '<td class="text-sm">' + H.esc(m.subdomain || '\u2013') + '</td>' : '') +
            '<td class="hide-mobile text-sm">' + H.esc(m.email) + '</td>' +
            '<td><select class="form-input member-level-sel" data-id="' + m.id + '" style="padding:4px 8px;font-size:12px;width:auto;">' +
                '<option value="free"' + (m.access_level === 'free' ? ' selected' : '') + '>Free</option>' +
                '<option value="member"' + (m.access_level === 'member' ? ' selected' : '') + '>Member</option>' +
                '<option value="premium"' + (m.access_level === 'premium' ? ' selected' : '') + '>Premium</option></select></td>' +
            '<td>' + renderStatusBadge(m) + '</td>' +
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
    document.getElementById('member-search')?.addEventListener('input', function(e) { clearTimeout(st); st = setTimeout(async function() { searchTerm = e.target.value.trim(); renderTable(await loadMembers()); }, 400); });
    document.getElementById('member-level-filter')?.addEventListener('change', async function(e) { levelFilter = e.target.value; renderTable(await loadMembers()); });
    document.getElementById('member-sub-filter')?.addEventListener('change', async function(e) { subdomainFilter = e.target.value; renderTable(await loadMembers()); });
    list.querySelectorAll('.member-detail-link,.member-detail-btn').forEach(function(el) { el.addEventListener('click', function(e) { e.preventDefault(); if (typeof showMemberDetailV2 === 'function') showMemberDetailV2(el.dataset.id); }); });
    list.querySelectorAll('.member-level-sel').forEach(function(s) { s.addEventListener('change', async function(e) { if (await API.patch('/admin/members/' + e.target.dataset.id, { access_level: e.target.value })) Toast.success('Level aktualisiert'); }); });
    list.querySelectorAll('.member-ban').forEach(function(b) { b.addEventListener('click', async function() { var s = b.dataset.status === 'banned' ? 'active' : 'banned'; if (await API.patch('/admin/members/' + b.dataset.id, { status: s })) { Toast.success(s === 'banned' ? 'Gesperrt' : 'Entsperrt'); renderTable(await loadMembers()); } }); });
    list.querySelectorAll('.member-del').forEach(function(b) { b.addEventListener('click', async function() { if (!confirm('"' + b.dataset.name + '" wirklich l\u00f6schen?')) return; if (await API.del('/admin/members/' + b.dataset.id)) { Toast.success('Gel\u00f6scht'); renderTable(await loadMembers()); } }); });
}

async function showAddMemberModal() {
    document.getElementById('add-member-modal')?.remove();
    injectAddModalCSS();
    var info = await API.get('/admin/members/add-info') || {};
    var sub = info.subdomain || location.hostname.split('.')[0];
    var defCr = info.default_credits ?? 10;
    var dom = sub ? sub + '.glulando.de' : 'glulando.de';
    var modal = document.createElement('div');
    modal.id = 'add-member-modal';
    modal.style.cssText = 'position:fixed;inset:0;z-index:9999;display:flex;align-items:center;justify-content:center;background:rgba(0,0,0,0.5);padding:16px;';
    modal.innerHTML =
    '<div class="amm-box">' +
        '<div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:20px;">' +
            '<h2 style="margin:0;font-size:20px;font-weight:700;color:#1e293b;">Mitglied hinzuf\u00fcgen</h2>' +
            '<button id="close-add-modal" style="background:none;border:none;font-size:22px;cursor:pointer;color:#94a3b8;padding:4px 8px;border-radius:6px;line-height:1;">\u2715</button></div>' +
        '<div style="background:#f1f5f9;border-radius:8px;padding:10px 14px;margin-bottom:20px;border:1px solid #e2e8f0;">' +
            '<p style="margin:0;font-size:13px;color:#64748b;">Community: <strong style="color:#1e293b;">' + H.esc(dom) + '</strong></p></div>' +
        '<div id="add-form">' +
            '<div style="margin-bottom:14px;"><label class="amm-lbl">Vorname *</label><input id="add-fn" placeholder="Max" autofocus></div>' +
            '<div style="margin-bottom:14px;"><label class="amm-lbl">Nachname</label><input id="add-ln" placeholder="Mustermann"></div>' +
            '<div style="margin-bottom:14px;"><label class="amm-lbl">E-Mail *</label><input id="add-em" type="email" placeholder="max@beispiel.de"></div>' +
            '<div style="display:flex;gap:12px;margin-bottom:20px;">' +
                '<div style="flex:1;"><label class="amm-lbl">Level</label><select id="add-lv"><option value="free">Free</option><option value="member">Member</option><option value="premium">Premium</option></select></div>' +
                '<div style="flex:1;"><label class="amm-lbl">Credits</label><input id="add-cr" type="number" min="0" value="' + defCr + '"></div></div>' +
            '<button class="amm-btn" id="submit-add">Anlegen & E-Mail senden</button>' +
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
                '<p style="margin:0;font-size:12px;color:#3b82f6;line-height:1.5;">Das Mitglied erh\u00e4lt eine E-Mail mit Zugangsdaten. Beim ersten Login wird es aufgefordert, Push zu aktivieren.</p></div>' +
            '<button class="amm-btn" id="close-ok">Fertig</button></div></div>';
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
        btn.disabled = true; btn.textContent = 'Wird angelegt...';
        var res = await API.post('/admin/members', { first_name: fn, last_name: document.getElementById('add-ln').value.trim(), email: em, access_level: document.getElementById('add-lv').value, initial_credits: parseInt(document.getElementById('add-cr').value) || 0 });
        if (res) {
            document.getElementById('add-form').classList.add('hidden');
            document.getElementById('add-ok').classList.remove('hidden');
            document.getElementById('ok-email').textContent = 'Zugangsdaten an ' + em + ' gesendet.';
            document.getElementById('ok-pw').textContent = res.temp_password || '(per E-Mail)';
        } else { btn.disabled = false; btn.textContent = 'Anlegen & E-Mail senden'; }
    });
    ['add-fn','add-ln','add-em'].forEach(function(id) { document.getElementById(id)?.addEventListener('keydown', function(e) { if (e.key === 'Enter') document.getElementById('submit-add')?.click(); }); });
}

window.PageAdminMembers = async function(_, el) {
    Layout.setTitle('Mitglieder');
    searchTerm = ''; levelFilter = ''; subdomainFilter = '';
    el.innerHTML = '<div class="flex justify-between items-center mb-4"><h1 class="page-title" style="margin:0">Mitglieder</h1><div class="flex gap-2"><button class="btn btn-secondary btn-sm" id="export-btn">\uD83D\uDCE5 Export</button><button class="btn btn-primary" id="add-btn">' + icon('plus') + ' Hinzuf\u00fcgen</button></div></div><div id="members-list"><div class="skeleton" style="height:300px"></div></div>';
    if (typeof initAdminTutorialBanner === 'function') await initAdminTutorialBanner(el);
    renderTable(await loadMembers());
    document.getElementById('add-btn')?.addEventListener('click', showAddMemberModal);
    document.getElementById('export-btn')?.addEventListener('click', async function() {
        var res = await API.get('/admin/members/export'); if (!res?.members) return;
        var rows = [['Email','Name','Level','Status','IP','Registriert']];
        res.members.forEach(function(m) { rows.push([m.email, m.name, m.access_level, m.status, m.registration_ip || '', m.created_at]); });
        var csv = rows.map(function(r) { return r.map(function(c) { return '"' + String(c || '').replace(/"/g, '""') + '"'; }).join(','); }).join('\n');
        var a = document.createElement('a'); a.href = URL.createObjectURL(new Blob(['\uFEFF' + csv], { type: 'text/csv;charset=utf-8;' }));
        a.download = 'mitglieder_' + new Date().toISOString().slice(0, 10) + '.csv'; a.click(); Toast.success('CSV exportiert!');
    });
};

if (typeof Router !== 'undefined') Router.add('/admin/members', window.PageAdminMembers, { auth: true, admin: true });
})();
