/**
 * glulando — Admin Members: Quentn-Export Patch v1.3
 * v1.3: Hostname-Gate — Button NUR auf community.glulando.de (Admin-Community).
 *       Bei allen anderen Tenant-Subdomains kein Wrap, kein Button, kein Refresh-Flackern.
 * v1.2: Wrappt den im Router gespeicherten Handler (Router.routes['/admin/members'].handler)
 *       statt window.PageAdminMembers — der Router haelt eine eigene Referenz,
 *       die durch window-Reassignment nicht ersetzt wird. Re-Register via Router.add
 *       (last-write-wins), laedt nach admin-members-v2.js.
 * Fuegt neben dem CSV-Export einen "Zu Quentn"-Button hinzu.
 * - Exportiert nur noch nicht exportierte Leads (Backend: quentn_exported_at IS NULL)
 * - Tag pro Export waehlbar (laedt Quentn-Terms)
 * - Mobile-optimiertes Modal, gleicher UI-Stil wie Add-Member-Modal
 */
(function () {
    // Gate: Quentn-Export ist NUR fuer die Admin-Community (community.glulando.de).
    // Bei allen anderen Tenant-Subdomains darf der Button nicht erscheinen.
    var host = (location.hostname || '').toLowerCase();
    if (host !== 'community.glulando.de') return;

    function injectCSS() {
        if (document.getElementById('qx-css')) return;
        var s = document.createElement('style'); s.id = 'qx-css';
        s.textContent =
            '#qx-modal{position:fixed;inset:0;z-index:9999;display:flex;align-items:center;justify-content:center;background:rgba(0,0,0,.5);padding:16px;}' +
            '#qx-modal .qx-box{background:#fff;border-radius:14px;padding:24px;width:100%;max-width:440px;box-shadow:0 20px 60px rgba(0,0,0,.25);max-height:90vh;overflow-y:auto;color:#1e293b;}' +
            '#qx-modal h2{margin:0;font-size:19px;font-weight:700;color:#1e293b;}' +
            '#qx-modal .qx-lbl{display:block;font-size:13px;font-weight:600;color:#475569;margin-bottom:6px;}' +
            '#qx-modal select{width:100%;background:#fff;color:#1e293b;border:1px solid #d1d5db;border-radius:8px;padding:10px 14px;font-size:14px;box-sizing:border-box;-webkit-appearance:none;}' +
            '#qx-modal .qx-info{background:#f1f5f9;border:1px solid #e2e8f0;border-radius:8px;padding:12px 14px;margin-bottom:18px;font-size:13px;color:#475569;}' +
            '#qx-modal .qx-info b{color:#1e293b;}' +
            '#qx-modal .qx-btn{width:100%;padding:14px;border:none;border-radius:10px;background:linear-gradient(135deg,#6366f1,#8b5cf6);color:#fff;font-size:15px;font-weight:700;cursor:pointer;transition:all .15s;}' +
            '#qx-modal .qx-btn:hover{transform:translateY(-1px);box-shadow:0 4px 12px rgba(99,102,241,.3);}' +
            '#qx-modal .qx-btn:disabled{opacity:.6;transform:none;cursor:default;}';
        document.head.appendChild(s);
    }

    async function openModal() {
        injectCSS();
        document.getElementById('qx-modal')?.remove();

        var status = await API.get('/admin/members/quentn/status');
        if (!status) return;

        if (!status.configured) {
            Toast.error('Quentn ist nicht konfiguriert (QUENTN_API_KEY / QUENTN_BASE_URL in .env).');
            return;
        }

        var modal = document.createElement('div');
        modal.id = 'qx-modal';
        modal.innerHTML =
            '<div class="qx-box">' +
                '<div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:18px;">' +
                    '<h2>Zu Quentn exportieren</h2>' +
                    '<button id="qx-close" style="background:none;border:none;font-size:22px;cursor:pointer;color:#94a3b8;padding:4px 8px;line-height:1;">\u2715</button></div>' +
                '<div class="qx-info">' +
                    '<div><b>' + status.pending + '</b> neue Leads werden exportiert.</div>' +
                    '<div style="margin-top:4px;color:#94a3b8;">Bereits exportiert: ' + status.already_exported + '</div></div>' +
                '<div style="margin-bottom:18px;">' +
                    '<label class="qx-lbl">Tag in Quentn (optional)</label>' +
                    '<select id="qx-tag"><option value="">Kein Tag</option></select>' +
                    '<p style="margin:6px 0 0;font-size:12px;color:#94a3b8;">Tags werden aus deinem Quentn-Account geladen.</p></div>' +
                '<button class="qx-btn" id="qx-go"' + (status.pending === 0 ? ' disabled' : '') + '>' +
                    (status.pending === 0 ? 'Keine neuen Leads' : 'Jetzt ' + status.pending + ' exportieren') + '</button>' +
            '</div>';
        document.body.appendChild(modal);

        var close = function () { modal.remove(); };
        document.getElementById('qx-close').addEventListener('click', close);
        modal.addEventListener('click', function (e) { if (e.target === modal) close(); });

        API.get('/admin/members/quentn/tags').then(function (res) {
            var sel = document.getElementById('qx-tag');
            if (!sel || !res || !res.tags) return;
            res.tags.forEach(function (t) {
                var o = document.createElement('option');
                o.value = t.id; o.textContent = t.name;
                sel.appendChild(o);
            });
        }).catch(function () { /* Tags optional */ });

        document.getElementById('qx-go').addEventListener('click', async function () {
            var btn = this;
            if (btn.disabled) return;
            var tagSel = document.getElementById('qx-tag');
            var tagIds = tagSel && tagSel.value ? [parseInt(tagSel.value, 10)] : [];
            btn.disabled = true; btn.textContent = 'Exportiere...';
            var res = await API.post('/admin/members/quentn/export', { tag_ids: tagIds });
            if (res) {
                Toast.success((res.exported || 0) + ' Leads zu Quentn exportiert' +
                    (res.failed ? ' (' + res.failed + ' fehlgeschlagen)' : '') + '.');
                close();
            } else {
                btn.disabled = false; btn.textContent = 'Erneut versuchen';
            }
        });
    }

    function injectButton() {
        var exportBtn = document.getElementById('export-btn');
        if (!exportBtn || document.getElementById('qx-btn')) return;
        var b = document.createElement('button');
        b.id = 'qx-btn';
        b.className = 'btn btn-secondary btn-sm';
        b.innerHTML = '\u2197\uFE0F Quentn';
        b.title = 'Neue Leads zu Quentn exportieren';
        b.addEventListener('click', openModal);
        exportBtn.parentNode.insertBefore(b, exportBtn);
    }

    function injectWithRetry() {
        var tries = 0;
        var iv = setInterval(function () {
            if (document.getElementById('export-btn')) {
                injectButton();
                clearInterval(iv);
            }
            if (++tries > 30) clearInterval(iv);
        }, 200);
    }

    // Den im Router registrierten Handler umhuellen (nicht window.PageAdminMembers).
    function wrapRoute() {
        if (typeof Router === 'undefined' || !Router.routes) return false;
        var route = Router.routes['/admin/members'];
        if (!route || typeof route.handler !== 'function') return false;
        if (route.handler.__qxWrapped) return true;

        var orig = route.handler;
        var wrapped = async function () {
            var r = await orig.apply(this, arguments);
            injectWithRetry();
            return r;
        };
        wrapped.__qxWrapped = true;

        // Re-Register (last-write-wins) mit gleichen Optionen
        Router.add('/admin/members', wrapped, { auth: true, admin: true });

        // Falls bereits auf der Seite: sofort Button injizieren
        if (document.getElementById('export-btn')) injectButton();
        return true;
    }

    if (!wrapRoute()) {
        var t = 0;
        var w = setInterval(function () {
            if (wrapRoute() || ++t > 80) clearInterval(w);
        }, 100);
    }
})();
