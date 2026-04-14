/**
 * glulando — Admin Member Add Modal Patch v1.3
 * v1.3: Credits → Punkte, klarere E-Mail-Info
 * v1.2: Fallback Communities via /admin/communities/list
 * 20260414-v004
 */
(function() {
'use strict';

var CSS_ID = 'amm2-css';
function injectCSS() {
    if (document.getElementById(CSS_ID)) return;
    var s = document.createElement('style'); s.id = CSS_ID;
    s.textContent = '#amm2 input,#amm2 select{background:#fff!important;color:#1e293b!important;border:1.5px solid #d1d5db!important;border-radius:8px!important;padding:10px 14px!important;font-size:14px!important;width:100%!important;box-sizing:border-box!important;outline:none!important;-webkit-appearance:none!important}' +
    '#amm2 input:focus,#amm2 select:focus{border-color:#6366f1!important;box-shadow:0 0 0 3px rgba(99,102,241,.12)!important}' +
    '#amm2 input::placeholder{color:#94a3b8!important}' +
    '#amm2 .bx{background:#fff;border-radius:14px;padding:28px;width:100%;max-width:460px;box-shadow:0 20px 60px rgba(0,0,0,.25);max-height:90vh;overflow-y:auto;color:#1e293b}' +
    '#amm2 .lb{display:block;font-size:13px;font-weight:600;color:#475569;margin-bottom:5px}' +
    '#amm2 .bt{width:100%;padding:14px;border:none;border-radius:10px;background:linear-gradient(135deg,#6366f1,#8b5cf6);color:#fff;font-size:15px;font-weight:700;cursor:pointer;transition:all .15s}' +
    '#amm2 .bt:hover{transform:translateY(-1px);box-shadow:0 4px 12px rgba(99,102,241,.3)}' +
    '#amm2 .bt:disabled{opacity:.6;transform:none;box-shadow:none}';
    document.head.appendChild(s);
}

function esc(s) { var d = document.createElement('div'); d.textContent = s || ''; return d.innerHTML; }

async function fetchCommunities() {
    try {
        var info = await API.get('/admin/members/add-info');
        if (info?.communities?.length) return { communities: info.communities, points: info.default_credits ?? 10 };
    } catch (e) {}
    try {
        var data = await API.get('/admin/communities/list');
        if (data?.communities?.length) return { communities: data.communities.map(function(c) {
            return { id: c.id, name: c.name, emoji: c.emoji, subdomain: c.subdomain };
        }), points: 10 };
    } catch (e) {}
    return { communities: [], points: 10 };
}

async function openModal() {
    document.getElementById('amm2')?.remove();
    document.getElementById('add-member-modal')?.remove();
    injectCSS();

    var result = await fetchCommunities();
    var coms = result.communities;
    var defPts = result.points;

    if (!coms.length) { Toast.error('Keine Communities gefunden'); return; }

    var opts = coms.map(function(c) {
        var lbl = (c.emoji ? c.emoji + ' ' : '') + (c.name || '');
        var sub = c.subdomain || '';
        return '<option value="' + (c.id || c.webapp_id || 0) + '">' + esc(lbl) + (sub ? ' \u2014 ' + esc(sub) + '.glulando.de' : '') + '</option>';
    }).join('');

    var m = document.createElement('div');
    m.id = 'amm2';
    m.style.cssText = 'position:fixed;inset:0;z-index:9999;display:flex;align-items:center;justify-content:center;background:rgba(0,0,0,0.5);padding:16px;';
    m.innerHTML =
    '<div class="bx">' +
      '<div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:20px">' +
        '<h2 style="margin:0;font-size:20px;font-weight:700">Mitglied hinzuf\u00fcgen</h2>' +
        '<button id="amm2-x" style="background:none;border:none;font-size:22px;cursor:pointer;color:#94a3b8;line-height:1">\u2715</button></div>' +
      '<div style="margin-bottom:16px"><label class="lb">Community *</label>' +
        '<select id="amm2-com">' + opts + '</select></div>' +
      '<div id="amm2-f">' +
        '<div style="margin-bottom:14px"><label class="lb">Vorname *</label><input id="amm2-fn" placeholder="Max"></div>' +
        '<div style="margin-bottom:14px"><label class="lb">Nachname</label><input id="amm2-ln" placeholder="Mustermann"></div>' +
        '<div style="margin-bottom:14px"><label class="lb">E-Mail *</label><input id="amm2-em" type="email" placeholder="max@beispiel.de"></div>' +
        '<div style="display:flex;gap:12px;margin-bottom:20px">' +
          '<div style="flex:1"><label class="lb">Level</label><select id="amm2-lv"><option value="free">Free</option><option value="member">Member</option><option value="premium">Premium</option></select></div>' +
          '<div style="flex:1"><label class="lb">Punkte</label><input id="amm2-cr" type="number" min="0" value="' + defPts + '"></div></div>' +
        '<button class="bt" id="amm2-go">\u2709\uFE0F Anlegen & E-Mail senden</button>' +
        '<p style="margin:10px 0 0;font-size:12px;color:#94a3b8;text-align:center">Zugangsdaten werden per E-Mail zugestellt</p></div>' +
      '<div id="amm2-ok" style="display:none;text-align:center;padding:20px 0">' +
        '<div style="font-size:48px;margin-bottom:12px">\u2705</div>' +
        '<h3 style="margin:0 0 8px">Mitglied angelegt!</h3>' +
        '<p style="color:#64748b;margin:0 0 16px" id="amm2-info"></p>' +
        '<div style="background:#f8fafc;border:1px solid #e2e8f0;border-radius:10px;padding:16px;margin-bottom:16px">' +
          '<p style="margin:0 0 6px;font-size:12px;color:#94a3b8;text-transform:uppercase;letter-spacing:.5px">Tempor\u00e4res Passwort</p>' +
          '<div style="display:flex;align-items:center;justify-content:center;gap:10px">' +
            '<code id="amm2-pw" style="font-size:20px;letter-spacing:3px;color:#6366f1;font-weight:700"></code>' +
            '<button id="amm2-cp" style="background:#f1f5f9;border:1px solid #e2e8f0;border-radius:6px;padding:6px 10px;cursor:pointer;font-size:12px;color:#475569">\uD83D\uDCCB</button></div></div>' +
        '<div style="background:#eff6ff;border:1px solid #bfdbfe;border-radius:10px;padding:14px;margin-bottom:16px;text-align:left">' +
          '<p style="margin:0 0 4px;font-size:13px;font-weight:600;color:#1e40af">\u2709\uFE0F E-Mail gesendet</p>' +
          '<p style="margin:0;font-size:12px;color:#3b82f6;line-height:1.5" id="amm2-email-info">Zugangsdaten wurden per E-Mail zugestellt.</p></div>' +
        '<button class="bt" id="amm2-done">Fertig</button></div></div>';

    document.body.appendChild(m);

    function close() { m.remove(); }
    document.getElementById('amm2-x').onclick = close;
    m.addEventListener('click', function(e) { if (e.target === m) close(); });

    document.getElementById('amm2-done')?.addEventListener('click', function() {
        close(); location.reload();
    });

    document.getElementById('amm2-go').addEventListener('click', async function() {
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
            target_webapp_id: parseInt(document.getElementById('amm2-com').value) || 0
        });

        if (res) {
            document.getElementById('amm2-f').style.display = 'none';
            document.getElementById('amm2-com').closest('div').style.display = 'none';
            document.getElementById('amm2-ok').style.display = 'block';
            document.getElementById('amm2-info').textContent = fn + ' wurde zur Community hinzugef\u00fcgt.';
            document.getElementById('amm2-pw').textContent = res.temp_password || '';
            document.getElementById('amm2-email-info').textContent = 'Login-Link + Passwort an ' + em + ' gesendet.';
            document.getElementById('amm2-cp')?.addEventListener('click', function() {
                navigator.clipboard?.writeText(res.temp_password || '');
                this.textContent = '\u2705';
                Toast.success('Passwort kopiert!');
            });
        } else {
            btn.disabled = false; btn.textContent = '\u2709\uFE0F Anlegen & E-Mail senden';
        }
    });

    ['amm2-fn','amm2-ln','amm2-em'].forEach(function(id) {
        document.getElementById(id)?.addEventListener('keydown', function(e) {
            if (e.key === 'Enter') document.getElementById('amm2-go')?.click();
        });
    });

    setTimeout(function() { document.getElementById('amm2-fn')?.focus(); }, 100);
}

document.addEventListener('click', function(e) {
    var btn = e.target.closest('#add-btn');
    if (!btn) return;
    var page = (location.hash || location.pathname || '').toLowerCase();
    if (!page.includes('members')) return;
    e.stopImmediatePropagation();
    e.preventDefault();
    openModal();
}, true);

console.log('[MemberAddPatch] v1.3 geladen');
})();
