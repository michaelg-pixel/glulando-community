/**
 * glulando — Auth Brand Subtitle Patch v1.1
 *
 * Ersetzt den hart codierten Untertitel ("Deine Community fuer Lernen,
 * Austausch und Wachstum.") auf /login, /forgot-password, /reset-password
 * durch webapps.description (API: /api/v1/webapp/login-branding, v6.24).
 *
 * v1.1 (20260729): Kurzfassung fuer die Login-Kachel. Die volle description
 *   bleibt in der DB (wird fuer Meta/OG + Public-Community-Layer/SEO
 *   gebraucht) — hier wird nur die Anzeige gekuerzt: erster Teil vor
 *   Gedankenstrich/Satzende, hart begrenzt auf 70 Zeichen.
 *
 * Additiv: auth-pages-redesign-patch.js wird NICHT angefasst.
 * Muss in scripts.json NACH auth-pages-redesign-patch.js geladen werden.
 * Kein MutationObserver (CPU-Guard), nur kurzer Polling-Guard beim Direkteinstieg.
 *
 * 20260729-v002
 */
(function () {
'use strict';
if (typeof Router === 'undefined') return;

var PATHS = {
    '/login': 'PageLogin',
    '/forgot-password': 'PageForgotPassword',
    '/reset-password': 'PageResetPassword'
};
var MAXLEN = 70;

var _desc = null, _loaded = false;

// Kurzfassung: bis zum ersten Gedankenstrich oder Satzende, max. MAXLEN Zeichen
function shorten(txt) {
    var s = String(txt).replace(/\s+/g, ' ').trim();
    var cut = s.split(/\s[\u2013\u2014-]\s|[.!?](?:\s|$)/)[0];
    if (cut && cut.trim()) s = cut.trim();
    if (s.length > MAXLEN) {
        var head = s.slice(0, MAXLEN);
        var sp = head.lastIndexOf(' ');
        s = (sp > 30 ? head.slice(0, sp) : head).trim() + '\u2026';
    }
    return s;
}

async function loadDesc() {
    if (_loaded) return _desc;
    _loaded = true;
    try {
        var r = await fetch('/api/v1/webapp/login-branding');
        var j = await r.json();
        var d = j && j.data ? j.data.description : null;
        if (d && String(d).trim()) _desc = shorten(d);
    } catch (e) {}
    return _desc;
}

async function applySub(scope) {
    var d = await loadDesc();
    if (!d) return;
    var root = scope || document;
    var el = root.querySelector ? root.querySelector('.ap-brand-sub') : null;
    if (!el) el = document.querySelector('.ap-brand-sub');
    if (el && el.textContent !== d) el.textContent = d;
}

// Bestehende Page-Funktionen umhuellen (Original bleibt unveraendert)
Object.keys(PATHS).forEach(function (path) {
    var name = PATHS[path];
    var orig = window[name];
    if (typeof orig !== 'function') return;
    var wrapped = async function (params, el) {
        await orig(params, el);
        await applySub(el);
    };
    window[name] = wrapped;
    Router.add(path, wrapped, { auth: false });
});

// Direkteinstieg: Seite wurde ggf. schon vom Redesign-Patch gerendert.
// Kein Router.resolve() (vermeidet doppeltes Rendern/Flash) — nur kurzes Polling.
if (PATHS[location.pathname]) {
    var tries = 0;
    var iv = setInterval(function () {
        tries++;
        if (document.querySelector('.ap-brand-sub')) {
            applySub(document);
            clearInterval(iv);
        } else if (tries >= 15) {
            clearInterval(iv);
        }
    }, 200);
}

})();
