/**
 * glulando — Admin Member DSGVO Magic-Link Patch v1.0 (08.08.2026)
 *
 * Seit der Magic-Link-Registrierung (verify-email.php v2.4) laeuft der
 * Beitritt ohne Checkboxen: ein E-Mail-Feld, Zustimmung per Inline-Satz,
 * Nachweis serverseitig. Die DSGVO-Sektion im Mitglieder-Detail-Modal
 * bildete noch den alten Formular-Flow ab und war dadurch irrefuehrend:
 *
 *   1. Der DOPPELTE OPT-IN selbst fehlte — also genau der Nachweis, der die
 *      Magic-Link-Anmeldung traegt (users.email_verified_at). Er lag im
 *      API-Payload (dsgvo.login.email_verified_at) bereits vor.
 *   2. Die Newsletter-Einwilligung (marketing_email) wurde protokolliert,
 *      aber nur im PDF ausgegeben, nicht im Modal.
 *   3. Nicht anwendbare Punkte (Widerrufsverzicht, Art.-9-Gesundheitsdaten)
 *      standen rot da wie ein Mangel, obwohl sie fuer einen Gratis-Beitritt
 *      ohne Kurs schlicht nicht einschlaegig sind. Unterscheidung:
 *        "\u2717" = fehlt, obwohl erwartet   -> rot
 *        "\u2014" = nicht anwendbar          -> grau
 *   4. "KI-Hinweis akzeptiert" ist juristisch eine Kenntnisnahme nach
 *      EU AI Act Art. 50, keine Einwilligung — Beschriftung korrigiert.
 *
 * Additiv: wrappt window.showMemberDetailV2, haengt Zeilen an die
 * DSGVO-Card. admin-member-detail-v2.js bleibt unveraendert. Laeuft
 * unabhaengig neben admin-member-dsgvo-health-patch.js.
 *
 * Fail-silent, mobil-optimiert (nutzt die vorhandenen .amd2-dsgvo-*-Klassen).
 */
