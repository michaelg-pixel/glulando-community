/**
 * glulando — Admin Member Add Modal Patch v1.0
 * Community-Auswahl + Push statt E-Mail
 * 20260414-v001
 */
(function() {
'use strict';

function injectCSS() {
    if (document.getElementById('amm-patch-css')) return;
    var s = document.createElement('style'); s.id = 'amm-patch-css';
    s.textContent = '#add-member-modal .amm-com-sel{width:100%!important;background:#fff!important;color:#1e293b!important;border:1.5px solid #e2e8f0!important;border-radius:10px!important;padding:11px 14px!important;font-size:14px!important;font-weight:500!important;cursor:pointer!important;-webkit-appearance:none!important;appearance:none!important;background-image:url("data:image/svg+xml,%3Csvg xmlns=\'http://www.w3.org/2000/svg\' width=\'12\' height=\'12\' viewBox=\'0 0 24 24\' fill=\'none\' stroke=\'%2364748b\' stroke-width=\'2\'%3E%3Cpath d=\'M6 9l6 6 6-6\'/%3E%3C/svg%3E")!important;background-repeat:no-repeat!important;background-position:right 14px center!important;box-sizing:border-box!important}' +
    '#add-member-modal .amm-com-sel:focus{border-color:#6366f1!important;box-shadow:0 0 0 3px rgba(99,102,241,.12)!important}';
    document.head.appendChild(s);
}

async function loadCommunities() {
    try {
        var r = await API.get('/admin/communities/list');
        return r?.communities || [];
    } catch (e) { return []; }
}

window._origShowAddMemberModal = window.showAddMemberModal;

window.showAddMemberModal = async function() {
    document.getElementById('add-member-modal')?.remove();
    if (typeof injectAddModalCSS === 'function') injectAddModalCSS();
    injectCSS();

    var info = await API.get('/admin/members/add-info') || {};
    var defCr = info.default_credits ?? 10;
    var communities = info.communities || [];

    // Fallback: aktuelle Community
    if (!communities.length) {
        var sub = info.subdomain || location.hostname.split('.')[0];
        communities = [{ id: 0, name: sub + '.glulando.de', subdomain: sub }];
    }

    var comOptions = communities.map(function(c) {
        return '<option value="' + c.id + '">' + H.esc((c.emoji ? c.emoji + ' ' : '') + c.name) + ' (' + H.esc(c.subdomain) + '.glulando.de)</option>';
    }).join('');

    var modal = document.createElement('div');
    modal.id = 'add-member-modal';
    modal.style.cssText = 'position:fixed;inset:0;z-index:9999;display:flex;align-items:center;justify-content:center;background:rgba(0,0,0,0.5);padding:16px;';
    modal.innerHTML =
    '<div class="amm-box">' +
        '<div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:20px;">' +
            '<h2 style="margin:0;font-size:20px;font-weight:700;color:#1e293b;">Mitglied hinzuf\u00fcgen</h2>' +
            '<button id="close-add-modal" style="background:none;border:none;font-size:22px;cursor:pointer;color:#94a3b8;padding:4px 8px;border-radius:6px;line-height:1;">\u2715</button></div>' +

        '<div style="margin-bottom:16px;">' +
            '<label class="amm-lbl">Community</label>' +
            '<select id="add-community" class="amm-com-sel">' + comOptions + '</select></div>' +

        '<div id="add-form">' +
            '<div style="margin-bottom:14px;"><label class="amm-lbl">Vorname *</label><input id="add-fn" placeholder="Max" autofocus></div>' +
            '<div style="margin-bottom:14px;"><label class="amm-lbl">Nachname</label><input id="add-ln" placeholder="Mustermann"></div>' +
            '<div style="margin-bottom:14px;"><label class="amm-lbl">E-Mail *</label><input id="add-em" type="email" placeholder="max@beispiel.de"></div>' +
            '<div style="display:flex;gap:12px;margin-bottom:20px;">' +
                '<div style="flex:1;"><label class="amm-lbl">Level</label><select id="add-lv"><option value="free">Free</option><option value="member">Member</option><option value="premium">Premium</option></select></div>' +
                '<div style="flex:1;"><label class="amm-lbl">Credits</label><input id="add-cr" type="number" min="0" value="' + defCr + '"></div></div>' +
            '<button class="amm-btn" id="submit-add">\uD83D\uDD14 Anlegen & Push senden</button>' +
            '<p style="margin:10px 0 0;font-size:12px;color:#94a3b8;text-align:center;">\uD83D\uDD14 Mitglied wird direkt angelegt \u2014 keine Registrierung n\u00f6tig</p></div>' +

        '<div id="add-ok" class="hidden" style="text-align:center;padding:20px 0;">' +
            '<div style="font-size:48px;margin-bottom:12px;">\u2705</div>' +
            '<h3 style="margin:0 0 8px;color:#1e293b;">Mitglied angelegt!</h3>' +
            '<p style="color:#64748b;margin:0 0 16px;" id="ok-info"></p>' +
            '<div style="background:#f8fafc;border:1px solid #e2e8f0;border-radius:10px;padding:16px;margin-bottom:16px;">' +
                '<p style="margin:0 0 6px;font-size:12px;color:#94a3b8;text-transform:uppercase;letter-spacing:.5px;">Tempor\u00e4res Passwort</p>' +
                '<div style="display:flex;align-items:center;justify-content:center;gap:10px;">' +
                    '<code id="ok-pw" style="font-size:20px;letter-spacing:3px;color:#6366f1;font-weight:700;"></code>' +
                    '<button id="copy-pw" style="background:#f1f5f9;border:1px solid #e2e8f0;border-radius:6px;padding:6px 10px;cursor:pointer;font-size:12px;color:#475569;">\uD83D\uDCCB</button></div></div>' +
            '<div id="ok-push-info" style="background:#eff6ff;border:1px solid #bfdbfe;border-radius:10px;padding:14px;margin-bottom:16px;text-align:left;">' +
                '<p style="margin:0 0 4px;font-size:13px;font-weight:600;color:#1e40af;">\uD83D\uDD14 Push-Benachrichtigung</p>' +
                '<p style="margin:0;font-size:12px;color:#3b82f6;line-height:1.5;" id="ok-push-text">Das Mitglied erh\u00e4lt beim n\u00e4chsten Besuch eine Push-Aufforderung.</p></div>' +
            '<button class="amm-btn" id="close-ok">Fertig</button></div></div>';

    document.body.appendChild(modal);

    var close = function() { modal.remove(); };
    document.getElementById('close-add-modal').addEventListener('click', close);
    modal.addEventListener('click', function(e) { if (e.target === modal) close(); });

    document.getElementById('close-ok')?.addEventListener('click', async function() {
        close();
        if (typeof loadMembers === 'function' && typeof renderTable === 'function') {
            renderTable(await loadMembers());
        } else { location.reload(); }
    });

    document.getElementById('submit-add').addEventListener('click', async function() {
        var fn = document.getElementById('add-fn').value.trim();
        var em = document.getElementById('add-em').value.trim();
        if (!fn) { Toast.error('Vorname erforderlich'); return; }
        if (!em) { Toast.error('E-Mail erforderlich'); return; }
        var btn = this;
        btn.disabled = true; btn.textContent = '\u23F3 Wird angelegt...';

        var webappId = parseInt(document.getElementById('add-community').value) || 0;
        var res = await API.post('/admin/members', {
            first_name: fn,
            last_name: document.getElementById('add-ln').value.trim(),
            email: em,
            access_level: document.getElementById('add-lv').value,
            initial_credits: parseInt(document.getElementById('add-cr').value) || 0,
            target_webapp_id: webappId,
            notify_via: 'push'
        });

        if (res) {
            document.getElementById('add-form').classList.add('hidden');
            document.getElementById('add-community').closest('div').style.display = 'none';
            document.getElementById('add-ok').classList.remove('hidden');
            document.getElementById('ok-info').textContent = fn + ' wurde zur Community hinzugef\u00fcgt.';
            document.getElementById('ok-pw').textContent = res.temp_password || '';

            document.getElementById('copy-pw')?.addEventListener('click', function() {
                navigator.clipboard?.writeText(res.temp_password || '');
                Toast.success('Passwort kopiert!');
            });
        } else {
            btn.disabled = false; btn.textContent = '\uD83D\uDD14 Anlegen & Push senden';
        }
    });

    ['add-fn','add-ln','add-em'].forEach(function(id) {
        document.getElementById(id)?.addEventListener('keydown', function(e) {
            if (e.key === 'Enter') document.getElementById('submit-add')?.click();
        });
    });

    setTimeout(function() { document.getElementById('add-fn')?.focus(); }, 100);
};

})();
