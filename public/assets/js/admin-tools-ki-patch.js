/**
 * glulando — Admin Tools: Live-KI-Patch v1.1
 * v1.1: openAiMode laedt das Tool-Detail frisch (GET .../generated/{id}),
 *       damit Punkte-Preis/Tages-Limit korrekt vorbelegt sind.
 * v1.0: Additiv zu admin-tool-generator.js (v2.3) + admin-tools-redesign-patch.
 *
 * Problem: tool_type war im UI nirgends setzbar. Neue Tools wurden hart als
 * 'static' angelegt, "Regenerieren" las den Typ nur aus der DB — der Generator
 * baute den Live-KI-Block deshalb nie ein.
 *
 * Loesung: Button "Live-KI" in der Tool-Vorschau -> Modal (Live-KI an/aus,
 * Punkte-Preis, Tages-Limit) -> speichert ueber /ai-mode und regeneriert das
 * Tool direkt danach (Pflicht, damit der fetch-Block ins HTML kommt).
 */
(function () {
    function init() {
        if (typeof window.AdminToolGenerator === 'undefined') return false;
        var TG = window.AdminToolGenerator;
        if (TG.__kiPatch) return true;
        TG.__kiPatch = true;

        TG.findTool = function (id) {
            return (this.tools || []).find(function (t) { return Number(t.id) === Number(id); }) || {};
        };

        TG.openAiMode = async function (id) {
            var t = this.findTool(id);
            try {
                var d = await API.get('/admin/tools/generated/' + id);
                if (d && d.tool) t = d.tool;
            } catch (e) { /* Fallback: Listen-Daten */ }

            var isKi = t.tool_type === 'ki_powered';
            var paid = Number(t.is_paid || 0) === 1;
            var pts  = Number(t.points_price || 0) > 0 ? Number(t.points_price) : 10;
            var lim  = Number(t.daily_ai_limit || 0) > 0 ? Number(t.daily_ai_limit) : 5;

            this.showModal('\ud83e\udde0 Live-KI', '' +
            '<div style="display:flex;flex-direction:column;gap:.9rem;">' +
                '<label style="display:flex;align-items:center;gap:.6rem;background:var(--bg-card,#f9fafb);border:1px solid var(--border,#e5e7eb);border-radius:12px;padding:.75rem;cursor:pointer;">' +
                    '<input type="checkbox" id="tg-ki-on" ' + (isKi ? 'checked' : '') + ' style="width:20px;height:20px;flex-shrink:0;">' +
                    '<span><span style="font-weight:600;font-size:.9rem;">Live-KI aktivieren</span>' +
                    '<span style="display:block;font-size:.78rem;color:var(--text-muted,#6b7280);">Ergebnisse kommen live von der KI statt aus fester Liste</span></span>' +
                '</label>' +
                '<div id="tg-ki-fields" style="display:' + (isKi ? 'grid' : 'none') + ';grid-template-columns:1fr 1fr;gap:.5rem;">' +
                    '<div><label style="font-weight:600;font-size:.82rem;display:block;margin-bottom:.25rem;">\u2b50 Punkte-Preis</label>' +
                    '<input type="number" id="tg-ki-pts" min="0" value="' + (paid ? 0 : pts) + '" style="width:100%;border:1px solid var(--border,#d1d5db);border-radius:10px;padding:.55rem;box-sizing:border-box;min-height:44px;font-size:16px;"></div>' +
                    '<div><label style="font-weight:600;font-size:.82rem;display:block;margin-bottom:.25rem;">\u23f1\ufe0f KI/Tag</label>' +
                    '<input type="number" id="tg-ki-lim" min="0" value="' + lim + '" style="width:100%;border:1px solid var(--border,#d1d5db);border-radius:10px;padding:.55rem;box-sizing:border-box;min-height:44px;font-size:16px;"></div>' +
                '</div>' +
                '<p style="font-size:.76rem;color:var(--text-muted,#6b7280);margin:0;line-height:1.45;">' +
                    (paid
                        ? 'Tool ist kostenpflichtig (Digistore24) \u2014 der Zugang ist bereits abgesichert.'
                        : 'KI-Tools brauchen ein Gate: Punkte-Preis &gt; 0 (oder kostenpflichtig \u00fcber \ud83d\udcb6). Bei 0 bleibt die KI gesperrt.') +
                    ' Tages-Limit 0 = unbegrenzt (Kostenrisiko).</p>' +
                '<button onclick="AdminToolGenerator.submitAiMode(' + id + ')" id="tg-ki-btn" style="padding:.75rem;border-radius:10px;border:none;background:var(--primary,#6366f1);color:#fff;font-weight:600;cursor:pointer;font-size:.92rem;min-height:48px;">\ud83d\udcbe Speichern &amp; neu generieren</button>' +
                '<p style="font-size:.76rem;color:var(--text-muted,#6b7280);text-align:center;margin:0;">Regenerierung dauert ca. 10\u201325 Sekunden</p>' +
            '</div>');

            var cb = document.getElementById('tg-ki-on');
            if (cb) cb.addEventListener('change', function () {
                var f = document.getElementById('tg-ki-fields');
                if (f) f.style.display = cb.checked ? 'grid' : 'none';
            });
        };

        TG.submitAiMode = async function (id) {
            var cb  = document.getElementById('tg-ki-on');
            var on  = !!(cb && cb.checked);
            var ptsEl = document.getElementById('tg-ki-pts');
            var limEl = document.getElementById('tg-ki-lim');
            var pts = parseInt((ptsEl && ptsEl.value) || '0', 10) || 0;
            var lim = parseInt((limEl && limEl.value) || '0', 10) || 0;
            var btn = document.getElementById('tg-ki-btn');
            if (btn) { btn.disabled = true; btn.textContent = '\u23f3 Speichere...'; }

            try {
                var r = await API.request('PUT', '/admin/tools/generated/' + id + '/ai-mode', {
                    tool_type: on ? 'ki_powered' : 'static',
                    points_price: pts,
                    daily_ai_limit: lim
                });
                if (r && r.error) throw new Error(r.message || 'Speichern fehlgeschlagen.');
            } catch (e) {
                this.toast((e && e.message) || 'Speichern fehlgeschlagen.', 'error');
                if (btn) { btn.disabled = false; btn.textContent = '\ud83d\udcbe Speichern & neu generieren'; }
                return;
            }

            if (btn) btn.textContent = '\u23f3 KI generiert Tool neu...';
            try {
                var data = await API.post('/admin/tools/generated/' + id + '/regenerate', { prompt: '' });
                if (!data || !data.html) {
                    this.toast('Gespeichert, aber Regenerierung fehlgeschlagen. Bitte erneut versuchen.', 'warn');
                    if (btn) { btn.disabled = false; btn.textContent = '\ud83d\udcbe Speichern & neu generieren'; }
                } else {
                    this.closeModal();
                    this.toast(on ? '\ud83e\udde0 Live-KI aktiv!' : 'Tool aktualisiert.');
                    this.showPreview({ id: id, html: data.html });
                }
            } catch (e) {
                this.toast('Netzwerkfehler bei der Regenerierung.', 'error');
                if (btn) { btn.disabled = false; btn.textContent = '\ud83d\udcbe Speichern & neu generieren'; }
            }
            this.loadTools().then(function () { TG.render(); });
        };

        // Vorschau-Modal um einen "Live-KI"-Button erweitern (Original bleibt intakt).
        var origPreview = TG.showPreview.bind(TG);
        TG.showPreview = function (data) {
            origPreview(data);
            var self = this;
            setTimeout(function () {
                var ref = document.querySelector('#tg-modal button[onclick*="openRegenerate"]');
                if (!ref || !ref.parentElement) return;
                if (document.getElementById('tg-ki-open')) return;
                var t = self.findTool(data.id);
                var on = t.tool_type === 'ki_powered';
                var b = document.createElement('button');
                b.id = 'tg-ki-open';
                b.style.cssText = 'grid-column:1 / -1;padding:.55rem;border-radius:8px;border:1px solid ' +
                    (on ? '#fbbf24' : 'var(--border,#d1d5db)') + ';background:' + (on ? '#fffbeb' : 'var(--bg-card,#fff)') +
                    ';cursor:pointer;font-size:.85rem;font-weight:600;min-height:44px;';
                b.textContent = on ? '\ud83e\udde0 Live-KI aktiv \u00b7 anpassen' : '\ud83e\udde0 Live-KI aktivieren';
                b.onclick = function () { self.openAiMode(data.id); };
                ref.parentElement.appendChild(b);
            }, 120);
        };
        return true;
    }

    if (!init()) {
        var tries = 0;
        var iv = setInterval(function () {
            if (init() || ++tries > 40) clearInterval(iv);
        }, 250);
    }
})();
