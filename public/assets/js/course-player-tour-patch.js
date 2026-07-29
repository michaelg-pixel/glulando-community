/**
 * course-player-tour-patch.js v1.0
 *
 * 4-Schritt-Spotlight-Tour DIREKT im Kurs-Player (/courses/{slug}/learn).
 * Fuer Kaeufer, die per Direktlink aus der Mail im Video landen und die
 * Community sonst nie sehen wuerden.
 *
 * Schritte: Video -> Kapitel -> "Als abgeschlossen markieren" ->
 *           Community-Karte (letzter Button navigiert ins Dashboard und
 *           startet dort die grosse Willkommenstour).
 *
 * Startbedingungen (ALLE muessen zutreffen — "nur beim ersten Kauf"):
 *   - Route /courses/{slug}/learn und Player fertig gerendert
 *   - localStorage gl_cptour_done != 1  (Tour lief noch nie)
 *   - localStorage gl_obtour_done != 1  (grosse Tour noch nicht gemacht)
 *   - Rolle member/free
 *   - Backend: Checklist-Task 'onboarding_tour' noch NICHT done
 *     (= echter Neukunde; API-Fehler -> kein Start, fail-safe)
 * Erzwingbar per ?welcome=1 im Mail-Link (Parameter wird entfernt).
 *
 * Eigene Overlay-ID gl-cptour-overlay — kollidiert bewusst weder mit
 * gl-onbtour-overlay (Dashboard-Tour) noch mit gl-tour-overlay.
 * KEIN MutationObserver (CPU-Guard), Polling via setInterval.
 */
