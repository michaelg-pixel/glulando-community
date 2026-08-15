/**
 * member-course-preview-cta-patch.js v1.0  (15.08.2026)
 *
 * Kauf-CTA fuer das Anfuettern. Wer den Kurs als Willkommensgeschenk vom Typ
 * "Einblick" bekommen hat (course_enrollments.scope = 'preview'), sieht im
 * Player das komplette Curriculum, kann aber nur die Vorschau-Lektionen
 * abspielen. Ohne sichtbaren naechsten Schritt bliebe das eine Sackgasse —
 * dieser Patch setzt eine dezente Leiste an den unteren Rand:
 *
 *   "🔒 Noch 12 Lektionen gesperrt — Kurs freischalten"
 *
 * Bewusst eine feste Leiste statt eines Popups: der Hinweis ist dauerhaft
 * praesent, unterbricht aber nie das Abspielen einer Lektion.
 *
 * Datenquelle: GET /api/v1/courses/{slug}/player liefert seit
 * MemberCourseController v2.9 access_scope + locked_lessons. Ziel des CTA:
 * DS24-Produktseite, falls hinterlegt, sonst die Kurs-Uebersicht.
 *
 * Rein additiv. Kein Observer auf document.body (Projektregel).
 */
(function () {
    'use strict';

    var BAR_ID = 'gl-prev-cta';
    var checked = {};   // slug -> true (nur einmal pro Kurs abfragen)

    function esc(s) {
        return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
        });
    }

    // Player-Pfad: /courses/{slug}/learn (auch mit Lektions-Suffix)
    function slug() {
        var m = (location.pathname || '').match(/^\/courses\/([a-z0-9][a-z0-9\-]*)\/learn(\/|$)/i);
        return m ? m[1] : null;
    }

    function remove() {
        var b = document.getElementById(BAR_ID);
        if (b) b.remove();
        document.body.style.removeProperty('padding-bottom');
    }

    function show(d, s) {
        if (document.getElementById(BAR_ID)) return;

        var n = parseInt(d.locked_lessons, 10) || 0;
        var txt = n > 0
            ? 'Noch ' + n + (n === 1 ? ' Lektion' : ' Lektionen') + ' gesperrt'
            : 'Weitere Lektionen gesperrt';

        var course = d.course || {};
        var target = course.digistore_product_id
            ? 'https://www.digistore24.com/product/' + encodeURIComponent(course.digistore_product_id)
            : '/courses/' + encodeURIComponent(s);
        var external = !!course.digistore_product_id;

        var price = (course.price !== null && course.price !== undefined && parseFloat(course.price) > 0)
            ? ' \u2014 ' + parseFloat(course.price).toFixed(2).replace('.', ',') + ' \u20AC'
            : '';

        var bar = document.createElement('div');
        bar.id = BAR_ID;
        bar.style.cssText =
            'position:fixed;left:0;right:0;bottom:0;z-index:9500;' +
            'background:linear-gradient(135deg,var(--primary,#1E40AF),var(--primary-dark,#5b21b6));' +
            'color:#fff;padding:10px 14px;padding-bottom:calc(10px + env(safe-area-inset-bottom,0px));' +
            'display:flex;align-items:center;gap:10px;box-shadow:0 -4px 18px rgba(0,0,0,.22)';
        bar.innerHTML =
            '<span style="font-size:18px;line-height:1;flex-shrink:0">&#x1F512;</span>' +
            '<span style="flex:1;min-width:0;font-size:13px;line-height:1.35">' + esc(txt) + '</span>' +
            '<a id="gl-prev-cta-btn" href="' + esc(target) + '"' +
            (external ? ' target="_blank" rel="noopener"' : ' data-link') +
            ' style="flex-shrink:0;background:#fff;color:var(--primary,#1E40AF);font-weight:700;' +
            'font-size:13px;padding:9px 14px;border-radius:10px;text-decoration:none;min-height:40px;' +
            'display:flex;align-items:center">Freischalten' + esc(price) + '</a>';

        document.body.appendChild(bar);
        // Player-Inhalt nicht unter der Leiste verstecken.
        document.body.style.paddingBottom = '64px';
    }

    function check() {
        var s = slug();
        if (!s) { remove(); return; }
        if (document.getElementById(BAR_ID)) return;
        if (checked[s]) return;
        if (typeof API === 'undefined' || !API.get) return;
        checked[s] = true;

        API.get('/courses/' + encodeURIComponent(s) + '/player').then(function (d) {
            if (!d || d.access_scope !== 'preview') return;
            if (slug() !== s) return; // Seite inzwischen gewechselt
            show(d, s);
        }).catch(function () {
            checked[s] = false; // spaeter erneut versuchen
        });
    }

    function boot() {
        check();
        [500, 1200, 2200].forEach(function (ms) { setTimeout(check, ms); });
        window.addEventListener('popstate', function () { setTimeout(check, 250); });
        document.addEventListener('click', function (e) {
            if (e.target && e.target.closest && e.target.closest('a[data-link]')) {
                setTimeout(check, 300);
            }
        }, true);
        setInterval(check, 2000);
    }

    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', boot);
    else boot();
})();
