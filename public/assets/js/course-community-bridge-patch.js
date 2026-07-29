/**
 * course-community-bridge-patch.js v1.1
 *
 * Problem: Wer per Direktlink aus der Kauf-/Freebie-Mail auf
 * /courses/{slug}/learn landet, sieht nur den Videokurs. Die Community
 * (Feed, KI-Coach, Tagebuch, Punkte) und die Willkommenstour bleiben
 * unsichtbar — die Tour startet ausschliesslich auf /dashboard.
 *
 * Loesung: Additive CTA-Karte unter den Lektions-Buttons im Kurs-Player.
 * - Tour noch nicht gemacht  -> Primaerbutton "Willkommenstour starten"
 * - Tour bereits gemacht     -> Primaerbutton "Zur Community"
 * Klick navigiert nach /dashboard und feuert dort 'gl:start-onbtour'
 * (Listener aus member-onboarding-tour.js v1.6).
 *
 * v1.1: Exportiert window.GlCourseBridge.goCommunity(withTour), damit
 *       course-player-tour-patch.js im letzten Tour-Schritt dieselbe
 *       Navigation + Tour-Uebergabe nutzen kann (keine Duplikation).
 *
 * Kein Admin-Setup noetig, kursunabhaengig, fail-safe.
 * Re-Inject via setInterval (Player rendert bei Lektionswechsel neu).
 * KEIN MutationObserver (CPU-Guard).
 */
