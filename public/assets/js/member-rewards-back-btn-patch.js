/**
 * member-rewards-back-btn-patch.js v1.1 (24.07.2026)
 *
 * v1.1: Sidebar wird auf /rewards komplett ausgeblendet — nicht nur der
 *       Burger. Grund: auf Desktop ist die Sidebar dauerhaft sichtbar und
 *       zeigt dort denselben leeren Zustand wie der Mobile-Drawer (weisser
 *       Block, "SPACES"-Ueberschrift ohne Eintraege). Der Zurueck-Button ist
 *       damit der einzige, klare Weg raus — konsistent Desktop + Mobile.
 *       Content ist bereits zentriert (max-width:680px in
 *       PageMemberGamification), daher reicht margin-left:0 auf .main-content.
 *
 * v1.0: Problem: Auf /rewards rendert Layout.shell() (app.js) die Standard-
 *       Topbar mit Burger (#menu-toggle). Fuer Member ist der Sidebar-Drawer
 *       dort praktisch leer — member-wa-nav-cleanup.js entfernt die Nav-
 *       Eintraege und member-sidebar-minimal.js blendet featureabhaengige
 *       Links aus. Ergebnis: ein "kaputtes" Menue ohne Weg zurueck.
 *
 * Zurueck-Logik: history.back() wenn moeglich, sonst Router -> /dashboard.
 *
 * Additiv: kein Eingriff in app.js / admin-gamification.js. Kein
 * MutationObserver auf document.body (CPU-Freeze!) — 500ms-Poll mit Guard.
 * Body-Marker mit gl-Prefix (gl-rw-solo), damit er nicht von injizierten
 * Styles gehijackt werden kann.
 */
(function () {
'use strict';

var BTN_ID  = 'gl-rw-back';
var BODY_CL = 'gl-rw-solo';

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
        /* Burger raus — ersetzt durch Zurueck-Button */
        'body.' + BODY_CL + ' .topbar #menu-toggle,' +
        'body.' + BODY_CL + ' .topbar .menu-toggle{display:none!important}' +
        /* Sidebar komplett raus (Desktop-Rail + Mobile-Drawer + Backdrop) */
        'body.' + BODY_CL + ' .sidebar,' +
        'body.' + BODY_CL + ' .sidebar-backdrop{display:none!important}' +
        /* Content ohne Sidebar-Versatz — Seite zentriert sich selbst */
        'body.' + BODY_CL + ' .main-content{margin-left:0!important;' +
        'width:100%!important;max-width:100%!important}' +
        /* Zurueck-Button */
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

    // Falls der Drawer beim Routenwechsel noch offen war: Scroll-Lock loesen.
    // Ohne das bliebe body{overflow:hidden} stehen -> Seite nicht scrollbar.
    if (typeof State !== 'undefined' && State.sidebarOpen) {
        if (typeof Layout !== 'undefined' && Layout.closeSidebar) {
            try { Layout.closeSidebar(); } catch (e) {}
        }
    }
    if (document.body.style.overflow === 'hidden') document.body.style.overflow = '';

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
