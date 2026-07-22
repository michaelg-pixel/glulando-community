/**
 * glulando — Admin Tool Generator: KI-Vorschau + KI-Toggle-Patch v1.1
 *
 * v1.1: + KI-Toggle im Erstell-Modal. Bisher setzte submitCreate tool_type
 *       HART auf 'static' -> neue Tools bekamen NIE Live-KI. Jetzt waehlt
 *       der Admin beim Erstellen "Statisch" oder "KI-Tool". KI-Tools sind
 *       strikt Premium (is_paid=1); nach dem Generieren oeffnet sich direkt
 *       das Preis-Modal (Preis + DS24-ID), sonst kann kein Member die KI
 *       nutzen (Endpoint verlangt is_paid=1 + Token).
 * v1.0: KI-Vorschau laedt echte /tool/{id}?k= URL statt srcdoc.
 *
 * PROBLEM (v1.0): Die Vorschau (showPreview) rendert das Tool per
 *   <iframe sandbox="allow-scripts" srcdoc="...">. Fuer KI-Tools scheitert
 *   der Live-KI-fetch dort (kein Token, opaque origin -> Button reagiert nicht).
 * FIX: Bei KI-Tools laedt die Vorschau die ECHTE URL /tool/{id}?k=TOKEN.
 *
 * Additiv: ueberschreibt openCreate, submitCreate, preview, showPreview.
 */