(function () {
'use strict';

var LEARN_RE = /^\/courses\/[^\/]+\/learn$/;
var CARD_ID  = 'gl-ccb-card';
var TOUR_LS  = 'gl_obtour_done';
var TOUR_SS  = 'gl_ccb_tour';
var armed    = false;

function onLearn()   { return LEARN_RE.test(location.pathname); }
function onDash()    { return location.pathname === '/dashboard'; }
function tourDone()  { try { return localStorage.getItem(TOUR_LS) === '1'; } catch (e) { return false; } }
function setFlag()   { try { sessionStorage.setItem(TOUR_SS, '1'); } catch (e) {} }
function hasFlag()   { try { return sessionStorage.getItem(TOUR_SS) === '1'; } catch (e) { return false; } }
function clearFlag() { try { sessionStorage.removeItem(TOUR_SS); } catch (e) {} }

/* ---------- CSS ---------- */
function injectCss() {
    if (document.getElementById('gl-ccb-css')) return;
    var s = document.createElement('style');
    s.id = 'gl-ccb-css';
    s.textContent = [
        '.gl-ccb{display:flex;gap:14px;align-items:flex-start;margin-top:18px;padding:18px;',
        'background:linear-gradient(135deg,#ecfdf5,#eff6ff);border:1px solid #a7f3d0;',
        'border-radius:14px;box-shadow:0 4px 14px rgba(16,185,129,.10)}',
        '.gl-ccb-ico{font-size:28px;line-height:1;flex-shrink:0}',
        '.gl-ccb-b{flex:1;min-width:0}',
        '.gl-ccb-t{font-size:16px;font-weight:700;color:#065f46;margin-bottom:5px}',
        '.gl-ccb-s{font-size:13.5px;line-height:1.55;color:#334155;margin-bottom:13px}',
        '.gl-ccb-btns{display:flex;flex-wrap:wrap;gap:8px}',
        '.gl-ccb-btn{border:0;border-radius:10px;font-size:14px;font-weight:700;padding:12px 18px;',
        'cursor:pointer;min-height:44px;font-family:inherit;-webkit-tap-highlight-color:transparent}',
        '.gl-ccb-btn:active{transform:scale(.97)}',
        '.gl-ccb-p{background:linear-gradient(135deg,#10b981,#059669);color:#fff}',
        '.gl-ccb-g{background:#fff;color:#065f46;border:1px solid #a7f3d0}',
        '@media(max-width:520px){',
        '.gl-ccb{flex-direction:column;gap:10px;padding:16px}',
        '.gl-ccb-btn{flex:1 1 100%;width:100%}}'
    ].join('');
    document.head.appendChild(s);
}

/* ---------- Navigation + Tour ---------- */
function armTour() {
    if (armed) return;
    armed = true;
    var tries = 0;
    var t = setInterval(function () {
        tries++;
        if (tries > 120) { clearInterval(t); armed = false; clearFlag(); return; }
        if (!onDash()) return;
        if (!window.__glObtourLoaded) return;
        if (document.getElementById('member-welcome-modal')) return; // Welcome-Popup zuerst
        clearInterval(t);
        armed = false;
        clearFlag();
        try { window.dispatchEvent(new CustomEvent('gl:start-onbtour')); } catch (e) {}
    }, 500);
}

function goCommunity(withTour) {
    if (withTour) setFlag();
    try {
        if (window.Router && typeof Router.navigate === 'function') {
            Router.navigate('/dashboard');
            if (withTour) armTour();
            return;
        }
    } catch (e) {}
    location.href = '/dashboard' + (withTour ? '?tour=1' : '');
}

/* ---------- Karte ---------- */
function buildCard() {
    var wrap = document.createElement('div');
    wrap.id = CARD_ID;
    wrap.className = 'gl-ccb';

    var withTour = !tourDone();
    var primary  = withTour ? '\uD83D\uDE80 Willkommenstour starten' : 'Zur Community \u2192';
    var sub      = withTour
        ? 'Dein Kurs ist nur der Anfang: In der Community warten dein KI-Coach, das Erfolgs-Tagebuch, Punkte und der Austausch mit anderen. Die kurze Tour zeigt dir alles in 60 Sekunden.'
        : 'Austausch, KI-Coach, Erfolgs-Tagebuch und Punkte findest du im Community-Bereich.';

    wrap.innerHTML =
        '<div class="gl-ccb-ico">\uD83D\uDC4B</div>' +
        '<div class="gl-ccb-b">' +
            '<div class="gl-ccb-t">Deine Community wartet auf dich</div>' +
            '<div class="gl-ccb-s">' + sub + '</div>' +
            '<div class="gl-ccb-btns">' +
                '<button type="button" class="gl-ccb-btn gl-ccb-p" data-ccb-primary>' + primary + '</button>' +
                (withTour ? '<button type="button" class="gl-ccb-btn gl-ccb-g" data-ccb-go>Nur zur Community</button>' : '') +
            '</div>' +
        '</div>';

    var p = wrap.querySelector('[data-ccb-primary]');
    if (p) p.addEventListener('click', function () { goCommunity(withTour); });
    var g = wrap.querySelector('[data-ccb-go]');
    if (g) g.addEventListener('click', function () { goCommunity(false); });

    return wrap;
}

function inject() {
    if (!onLearn()) return;
    var ex = document.getElementById(CARD_ID);
    if (ex && document.body.contains(ex)) return;

    var btn = document.getElementById('cp-complete');
    if (!btn) return;
    var row = btn.parentElement;
    if (!row || !row.parentElement) return;

    injectCss();
    row.insertAdjacentElement('afterend', buildCard());
}

/* ---------- Boot ---------- */
function boot() {
    /* Fall A: Voll-Reload nach /dashboard?tour=1 */
    if (onDash() && /[?&]tour=1(&|$)/.test(location.search)) {
        try {
            var clean = location.pathname + location.search.replace(/([?&])tour=1(&|$)/, '$1').replace(/[?&]$/, '');
            history.replaceState(null, '', clean);
        } catch (e) {}
        armTour();
    } else if (onDash() && hasFlag()) {
        /* Fall B: SPA-Navigation, Flag aus dem Kurs-Player */
        armTour();
    }

    setInterval(inject, 900);
    inject();
}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', boot);
} else {
    boot();
}

/* v1.1: Export fuer course-player-tour-patch.js */
window.GlCourseBridge = { goCommunity: goCommunity };
window.__glCcbLoaded = '1.1';
})();
