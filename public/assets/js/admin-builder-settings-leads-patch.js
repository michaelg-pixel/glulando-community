/**
 * glulando — Builder Settings & Leads Patch v1.1 (03.07.2026)
 *
 * Additiv zu admin-builder-editor.js / admin-builder-pages.js:
 *  - /admin/builder-editor: ⚙️-Button -> Sheet mit Autoresponder-Webhook,
 *    Redirect nach Optin, RAW-Formular-Code (Autoresponder-HTML),
 *    Tracking-Code (Meta-Pixel etc.) (PATCH /admin/builder/pages/{id})
 *  - /admin/builder: 📥 Leads-Button -> Sheet mit Leads-Liste (max 200)
 *    + CSV-Download (client-seitig aus geladenen Leads)
 * v1.1: RAW-Formular-Code (optin_raw_html) im Einstellungen-Sheet.
 * Mobil-first, Poll-basiertes Injizieren wie andere Builder-Patches.
 */
(function () {
    'use strict';

    // ---------- Bottom-Sheet (gleicher Stil wie Editor) ----------
    function sheet(html, onMount) {
        var m = document.createElement('div');
        m.style.cssText = 'position:fixed;inset:0;background:rgba(0,0,0,.5);z-index:9999;display:flex;align-items:flex-end;justify-content:center;';
        m.innerHTML = '<div style="background:var(--bg);border-radius:16px 16px 0 0;max-width:560px;width:100%;max-height:85vh;overflow-y:auto;padding:20px 20px 28px"></div>';
        var inner = m.firstElementChild;
        inner.innerHTML = html;
        var close = function () { m.remove(); };
        m.onclick = function (e) { if (e.target === m) close(); };
        document.body.appendChild(m);
        onMount(inner, close);
    }

    var esc = function (s) { return (window.H && H.esc) ? H.esc(String(s == null ? '' : s)) : String(s == null ? '' : s); };

    // ================= EDITOR: ⚙️ Einstellungen =================
    function injectSettingsBtn() {
        if (!location.pathname.startsWith('/admin/builder-editor')) return;
        if (document.getElementById('bse-btn')) return;
        var back = document.querySelector('.gl-bld-editor [data-act="back"]');
        if (!back) return;
        var b = document.createElement('button');
        b.id = 'bse-btn';
        b.className = 'btn btn-ghost';
        b.style.cssText = 'padding:8px 12px';
        b.textContent = '⚙️';
        b.title = 'Seiten-Einstellungen';
        b.onclick = function (e) { e.preventDefault(); e.stopPropagation(); openSettings(); };
        back.parentNode.insertBefore(b, back);
    }

    async function openSettings() {
        var id = parseInt(new URLSearchParams(location.search).get('id') || '0');
        if (!id) return;
        var res = await API.get('/admin/builder/pages/' + id);
        var p = res && res.page;
        if (!p) { Toast.error('Seite nicht gefunden'); return; }

        sheet(
            '<h3 style="margin:0 0 4px">⚙️ Seiten-Einstellungen</h3>' +
            '<p class="text-sm text-muted" style="margin:0 0 14px">Autoresponder, Weiterleitung &amp; Tracking für diese Seite.</p>' +
            '<div class="form-group"><label class="form-label">📧 Autoresponder-Webhook-URL</label>' +
            '<input class="form-input" id="bse-webhook" maxlength="500" placeholder="https://… (Quentn, Klick-Tipp, Zapier)" value="' + esc(p.webhook_url) + '">' +
            '<p class="text-xs text-muted" style="margin:5px 0 0">Jeder Optin-Lead wird als JSON (name, email) an diese URL gesendet.</p></div>' +
            '<div class="form-group"><label class="form-label">📋 RAW-Formular-Code (optional)</label>' +
            '<textarea class="form-textarea" id="bse-raw" rows="5" maxlength="20000" placeholder="&lt;form&gt;…&lt;/form&gt; — HTML-Formular deines Autoresponders (Quentn, KlickTipp, ActiveCampaign …)" style="font-family:monospace;font-size:12px">' + esc(p.optin_raw_html) + '</textarea>' +
            '<p class="text-xs text-muted" style="margin:5px 0 0">Wenn gefüllt, ersetzt dieser Code das Standard-Opt-in-Formular auf der Seite.</p></div>' +
            '<div class="form-group"><label class="form-label">➡️ Redirect nach Optin (optional)</label>' +
            '<input class="form-input" id="bse-redirect" maxlength="500" placeholder="Leer = nächste Funnel-Seite / Danke-Meldung" value="' + esc(p.optin_redirect_url) + '">' +
            '</div>' +
            '<div class="form-group"><label class="form-label">📊 Tracking-Code (Head)</label>' +
            '<textarea class="form-textarea" id="bse-track" rows="5" maxlength="10000" placeholder="&lt;script&gt;…&lt;/script&gt; — z.B. Meta-Pixel, Google Tag" style="font-family:monospace;font-size:12px">' + esc(p.tracking_code) + '</textarea>' +
            '<p class="text-xs text-muted" style="margin:5px 0 0">Wird im &lt;head&gt; der Live-Seite eingefügt. Datenschutz beachten (Cookie-Consent).</p></div>' +
            '<button class="btn btn-primary" id="bse-save" style="width:100%;margin-top:8px">💾 Speichern</button>',
            function (s, close) {
                s.querySelector('#bse-save').onclick = async function () {
                    var btn = this;
                    btn.disabled = true; btn.textContent = 'Speichere…';
                    var r = await API.patch('/admin/builder/pages/' + id, {
                        webhook_url: s.querySelector('#bse-webhook').value.trim(),
                        optin_raw_html: s.querySelector('#bse-raw').value.trim(),
                        optin_redirect_url: s.querySelector('#bse-redirect').value.trim(),
                        tracking_code: s.querySelector('#bse-track').value.trim(),
                    });
                    if (r) { Toast.success('Einstellungen gespeichert'); close(); }
                    else { btn.disabled = false; btn.textContent = '💾 Speichern'; }
                };
            }
        );
    }

    // ================= ÜBERSICHT: 📥 Leads =================
    function injectLeadsBtn() {
        if (!location.pathname.startsWith('/admin/builder') ||
            location.pathname.startsWith('/admin/builder-editor')) return;
        if (document.getElementById('bse-leads-btn')) return;
        var add = document.getElementById('bld-add');
        if (!add) return;
        var b = document.createElement('button');
        b.id = 'bse-leads-btn';
        b.className = 'btn btn-ghost';
        b.style.cssText = 'padding:10px 14px';
        b.textContent = '📥 Leads';
        b.onclick = openLeads;
        add.parentNode.insertBefore(b, add);
    }

    var leadsCache = [];

    async function openLeads() {
        var res = await API.get('/admin/builder/leads');
        var leads = (res && res.leads) || [];
        var total = (res && res.total) || 0;
        leadsCache = leads;

        var rows = leads.length === 0
            ? '<div class="card"><div class="card-body" style="text-align:center;padding:26px">Noch keine Leads — sobald sich jemand einträgt, erscheint er hier.</div></div>'
            : leads.map(function (l) {
                var d = (l.created_at || '').slice(0, 16).replace('T', ' ');
                return '<div class="card mb-2"><div class="card-body" style="padding:10px 14px">' +
                    '<div style="font-weight:700;font-size:14px;word-break:break-all">' + esc(l.email) + '</div>' +
                    '<div class="text-xs text-muted">' + (l.name ? esc(l.name) + ' · ' : '') +
                    esc(l.page_title || 'Seite #' + l.page_id) + ' · ' + esc(d) + '</div>' +
                    '</div></div>';
            }).join('');

        sheet(
            '<div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:12px;gap:8px;flex-wrap:wrap">' +
            '<h3 style="margin:0">📥 Leads <span class="text-sm text-muted">(' + total + ')</span></h3>' +
            (leads.length ? '<button class="btn btn-ghost" id="bse-csv" style="padding:8px 12px">⬇️ CSV</button>' : '') +
            '</div>' + rows,
            function (s) {
                var csvBtn = s.querySelector('#bse-csv');
                if (csvBtn) csvBtn.onclick = downloadCsv;
            }
        );
    }

    function downloadCsv() {
        var lines = ['Name;E-Mail;Seite;Datum'];
        leadsCache.forEach(function (l) {
            var f = function (v) { return '"' + String(v == null ? '' : v).replace(/"/g, '""') + '"'; };
            lines.push([f(l.name), f(l.email), f(l.page_title), f(l.created_at)].join(';'));
        });
        var blob = new Blob(['\uFEFF' + lines.join('\r\n')], { type: 'text/csv;charset=utf-8' });
        var a = document.createElement('a');
        a.href = URL.createObjectURL(blob);
        a.download = 'leads.csv';
        document.body.appendChild(a);
        a.click();
        setTimeout(function () { URL.revokeObjectURL(a.href); a.remove(); }, 500);
        Toast.success('CSV heruntergeladen');
    }

    // ---------- Poll (übersteht Re-Renders) ----------
    setInterval(function () {
        try { injectSettingsBtn(); injectLeadsBtn(); } catch (e) { /* ignore */ }
    }, 500);
})();
