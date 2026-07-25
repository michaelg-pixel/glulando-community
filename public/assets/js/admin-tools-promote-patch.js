/**
 * glulando — Admin Tools: Feed-Promote-Patch v1.0
 * Additiv zu admin-tool-generator.js / -redesign-patch / -ki-patch.
 *
 * Button "📣 Im Feed posten" in der Tool-Vorschau (die direkt nach dem
 * Erstellen aufgeht) -> Modal mit vorbefuelltem Text, optionalem KI-Vorschlag
 * und Ziel-Auswahl (Hauptfeed oder zugeordneter Space).
 *
 * Backend: ToolPromoteController
 *   POST /admin/tools/generated/{id}/promote
 *   POST /admin/tools/generated/{id}/promote-text
 */
(function () {
    function init() {
        if (typeof window.AdminToolGenerator === 'undefined') return false;
        var TG = window.AdminToolGenerator;
        if (TG.__promotePatch) return true;
        TG.__promotePatch = true;

        function toolUrl(t) {
            return t.space_id
                ? location.origin + '/dashboard?openSpace=' + t.space_id
                : location.origin + '/tool/' + t.id;
        }

        function defaultText(t) {
            var p = ['\uD83D\uDEE0\uFE0F Neu: ' + (t.title || 'Tool')];
            if (t.description) p.push(String(t.description).substring(0, 200));
            var pts = Number(t.points_price || 0);
            if (Number(t.is_paid) === 1 && t.price_eur) {
                p.push('Premium-Tool f\u00fcr ' + Number(t.price_eur).toFixed(2).replace('.', ',') + ' \u20AC' +
                    (pts > 0 ? ' \u2014 oder f\u00fcr ' + pts + ' Punkte freischalten.' : '.'));
            } else if (pts > 0) {
                p.push('Schalte es mit ' + pts + ' Punkten frei \u2B50');
            } else {
                p.push('Kostenlos f\u00fcr alle Mitglieder.');
            }
            p.push('\n\uD83D\uDC49 Hier ausprobieren: ' + toolUrl(t));
            return p.join('\n\n');
        }

        TG.__promoAi = false;

        TG.openPromote = async function (id) {
            var t = (this.tools || []).find(function (x) { return Number(x.id) === Number(id); }) || { id: id };
            try {
                var d = await API.get('/admin/tools/generated/' + id);
                if (d && d.tool) t = d.tool;
            } catch (e) { /* Fallback: Listen-Daten */ }

            TG.__promoAi = false;
            var hasSpace = !!t.space_id;
            var spaceName = t.space_name ? this.esc(t.space_name) : 'zugeordneter Space';

            this.showModal('\uD83D\uDCE3 Im Feed posten',
            '<div style="display:flex;flex-direction:column;gap:.85rem;">' +
                '<div><label style="font-weight:600;font-size:.85rem;display:block;margin-bottom:.25rem;">Post-Text</label>' +
                '<textarea id="tg-promo-text" rows="8" style="width:100%;border:1px solid var(--border,#d1d5db);border-radius:10px;padding:.65rem;font-size:16px;line-height:1.45;resize:vertical;box-sizing:border-box;">' +
                this.esc(defaultText(t)) + '</textarea></div>' +
                '<button onclick="AdminToolGenerator.promoteAiText(' + id + ')" id="tg-promo-ai" style="padding:.6rem;border-radius:10px;border:1px solid var(--border,#d1d5db);background:var(--bg-card,#fff);cursor:pointer;font-size:.86rem;font-weight:600;min-height:44px;">\u2728 KI-Text vorschlagen</button>' +
                (hasSpace
                    ? '<label style="display:flex;align-items:center;gap:.55rem;font-size:.85rem;cursor:pointer;background:var(--bg-card,#f9fafb);border:1px solid var(--border,#e5e7eb);border-radius:12px;padding:.7rem;">' +
                      '<input type="checkbox" id="tg-promo-space" data-space="' + Number(t.space_id) + '" style="width:18px;height:18px;flex-shrink:0;">' +
                      '<span>Statt in den Hauptfeed in <strong>' + spaceName + '</strong> posten</span></label>'
                    : '<p style="font-size:.78rem;color:var(--text-muted,#6b7280);margin:0;">Der Post erscheint im Hauptfeed deiner Community.</p>') +
                '<button onclick="AdminToolGenerator.submitPromote(' + id + ')" id="tg-promo-btn" style="padding:.75rem;border-radius:10px;border:none;background:linear-gradient(90deg,#4f46e5,#6366f1);color:#fff;font-weight:700;cursor:pointer;font-size:.95rem;min-height:48px;">\uD83D\uDCE3 Jetzt ver\u00f6ffentlichen</button>' +
            '</div>');
        };

        TG.promoteAiText = async function (id) {
            var btn = document.getElementById('tg-promo-ai');
            if (btn) { btn.disabled = true; btn.textContent = '\u23F3 KI schreibt...'; }
            try {
                var r = await API.post('/admin/tools/generated/' + id + '/promote-text', {});
                var ta = document.getElementById('tg-promo-text');
                if (r && r.text && ta) {
                    ta.value = r.text;
                    TG.__promoAi = true;
                    this.toast('KI-Text eingef\u00fcgt \u2014 du kannst ihn noch anpassen.');
                } else {
                    this.toast('Kein Text erhalten.', 'warn');
                }
            } catch (e) {
                this.toast((e && e.message) || 'KI nicht erreichbar.', 'error');
            }
            if (btn) { btn.disabled = false; btn.textContent = '\u2728 KI-Text vorschlagen'; }
        };

        TG.submitPromote = async function (id) {
            var ta = document.getElementById('tg-promo-text');
            var content = ta ? ta.value.trim() : '';
            if (content.length < 10) return this.toast('Bitte einen Text eingeben.', 'error');

            var cb = document.getElementById('tg-promo-space');
            var spaceId = (cb && cb.checked) ? Number(cb.dataset.space || 0) : null;

            var btn = document.getElementById('tg-promo-btn');
            if (btn) { btn.disabled = true; btn.textContent = '\u23F3 Ver\u00f6ffentliche...'; }
            try {
                var r = await API.post('/admin/tools/generated/' + id + '/promote', {
                    content: content,
                    space_id: spaceId,
                    ai_text: TG.__promoAi ? 1 : 0
                });
                if (r && r.error) throw new Error(r.message || 'Fehler.');
                this.closeModal();
                this.toast('\uD83D\uDCE3 Im Feed ver\u00f6ffentlicht!');
            } catch (e) {
                this.toast((e && e.message) || 'Ver\u00f6ffentlichen fehlgeschlagen.', 'error');
                if (btn) { btn.disabled = false; btn.textContent = '\uD83D\uDCE3 Jetzt ver\u00f6ffentlichen'; }
            }
        };

        // Button in die Vorschau einhaengen (laeuft nach dem KI-Patch-Wrapper).
        var origPreview = TG.showPreview.bind(TG);
        TG.showPreview = function (data) {
            origPreview(data);
            var self = this;
            setTimeout(function () {
                var ref = document.querySelector('#tg-modal button[onclick*="openRegenerate"]');
                if (!ref || !ref.parentElement) return;
                if (document.getElementById('tg-promo-open')) return;
                var b = document.createElement('button');
                b.id = 'tg-promo-open';
                b.style.cssText = 'grid-column:1 / -1;padding:.6rem;border-radius:8px;border:none;' +
                    'background:linear-gradient(90deg,#4f46e5,#6366f1);color:#fff;cursor:pointer;' +
                    'font-size:.87rem;font-weight:700;min-height:44px;';
                b.textContent = '\uD83D\uDCE3 Im Feed posten';
                b.onclick = function () { self.openPromote(data.id); };
                ref.parentElement.appendChild(b);
            }, 160);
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