(function () {
'use strict';

var LEARN_RE = /^\/courses\/[^\/]+\/learn$/;
var OV_ID    = 'gl-cptour-overlay';
var LS_DONE  = 'gl_cptour_done';
var LS_BIG   = 'gl_obtour_done';

var started = false, apiState = 0, apiAsked = false; /* 1=Neukunde, 2=nein */

function onLearn()  { return LEARN_RE.test(location.pathname); }
function isDone()   { try { return localStorage.getItem(LS_DONE) === '1'; } catch (e) { return false; } }
function setDone()  { try { localStorage.setItem(LS_DONE, '1'); } catch (e) {} }
function bigDone()  { try { return localStorage.getItem(LS_BIG) === '1'; } catch (e) { return false; } }
function forced()   { return /[?&]welcome=1(&|$)/.test(location.search); }
function isMember() {
    return typeof State !== 'undefined' && State.user &&
        (State.user.role === 'member' || State.user.role === 'free');
}
function stripWelcome() {
    try {
        var s = location.search.replace(/([?&])welcome=1(&|$)/, '$1').replace(/[?&]$/, '');
        history.replaceState(null, '', location.pathname + s);
    } catch (e) {}
}

/* ---------- Ziel-Finder ---------- */
function hasSize(el) {
    if (!el) return false;
    var r = el.getBoundingClientRect();
    return r.width > 4 && r.height > 4;
}
function findVideo() {
    var m = document.querySelector('main iframe, main video');
    return m && m.parentElement ? m.parentElement : null;
}
function findChapters() {
    var mob = document.getElementById('cp-menu');     /* Mobile-Button */
    if (hasSize(mob)) return mob;
    var sb = document.getElementById('cp-sidebar');   /* Desktop-Sidebar */
    return hasSize(sb) ? sb : null;
}
function findComplete() {
    var b = document.getElementById('cp-complete');
    return hasSize(b) ? b : null;
}
function findCard() {
    var c = document.getElementById('gl-ccb-card');
    return hasSize(c) ? c : null;
}
function lessonCount() {
    var sb = document.getElementById('cp-sidebar');
    if (!sb) return 0;
    var m = (sb.textContent || '').match(/von\s+(\d+)/);
    return m ? parseInt(m[1], 10) : 0;
}

/* ---------- Schritte ---------- */
function steps() {
    var n = lessonCount();
    return [
        { find: findVideo,
          text: '\uD83C\uDFAC <b>Hier l\u00E4uft deine Lektion</b><br>Autoplay f\u00FCr die n\u00E4chste Lektion aktivierst du in der Kapitel\u00FCbersicht.' },
        { find: findChapters,
          text: '\uD83D\uDCDA <b>Alle ' + (n ? n + ' ' : '') + 'Lektionen</b><br>Hier springst du jederzeit zwischen den Modulen hin und her.' },
        { find: findComplete,
          text: '\u2713 <b>Fortschritt merken</b><br>Ein Klick \u2014 das System merkt sich, wo du stehen geblieben bist.' },
        { find: findCard, noSkip: true, last: true,
          text: '\uD83D\uDC4B <b>Dein Kurs ist Teil einer Community</b><br>KI-Coach, Erfolgs-Tagebuch und Punkte warten auf dich. Schau kurz rein \u2014 die Willkommenstour zeigt dir alles.',
          altText: '\uD83D\uDC4B <b>Dein Kurs ist Teil einer Community</b><br>KI-Coach, Erfolgs-Tagebuch und Punkte warten auf dich. Die Willkommenstour zeigt dir in 60 Sekunden alles.' }
    ];
}

/* ---------- CSS ---------- */
function injectCss() {
    if (document.getElementById('gl-cpt-css')) return;
    var s = document.createElement('style');
    s.id = 'gl-cpt-css';
    s.textContent = [
        '#' + OV_ID + '{position:fixed;inset:0;z-index:100000}',
        '.gl-cpt-spot{position:fixed;border-radius:14px;pointer-events:none;',
        'box-shadow:0 0 0 9999px rgba(15,23,42,.62);transition:all .3s ease}',
        '.gl-cpt-bub{position:fixed;background:#fff;border-radius:14px;padding:16px;',
        'box-shadow:0 8px 30px rgba(0,0,0,.3);max-width:330px;z-index:100001;',
        'left:12px;right:12px;margin:0 auto;transition:top .3s ease,bottom .3s ease}',
        '.gl-cpt-txt{font-size:14.5px;line-height:1.55;color:#111827}',
        '.gl-cpt-txt b{color:#059669}',
        '.gl-cpt-row{display:flex;align-items:center;justify-content:space-between;margin-top:14px;gap:10px}',
        '.gl-cpt-dots{display:flex;gap:5px}',
        '.gl-cpt-dot{width:7px;height:7px;border-radius:50%;background:#e5e7eb}',
        '.gl-cpt-dot.on{background:#10b981}',
        '.gl-cpt-btns{display:flex;gap:8px;align-items:center}',
        '.gl-cpt-skip{background:none;border:0;color:#9ca3af;font-size:13px;cursor:pointer;',
        'padding:10px 6px;min-height:44px;font-family:inherit;-webkit-tap-highlight-color:transparent}',
        '.gl-cpt-next{background:linear-gradient(135deg,#10b981,#059669);color:#fff;border:0;',
        'border-radius:11px;padding:11px 18px;font-size:14px;font-weight:700;cursor:pointer;',
        'min-height:44px;font-family:inherit;-webkit-tap-highlight-color:transparent}',
        '.gl-cpt-next:active{transform:scale(.96)}',
        '@media(min-width:769px){.gl-cpt-bub{left:auto;right:auto;width:330px}}'
    ].join('');
    document.head.appendChild(s);
}

/* ---------- Tour ---------- */
function endTour() {
    setDone();
    var ov = document.getElementById(OV_ID);
    if (ov) ov.remove();
}

function goCommunity() {
    endTour();
    if (window.GlCourseBridge && typeof GlCourseBridge.goCommunity === 'function') {
        GlCourseBridge.goCommunity(true);
    } else {
        location.href = '/dashboard?tour=1';
    }
}

function begin() {
    if (started) return;
    started = true;
    injectCss();

    var st = steps(), idx = 0;
    var ov = document.createElement('div');
    ov.id = OV_ID;
    ov.innerHTML = '<div class="gl-cpt-spot" id="gl-cpt-spot"></div><div class="gl-cpt-bub" id="gl-cpt-bub"></div>';
    document.body.appendChild(ov);

    function paint(el, s, isLast) {
        var spot = document.getElementById('gl-cpt-spot');
        var bub  = document.getElementById('gl-cpt-bub');
        if (!spot || !bub) { endTour(); return; }

        var txt = (!el && s.altText) ? s.altText : s.text;

        if (el) {
            var r = el.getBoundingClientRect(), pad = 6;
            spot.style.display = 'block';
            spot.style.top    = (r.top - pad) + 'px';
            spot.style.left   = (r.left - pad) + 'px';
            spot.style.width  = (r.width + pad * 2) + 'px';
            spot.style.height = Math.min(r.height + pad * 2, window.innerHeight * 0.5) + 'px';
            bub.style.transform = '';
            var below = r.bottom + pad + 12;
            if (below + 190 < window.innerHeight) {
                bub.style.top = below + 'px'; bub.style.bottom = 'auto';
            } else {
                bub.style.top = 'auto';
                bub.style.bottom = (window.innerHeight - r.top + pad + 12) + 'px';
            }
        } else {
            spot.style.display = 'none';
            bub.style.top = '50%'; bub.style.bottom = 'auto';
            bub.style.transform = 'translateY(-50%)';
        }

        bub.innerHTML =
            '<div class="gl-cpt-txt">' + txt + '</div>' +
            '<div class="gl-cpt-row">' +
                '<div class="gl-cpt-dots">' + st.map(function (_, i) {
                    return '<span class="gl-cpt-dot' + (i === idx ? ' on' : '') + '"></span>';
                }).join('') + '</div>' +
                '<div class="gl-cpt-btns">' +
                    '<button type="button" class="gl-cpt-skip" data-cpt-skip>\u00DCberspringen</button>' +
                    '<button type="button" class="gl-cpt-next" data-cpt-next>' +
                        (isLast ? 'Community ansehen \uD83D\uDE80' : 'Weiter \u2192') +
                    '</button>' +
                '</div>' +
            '</div>';

        bub.querySelector('[data-cpt-next]').addEventListener('click', function () {
            if (isLast) { goCommunity(); return; }
            bub.style.transform = ''; idx++; show();
        });
        bub.querySelector('[data-cpt-skip]').addEventListener('click', endTour);
    }

    function show() {
        if (!document.getElementById(OV_ID)) return;
        if (idx >= st.length) { endTour(); return; }
        var s = st[idx];
        var el = null;
        try { el = s.find(); } catch (e) { el = null; }
        if (!el && !s.noSkip) { idx++; show(); return; }

        var isLast = !!s.last;
        if (el) {
            try { el.scrollIntoView({ block: 'center', behavior: 'smooth' }); } catch (e) {}
            setTimeout(function () { paint(el, s, isLast); }, 280);
        } else {
            paint(null, s, isLast);
        }
    }

    show();
}

/* ---------- Startlogik ---------- */
function askApi() {
    if (apiAsked) return;
    apiAsked = true;
    if (typeof API === 'undefined' || typeof API.get !== 'function') { apiState = 2; return; }
    API.get('/gamification/onboarding-checklist').then(function (r) {
        var t = (r && r.tasks || []).filter(function (x) { return x && x.key === 'onboarding_tour'; })[0];
        apiState = (t && t.done) ? 2 : 1;
    }).catch(function () { apiState = 2; });
}

function maybeStart() {
    if (started || isDone() || !onLearn()) return;
    if (!findComplete()) return;                 /* Player noch nicht gerendert */

    if (forced()) { stripWelcome(); begin(); return; }

    if (bigDone()) { setDone(); return; }        /* kein Neukunde */
    if (!isMember()) return;                     /* Admin-Vorschau ignorieren */

    askApi();
    if (apiState === 1) begin();
}

function boot() {
    setInterval(function () { if (onLearn()) maybeStart(); }, 700);
    maybeStart();
}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', boot);
} else {
    boot();
}

window.__glCptourLoaded = '1.0';
})();
