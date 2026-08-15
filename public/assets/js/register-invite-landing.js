/**
 * register-invite-landing.js v1.1  (15.08.2026)
 *
 * v1.1 FIX: Die Landeseite erschien nie. Zwei Ursachen, beide in
 *      auth-magic-link-patch.js v1.2.1 begruendet:
 *        1) /register wird dort per location.replace auf /verify-email
 *           umgeleitet (Magic-Link statt Passwort-Formular). Die Pruefung
 *           auf pathname === '/register' traf also nie zu.
 *        2) Beim Umleiten wird der Parameter "ref" in "ref_code" umbenannt.
 *      Jetzt: beide Pfade (/verify-email UND /register) und beide
 *      Parameternamen werden akzeptiert. Zusaetzlich Fallback auf das
 *      Cookie gl_ref, das AffiliateController::trackClick beim Klick auf
 *      /ref/{code} setzt — damit greift die Seite auch, wenn die Parameter
 *      unterwegs verloren gehen.
 * v1.0.1 FIX: Vollbreiten-Zeichen in line-height.
 *
 * Einladungs-Landeseite: Headline, Subheadline, Produktbox mit Cover + Wert,
 * Bulletpoints, grosser CTA.
 *
 * WARUM OVERLAY UND KEIN ECHTES MODAL UM DAS FORMULAR:
 * Das Anmeldeformular ist Magic-Link + Cloudflare Turnstile. Wuerde man den
 * Formular-Container per JS in ein Popup verschieben, laedt das Turnstile-
 * iframe neu und der bereits geloeste Token faellt weg — im schlimmsten Fall
 * ist die Anmeldung blockiert. Deshalb: die Landeseite legt sich als eigener
 * Layer UEBER die Seite; der CTA blendet sie aus und fuehrt zum echten,
 * unveraenderten Formular (zentriert, Fokus im E-Mail-Feld).
 *
 * Kein MutationObserver auf document.body (Projektregel).
 *
 * Backend: GET /api/v1/referral/invite/{code} (public, datensparsam).
 */
