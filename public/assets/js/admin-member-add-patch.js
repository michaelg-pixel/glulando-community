/**
 * glulando — Admin Member Add Modal Patch v1.1
 * v1.1: FIX — Click-Handler direkt auf #add-btn abfangen (IIFE-Override)
 * Community-Auswahl + Push statt E-Mail
 * 20260414-v002
 */
(function() {
'use strict';

function injectCSS() {
    if (document.getElementById('amm-patch-css')) return;
    var s = document.createElement('style'); s.id = 'amm-patch-css';
    s.textContent = '#add-member-modal-v2 input,#add-member-modal-v2 select{background:#fff!important;color:#1e293b!important;border:1.5px solid #d1d5db!important;border-radius:8px!important;padding:10px 14px!important;font-size:14px!important;width:100%!important;box-sizing:border-box!important;outline:none!important;-webkit-appearance:none!important}' +
    '#add-member-modal-v2 input:focus,#add-member-modal-v2 select:focus{border-color:#6366f1!important;box-shadow:0 0 0 3px rgba(99,102,241,.12)!important}' +
    '#add-member-modal-v2 input::placeholder{color:#94a3b8!important}' +
    '#add-member-modal-v2 .amm-box{background:#fff;border-radius:14px;padding:28px;width:100%;max-width:460px;box-shadow:0 20px 60px rgba(0,0,0,.25);max-height:90vh;overflow-y:auto;color:#1e293b}' +
    '#add-member-modal-v2 .amm-lbl{display:block;font-size:13px;font-weight:600;color:#475569;margin-bottom:5px}' +
    '#add-member-modal-v2 .amm-btn{width:100%;padding:14px;border:none;border-radius:10px;background:linear-gradient(135deg,#6366f1,#8b5cf6);color:#fff;font-size:15px;font-weight:700;cursor:pointer;transition:all .15s}' +
    '#add-member-modal-v2 .amm-btn:hover{transform:translateY(-1px);box-shadow:0 4px 12px rgba(99,102,241,.3)}' +
    '#add-member-modal-v2 .amm-btn:disabled{opacity:.6;transform:none}';
    document.head.appendChild(s);
}

async function openAddModal() {
    // Altes Modal entfernen falls offen
    document.getElementById('add-member-modal')?.remove();
    document.getElementById('add-member-modal-v2')?.remove();
    injectCSS();

    var info = await API.get('/admin/members/add-info') || {};
    var defCr = info.default_credits ?? 10;
    var communities = info.communities || [];

    if (!communities.length) {
        var sub = info.subdomain || location.hostname.split('.')[0];
        communities = [{ id: 0, name: sub + '.glulando.de', subdomain: sub }];
    }

    var comOptions = communities.map(function(c) {
        var label = (c.emoji ? c.emoji + ' ' : '') + c.name;
        return '<option value="' + c.id + '">' + H.esc(label) + ' \u2014 ' + H.esc(c.subdomain) + '.glulando.de</option>';
    }).join('');

    var modal = document.createElement('div');
    modal.id = 'add-member-modal-v2';
    modal.style.cssText = 'position:fixed;inset:0;z-index:9999;display:flex;align-items:center;justify-content:center;background:rgba(0,0,0,0.5);padding:16px;';
    modal.innerHTML =
    '<div class="amm-box">' +
        '<div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:20px;">' +
            '<h2 style="margin:0;font-size:20px;font-weight:700;color:#1e293b;">Mitglied hinzuf\u00fcgen</h2>' +
            '<button id="amm2-close" style="background:none;border:none;font-size:22px;cursor:pointer;color:#94a3b8;padding:4px 8px;border-radius:6px;line-height:1;">\u2715</button></div>' +
        '<div style="margin-bottom:16px;">' +
            '<label class="amm-lbl">Community *</label>' +
            '<select id="amm2-community">' + comOptions + '</select></div>' +
        '<div id="amm2-form">' +
            '<div style="margin-bottom:14px;"><label class="amm-lbl">Vorname *</label><input id="amm2-fn" placeholder="Max"></div>' +
            '<div style="margin-bottom:14px;"><label class="amm-lbl">Nachname</label><input id="amm2-ln" placeholder="Mustermann"></div>' +
            '<div style="margin-bottom:14px;"><label class="amm-lbl">E-Mail *</label><input id="amm2-em" type="email" placeholder="max@beispiel.de"></div>' +
            '<div style="display:flex;gap:12px;margin-bottom:20px;">' +
                '<div style="flex:1;"><label class="amm-lbl">Level</label><select id="amm2-lv"><option value="free">Free</option><option value="member">Member</option><option value="premium">Premium</option></select></div>' +
                '<div style="flex:1;"><label class="amm-lbl">Credits</label><input id="amm2-cr" type="number" min="0" value="' + defCr + '"></div></div>' +
            '<button class="amm-btn" id="amm2-submit">\uD83D\uDD14 Anlegen & Push senden</button>' +
            '<p style="margin:10px 0 0;font-size:12px;color:#94a3b8;text-align:center;">Mitglied wird direkt angelegt \u2014 keine Registrierung n\u00f6tig</p></div>' +
        '<div id="amm2-ok" style="display:none;text-align:center;padding:20px 0;">' +
            '<div style="font-size:48px;margin-bottom:12px;">\u2705</div>' +
            '<h3 style="margin:0 0 8px;color:#1e293b;">Mitglied angelegt!</h3>' +
            '<p style="color:#64748b;margin:0 0 16px;" id="amm2-ok-info"></p>' +
            '<div style="background:#f8fafc;border:1px solid #e2e8f0;border-radius:10px;padding:16px;margin-bottom:16px;">' +
                '<p style="margin:0 0 6px;font-size:12px;color:#94a3b8;text-transform:uppercase;letter-spacing:.5px;">Tempor\u00e4res Passwort</p>' +
                '<div style="display:flex;align-items:center;justify-content:center;gap:10px;">' +
                    '<code id="amm2-pw" style="font-size:20px;letter-spacing:3px;color:#6366f1;font-weight:700;"></code>' +
                    '<button id="amm2-copy" style="background:#f1f5f9;border:1px solid #e2e8f0;border-radius:6px;padding:6px 10px;cursor:pointer;font-size:12px;color:#475569;">\uD83D\uDCCB Kopieren</button></div></div>' +
            '<button class="amm-btn" id="amm2-done">Fertig</button></div></div>';
    document.body.appendChild(modal);

    function close() { modal.remove(); }
    document.getElementById('amm2-close').onclick = close;
    modal.addEventListener('click', function(e) { if (e.target === modal) close(); });

    document.getElementById('amm2-done')?.addEventListener('click', function() {
        close(); location.hash = '#/admin/members';
        setTimeout(function() { location.reload(); }, 200);
    });

    document.getElementById('amm2-submit').addEventListener('click', async function() {
        var fn = document.getElementById('amm2-fn').value.trim();
        var em = document.getElementById('amm2-em').value.trim();
        if (!fn) { Toast.error('Vorname erforderlich'); return; }
        if (!em) { Toast.error('E-Mail erforderlich'); return; }
        var btn = this;
        btn.disabled = true; btn.textContent = '\u23F3 Wird angelegt...';

        var res = await API.post('/admin/members', {
            first_name: fn,
            last_name: document.getElementById('amm2-ln').value.trim(),
            email: em,
            access_level: document.getElementById('amm2-lv').value,
            initial_credits: parseInt(document.getElementById('amm2-cr').value) || 0,
            target_webapp_id: parseInt(document.getElementById('amm2-community').value) || 0,
            notify_via: 'push'
        });

        if (res) {
            document.getElementById('amm2-form').style.display = 'none';
            document.getElementById('amm2-community').closest('div').style.display = 'none';
            document.getElementById('amm2-ok').style.display = 'block';
            document.getElementById('amm2-ok-info').textContent = fn + ' wurde zur Community hinzugef\u00fcgt.';
            document.getElementById('amm2-pw').textContent = res.temp_password || '';
            document.getElementById('amm2-copy')?.addEventListener('click', function() {
                navigator.clipboard?.writeText(res.temp_password || '');
                this.textContent = '\u2705 Kopiert!';
                Toast.success('Passwort kopiert!');
            });
        } else {
            btn.disabled = false; btn.textContent = '\uD83D\uDD14 Anlegen & Push senden';
        }
    });

    ['amm2-fn','amm2-ln','amm2-em'].forEach(function(id) {
        document.getElementById(id)?.addEventListener('keydown', function(e) {
            if (e.key === 'Enter') document.getElementById('amm2-submit')?.click();
        });
    });

    setTimeout(function() { document.getElementById('amm2-fn')?.focus(); }, 100);
}

// Click auf #add-btn abfangen (capture phase, vor dem Original-Handler)
document.addEventListener('click', function(e) {
    var btn = e.target.closest('#add-btn');
    if (!btn) return;
    var page = location.hash || location.pathname;
    if (!page.includes('/admin/members')) return;
    e.stopImmediatePropagation();
    e.preventDefault();
    openAddModal();
}, true);

})();
