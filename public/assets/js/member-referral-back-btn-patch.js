/**
 * member-referral-back-btn-patch.js v1.0 (17.08.2026)
 *
 * Auf /referral rendert Layout.shell() (app.js) die Standard-Topbar mit
 * Burger (#menu-toggle). Fuer Member ist der Sidebar-Drawer dort praktisch
 * leer — member-wa-nav-cleanup.js entfernt die Nav-Eintraege. Ergebnis:
 * ein Menue ohne Inhalt und ohne Weg zurueck in die Community.
 *
 * Dieser Patch ersetzt den Burger durch einen klaren Zurueck-Weg in die
 * Community. Gleiches Muster wie member-rewards-back-btn-patch.js:
 * kein Eingriff in app.js, kein MutationObserver (CPU-Freeze!), 500ms-Poll
 * mit Guard, Body-Marker mit gl-Prefix.
 */
(function () {
'use strict';

var BTN_ID  = 'gl-ref-back';
var BODY_CL = 'gl-ref-solo';
var TARGET  = '/dashboard';

function isReferral() {
    var p = window.location.pathname || '';
    return p === '/referral' || p.indexOf('/referral/') === 0;
}

function isMember() {
    if (typeof State === 'undefined' || !State.user) return false;
    var r = State.user.role;
    return !!r && r !== 'admin' && r !== 'superadmin';
}

function injectCSS() {
    if (document.getElementById('gl-ref-back-css')) return;
    var s = document.createElement('style');
    s.id = 'gl-ref-back-css';
    s.textContent =
        /* Burger raus — ersetzt durch Community-Button */
        'body.' + BODY_CL + ' .topbar #menu-toggle,' +
        'body.' + BODY_CL + ' .topbar .menu-toggle{display:none!important}' +
        /* Sidebar raus (Desktop-Rail + Mobile-Drawer + Backdrop) */
        'body.' + BODY_CL + ' .sidebar,' +
        'body.' + BODY_CL + ' .sidebar-backdrop{display:none!important}' +
        'body.' + BODY_CL + ' .main-content{margin-left:0!important;' +
        'width:100%!important;max-width:100%!important}' +
        /* Button — passt sich dem Theme an, kein hartes Weiss */
        '#' + BTN_ID + '{display:inline-flex;align-items:center;justify-content:center;' +
        'gap:7px;height:38px;min-width:38px;padding:0 12px;border-radius:12px;' +
        'border:1px solid rgba(255,255,255,.18);background:rgba(255,255,255,.10);' +
        'color:inherit;font-size:14px;font-weight:600;font-family:inherit;line-height:1;' +
        'cursor:pointer;flex-shrink:0;-webkit-tap-highlight-color:transparent;' +
        'transition:background .15s ease}' +
        '#' + BTN_ID + ':active{transform:scale(.96)}' +
        '#' + BTN_ID + ' .gl-ref-arw{font-size:17px;line-height:1}' +
        '@media(max-width:380px){#' + BTN_ID + ' .gl-ref-lbl{display:none}}';
    document.head.appendChild(s);
}

function goCommunity() {
    if (typeof Router !== 'undefined' && Router.navigate) Router.navigate(TARGET);
    else window.location.href = TARGET;
}

function mount() {
    var left = document.querySelector('.topbar-left');
    if (!left) return;

    injectCSS();
    document.body.classList.add(BODY_CL);

    // Drawer koennte beim Routenwechsel offen gewesen sein -> Scroll-Lock loesen.
    if (typeof State !== 'undefined' && State.sidebarOpen &&
        typeof Layout !== 'undefined' && Layout.closeSidebar) {
        try { Layout.closeSidebar(); } catch (e) {}
    }
    if (document.body.style.overflow === 'hidden') document.body.style.overflow = '';

    var existing = document.getElementById(BTN_ID);
    if (existing && existing.parentNode === left) return;
    if (existing) existing.remove();

    var btn = document.createElement('button');
    btn.id = BTN_ID;
    btn.type = 'button';
    btn.setAttribute('aria-label', 'Zur\u00fcck zur Community');
    btn.innerHTML = '<span class="gl-ref-arw">\u2190</span>' +
                    '<span class="gl-ref-lbl">Community</span>';
    btn.addEventListener('click', function (e) {
        e.preventDefault();
        e.stopPropagation();
        goCommunity();
    });

    if (left.firstChild) left.insertBefore(btn, left.firstChild);
    else left.appendChild(btn);
}

function unmount() {
    var b = document.getElementById(BTN_ID);
    if (b) b.remove();
    document.body.classList.remove(BODY_CL);
}

function tick() {
    if (isReferral() && isMember()) {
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