(function () {
    'use strict';
    if (typeof window.AdminToolGenerator === 'undefined') return;

    var ATG = window.AdminToolGenerator;

    // openCreate: + Toggle "Statisch / KI-Tool".
    ATG.openCreate = function (prefill, prefillCat) {
        prefill = prefill || '';
        prefillCat = prefillCat || '';
        var cats = ['fitness', 'business', 'coaching', 'marketing', 'bildung', 'allgemein'];
        var catOpts = cats.map(function (c) {
            return '<option value="' + c + '" ' + (c === prefillCat ? 'selected' : '') + '>' + c.charAt(0).toUpperCase() + c.slice(1) + '</option>';
        }).join('');
        var courseOpts = this.courses.map(function (c) {
            return '<option value="' + c.id + '">' + ATG.esc(c.title) + '</option>';
        }).join('');

        this.showModal('\u2728 Neues Tool erstellen', `
        <div style="display:flex;flex-direction:column;gap:.85rem;">
            <div><label style="font-weight:600;font-size:.85rem;display:block;margin-bottom:.35rem;">Tool-Typ</label>
                <div style="display:grid;grid-template-columns:1fr 1fr;gap:.5rem;">
                    <label id="tg-type-static-lbl" style="display:flex;flex-direction:column;gap:.2rem;border:2px solid var(--primary,#6366f1);border-radius:10px;padding:.6rem .7rem;cursor:pointer;">
                        <span style="display:flex;align-items:center;gap:.4rem;font-weight:600;font-size:.85rem;"><input type="radio" name="tg-type" value="static" checked style="accent-color:var(--primary,#6366f1);"> \ud83e\uddee Statisch</span>
                        <span style="font-size:.72rem;color:var(--text-muted,#6b7280);">Rechnet offline. Gratis nutzbar. Kein KI-Verbrauch.</span>
                    </label>
                    <label id="tg-type-ki-lbl" style="display:flex;flex-direction:column;gap:.2rem;border:2px solid var(--border,#e5e7eb);border-radius:10px;padding:.6rem .7rem;cursor:pointer;">
                        <span style="display:flex;align-items:center;gap:.4rem;font-weight:600;font-size:.85rem;"><input type="radio" name="tg-type" value="ki_powered" style="accent-color:var(--primary,#6366f1);"> \ud83e\udde0 KI-Tool</span>
                        <span style="font-size:.72rem;color:var(--text-muted,#6b7280);">Antwortet live per KI. Premium (kostenpflichtig).</span>
                    </label>
                </div>
                <div id="tg-ki-hint" style="display:none;font-size:.75rem;background:#fef3c7;color:#92400e;border-radius:8px;padding:.5rem .7rem;margin-top:.5rem;">\ud83d\udd12 KI-Tools sind Premium: Nach dem Generieren legst du Preis &amp; Digistore24-ID fest. Erst dann k\u00f6nnen Member die Live-KI nutzen.</div>
            </div>
            <div><label style="font-weight:600;font-size:.85rem;display:block;margin-bottom:.25rem;">Beschreibe dein Tool</label>
            <textarea id="tg-prompt" rows="4" placeholder="z.B. Kalorie-Rechner mit BMR und TDEE..." style="width:100%;border:1px solid var(--border,#d1d5db);border-radius:10px;padding:.65rem;font-size:.88rem;resize:vertical;box-sizing:border-box;">${this.esc(prefill)}</textarea></div>
            <div style="display:grid;grid-template-columns:1fr 1fr;gap:.5rem;">
                <div><label style="font-weight:600;font-size:.85rem;display:block;margin-bottom:.25rem;">Kategorie</label>
                <select id="tg-category" style="width:100%;border:1px solid var(--border,#d1d5db);border-radius:10px;padding:.5rem;box-sizing:border-box;">${catOpts}</select></div>
                <div><label style="font-weight:600;font-size:.85rem;display:block;margin-bottom:.25rem;">Mit Kurs</label>
                <select id="tg-course" style="width:100%;border:1px solid var(--border,#d1d5db);border-radius:10px;padding:.5rem;box-sizing:border-box;"><option value="">\u2013 Kein Kurs \u2013</option>${courseOpts}</select></div>
            </div>
            <button onclick="AdminToolGenerator.submitCreate()" id="tg-submit-btn" style="padding:.7rem;border-radius:10px;border:none;background:var(--primary,#6366f1);color:#fff;font-weight:600;cursor:pointer;font-size:.95rem;">\u2728 Tool generieren</button>
            <p style="font-size:.78rem;color:var(--text-muted,#6b7280);text-align:center;margin:0;">Dauer ca. 10-20 Sekunden</p>
        </div>`);

        // Toggle-Optik + Hinweis
        setTimeout(function () {
            var radios = document.querySelectorAll('input[name="tg-type"]');
            var sLbl = document.getElementById('tg-type-static-lbl');
            var kLbl = document.getElementById('tg-type-ki-lbl');
            var hint = document.getElementById('tg-ki-hint');
            function sync() {
                var val = document.querySelector('input[name="tg-type"]:checked');
                var isKi = val && val.value === 'ki_powered';
                if (sLbl) sLbl.style.borderColor = isKi ? 'var(--border,#e5e7eb)' : 'var(--primary,#6366f1)';
                if (kLbl) kLbl.style.borderColor = isKi ? 'var(--primary,#6366f1)' : 'var(--border,#e5e7eb)';
                if (hint) hint.style.display = isKi ? 'block' : 'none';
            }
            radios.forEach(function (r) { r.addEventListener('change', sync); });
            sync();
        }, 60);
    };

    // submitCreate: gewaehlten tool_type senden; bei KI-Tool danach Preis-Modal.
    ATG.submitCreate = async function () {
        var prompt = (document.getElementById('tg-prompt') && document.getElementById('tg-prompt').value || '').trim();
        var category = document.getElementById('tg-category') && document.getElementById('tg-category').value;
        var courseId = document.getElementById('tg-course') && document.getElementById('tg-course').value;
        var typeEl = document.querySelector('input[name="tg-type"]:checked');
        var toolType = typeEl ? typeEl.value : 'static';
        if (!prompt || prompt.length < 10) return this.toast('Bitte beschreibe dein Tool genauer.', 'error');
        var btn = document.getElementById('tg-submit-btn');
        btn.disabled = true; btn.textContent = '\u23f3 KI generiert...';
        try {
            var data = await API.post('/admin/tools/generate', {
                prompt: prompt,
                category: category,
                linked_course_id: courseId || null,
                tool_type: toolType
            });
            if (!data || data.error) {
                this.toast((data && data.message) || 'Fehler bei der Generierung.', 'error');
                btn.disabled = false; btn.textContent = '\u2728 Tool generieren';
                return;
            }
            this.closeModal();
            // tool_type der Vorschau mitgeben, damit KI-Preview greift.
            this.showPreview({ id: data.id, html: data.html, title: data.title, tool_type: toolType });
            var self = this;
            this.loadTools().then(function () { self.render(); });
            // KI-Tool: direkt Preis-Modal oeffnen (Premium-Pflicht).
            if (toolType === 'ki_powered' && this.openPricing) {
                this.toast('KI-Tool erstellt \u2013 jetzt Preis & Digistore24-ID festlegen.', 'success');
                setTimeout(function () { self.openPricing(data.id); }, 400);
            }
        } catch (e) {
            this.toast('Netzwerkfehler.', 'error');
            btn.disabled = false; btn.textContent = '\u2728 Tool generieren';
        }
    };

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

        setTimeout(async function () {
            var f = document.getElementById('tg-pf');
            if (!f) return;
            if (isKi && data.id) {
                try {
                    var res = await API.get('/tools/' + data.id + '/access');
                    if (res && res.url) { f.src = location.origin + res.url; return; }
                } catch (e) { /* Fallback unten */ }
                f.src = location.origin + '/tool/' + data.id;
            } else if (data.html) {
                f.srcdoc = data.html;
            }
        }, 80);
    };
})();
