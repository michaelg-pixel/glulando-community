/**
 * gl-video-fullscreen-fix.js v1.0
 *
 * Fix: Der Vollbild-Button in eingebetteten Videoplayern (Bunny Stream,
 * YouTube, Vimeo, Loom) hatte keine Wirkung.
 *
 * Zwei Ursachen, beide hier behoben:
 *  1) Iframes ohne (bzw. mit unvollstaendigem) `allow`/`allowfullscreen`:
 *     Cross-Origin-Player duerfen requestFullscreen() dann nicht aufrufen.
 *     -> Attribute werden nachgetragen; nur wenn wirklich gefehlt hat, wird
 *        das iframe einmalig neu geladen (Permissions-Policy wird nur beim
 *        Laden ausgewertet).
 *  2) Die Player-Iframes tragen Inline-Styles (position:absolute;inset:0)
 *     in einem Wrapper mit overflow:hidden. In mehreren Browsern gewinnt
 *     der Inline-Style gegen die UA-Regeln fuer :fullscreen -> das Video
 *     bleibt im Wrapper "gefangen". -> CSS-Override mit !important.
 *
 * Additiv, fail-safe, mobil-optimiert. Kein MutationObserver (Projektregel),
 * stattdessen setInterval mit Marker-Guard.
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
   der eine der beiden Varianten nicht kennt, die komplette Regel. */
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
    var newAllow = buildAllow(oldAllow);

    /* Reload nur, wenn die Berechtigung vorher wirklich gefehlt hat.
       (allow ohne fullscreen  ODER  weder allow noch allowfullscreen) */
    var wasMissing = hadAllow
        ? (oldAllow.toLowerCase().indexOf('fullscreen') === -1)
        : !f.hasAttribute('allowfullscreen');

    try {
        f.setAttribute('allow', newAllow);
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

/* --- 4) Nach Vollbild-Ende Layout neu berechnen -------------------
   Der Kurs-Player sperrt body auf 100vh/overflow:hidden. Ein resize-
   Event stellt den Scroll-Kontext sicher wieder her. */
function onFsChange() {
    var el = document.fullscreenElement || document.webkitFullscreenElement || null;
    if (el) return;
    try { window.dispatchEvent(new Event('resize')); } catch (e) {}
}

function boot() {
    injectCss();
    tick();
    setTimeout(tick, 300);
    setTimeout(tick, 1200);
    setInterval(tick, 1000);
    document.addEventListener('fullscreenchange', onFsChange);
    document.addEventListener('webkitfullscreenchange', onFsChange);
}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', boot);
} else {
    boot();
}

console.log('[gl-video-fullscreen-fix] v1.0 ready');
})();
