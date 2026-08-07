/**
 * glulando — Admin Member DSGVO Health Consents v1.0 (07.08.2026)
 *
 * Ergaenzt die DSGVO-Sektion im Mitglieder-Detail-Modal (/admin/members) um die
 * gesundheitsbezogenen Nachweise. Bisher waren nur AGB, KI, Widerruf und Push
 * dokumentiert — die Kenntnisnahme des Gesundheits-Hinweises vor Kursstart und
 * die Art.-9-Einwilligungen (Erfolgs-Tagebuch, Ernaehrungsdaten) fehlten, obwohl
 * sie in consent_log protokolliert werden.
 *
 * Angezeigt werden:
 *   course_disclaimer  Kenntnisnahme Gesundheits-Hinweis, je Kurs (ref_label)
 *   health_diary       Einwilligung Erfolgs-Tagebuch (Art. 9 DSGVO, widerrufbar)
 *   health_nutrition   Einwilligung Ernaehrungsdaten (Art. 9 DSGVO, widerrufbar)
 *
 * Bei den Art.-9-Einwilligungen zaehlt der JUENGSTE Eintrag: ein spaeterer
 * 'revoked'-Eintrag hebt ein frueheres 'accepted' auf. consent_log kommt vom
 * Backend bereits DESC sortiert, daher gewinnt der erste Treffer.
 *
 * Additiv: wrappt window.showMemberDetailV2 und haengt die Zeilen nach dem
 * Rendern an die DSGVO-Card an. admin-member-detail-v2.js bleibt unveraendert.
 * Fail-silent — ein Fehler hier darf das Modal nie blockieren.
 *
 * Benoetigt MemberDetailController v3.3 (liefert ref_id + ref_label).
 *
 * Mobile-optimiert (nutzt die vorhandenen .amd2-dsgvo-* Klassen).
 */
