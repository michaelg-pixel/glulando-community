/**
 * glulando — Admin Tool Generator: KI-Vorschau-Patch v1.0
 *
 * PROBLEM: Die Vorschau (showPreview) rendert das Tool per
 *   <iframe sandbox="allow-scripts" srcdoc="...">. Fuer KI-Tools
 *   (tool_type='ki_powered') scheitert der Live-KI-fetch dort:
 *     1. srcdoc hat keine echte URL -> kein ?k= Token in window.location
 *     2. sandbox ohne allow-same-origin -> opaque origin, credentials/fetch
 *        an /api/v1/tool/{id}/ai wird blockiert -> "Button passiert nix".
 *
 * FIX: Bei KI-Tools laedt die Vorschau das Tool ueber die ECHTE URL
 *   /tool/{id}?k=TOKEN (via bestehendem access-Endpoint, Admin ist immer
 *   berechtigt). Dann laeuft die Vorschau exakt wie beim echten Member,
 *   inkl. funktionierender Live-KI. Statische Tools behalten srcdoc
 *   (kein KI-Call, keine Kosten).
 *
 * Additiv: ueberschreibt nur showPreview + preview, Basisdatei unveraendert.
 */
(function () {
    'use strict';
    if (typeof window.AdminToolGenerator === 'undefined') return;

    var ATG = window.AdminToolGenerator;

    // preview(id): tool_type mitgeben, damit showPreview weiss, ob KI-Tool.
    ATG.preview = async function (id) {
        try {
            var data = await API.get('/admin/tools/generated/' + id);
            if (data && data.tool) {
                this.showPreview({
                    id: data.tool.id,
                    html: data.tool.html_content,
                    title: data.tool.title,
                    tool_type: data.tool.tool_type,
                    is_paid: data.tool.is_paid
                });
            }
        } catch (e) { this.toast('Fehler beim Laden.', 'error'); }
    };

    // showPreview: bei KI-Tool echte URL laden, sonst Original-srcdoc.
    ATG.showPreview = function (data) {
        var isKi = (data && data.tool_type === 'ki_powered');
        this.showModal('\ud83d\udc41\ufe0f Vorschau', `
        <div style="display:flex;flex-direction:column;gap:.6rem;">
            <div style="display:flex;gap:.3rem;justify-content:flex-end;">
                <button onclick="document.getElementById('tg-pf').style.maxWidth='375px'" style="padding:.3rem .6rem;border-radius:6px;border:1px solid var(--border,#d1d5db);background:var(--bg-card,#fff);cursor:pointer;font-size:.78rem;">\ud83d\udcf1 Mobil</button>
                <button onclick="document.getElementById('tg-pf').style.maxWidth='100%'" style="padding:.3rem .6rem;border-radius:6px;border:1px solid var(--border,#d1d5db);background:var(--bg-card,#fff);cursor:pointer;font-size:.78rem;">\ud83d\udcbb Desktop</button>
            </div>
            ${isKi ? '<div style="font-size:.78rem;background:#fef3c7;color:#92400e;border-radius:8px;padding:.5rem .7rem;">\ud83e\udde0 Live-KI-Tool \u2013 die Vorschau nutzt echte KI (verbraucht einen KI-Aufruf).</div>' : ''}
            <iframe id="tg-pf" ${isKi ? 'sandbox="allow-scripts allow-same-origin"' : 'sandbox="allow-scripts"'} style="width:100%;max-width:100%;height:55vh;border:1px solid var(--border,#e5e7eb);border-radius:10px;background:#fff;margin:0 auto;display:block;transition:max-width .3s;"></iframe>
            <div style="display:grid;grid-template-columns:1fr 1fr;gap:.4rem;">
                <button onclick="AdminToolGenerator.downloadTool(${data.id})" style="padding:.45rem;border-radius:8px;border:1px solid var(--border,#d1d5db);background:var(--bg-card,#fff);cursor:pointer;font-size:.85rem;">\u2b07\ufe0f Download</button>
                <button onclick="AdminToolGenerator.showEmbed(${data.id})" style="padding:.45rem;border-radius:8px;border:1px solid var(--border,#d1d5db);background:var(--bg-card,#fff);cursor:pointer;font-size:.85rem;">\ud83d\udd17 Embed</button>
                <button onclick="AdminToolGenerator.openRegenerate(${data.id})" style="padding:.45rem;border-radius:8px;border:1px solid var(--border,#d1d5db);background:var(--bg-card,#fff);cursor:pointer;font-size:.85rem;">\ud83d\udd04 Anpassen</button>
                <button onclick="AdminToolGenerator.openLinkCourse(${data.id})" style="padding:.45rem;border-radius:8px;border:1px solid var(--border,#d1d5db);background:var(--bg-card,#fff);cursor:pointer;font-size:.85rem;">\ud83c\udf93 Kurs</button>
            </div>
        </div>`, '95vw', '90vh');

        var self = this;
        setTimeout(async function () {
            var f = document.getElementById('tg-pf');
            if (!f) return;
            if (isKi && data.id) {
                // Echte URL mit Token holen (Admin ist immer berechtigt).
                try {
                    var res = await API.get('/tools/' + data.id + '/access');
                    if (res && res.url) { f.src = location.origin + res.url; return; }
                } catch (e) { /* Fallback unten */ }
                // Fallback: ohne Token (zeigt Paywall) statt weisser Seite.
                f.src = location.origin + '/tool/' + data.id;
            } else if (data.html) {
                f.srcdoc = data.html;
            }
        }, 80);
    };
})();
