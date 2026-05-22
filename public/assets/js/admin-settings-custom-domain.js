/**
 * admin-settings-custom-domain.js v1.0 (22.05.2026)
 *
 * Fuegt eine Card "Eigene Domain" in /admin/settings ein (nach KI-Coach-Card).
 * Ueberschreibt NICHT die Settings-Route (admin-settings-lite-patch.js bleibt
 * zustaendig) - injiziert nur per Polling sobald #settings-area gerendert ist.
 *
 * Backend: GET/POST /admin/domains, POST /admin/domains/{id}/verify,
 *          DELETE /admin/domains/{id}  (CustomDomainController)
 * CNAME-Prinzip: Kunde setzt CNAME auf cname.glulando.de -> "DNS pruefen"
 *                -> acme.sh SSL + nginx-vhost automatisch.
 */
(function () {
    'use strict';

    var MOUNTED_ID = 'custom-domain-card';

    function onSettings() {
        return location.pathname === '/admin/settings';
    }

    function badge(d) {
        if (d.ssl_status === 'failed') return '<span style="color:#ef4444;font-weight:600">&#9888; SSL fehlgeschlagen</span>';
        if (d.verified && d.ssl_status === 'active') return '<span style="color:#16a34a;font-weight:600">&#9989; Aktiv</span>';
        if (d.verified) return '<span style="color:#2563eb;font-weight:600">&#8987; DNS ok, SSL wird ausgestellt</span>';
        return '<span style="color:#d97706;font-weight:600">&#9203; Wartet auf DNS</span>';
    }

    function cnameHost(domain) {
        var p = String(domain).split('.');
        return p.length > 2 ? p[0] : '@';
    }

    function domainRow(d) {
        var instr = '';
        if (!(d.verified && d.ssl_status === 'active')) {
            instr =
                '<div style="background:var(--bg-secondary);border-radius:8px;padding:10px 12px;margin-top:8px;font-size:12px;line-height:1.7;color:var(--text-secondary)">' +
                'Setze bei deinem DNS-Anbieter diesen CNAME-Eintrag:<br>' +
                '<code style="font-size:12px">Typ: <b>CNAME</b> &middot; Host: <b>' + H.esc(cnameHost(d.domain)) + '</b> &middot; Ziel: <b>' + H.esc(d.cname_target || 'cname.glulando.de') + '</b></code><br>' +
                'Danach 1-5 Min warten, dann "DNS pr&uuml;fen".' +
                '</div>' +
                '<button class="btn btn-secondary btn-sm cd-verify" data-id="' + d.id + '" style="margin-top:8px">&#128269; DNS pr&uuml;fen</button>';
        }
        return '<div class="cd-item" style="border:1px solid var(--border);border-radius:10px;padding:12px 14px;margin-bottom:10px">' +
            '<div style="display:flex;align-items:center;justify-content:space-between;gap:8px;flex-wrap:wrap">' +
            '<div style="font-weight:600;word-break:break-all">' + H.esc(d.domain) + '</div>' +
            '<div style="display:flex;align-items:center;gap:10px">' + badge(d) +
            '<button class="btn btn-ghost btn-sm cd-del" data-id="' + d.id + '" title="Entfernen" style="color:#ef4444">&#128465;</button>' +
            '</div></div>' + instr + '</div>';
    }

    async function loadList(box) {
        try {
            var res = await API.get('/admin/domains');
            var list = (res && res.domains) || [];
            var canAdd = list.length < 2;
            box.innerHTML =
                (list.length ? list.map(domainRow).join('') : '<div class="text-sm" style="color:var(--text-secondary);margin-bottom:10px">Noch keine eigene Domain verbunden.</div>') +
                (canAdd ?
                    '<div class="form-group" style="margin-top:6px"><label class="form-label">Domain hinzuf&uuml;gen</label>' +
                    '<input class="form-input" id="cd-input" placeholder="z.B. community.deine-domain.de"></div>' +
                    '<button class="btn btn-primary btn-sm" id="cd-add">&#10133; Domain verbinden</button>'
                    : '<div class="text-sm" style="color:var(--text-secondary)">Maximum von 2 Domains erreicht.</div>');
            bind(box, list.length);
        } catch (e) {
            box.innerHTML = '<div class="text-sm" style="color:#ef4444">Fehler beim Laden: ' + H.esc(e.message || '') + '</div>';
        }
    }

    function bind(box, count) {
        var add = box.querySelector('#cd-add');
        if (add) add.addEventListener('click', async function () {
            var inp = box.querySelector('#cd-input');
            var v = (inp.value || '').trim().toLowerCase();
            if (!v) { Toast.error('Bitte Domain eingeben.'); return; }
            this.disabled = true;
            try {
                await API.post('/admin/domains', { domain: v, slot: count === 0 ? 'primary' : 'secondary' });
                Toast.success('Domain hinzugef&uuml;gt. Jetzt CNAME setzen.');
                loadList(box);
            } catch (e) { Toast.error(e.message || 'Fehler'); this.disabled = false; }
        });

        box.querySelectorAll('.cd-verify').forEach(function (b) {
            b.addEventListener('click', async function () {
                this.disabled = true; this.textContent = 'Pr\u00fcfe...';
                try {
                    var r = await API.post('/admin/domains/' + this.dataset.id + '/verify', {});
                    Toast.success((r && r.message) || 'Verifiziert!');
                    loadList(box);
                } catch (e) { Toast.error(e.message || 'DNS noch nicht gefunden'); this.disabled = false; this.innerHTML = '&#128269; DNS pr\u00fcfen'; }
            });
        });

        box.querySelectorAll('.cd-del').forEach(function (b) {
            b.addEventListener('click', async function () {
                if (!confirm('Domain wirklich entfernen?')) return;
                try {
                    await API.delete('/admin/domains/' + this.dataset.id);
                    Toast.success('Domain entfernt.');
                    loadList(box);
                } catch (e) { Toast.error(e.message || 'Fehler'); }
            });
        });
    }

    function inject() {
        if (!onSettings()) return;
        var area = document.getElementById('settings-area');
        if (!area) return;
        if (!document.getElementById('save-ai')) return; // KI-Coach-Card noch nicht gerendert
        if (document.getElementById(MOUNTED_ID)) return;  // schon da

        var card = document.createElement('div');
        card.className = 'card mt-4';
        card.id = MOUNTED_ID;
        card.style.marginTop = '16px';
        card.innerHTML =
            '<div class="card-header"><h3 style="margin:0">&#127760; Eigene Domain</h3></div>' +
            '<div class="card-body">' +
            '<div class="text-sm" style="color:var(--text-secondary);margin-bottom:14px;line-height:1.5">' +
            'Verbinde deine eigene Domain (z.B. <b>community.deine-domain.de</b>) mit dieser Community. ' +
            'SSL wird nach dem DNS-Check automatisch eingerichtet.</div>' +
            '<div id="cd-box"><div class="skeleton" style="height:80px"></div></div>' +
            '</div>';
        area.appendChild(card);
        loadList(card.querySelector('#cd-box'));
    }

    var iv = setInterval(function () {
        if (typeof API === 'undefined' || typeof H === 'undefined' || typeof Toast === 'undefined') return;
        inject();
    }, 800);

    console.log('[Settings-CustomDomain] v1.0 geladen');
})();