(function () {
    'use strict';
    if (window.__glMemberDsgvoHealth) return;
    window.__glMemberDsgvoHealth = true;

    var MARK = 'data-gl-health-consents';
    var MAX_COURSES = 8;

    function esc(s) {
        if (window.H && H.esc) return H.esc(s);
        var d = document.createElement('div');
        d.textContent = String(s == null ? '' : s);
        return d.innerHTML;
    }

    /* Zeitstempel aus der DB kommen ohne Zone (UTC). Gleiche Logik wie in
       admin-member-detail-v2.js, damit die Zeiten konsistent angezeigt werden. */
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

    function row(label, valueHtml) {
        return '<div class="amd2-dsgvo-row"><span>' + esc(label) + '</span>' + valueHtml + '</div>';
    }
    function ok(html) { return '<span class="amd2-dsgvo-ok">\u2713 ' + html + '</span>'; }
    function no(html) { return '<span class="amd2-dsgvo-no">' + html + '</span>'; }
    function sub(c) {
        var bits = [];
        if (c.ip_address) bits.push('IP: ' + esc(c.ip_address));
        if (c.version) bits.push('Version: ' + esc(c.version));
        if (!bits.length) return '';
        return '<div class="amd2-dsgvo-sub">' + bits.join(' \u00b7 ') + '</div>';
    }

    /* Juengster Eintrag eines Typs — accepted oder revoked. */
    function latest(consents, type) {
        for (var i = 0; i < consents.length; i++) {
            if (consents[i].consent_type === type) return consents[i];
        }
        return null;
    }

    /* Art.-9-Einwilligung: widerrufbar, daher Status des juengsten Eintrags. */
    function art9(consents, type, label) {
        var c = latest(consents, type);
        if (!c) return row(label, no('\u2014 Nicht erteilt'));
        if (c.action === 'revoked') {
            return row(label, no('\u21ba Widerrufen ' + fmtDate(c.created_at))) + sub(c);
        }
        return row(label, ok(fmtDate(c.created_at))) + sub(c);
    }

    /* Kurs-Hinweis: Kenntnisnahme, nicht widerrufbar. Pro Kurs eine Zeile,
       ref_label ist der Kurstitel zum Zeitpunkt der Bestaetigung. */
    function courseRows(consents) {
        var items = consents.filter(function (c) {
            return c.consent_type === 'course_disclaimer' && c.action === 'accepted';
        });
        if (!items.length) {
            return row('Gesundheits-Hinweis Kurse', no('\u2014 Keine Best\u00e4tigung'));
        }
        /* Pro Kurs nur die juengste Bestaetigung (Textversion kann gebumpt worden
           sein — dann zaehlt die neue). */
        var seen = {}, out = '', n = 0;
        for (var i = 0; i < items.length && n < MAX_COURSES; i++) {
            var c = items[i];
            var key = c.ref_id ? ('id' + c.ref_id) : ('lbl' + (c.ref_label || ''));
            if (seen[key]) continue;
            seen[key] = 1;
            n++;
            var title = c.ref_label || (c.ref_id ? 'Kurs #' + c.ref_id : 'Kurs');
            out += row('Hinweis best\u00e4tigt \u00b7 ' + title, ok(fmtDate(c.created_at))) + sub(c);
        }
        return out;
    }

    function inject(consents) {
        if (!Array.isArray(consents) || !consents.length) return;
        /* Die DSGVO-Card ist die einzige mit .amd2-dsgvo-row. */
        var cards = document.querySelectorAll('#amd2 .amd2-card');
        var card = null;
        for (var i = 0; i < cards.length; i++) {
            if (cards[i].querySelector('.amd2-dsgvo-row')) { card = cards[i]; break; }
        }
        if (!card || card.hasAttribute(MARK)) return;

        var html = courseRows(consents) +
            art9(consents, 'health_diary', 'Erfolgs-Tagebuch (Art. 9 DSGVO)') +
            art9(consents, 'health_nutrition', 'Ern\u00e4hrungsdaten (Art. 9 DSGVO)');

        /* Vor "Letzter Login" einsortieren, damit die Login-Zeile den Block
           weiterhin abschliesst. */
        var rows = card.querySelectorAll('.amd2-dsgvo-row');
        var lastRow = rows.length ? rows[rows.length - 1] : null;
        var wrap = document.createElement('div');
        wrap.innerHTML = html;
        while (wrap.firstChild) {
            if (lastRow) card.insertBefore(wrap.firstChild, lastRow);
            else card.appendChild(wrap.firstChild);
        }
        card.setAttribute(MARK, '1');
    }

    /* Wartet bis das Modal fertig gerendert ist, holt die Consents und
       ergaenzt die Zeilen. Bricht nach ~6s ergebnislos ab. */
    function enhance(memberId) {
        var tries = 0;
        var timer = setInterval(function () {
            tries++;
            if (tries > 60) { clearInterval(timer); return; }
            var box = document.querySelector('#amd2 .amd2-dsgvo-row');
            if (!box) return;
            clearInterval(timer);
            API.get('/admin/members/' + memberId + '/detail').then(function (d) {
                if (d && d.dsgvo && d.dsgvo.consents) inject(d.dsgvo.consents);
            }).catch(function () { /* still */ });
        }, 100);
    }

    function hook() {
        if (typeof window.showMemberDetailV2 !== 'function') return false;
        var orig = window.showMemberDetailV2;
        if (orig.__glHealthWrapped) return true;
        var wrapped = function (memberId) {
            var r;
            try { r = orig.apply(this, arguments); } catch (e) { throw e; }
            try { enhance(memberId); } catch (e) { /* still */ }
            return r;
        };
        wrapped.__glHealthWrapped = true;
        window.showMemberDetailV2 = wrapped;
        return true;
    }

    function init() {
        if (hook()) return;
        /* admin-member-detail-v2.js noch nicht geladen — kurz nachfassen. */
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
