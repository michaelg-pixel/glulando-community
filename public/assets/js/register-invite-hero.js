/**
 * register-invite-hero.js v1.1  (15.08.2026)
 *
 * v1.1 BUGFIX: v1.0 nutzte einen MutationObserver auf document.body mit
 *      subtree:true. Das ist projektweit verboten (CPU-Freeze, siehe
 *      member-course-preview-lessons-patch.js v2.1). Ersetzt durch
 *      popstate + Link-Klick-Delegation + begrenzte Timeouts und ein
 *      schlankes Interval, das nur auf /register ueberhaupt etwas tut.
 * v1.0: Einladungs-Block ueber dem Registrierungsformular.
 *
 * Auf /register?ref={code}: "Marco hat dich eingeladen" + das Willkommens-
 * geschenk, das der Werber ausgewaehlt hat.
 *
 * WARUM KEINE EIGENE LANDINGPAGE: Das bestehende Formular traegt DOI,
 * AGB-/Datenschutz-/KI-Einwilligung, Turnstile, Honeypot und Rate-Limit.
 * Ein zweites Formular haette all das dupliziert — Wartungslast und
 * DSGVO-Risiko bei jeder kuenftigen Aenderung.
 *
 * Backend: GET /api/v1/referral/invite/{code} (public, datensparsam).
 */
(function () {
    'use strict';

    var FLAG = 'data-glinvite';
    var data = null;
    var loading = false;

    function esc(s) {
        return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
        });
    }

    function onRegister() {
        var p = location.pathname;
        return p === '/register' || p === '/register/';
    }

    function refCode() {
        try {
            var v = new URLSearchParams(location.search).get('ref');
            if (v && /^[a-zA-Z0-9_\-]{3,100}$/.test(v)) return v;
        } catch (e) {}
        return null;
    }

    function build() {
        var name = data.referrer_name;
        var gift = data.gift;

        var head = name
            ? '<strong>' + esc(name) + '</strong> hat dich eingeladen'
            : 'Du wurdest eingeladen';

        var giftHtml = '';
        if (gift) {
            var img = gift.image
                ? '<img src="' + esc(gift.image) + '" alt="" style="width:56px;height:56px;border-radius:10px;object-fit:cover;flex-shrink:0">'
                : '<span style="font-size:32px;line-height:1;flex-shrink:0">' + esc(gift.icon || '🎁') + '</span>';

            giftHtml =
                '<div style="display:flex;align-items:center;gap:12px;background:rgba(255,255,255,.14);' +
                'border:1px solid rgba(255,255,255,.24);border-radius:12px;padding:12px;margin-top:12px">' +
                img +
                '<span style="flex:1;min-width:0">' +
                '<span style="display:block;font-size:11px;opacity:.85;letter-spacing:.4px;text-transform:uppercase">Dein Willkommensgeschenk</span>' +
                '<span style="display:block;font-weight:700;font-size:14px;line-height:1.35;margin-top:2px">' + esc(gift.label || gift.title) + '</span>' +
                '</span></div>' +
                '<div style="font-size:12px;opacity:.8;margin-top:8px">' +
                'Wird freigeschaltet, sobald du deine E-Mail best&auml;tigt hast.</div>';
        }

        var box = document.createElement('div');
        box.id = 'gl-invite-hero';
        box.style.cssText =
            'background:linear-gradient(135deg,var(--primary,#1E40AF),var(--primary-dark,#5b21b6));' +
            'color:#fff;border-radius:16px;padding:18px 16px;margin:0 auto 18px;max-width:440px;' +
            'box-shadow:0 10px 30px rgba(0,0,0,.14)';
        box.innerHTML =
            '<div style="display:flex;align-items:center;gap:10px">' +
            '<span style="font-size:24px;line-height:1">&#x1F381;</span>' +
            '<span style="font-size:15px;line-height:1.4">' + head +
            (data.community_name ? ' zu <strong>' + esc(data.community_name) + '</strong>' : '') +
            '</span></div>' + giftHtml;
        return box;
    }

    // Anker: das E-Mail-Feld ist auf jeder Variante des Formulars vorhanden.
    function anchor() {
        var input = document.querySelector(
            '#page-content input[type="email"], #app input[type="email"], input[name="email"]'
        );
        if (!input) return null;
        var card = input.closest('.card') || input.closest('form');
        if (card && card.parentNode) return card;
        return input.parentNode;
    }

    function inject() {
        if (!onRegister()) return;
        if (document.getElementById('gl-invite-hero')) return;
        if (!data || !data.found) return;

        var a = anchor();
        if (!a || a.hasAttribute(FLAG)) return;
        a.setAttribute(FLAG, '1');
        a.parentNode.insertBefore(build(), a);
    }

    function load() {
        if (!onRegister()) return;
        if (data) { inject(); return; }
        if (loading) return;
        var code = refCode();
        if (!code) return;
        loading = true;

        fetch('/api/v1/referral/invite/' + encodeURIComponent(code), {
            headers: { 'Accept': 'application/json' }
        })
            .then(function (r) { return r.json(); })
            .then(function (j) {
                // Envelope: { success, data: {...} }
                data = (j && j.data) ? j.data : j;
                loading = false;
                inject();
            })
            .catch(function () { loading = false; });
    }

    /* v1.1: Kein Observer auf document.body. Stattdessen die Zeitpunkte
       abdecken, zu denen /register tatsaechlich gerendert wird. */
    function boot() {
        load();
        [300, 800, 1600, 2600].forEach(function (ms) { setTimeout(load, ms); });
        window.addEventListener('popstate', function () { setTimeout(load, 250); });
        document.addEventListener('click', function (e) {
            if (e.target && e.target.closest && e.target.closest('a[data-link]')) {
                setTimeout(load, 250);
            }
        }, true);
        // Schlankes Netz fuer spaete Renders — tut ausserhalb /register nichts.
        setInterval(function () {
            if (onRegister() && !document.getElementById('gl-invite-hero')) load();
        }, 1500);
    }

    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', boot);
    else boot();
})();
