/**
 * gl-video-fullscreen-fix.js v1.1
 *
 * v1.1: FIX "Vollbild blitzt kurz auf und schliesst sofort wieder".
 *       Beim Eintritt in den Vollbildmodus feuert der Browser ein
 *       window-`resize`-Event. member-course-player.js (und weitere
 *       Render-Module) haengen daran ein komplettes Re-Render
 *       (el.innerHTML = ...). Dabei wird das Player-Iframe aus dem DOM
 *       entfernt -> der Browser verlaesst den Vollbildmodus sofort.
 *       Loesung: waehrend des Vollbilds (und ~1,2s um jeden
 *       fullscreenchange herum) wird das resize-Event abgefangen und
 *       nicht an nachfolgende Listener weitergereicht.
 *       Wichtig: Dieser Listener wird beim Boot registriert und ist
 *       damit VOR den Render-Listenern in der Reihe.
 *       Ausserdem entfernt: das kuenstliche resize-Dispatch aus v1.0
 *       (hat den Effekt zusaetzlich ausgeloest).
 *
 * v1.0: allow/allowfullscreen-Attribute nachtragen + CSS-Override fuer
 *       :fullscreen (Inline-Styles position:absolute schlagen sonst die
 *       UA-Regeln -> Video bleibt im 16:9-Wrapper gefangen).
 *
 * Gilt fuer alle Player: Bunny Stream, YouTube, Vimeo, Loom.
 * Additiv, fail-safe, mobil-optimiert. Kein MutationObserver.
 */
(function () {
'use strict';

var SEL = [
    'iframe[src*="mediadelivery.net"]',
    'iframe[src*="youtube.com/embed"]',
    'iframe[src*="youtube-nocookie.com/embed"]',
    'iframe[src*="player.vimeo.com"]',
    'iframe[src*="loom.com/embed"]',
    'iframe[data-gl-video]'
].join(',');

var MARK = 'data-gl-fs';
var BASE_ALLOW = 'autoplay;encrypted-media;picture-in-picture;fullscreen';

/* --- 1) CSS-Override ---------------------------------------------
   WICHTIG: :fullscreen und :-webkit-full-screen MUESSEN in getrennten
   Regeln stehen. In einem gemeinsamen Selektor verwirft ein Browser,
   der eine der Varianten nicht kennt, die komplette Regel. */
function injectCss() {
    if (document.getElementById('gl-video-fs-css')) return;
    if (!document.head) return;
    var css = [
        'position:fixed !important',
        'inset:0 !important',
        'top:0 !important',
        'left:0 !important',
        'right:0 !important',
        'bottom:0 !important',
        'width:100% !important',
        'height:100% !important',
        'max-width:none !important',
        'max-height:none !important',
        'margin:0 !important',
        'border:0 !important',
        'border-radius:0 !important',
        'background:#000 !important',
        'z-index:2147483647 !important'
    ].join(';');

    var s = document.createElement('style');
    s.id = 'gl-video-fs-css';
    s.textContent =
        'iframe:fullscreen,video:fullscreen{' + css + '}' +
        'iframe:-webkit-full-screen,video:-webkit-full-screen{' + css + '}' +
        'iframe:-moz-full-screen,video:-moz-full-screen{' + css + '}' +
        'iframe:-ms-fullscreen,video:-ms-fullscreen{' + css + '}' +
        '::backdrop{background:#000}';
    document.head.appendChild(s);
}

/* --- 2) Attribute nachtragen -------------------------------------- */
function buildAllow(current) {
    var a = String(current || '').trim().replace(/;\s*$/, '');
    if (!a) return BASE_ALLOW;
    if (a.toLowerCase().indexOf('fullscreen') !== -1) return a;
    return a + ';fullscreen';
}

function patch(f) {
    if (!f || f.getAttribute(MARK) === '1') return;
    f.setAttribute(MARK, '1');

    var hadAllow = f.hasAttribute('allow');
    var oldAllow = f.getAttribute('allow') || '';

    /* Reload nur, wenn die Berechtigung vorher wirklich gefehlt hat
       (Permissions-Policy wird ausschliesslich beim Laden ausgewertet). */
    var wasMissing = hadAllow
        ? (oldAllow.toLowerCase().indexOf('fullscreen') === -1)
        : !f.hasAttribute('allowfullscreen');

    try {
        f.setAttribute('allow', buildAllow(oldAllow));
        f.setAttribute('allowfullscreen', '');
        f.setAttribute('webkitallowfullscreen', '');
        f.setAttribute('mozallowfullscreen', '');
    } catch (e) { return; }

    if (wasMissing) {
        var src = f.getAttribute('src') || '';
        if (src && src !== 'about:blank') {
            try { f.setAttribute('src', src); } catch (e2) {}
        }
    }
}

/* --- 3) Scan ------------------------------------------------------ */
var _busy = false;
function tick() {
    if (_busy) return;
    _busy = true;
    try {
        var list = document.querySelectorAll(SEL);
        for (var i = 0; i < list.length; i++) patch(list[i]);
    } catch (e) {} finally { _busy = false; }
}

/* --- 4) v1.1: Re-Render waehrend Vollbild verhindern ---------------- */
var _suppressUntil = 0;

function fsElement() {
    return document.fullscreenElement
        || document.webkitFullscreenElement
        || document.mozFullScreenElement
        || document.msFullscreenElement
        || null;
}

function onResizeCapture(e) {
    if (fsElement() || Date.now() < _suppressUntil) {
        try { e.stopImmediatePropagation(); } catch (err) {}
        try { e.stopPropagation(); } catch (err2) {}
    }
}

function onFsChange() {
    /* Puffer um den Uebergang: das resize-Event kann vor ODER nach
       fullscreenchange feuern -- beide Reihenfolgen sind abgedeckt. */
    _suppressUntil = Date.now() + 1200;
}

var _bound = false;
function bindFsGuards() {
    if (_bound) return;
    _bound = true;
    /* Capture=true + Registrierung beim Boot => laeuft vor den
       resize-Listenern der Render-Module (die erst beim Routen-Render
       registriert werden). */
    window.addEventListener('resize', onResizeCapture, true);
    document.addEventListener('fullscreenchange', onFsChange, true);
    document.addEventListener('webkitfullscreenchange', onFsChange, true);
    document.addEventListener('mozfullscreenchange', onFsChange, true);
    document.addEventListener('MSFullscreenChange', onFsChange, true);
}

function boot() {
    bindFsGuards();
    injectCss();
    tick();
    setTimeout(tick, 300);
    setTimeout(tick, 1200);
    setInterval(tick, 1000);
}

/* Guards so frueh wie moeglich binden (vor DOMContentLoaded),
   damit sie in der Listener-Reihenfolge ganz vorne stehen. */
try { bindFsGuards(); } catch (e) {}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', boot);
} else {
    boot();
}

console.log('[gl-video-fullscreen-fix] v1.1 ready');
})();
