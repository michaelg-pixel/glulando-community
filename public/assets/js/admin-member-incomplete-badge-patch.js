/**
 * glulando — Admin Member "Registrierung unvollstaendig" Badge v1.0 (27.08.2026)
 *
 * Problem: Der User-Datensatz wird bereits nach Schritt 1 der Registrierung
 * angelegt (Name + E-Mail + AGB/KI-Consent). Bricht die Person danach ab,
 * bleibt ein Eintrag zurueck, der im Mitglieder-Modal wie ein regulaeres
 * Mitglied aussieht — obwohl weder Double-Opt-In noch je ein Login erfolgte.
 * Der Status-Badge zeigte in diesem Fall "Nie eingeloggt", was den Eindruck
 * erweckt, die Person haette Zugang.
 *
 * Kriterium: email_verified_at IS NULL UND last_login_at IS NULL
 * -> Badge wird zu "Unvollstaendig" (gelb) + Hinweis-Card oben im Modal.
 *
 * Additiv: wrappt window.showMemberDetailV2, admin-member-detail-v2.js bleibt
 * unveraendert. Fail-silent — ein Fehler darf das Modal nie blockieren.
 * Mobile-optimiert: kurzer Badge-Text, Erklaerung in der Card darunter.
 */
(function () {
    'use strict';
    if (window.__glMemberIncompleteBadge) return;
    window.__glMemberIncompleteBadge = true;

    var MARK = 'data-gl-incomplete';
    var CSS_ID = 'gl-mib-css';

    function injectCSS() {
        if (document.getElementById(CSS_ID)) return;
        var s = document.createElement('style');
        s.id = CSS_ID;
        s.textContent = [
            '.gl-mib-note{border-radius:10px;padding:11px 13px;margin-bottom:14px;display:flex;gap:9px;align-items:flex-start}',
            'body:not(.dark) .gl-mib-note{background:#fffbeb;border:1px solid #fde68a;color:#78350f}',
            '.dark .gl-mib-note{background:rgba(234,179,8,.08);border:1px solid rgba(234,179,8,.22);color:#fde68a}',
            '.gl-mib-note b{display:block;font-size:12.5px;margin-bottom:3px}',
            '.gl-mib-note p{margin:0;font-size:11.5px;line-height:1.5;opacity:.85}',
            '.gl-mib-ic{font-size:15px;line-height:1.2;flex-shrink:0}'
        ].join('');
        document.head.appendChild(s);
    }

    function isIncomplete(m) {
        if (!m) return false;
        return !m.email_verified_at && !m.last_login_at;
    }

    function apply() {
        var box = document.getElementById('amd2-box');
        if (!box || box.hasAttribute(MARK)) return;

        var badge = box.querySelector('.amd2-stat-badge');
        if (badge) {
            badge.className = 'amd2-stat-badge amd2-sb-y';
            badge.textContent = '\u26A0 Unvollst\u00e4ndig';
        }

        var bd = box.querySelector('.amd2-bd');
        if (bd && !bd.querySelector('.gl-mib-note')) {
            injectCSS();
            var note = document.createElement('div');
            note.className = 'gl-mib-note';
            note.innerHTML = '<span class="gl-mib-ic">\u26A0</span><div>' +
                '<b>Registrierung abgebrochen</b>' +
                '<p>Double-Opt-In nie best\u00e4tigt und kein einziger Login. ' +
                'Diese Person hat <strong>keinen Zugang</strong> zur Community \u2014 ' +
                'der Datensatz entstand beim Absenden von Schritt 1 des Formulars.</p></div>';
            bd.insertBefore(note, bd.firstChild);
        }
        box.setAttribute(MARK, '1');
    }

    /* Wartet bis das Modal fertig gerendert ist (Badge im Header vorhanden),
       prueft dann die Stammdaten. Bricht nach ~6s ergebnislos ab. */
    function enhance(memberId) {
        var tries = 0;
        var timer = setInterval(function () {
            tries++;
            if (tries > 60) { clearInterval(timer); return; }
            if (!document.querySelector('#amd2 .amd2-stat-badge')) return;
            clearInterval(timer);
            API.get('/admin/members/' + memberId + '/detail').then(function (d) {
                if (d && isIncomplete(d.member)) apply();
            }).catch(function () { /* still */ });
        }, 100);
    }

    function hook() {
        if (typeof window.showMemberDetailV2 !== 'function') return false;
        var orig = window.showMemberDetailV2;
        if (orig.__glIncompleteWrapped) return true;
        var wrapped = function (memberId) {
            var r = orig.apply(this, arguments);
            try { enhance(memberId); } catch (e) { /* still */ }
            return r;
        };
        wrapped.__glIncompleteWrapped = true;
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
