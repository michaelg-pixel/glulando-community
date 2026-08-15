/**
 * admin-referral-ds24-suggest-patch.js v1.0  (15.08.2026)
 *
 * Ergaenzt den Tab "💰 Provision" auf /admin/referral um eine Liste aller
 * DS24-Produkte, die in dieser Community tatsaechlich hinterlegt sind
 * (Kurse, Bundles, Spaces, Tools, Gruppen-Coachings, Termine,
 * Community-Zugang) — inklusive Hinweis, welche davon noch nicht
 * freigegeben sind, und einem Knopf zum Uebernehmen.
 *
 * WARUM: Die Freigabeliste musste von Hand gepflegt werden. Legt der Admin
 * ein neues Produkt an und vergisst den Eintrag, taggt der
 * Ds24VendorLinkTagger dort nicht — der Werber bekommt stillschweigend
 * keine Provision, und niemand merkt es. Ein stiller Ausfall ist die
 * schlechteste Fehlerart, deshalb macht diese Liste ihn sichtbar.
 *
 * WICHTIG (steht auch in der UI): Das loest nur die Haelfte. Die Produkte
 * muessen zusaetzlich bei Digistore24 im Einladungslink des Vendors
 * enthalten sein — sonst besteht gar keine Partnerschaft und die Provision
 * kann nicht zugeordnet werden.
 *
 * Rein additiv, eigener Patch: admin-referral-gift-patch.js rendert den Tab,
 * dieser haengt den Block darunter. Kein Observer auf document.body.
 *
 * Backend: GET /admin/referral/ds24-suggest
 */
(function () {
    'use strict';

    var FLAG = 'data-glsuggest';

    function esc(s) {
        return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
        });
    }

    function onPage() {
        return (location.pathname || '').indexOf('/admin/referral') === 0;
    }

    /** Anker: das Produkt-ID-Feld aus dem Provisions-Tab. */
    function inject() {
        if (!onPage()) return;
        var idsInput = document.getElementById('gld-ids');
        if (!idsInput) return;
        var card = idsInput.closest('.card-body') || idsInput.parentNode;
        if (!card || card.hasAttribute(FLAG)) return;
        card.setAttribute(FLAG, '1');

        var box = document.createElement('div');
        box.id = 'glsug-box';
        box.style.cssText = 'margin:0 0 18px';
        box.innerHTML = '<div class="skeleton" style="height:80px"></div>';

        // Direkt unter das Produkt-ID-Feld haengen (nach dem form-group).
        var group = idsInput.closest('.form-group') || idsInput;
        if (group.nextSibling) group.parentNode.insertBefore(box, group.nextSibling);
        else group.parentNode.appendChild(box);

        API.get('/admin/referral/ds24-suggest').then(function (d) {
            render(box, d || {}, idsInput);
        }).catch(function () { box.remove(); });
    }

    function render(box, d, idsInput) {
        var items = d.items || [];
        var missing = d.missing || [];

        if (!items.length) {
            box.innerHTML =
                '<div style="padding:11px 13px;border-radius:10px;background:var(--bg-secondary,#f1f5f9);' +
                'font-size:12.5px;color:var(--text-muted,#64748b);line-height:1.5">' +
                'In dieser Community ist noch kein Produkt mit einer Digistore24-ID hinterlegt. ' +
                'Sobald du einen Kurs, Space oder ein Tool mit DS24-Produkt anlegst, erscheint es hier.' +
                '</div>';
            return;
        }

        var rows = items.map(function (i) {
            var isMissing = missing.indexOf(i.id) !== -1;
            return '<div style="display:flex;align-items:center;gap:9px;padding:8px 0;' +
                'border-top:1px solid var(--border,#e2e8f0)">' +
                '<span style="flex-shrink:0;font-size:14px">' + (isMissing ? '&#x26A0;&#xFE0F;' : '&#x2705;') + '</span>' +
                '<span style="flex:1;min-width:0">' +
                '<span style="display:block;font-size:13px;font-weight:600;overflow:hidden;' +
                'text-overflow:ellipsis;white-space:nowrap">' + esc(i.label) + '</span>' +
                '<span style="display:block;font-size:11.5px;color:var(--text-muted,#64748b)">' +
                esc(i.type) + ' &middot; ID ' + esc(i.id) + '</span></span>' +
                (isMissing
                    ? '<span class="badge badge-warning" style="flex-shrink:0;font-size:10.5px">fehlt</span>'
                    : '') +
                '</div>';
        }).join('');

        var head = missing.length
            ? '<strong>' + missing.length + ' Produkt' + (missing.length === 1 ? '' : 'e') +
              ' noch nicht freigegeben</strong> &mdash; dort bekommt der Werber aktuell keine Provision.'
            : '<strong>Alle Produkte freigegeben.</strong>';

        box.innerHTML =
            '<div style="border:1px solid var(--border,#e2e8f0);border-radius:12px;padding:12px 14px">' +
            '<div style="font-size:12.5px;line-height:1.5;margin-bottom:4px">' + head + '</div>' +
            rows +
            (missing.length
                ? '<button class="btn btn-outline btn-sm" id="glsug-take" style="margin-top:12px;width:100%">' +
                  'Alle ' + missing.length + ' &uuml;bernehmen</button>'
                : '') +
            '<div style="display:flex;gap:8px;margin-top:12px;padding:10px 12px;border-radius:9px;' +
            'background:rgba(217,119,6,.09);border:1px solid rgba(217,119,6,.28);font-size:12px;line-height:1.5">' +
            '<span style="flex-shrink:0">&#x26A0;&#xFE0F;</span>' +
            '<span>Denk daran: Ein neues Produkt muss <strong>zus&auml;tzlich bei Digistore24</strong> in ' +
            'deinen Einladungslink aufgenommen werden. Ohne Partnerschaft dort kann die Provision ' +
            'nicht zugeordnet werden &mdash; auch wenn die ID hier steht.</span></div>' +
            '</div>';

        var take = document.getElementById('glsug-take');
        if (take) take.addEventListener('click', function () {
            var cur = (idsInput.value || '').split(',').map(function (s) { return s.trim(); })
                .filter(function (s) { return s !== ''; });
            missing.forEach(function (id) { if (cur.indexOf(id) === -1) cur.push(id); });
            idsInput.value = cur.join(',');
            take.disabled = true;
            take.textContent = '\u00dcbernommen \u2014 jetzt speichern';
            if (typeof Toast !== 'undefined') {
                Toast.success('Eingetragen. Noch auf "Speichern" tippen.');
            }
            var save = document.getElementById('gld-save');
            if (save) { try { save.scrollIntoView({ behavior: 'smooth', block: 'center' }); } catch (e) {} }
        });
    }

    function boot() {
        inject();
        [400, 900, 1800].forEach(function (ms) { setTimeout(inject, ms); });
        window.addEventListener('popstate', function () { setTimeout(inject, 250); });
        document.addEventListener('click', function (e) {
            // Tab-Wechsel im Referral-Bereich -> Block neu setzen.
            if (e.target && e.target.classList && e.target.classList.contains('tab')) {
                setTimeout(inject, 350);
                setTimeout(inject, 900);
            }
        }, true);
        setInterval(function () {
            if (onPage() && document.getElementById('gld-ids') && !document.getElementById('glsug-box')) {
                inject();
            }
        }, 1500);
    }

    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', boot);
    else boot();
})();
