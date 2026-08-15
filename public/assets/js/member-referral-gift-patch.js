/**
 * member-referral-gift-patch.js v1.0  (15.08.2026)
 *
 * Auf /referral: Karte "Dein Geschenk fuer neue Mitglieder".
 * Der Werber waehlt EINES der vom Admin freigegebenen Geschenke. Die Wahl
 * landet in affiliates.welcome_gift_ref und haengt zusaetzlich als ?g= am
 * Einladungslink, damit die Registrierungsseite es anzeigen kann.
 *
 * Rein additiv: greift NICHT in die Closure von member-referral.js ein,
 * sondern haengt sich per Observer an die gerenderte Seite (#ref-link).
 * Aktualisiert dabei auch den angezeigten Link, den Kopieren-Button und
 * den WhatsApp-Link, damit ueberall dieselbe URL steht.
 *
 * Backend: GET/POST /api/v1/referral/gift-choice (ReferralGiftController)
 *
 * Mobil: Karten-Liste mit 56px Tap-Targets, Auswahl per Radio.
 */
(function () {
    'use strict';

    var FLAG = 'data-glgiftpick';

    function esc(s) {
        return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
        });
    }

    // Link ueberall synchron halten (Input, WhatsApp, Copy-Button, QR).
    function syncLink(url) {
        if (!url) return;
        var inp = document.getElementById('ref-link');
        if (inp) inp.value = url;

        var wa = document.querySelector('a[href^="https://wa.me/"]');
        if (wa) wa.href = 'https://wa.me/?text=' + encodeURIComponent('Hey! Schau mal rein: ' + url);

        var copy = document.getElementById('ref-copy');
        if (copy && !copy.getAttribute('data-glgiftbound')) {
            copy.setAttribute('data-glgiftbound', '1');
            copy.addEventListener('click', function () {
                var v = document.getElementById('ref-link');
                if (v && v.value) navigator.clipboard.writeText(v.value).catch(function () {});
            }, true); // capture: laeuft vor dem Original-Handler
        }

        var qr = document.querySelector('#ref-qr-panel img');
        if (qr) {
            var src = 'https://api.qrserver.com/v1/create-qr-code/?size=180x180&data=' + encodeURIComponent(url);
            qr.src = src;
            var dl = document.querySelector('#ref-qr-panel a[download]');
            if (dl) dl.href = src;
        }
    }

    function inject() {
        var linkInput = document.getElementById('ref-link');
        if (!linkInput) return;
        var host = linkInput.closest('.card');
        if (!host || host.hasAttribute(FLAG)) return;
        host.setAttribute(FLAG, '1');

        var card = document.createElement('div');
        card.className = 'card mb-4';
        card.id = 'glgift-card';
        card.style.display = 'none';
        host.parentNode.insertBefore(card, host.nextSibling);

        API.get('/referral/gift-choice').then(function (res) {
            if (!res || !res.enabled || !res.items || !res.items.length) return;
            render(card, res);
            card.style.display = '';
            syncLink(res.link);
        }).catch(function () { /* still: Feature einfach nicht anzeigen */ });
    }

    function render(card, data) {
        var rows = data.items.map(function (i) {
            var checked = (i.ref === data.current) ? ' checked' : '';
            return '<label class="glgift-row" style="display:flex;align-items:center;gap:12px;padding:12px;border:1px solid var(--border,#e2e8f0);border-radius:12px;margin-bottom:8px;cursor:pointer;min-height:56px">' +
                '<input type="radio" name="glgift" class="glgift-rb" value="' + esc(i.ref) + '"' + checked +
                ' style="width:20px;height:20px;flex-shrink:0">' +
                '<span style="font-size:20px;flex-shrink:0">' + esc(i.icon || '🎁') + '</span>' +
                '<span style="flex:1;min-width:0">' +
                '<span style="display:block;font-weight:600;font-size:14px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap">' + esc(i.title) + '</span>' +
                '<span style="display:block;font-size:12px;color:var(--text-muted,#64748b)">' + esc(i.label || '') + '</span>' +
                '</span></label>';
        }).join('');

        card.innerHTML = '<div class="card-body">' +
            '<h3 style="margin:0 0 6px">&#x1F381; Dein Geschenk f&uuml;r neue Mitglieder</h3>' +
            '<p class="text-sm text-muted" style="margin:0 0 14px">Wer &uuml;ber deinen Link beitritt, bekommt das hier geschenkt &mdash; ' +
            'sobald die E-Mail best&auml;tigt ist. Deine Punkte bleiben davon unber&uuml;hrt.</p>' +
            rows +
            '<button class="btn btn-primary" id="glgift-save" style="margin-top:6px">Auswahl speichern</button>' +
            '</div>';

        card.querySelector('#glgift-save').addEventListener('click', function () {
            var sel = card.querySelector('.glgift-rb:checked');
            if (!sel) { Toast.error('Bitte ein Geschenk ausw\u00e4hlen'); return; }
            var btn = this, old = btn.innerHTML;
            btn.disabled = true; btn.innerHTML = '<span class="spinner-sm"></span>';

            API.post('/referral/gift-choice', { ref: sel.value }).then(function (r) {
                if (r) {
                    Toast.success('Geschenk gespeichert!');
                    syncLink(r.link);
                }
                btn.disabled = false; btn.innerHTML = old;
            }).catch(function (e) {
                Toast.error((e && e.message) || 'Speichern fehlgeschlagen');
                btn.disabled = false; btn.innerHTML = old;
            });
        });
    }

    var obs = new MutationObserver(function () { inject(); });
    function start() {
        var root = document.getElementById('page-content') || document.body;
        obs.observe(root, { childList: true, subtree: true });
        inject();
    }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start);
    else start();
})();
