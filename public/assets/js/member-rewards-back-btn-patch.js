/**
 * member-rewards-back-btn-patch.js v1.0 (24.07.2026)
 *
 * Problem: Auf /rewards rendert Layout.shell() (app.js) die Standard-Topbar
 * mit Burger (#menu-toggle). Fuer Member ist der Sidebar-Drawer dort
 * praktisch leer — member-wa-nav-cleanup.js entfernt die Nav-Eintraege und
 * member-sidebar-minimal.js blendet featureabhaengige Links aus. Ergebnis:
 * ein "kaputtes" Menue ohne Weg zurueck (siehe Screenshot 24.07.2026).
 *
 * Fix: Auf /rewards wird fuer Member der Burger ausgeblendet und an dessen
 * Stelle ein Zurueck-Button gesetzt. Bewusst Desktop UND Mobile — konsistent
 * gleiche UX, wie mit Michael abgestimmt.
 *
 * Zurueck-Logik: history.back() wenn moeglich, sonst Router -> /dashboard.
 *
 * Additiv: kein Eingriff in app.js / admin-gamification.js. Kein
 * MutationObserver auf document.body (CPU-Freeze!) — 500ms-Poll mit Guard.
 * Body-Marker mit gl-Prefix (gl-rw-noburger), damit er nicht von injizierten
 * Styles gehijackt werden kann.
 */
(function () {
'use strict';

var BTN_ID  = 'gl-rw-back';
var BODY_CL = 'gl-rw-noburger';

function isRewards() {
    var p = window.location.pathname || '';
    return p === '/rewards' || p.indexOf('/rewards/') === 0;
}

function isMember() {
    if (typeof State === 'undefined' || !State.user) return false;
    var r = State.user.role;
    return !!r && r !== 'admin' && r !== 'superadmin';
}

function injectCSS() {
    if (document.getElementById('gl-rw-back-css')) return;
    var s = document.createElement('style');
    s.id = 'gl-rw-back-css';
    s.textContent =
        'body.' + BODY_CL + ' .topbar #menu-toggle,' +
        'body.' + BODY_CL + ' .topbar .menu-toggle{display:none!important}' +
        '#' + BTN_ID + '{display:inline-flex;align-items:center;justify-content:center;' +
        'gap:6px;height:38px;min-width:38px;padding:0 12px;border:1px solid #e2e8f0;' +
        'background:#fff;border-radius:12px;color:#334155;font-size:14px;font-weight:600;' +
        'font-family:inherit;line-height:1;cursor:pointer;flex-shrink:0;' +
        '-webkit-tap-highlight-color:transparent;transition:background .15s ease}' +
        '#' + BTN_ID + ':hover{background:#f8fafc}' +
        '#' + BTN_ID + ':active{background:#f1f5f9;transform:scale(.96)}' +
        '#' + BTN_ID + ' .gl-rw-arw{font-size:17px;line-height:1}' +
        '@media(max-width:480px){#' + BTN_ID + '{height:36px;min-width:36px;padding:0 10px}' +
        '#' + BTN_ID + ' .gl-rw-lbl{display:none}}';
    document.head.appendChild(s);
}

function goBack() {
    try {
        if (window.history && window.history.length > 1) {
            window.history.back();
            return;
        }
    } catch (e) {}
    if (typeof Router !== 'undefined' && Router.navigate) Router.navigate('/dashboard');
    else window.location.href = '/dashboard';
}

function mount() {
    var left = document.querySelector('.topbar-left');
    if (!left) return;

    injectCSS();
    document.body.classList.add(BODY_CL);

    var existing = document.getElementById(BTN_ID);
    // Shell wird bei jedem Route-Resolve neu gerendert -> ggf. neu einhaengen
    if (existing && existing.parentNode === left) return;
    if (existing) existing.remove();

    var btn = document.createElement('button');
    btn.id = BTN_ID;
    btn.type = 'button';
    btn.setAttribute('aria-label', 'Zur\u00fcck');
    btn.innerHTML = '<span class="gl-rw-arw">\u2190</span>' +
                    '<span class="gl-rw-lbl">Zur\u00fcck</span>';
    btn.addEventListener('click', function (e) {
        e.preventDefault();
        e.stopPropagation();
        goBack();
    });

    // An die Stelle des Burgers: erstes Element in .topbar-left
    if (left.firstChild) left.insertBefore(btn, left.firstChild);
    else left.appendChild(btn);
}

function unmount() {
    var b = document.getElementById(BTN_ID);
    if (b) b.remove();
    document.body.classList.remove(BODY_CL);
}

function tick() {
    if (isRewards() && isMember()) {
        mount();
    } else if (document.getElementById(BTN_ID) ||
               document.body.classList.contains(BODY_CL)) {
        unmount();
    }
}

setInterval(function () {
    try { tick(); } catch (e) {}
}, 500);

})();