(function () {
    'use strict';

    var ID = 'gl-inv-landing';
    var SEEN = 'gl_inv_seen';   // pro Session: Overlay nicht erneut zeigen
    var data = null;
    var loading = false;

    function esc(s) {
        return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
        });
    }

    /* v1.1: /verify-email ist der reale Zielpfad (Magic-Link).
       /register bleibt als Fallback drin, falls die Umleitung entfaellt. */
    function onAuthPage() {
        var p = (location.pathname || '').replace(/\/+$/, '') || '/';
        return p === '/verify-email' || p === '/register';
    }

    /* v1.1: ref_code (nach der Magic-Link-Umleitung), ref (Direktaufruf),
       sonst das Cookie gl_ref aus dem /ref/{code}-Klick. */
    function refCode() {
        var valid = /^[a-zA-Z0-9_\-]{3,100}$/;
        try {
            var q = new URLSearchParams(location.search);
            var v = q.get('ref_code') || q.get('ref');
            if (v && valid.test(v)) return v;
        } catch (e) {}
        try {
            var m = document.cookie.match(/(?:^|;\s*)gl_ref=([^;]+)/);
            if (m) {
                var c = decodeURIComponent(m[1]);
                if (valid.test(c)) return c;
            }
        } catch (e) {}
        return null;
    }

    function dismissed() {
        try { return sessionStorage.getItem(SEEN) === '1'; } catch (e) { return false; }
    }
    function markDismissed() {
        try { sessionStorage.setItem(SEEN, '1'); } catch (e) {}
    }

    function money(v) {
        var n = parseFloat(v);
        if (!isFinite(n) || n <= 0) return null;
        return n.toFixed(2).replace('.', ',') + ' \u20AC';
    }

    // ── Inhalte ────────────────────────────────────────────────────────
    function copyFor(d) {
        var g = d.gift || null;
        var com = d.community_name || 'die Community';
        var who = d.referrer_name;

        if (g && g.type === 'preview') {
            return {
                badge: who ? (who + ' hat dich eingeladen') : 'Du wurdest eingeladen',
                h1: 'Schau kostenlos rein',
                sub: 'Du bekommst einen echten Einblick in den Kurs \u2014 ohne Kosten, ohne Abo.',
                bullets: [
                    'Sofortiger Zugang zu den Gratis-Lektionen',
                    'Kompletter Kursaufbau sichtbar \u2014 du weisst, was dich erwartet',
                    'Zugang zur Community ' + com,
                    'Kein Passwort n\u00f6tig \u2014 Anmeldung per Link'
                ]
            };
        }
        if (g) {
            return {
                badge: who ? (who + ' hat dich eingeladen') : 'Du wurdest eingeladen',
                h1: 'Dein Geschenk wartet',
                sub: 'Trag deine E-Mail ein und schalte es sofort frei.',
                bullets: [
                    'Geschenk direkt nach der Best\u00e4tigung freigeschaltet',
                    'Voller Zugang zur Community ' + com,
                    'Kein Abo, keine versteckten Kosten',
                    'Kein Passwort n\u00f6tig \u2014 Anmeldung per Link'
                ]
            };
        }
        return {
            badge: who ? (who + ' hat dich eingeladen') : 'Du wurdest eingeladen',
            h1: 'Willkommen bei ' + com,
            sub: 'Trag deine E-Mail ein \u2014 mehr brauchst du nicht.',
            bullets: [
                'Austausch mit anderen Mitgliedern',
                'Inhalte und Kurse im Mitgliederbereich',
                'Kein Abo, keine versteckten Kosten',
                'Kein Passwort n\u00f6tig \u2014 Anmeldung per Link'
            ]
        };
    }

    function productBox(g) {
        if (!g) return '';
        var val = money(g.value_eur);
        var cover = g.image
            ? '<img src="' + esc(g.image) + '" alt="" style="width:100%;aspect-ratio:16/9;object-fit:cover;display:block">'
            : '<div style="width:100%;aspect-ratio:16/9;display:flex;align-items:center;justify-content:center;' +
              'background:linear-gradient(135deg,#1e293b,#334155);font-size:46px">' + esc(g.icon || '\uD83C\uDF81') + '</div>';

        var priceRow = val
            ? '<div style="display:flex;align-items:baseline;gap:8px;margin-top:6px">' +
              '<span style="font-size:13px;color:#94a3b8;text-decoration:line-through">' + esc(val) + '</span>' +
              '<span style="font-size:15px;font-weight:800;color:#10b981">f\u00fcr dich 0 \u20AC</span></div>'
            : '<div style="margin-top:6px;font-size:14px;font-weight:700;color:#10b981">F\u00fcr dich kostenlos</div>';

        return '<div style="border:1px solid #e2e8f0;border-radius:16px;overflow:hidden;background:#fff;' +
            'box-shadow:0 6px 20px rgba(15,23,42,.07);margin:18px 0">' +
            '<div style="position:relative">' + cover +
            '<span style="position:absolute;top:10px;left:10px;background:#10b981;color:#fff;font-size:10px;' +
            'font-weight:800;letter-spacing:.5px;text-transform:uppercase;padding:5px 9px;border-radius:6px">' +
            'Dein Geschenk</span></div>' +
            '<div style="padding:14px 16px">' +
            '<div style="font-weight:700;font-size:15px;line-height:1.35;color:#0f172a">' + esc(g.title) + '</div>' +
            (g.label ? '<div style="font-size:12.5px;color:#64748b;margin-top:3px;line-height:1.4">' + esc(g.label) + '</div>' : '') +
            priceRow +
            '</div></div>';
    }

    // ── Overlay ────────────────────────────────────────────────────────
    function build(d) {
        var c = copyFor(d);

        var bullets = c.bullets.map(function (b) {
            return '<li style="display:flex;align-items:flex-start;gap:10px;margin-bottom:10px;' +
                'font-size:14px;line-height:1.45;color:#334155">' +
                '<span style="flex-shrink:0;width:20px;height:20px;border-radius:50%;background:#dcfce7;' +
                'color:#16a34a;display:flex;align-items:center;justify-content:center;font-size:12px;' +
                'font-weight:800;margin-top:1px">\u2713</span><span>' + esc(b) + '</span></li>';
        }).join('');

        var ov = document.createElement('div');
        ov.id = ID;
        ov.style.cssText =
            'position:fixed;inset:0;z-index:2147482000;background:#f8fafc;overflow-y:auto;' +
            '-webkit-overflow-scrolling:touch;font-family:inherit';

        ov.innerHTML =
            '<div style="max-width:460px;margin:0 auto;padding:0 0 96px">' +

            '<div style="background:linear-gradient(160deg,#0f172a,#1e293b);color:#fff;padding:26px 20px 30px;' +
            'border-radius:0 0 22px 22px">' +
            '<div style="display:inline-flex;align-items:center;gap:7px;background:rgba(255,255,255,.13);' +
            'border:1px solid rgba(255,255,255,.22);border-radius:999px;padding:6px 12px;font-size:12px;' +
            'font-weight:600;margin-bottom:14px">' +
            '<span>\uD83C\uDF89</span><span>' + esc(c.badge) + '</span></div>' +
            '<h1 style="margin:0 0 8px;font-size:26px;line-height:1.2;font-weight:800;letter-spacing:-.4px">' +
            esc(c.h1) + '</h1>' +
            '<p style="margin:0;font-size:14.5px;line-height:1.5;color:#cbd5e1">' + esc(c.sub) + '</p>' +
            '</div>' +

            '<div style="padding:4px 20px 0">' +
            productBox(d.gift) +
            '<ul style="list-style:none;margin:14px 0 0;padding:0">' + bullets + '</ul>' +

            '<div style="margin-top:18px;padding:12px 14px;background:#fff;border:1px solid #e2e8f0;' +
            'border-radius:12px;font-size:12.5px;color:#64748b;line-height:1.5">' +
            '\uD83D\uDD12 Anmeldung per E-Mail-Link. Kein Passwort, kein Abo. ' +
            'Du kannst dich jederzeit wieder abmelden.' +
            '</div>' +

            '<button id="gl-inv-alt" style="display:block;width:100%;margin:16px 0 0;background:transparent;' +
            'border:0;color:#64748b;font-size:13px;text-decoration:underline;cursor:pointer;' +
            'padding:10px;min-height:44px;font-family:inherit">Ich habe schon ein Konto</button>' +
            '</div>' +
            '</div>' +

            '<div style="position:fixed;left:0;right:0;bottom:0;padding:12px 16px;' +
            'padding-bottom:calc(12px + env(safe-area-inset-bottom,0px));' +
            'background:rgba(248,250,252,.96);border-top:1px solid #e2e8f0;backdrop-filter:blur(8px)">' +
            '<div style="max-width:460px;margin:0 auto">' +
            '<button id="gl-inv-cta" style="width:100%;background:linear-gradient(135deg,#10b981,#059669);' +
            'color:#fff;border:0;border-radius:14px;padding:16px;font-size:16px;font-weight:800;' +
            'cursor:pointer;min-height:54px;font-family:inherit;box-shadow:0 6px 18px rgba(16,185,129,.32)">' +
            'Jetzt kostenlos sichern' +
            '</button>' +
            '<div style="text-align:center;font-size:11.5px;color:#94a3b8;margin-top:7px">' +
            'Dauert unter einer Minute</div>' +
            '</div></div>';

        return ov;
    }

    function emailInput() {
        return document.querySelector('input[type="email"]')
            || document.querySelector('input[name="email"]');
    }

    function focusForm() {
        var input = emailInput();
        if (!input) return;
        var card = input.closest('.card') || input.closest('form') || input;
        try { card.scrollIntoView({ behavior: 'smooth', block: 'center' }); } catch (e) {}
        setTimeout(function () { try { input.focus(); } catch (e) {} }, 350);
    }

    function close() {
        var ov = document.getElementById(ID);
        if (!ov) return;
        markDismissed();
        ov.style.transition = 'opacity .22s ease';
        ov.style.opacity = '0';
        setTimeout(function () {
            if (ov.parentNode) ov.parentNode.removeChild(ov);
            document.documentElement.style.removeProperty('overflow');
            focusForm();
        }, 220);
    }

    function show() {
        if (!onAuthPage() || dismissed()) return;
        if (document.getElementById(ID)) return;
        if (!data || !data.found) return;
        // Erst zeigen, wenn das Formular wirklich da ist — sonst fuehrt der
        // CTA ins Leere.
        if (!emailInput()) return;

        var ov = build(data);
        document.body.appendChild(ov);
        document.documentElement.style.overflow = 'hidden';

        ov.querySelector('#gl-inv-cta').addEventListener('click', close);
        ov.querySelector('#gl-inv-alt').addEventListener('click', close);
    }

    function load() {
        if (!onAuthPage() || dismissed()) return;
        if (data) { show(); return; }
        if (loading) return;
        var code = refCode();
        if (!code) return;
        loading = true;

        fetch('/api/v1/referral/invite/' + encodeURIComponent(code), {
            headers: { 'Accept': 'application/json' }
        })
            .then(function (r) { return r.json(); })
            .then(function (j) {
                data = (j && j.data) ? j.data : j;
                loading = false;
                show();
            })
            .catch(function () { loading = false; });
    }

    function boot() {
        load();
        [250, 700, 1400, 2400].forEach(function (ms) { setTimeout(load, ms); });
        window.addEventListener('popstate', function () { setTimeout(load, 250); });
        document.addEventListener('click', function (e) {
            if (e.target && e.target.closest && e.target.closest('a[data-link]')) {
                setTimeout(load, 250);
            }
        }, true);
        setInterval(function () {
            if (onAuthPage() && !dismissed() && !document.getElementById(ID)) load();
        }, 1500);
    }

    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', boot);
    else boot();
})();
