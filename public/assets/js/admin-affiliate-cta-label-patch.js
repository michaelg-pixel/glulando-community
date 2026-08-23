/**
 * admin-affiliate-cta-label-patch.js v1.0
 *
 * Erweitert das Edit-Modal der Affiliate-Produkte um einen festen
 * CTA-Button-Text (product_catalog.cta_label). Ohne festen Text erfindet
 * die KI bei jedem Auto-Post ein neues Label.
 *
 * Additiver Patch — admin-affiliate-products.js bleibt unveraendert.
 * Muss NACH admin-affiliate-products.js geladen werden.
 */
(function () {
    'use strict';

    var orig = window.openEditModal;
    if (typeof orig !== 'function') return;

    var QUICK = ['Jetzt ansehen', 'Tool ansehen', 'Mehr erfahren', 'Zum Angebot'];
    var cache = null;

    async function loadLabels() {
        try {
            var r = await API.get('/admin/affiliate-products/cta-labels');
            return (r && (r.labels || (r.data && r.data.labels))) || {};
        } catch (e) { return {}; }
    }

    function esc(s) {
        var d = document.createElement('div');
        d.textContent = s == null ? '' : s;
        return d.innerHTML;
    }

    function buildBox(current) {
        var box = document.createElement('div');
        box.className = 'form-group gl-ap-cta';
        box.style.cssText = 'background:var(--bg-secondary);padding:12px;border-radius:10px;';
        box.innerHTML =
            '<label class="form-label" style="font-weight:700">\uD83D\uDD18 Button-Text im Post' +
            '<span style="color:var(--text-muted);font-weight:400;font-size:11px"> &mdash; optional</span></label>' +
            '<div class="text-xs text-muted" style="margin-bottom:8px;line-height:1.5">' +
            'Fest gesetzt = die KI kann den Text nicht mehr selbst erfinden. Leer lassen = Standard-CTA.</div>' +
            '<div style="display:flex;gap:6px;flex-wrap:wrap;margin-bottom:8px">' +
            QUICK.map(function (q) {
                return '<button type="button" class="btn btn-sm gl-ap-cta-quick" data-v="' + esc(q) +
                    '" style="background:#fff;border:1px solid var(--border);color:var(--text)">' + esc(q) + '</button>';
            }).join('') +
            '</div>' +
            '<input class="form-input" id="ape-cta-label" maxlength="30" placeholder="z.B. Jetzt ansehen" value="' +
            esc(current) + '" autocomplete="off">' +
            '<label style="display:flex;align-items:center;gap:8px;margin-top:10px;font-size:12.5px;cursor:pointer">' +
            '<input type="checkbox" id="ape-cta-apply" checked style="width:18px;height:18px;flex-shrink:0">' +
            '<span>Auch auf bereits ver&ouml;ffentlichte Posts anwenden</span></label>';
        return box;
    }

    window.openEditModal = async function (id) {
        await orig(id);

        var saveBtn = document.getElementById('ape-save');
        if (!saveBtn || document.getElementById('ape-cta-label')) return;
        var row = saveBtn.parentElement;
        if (!row || !row.parentElement) return;

        if (cache === null) cache = await loadLabels();
        var current = cache[String(id)] || '';

        var box = buildBox(current);
        row.parentElement.insertBefore(box, row);

        box.querySelectorAll('.gl-ap-cta-quick').forEach(function (b) {
            b.addEventListener('click', function () {
                document.getElementById('ape-cta-label').value = b.dataset.v;
            });
        });

        // Original-Listener entfernen (Klon) und eigenen Save-Handler setzen,
        // damit beide PATCHes deterministisch nacheinander laufen.
        var btn = saveBtn.cloneNode(true);
        saveBtn.parentNode.replaceChild(btn, saveBtn);

        btn.addEventListener('click', async function () {
            var pitchEl = document.getElementById('ape-pitch');
            var pitch = pitchEl ? pitchEl.value.trim() : '';
            if (!pitch) { Toast.error('Pitch erforderlich'); return; }

            var label = (document.getElementById('ape-cta-label').value || '').trim();
            var apply = document.getElementById('ape-cta-apply').checked;

            btn.disabled = true;
            var prev = btn.innerHTML;
            btn.innerHTML = '\u23F3 Speichere\u2026';
            try {
                var r1 = await API.patch('/admin/affiliate-products/' + id, {
                    ai_pitch_hint: pitch,
                    commission_percent: parseFloat(document.getElementById('ape-commission').value) || 0,
                    priority: parseInt(document.getElementById('ape-priority').value, 10) || 5,
                    valid_until: document.getElementById('ape-valid-until').value || null,
                    featured_until: document.getElementById('ape-featured-until').value || null
                });
                if (r1 === null) throw new Error('Speichern fehlgeschlagen');

                var r2 = await API.patch('/admin/affiliate-products/' + id + '/cta-label', {
                    cta_label: label,
                    apply_existing: apply
                });
                if (r2 === null) throw new Error('Button-Text konnte nicht gespeichert werden');

                cache[String(id)] = label;
                var n = (r2 && (r2.posts_updated != null ? r2.posts_updated
                    : (r2.data && r2.data.posts_updated))) || 0;
                Toast.success(n > 0 ? 'Gespeichert \u2014 ' + n + ' Post(s) aktualisiert' : 'Gespeichert');

                var cancel = document.getElementById('ape-cancel');
                if (cancel) cancel.click();
                Router.navigate('/admin/affiliate-products');
            } catch (e) {
                Toast.error((e && e.message) || 'Fehler beim Speichern');
                btn.disabled = false;
                btn.innerHTML = prev;
            }
        });
    };
})();
