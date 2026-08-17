/**
 * member-referral-ai-image-patch.js v1.1  (17.08.2026)
 *
 * v1.1: POSITION. v1.0 haengte die Bild-Karte direkt unter die Geschenk-Karte,
 *       also GANZ OBEN — der Werbetext-Generator lag dadurch weit darunter und
 *       wurde uebersehen ("ich sehe nur das Bild"). Richtige Reihenfolge ist
 *       Text zuerst, Bild danach: die Karte haengt jetzt unter der Karte mit
 *       den KI-Einladungstexten (#ref-ki-btn).
 *
 * Karte "KI-Werbebilder" auf /referral. Der Werber erzeugt ein Story- oder
 * Feed-Bild mit Hook passend zum gewaehlten Willkommensgeschenk.
 *
 * Rein additiv, gleiches Muster wie member-referral-gift-patch.js:
 * Interval statt MutationObserver, keine Eingriffe in fremde Closures.
 *
 * Backend: POST /api/v1/referral/ai-image (ReferralShareImageController)
 * Die KI-Kennzeichnung wird serverseitig ins Bild gebrannt — das Frontend
 * kann sie weder abschalten noch entfernen.
 */
(function () {
    'use strict';

    var FLAG = 'data-glaiimg';
    var busy = false;

    function esc(s) {
        return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
        });
    }

    function inject() {
        // Anker: die Karte mit den KI-Einladungstexten. Das Bild ist der
        // zweite Schritt nach dem Text — nicht umgekehrt.
        if (document.getElementById('glaiimg-card')) return;
        var kiBtn = document.getElementById('ref-ki-btn');
        if (!kiBtn) return;
        var host = kiBtn.closest('.card');
        if (!host || host.hasAttribute(FLAG)) return;
        host.setAttribute(FLAG, '1');

        var card = document.createElement('div');
        card.className = 'card mb-4';
        card.id = 'glaiimg-card';
        card.innerHTML =
            '<div class="card-body">' +
            '<h3 style="margin:0 0 6px">&#x1F5BC;&#xFE0F; KI-Werbebilder</h3>' +
            '<p class="text-sm text-muted" style="margin:0 0 14px">Passendes Bild zum Werbetext oben &mdash; ' +
            'mit starkem Hook und deinem Geschenk. Jedes Bild ist sichtbar als KI-generiert gekennzeichnet.</p>' +
            '<div style="display:flex;gap:8px;flex-wrap:wrap">' +
            '<button class="btn btn-primary glaiimg-go" data-fmt="story" style="flex:1;min-width:140px;min-height:44px">Story 9:16</button>' +
            '<button class="btn btn-secondary glaiimg-go" data-fmt="post" style="flex:1;min-width:140px;min-height:44px">Feed-Post 4:5</button>' +
            '</div>' +
            '<div class="glaiimg-out" style="margin-top:14px"></div>' +
            '</div>';
        host.parentNode.insertBefore(card, host.nextSibling);

        card.querySelectorAll('.glaiimg-go').forEach(function (btn) {
            btn.addEventListener('click', function () { run(card, btn.getAttribute('data-fmt')); });
        });
    }

    function run(card, format) {
        if (busy) return;
        busy = true;

        var out = card.querySelector('.glaiimg-out');
        var btns = card.querySelectorAll('.glaiimg-go');
        btns.forEach(function (b) { b.disabled = true; });

        out.innerHTML =
            '<div style="display:flex;align-items:center;gap:10px;padding:14px;border-radius:12px;' +
            'background:rgba(148,163,184,.12);font-size:13px">' +
            '<span class="spinner-sm"></span>' +
            '<span>Bild wird erstellt &mdash; das dauert bis zu 30 Sekunden.</span></div>';

        API.post('/referral/ai-image', { format: format }).then(function (r) {
            if (!r || !r.url) throw new Error('Kein Bild erhalten');
            render(out, r);
        }).catch(function (e) {
            out.innerHTML =
                '<div style="padding:12px;border-radius:12px;background:rgba(239,68,68,.12);' +
                'border:1px solid rgba(239,68,68,.3);font-size:13px">' +
                esc((e && e.message) || 'Bild konnte nicht erstellt werden.') + '</div>';
        }).then(function () {
            busy = false;
            btns.forEach(function (b) { b.disabled = false; });
        });
    }

    function render(out, r) {
        var name = 'einladung-' + (r.format || 'story') + '.png';
        out.innerHTML =
            '<img src="' + esc(r.url) + '" alt="KI-generiertes Werbebild" ' +
            'style="width:100%;max-width:320px;display:block;margin:0 auto 12px;border-radius:14px">' +
            (r.hook ? '<p style="margin:0 0 10px;font-size:13px;text-align:center;opacity:.8">Hook: ' +
                esc(r.hook) + '</p>' : '') +
            '<div style="display:flex;gap:8px;flex-wrap:wrap">' +
            '<a class="btn btn-primary" href="' + esc(r.url) + '" download="' + name + '" ' +
            'style="flex:1;min-width:130px;min-height:44px;display:flex;align-items:center;justify-content:center">Speichern</a>' +
            '<button class="btn btn-secondary glaiimg-share" style="flex:1;min-width:130px;min-height:44px">Teilen</button>' +
            '</div>' +
            '<p style="margin:10px 0 0;font-size:11px;opacity:.65;text-align:center">' +
            'Das Bild tr&auml;gt den Hinweis &bdquo;KI-generiert&ldquo;. Bitte nicht wegschneiden &mdash; ' +
            'die Kennzeichnung ist Pflicht.</p>';

        var shareBtn = out.querySelector('.glaiimg-share');
        if (shareBtn) shareBtn.addEventListener('click', function () { share(r); });
    }

    function share(r) {
        var url = location.origin + r.url;
        var text = (r.hook || '') + (r.gift ? ' \u2014 ' + r.gift : '');

        // Web Share mit Datei, sonst Link kopieren.
        if (navigator.canShare && window.fetch) {
            fetch(r.url).then(function (res) { return res.blob(); }).then(function (blob) {
                var file = new File([blob], 'einladung.png', { type: 'image/png' });
                if (navigator.canShare({ files: [file] })) {
                    return navigator.share({ files: [file], text: text });
                }
                throw new Error('no file share');
            }).catch(function () { copy(url); });
            return;
        }
        copy(url);
    }

    function copy(url) {
        if (navigator.clipboard) {
            navigator.clipboard.writeText(url).then(function () {
                if (window.Toast) Toast.success('Bild-Link kopiert');
            }).catch(function () {});
        }
    }

    function tick() { inject(); }

    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', tick);
    else tick();
    setInterval(tick, 1200);
})();
