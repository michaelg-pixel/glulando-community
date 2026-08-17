/**
 * gl-h-formatdate-polyfill.js v1.0  (17.08.2026)
 *
 * BUGFIX: H.formatDate() wird an mehreren Stellen aufgerufen (u.a.
 * member-referral.js, Tabelle "Letzte Einladungen"), war in app.js aber NIE
 * definiert — dort existieren nur H.ago(), H.formatEur(), H.truncate() usw.
 *
 * Folge: Sobald ein Member mindestens eine Einladung in recent_rewards hatte,
 * warf der Aufruf einen TypeError MITTEN im Template-Literal. Die Zuweisung
 * el.innerHTML = `...` kam dadurch nie zustande, der Skeleton-Platzhalter blieb
 * stehen und /referral wirkte wie eine leere graue Seite. Member ohne
 * Einladungen sahen den Fehler nicht, weil der Block dann gar nicht gerendert
 * wurde — deshalb fiel es lange nicht auf.
 *
 * Bewusst als Polyfill statt als Korrektur in member-referral.js: die Funktion
 * fehlt global, ein Fix nur an einer Aufrufstelle wuerde die naechste erneut
 * treffen. Vorhandene Definitionen werden NICHT ueberschrieben.
 *
 * Muss NACH app.js geladen werden (dort entsteht H).
 */
(function () {
    'use strict';
    if (typeof H === 'undefined' || !H) return;
    if (typeof H.formatDate === 'function') return;

    /**
     * Datum als TT.MM.JJJJ. MySQL-Timestamps ("2026-08-17 19:52:00") werden
     * als UTC gelesen — identisch zu glTime() in community-helpers.js, damit
     * die Anzeige nicht je nach Aufrufstelle um zwei Stunden abweicht.
     */
    H.formatDate = function (value) {
        if (!value) return '-';
        var raw = String(value);
        var d;
        if (raw.indexOf('Z') === -1 && raw.indexOf('+') === -1) {
            d = new Date(raw.replace(' ', 'T') + 'Z');
        } else {
            d = new Date(raw);
        }
        if (isNaN(d.getTime())) return '-';
        return d.toLocaleDateString('de-DE', {
            day: '2-digit', month: '2-digit', year: 'numeric'
        });
    };

    /** Datum + Uhrzeit — gleiche Konvention, fuer Listen mit Zeitbezug. */
    if (typeof H.formatDateTime !== 'function') {
        H.formatDateTime = function (value) {
            if (!value) return '-';
            var raw = String(value);
            var d = (raw.indexOf('Z') === -1 && raw.indexOf('+') === -1)
                ? new Date(raw.replace(' ', 'T') + 'Z')
                : new Date(raw);
            if (isNaN(d.getTime())) return '-';
            return d.toLocaleDateString('de-DE', { day: '2-digit', month: '2-digit', year: 'numeric' }) +
                ', ' + d.toLocaleTimeString('de-DE', { hour: '2-digit', minute: '2-digit' });
        };
    }
})();