(function () {
    'use strict';
    if (window.__glMemberDsgvoMagic) return;
    window.__glMemberDsgvoMagic = true;

    var MARK = 'data-gl-magic-consents';
    var CSS_ID = 'amd2-dsgvo-na-css';

    function esc(s) {
        if (window.H && H.esc) return H.esc(s);
        var d = document.createElement('div');
        d.textContent = String(s == null ? '' : s);
        return d.innerHTML;
    }

    /* DB-Zeitstempel kommen ohne Zone (UTC) — gleiche Logik wie im Modal. */
    function toUTC(d) {
        if (!d) return null;
        var s = String(d).trim();
        if (s.indexOf('Z') > -1 || s.indexOf('+') > -1 || /-\d{2}:\d{2}$/.test(s)) return s;
        return s.replace(' ', 'T') + 'Z';
    }
    function fmtDate(d) {
        if (!d) return '\u2013';
        try {
            return new Date(toUTC(d)).toLocaleString('de-DE', {
                day: '2-digit', month: '2-digit', year: 'numeric',
                hour: '2-digit', minute: '2-digit', second: '2-digit'
            });
        } catch (e) { return '\u2013'; }
    }

    function injectCSS() {
        if (document.getElementById(CSS_ID)) return;
        var s = document.createElement('style');
        s.id = CSS_ID;
        s.textContent = '.amd2-dsgvo-na{color:#94a3b8;font-weight:600}';
        document.head.appendChild(s);
    }

    function row(label, valueHtml) {
        return '<div class="amd2-dsgvo-row"><span>' + esc(label) + '</span>' + valueHtml + '</div>';
    }
    function ok(html) { return '<span class="amd2-dsgvo-ok">\u2713 ' + html + '</span>'; }
    function no(html) { return '<span class="amd2-dsgvo-no">' + html + '</span>'; }
    function na(html) { return '<span class="amd2-dsgvo-na">' + html + '</span>'; }
    function subLine(txt) {
        return txt ? '<div class="amd2-dsgvo-sub">' + txt + '</div>' : '';
    }

    /* consent_log kommt DESC sortiert -> erster Treffer ist der juengste. */
    function latest(consents, type) {
        for (var i = 0; i < consents.length; i++) {
            if (consents[i].consent_type === type) return consents[i];
        }
        return null;
    }

    /* Double-Opt-in: der eigentliche Nachweis der Magic-Link-Anmeldung.
       Bestaetigungs-IP kommt aus dem tos-Consent — der wird exakt beim
       Klick auf den Bestaetigungslink geschrieben. */
    function doiRow(login, consents) {
        var verified = login.email_verified_at;
        if (!verified) {
            return row('E-Mail best\u00e4tigt (Double-Opt-In)', no('\u2717 Nicht best\u00e4tigt'));
        }
        var tos = latest(consents, 'tos');
        var bits = ['Nachweis: Klick auf Best\u00e4tigungslink'];
        if (tos && tos.ip_address) bits.push('IP: ' + esc(tos.ip_address));
        return row('E-Mail best\u00e4tigt (Double-Opt-In)', ok(fmtDate(verified))) +
            subLine(bits.join(' \u00b7 '));
    }

    /* Newsletter: widerrufbar -> Status des juengsten Eintrags zaehlt. */
    function newsletterRow(consents) {
        var c = latest(consents, 'marketing_email');
        var label = 'Newsletter / Werbe-E-Mails';
        if (!c) return row(label, na('\u2014 Nicht erteilt'));
        if (c.action === 'revoked') {
            return row(label, na('\u21ba Widerrufen ' + fmtDate(c.created_at)));
        }
        var bits = [];
        if (c.ip_address) bits.push('IP: ' + esc(c.ip_address));
        if (c.version) bits.push('Version: ' + esc(c.version));
        return row(label, ok(fmtDate(c.created_at))) + subLine(bits.join(' \u00b7 '));
    }

    function labelOf(r) {
        var sp = r.querySelector('span');
        return sp ? (sp.textContent || '').trim() : '';
    }

    /* Nicht anwendbare Punkte entfaerben. Laeuft mehrfach, weil der
       Health-Patch seine Zeilen ggf. spaeter nachtraegt. Idempotent. */
    function neutralize(card) {
        var reds = card.querySelectorAll('.amd2-dsgvo-no');
        for (var i = 0; i < reds.length; i++) {
            var t = (reds[i].textContent || '').trim();
            if (t.charAt(0) === '\u2014' || t.charAt(0) === '\u21ba') {
                reds[i].className = 'amd2-dsgvo-na';
            }
        }
        var rows = card.querySelectorAll('.amd2-dsgvo-row');
        for (var j = 0; j < rows.length; j++) {
            if (labelOf(rows[j]).indexOf('KI-Hinweis') === 0) {
                var sp = rows[j].querySelector('span');
                if (sp) sp.textContent = 'KI-Hinweis (EU AI Act Art. 50)';
            }
        }
    }

    function findCard() {
        var cards = document.querySelectorAll('#amd2 .amd2-card');
        for (var i = 0; i < cards.length; i++) {
            if (cards[i].querySelector('.amd2-dsgvo-row')) return cards[i];
        }
        return null;
    }

    function insertBefore(card, html, anchor) {
        var wrap = document.createElement('div');
        wrap.innerHTML = html;
        while (wrap.firstChild) {
            if (anchor) card.insertBefore(wrap.firstChild, anchor);
            else card.appendChild(wrap.firstChild);
        }
    }

    function inject(dsgvo) {
        var card = findCard();
        if (!card || card.hasAttribute(MARK)) return;
        card.setAttribute(MARK, '1');
        injectCSS();

        var consents = Array.isArray(dsgvo.consents) ? dsgvo.consents : [];
        var login = dsgvo.login || {};
        var rows = card.querySelectorAll('.amd2-dsgvo-row');
        var lastRow = rows.length ? rows[rows.length - 1] : null;

        /* DOI gehoert vor die AGB-Zeile — erst bestaetigt, dann gilt die
           Erklaerung. Ohne Anker ans Ende vor "Letzter Login". */
        var agbRow = null;
        for (var i = 0; i < rows.length; i++) {
            if (labelOf(rows[i]).indexOf('AGB') === 0) { agbRow = rows[i]; break; }
        }
        insertBefore(card, doiRow(login, consents), agbRow || lastRow);
        insertBefore(card, newsletterRow(consents), lastRow);

        neutralize(card);
        setTimeout(function () { try { neutralize(card); } catch (e) {} }, 700);
        setTimeout(function () { try { neutralize(card); } catch (e) {} }, 1800);
    }

    /* Wartet auf das gerenderte Modal, holt die Daten, ergaenzt die Zeilen.
       Bricht nach ~6s ergebnislos ab. */
    function enhance(memberId) {
        var tries = 0;
        var timer = setInterval(function () {
            tries++;
            if (tries > 60) { clearInterval(timer); return; }
            if (!document.querySelector('#amd2 .amd2-dsgvo-row')) return;
            clearInterval(timer);
            API.get('/admin/members/' + memberId + '/detail').then(function (d) {
                if (d && d.dsgvo) inject(d.dsgvo);
            }).catch(function () { /* still */ });
        }, 100);
    }

    function hook() {
        if (typeof window.showMemberDetailV2 !== 'function') return false;
        var orig = window.showMemberDetailV2;
        if (orig.__glMagicWrapped) return true;
        var wrapped = function (memberId) {
            var r = orig.apply(this, arguments);
            try { enhance(memberId); } catch (e) { /* still */ }
            return r;
        };
        wrapped.__glMagicWrapped = true;
        window.showMemberDetailV2 = wrapped;
        return true;
    }

    function init() {
        if (hook()) return;
        var n = 0;
        var t = setInterval(function () {
            n++;
            if (hook() || n > 50) clearInterval(t);
        }, 100);
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();
