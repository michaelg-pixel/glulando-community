/**
 * gl-player-tour-off-patch.js v1.0 (02.09.2026)
 *
 * Schaltet JEDE Willkommens-/Onboarding-Tour im Kurs-Player ab.
 *
 * PROBLEM: Ein Kaeufer, der per Direktlink im Player landet, bekam ein
 * Spotlight-Overlay ueber das Video gelegt. Die Sprechblase rutschte dabei
 * ueber den oberen Viewport-Rand (Video sitzt weit oben) und war
 * abgeschnitten — auf Mobile noch staerker. Gewuenscht: im Player laeuft
 * gar keine Tour.
 *
 * Deckt bewusst ALLE drei bekannten Overlays ab, unabhaengig davon, welches
 * gerade greift:
 *   #gl-onbtour-overlay  (member-onboarding-tour.js, grosse Tour)
 *   #gl-cptour-overlay   (course-player-tour-patch.js, Player-Tour)
 *   #gl-tour-overlay     (member-engagement.js, Legacy-Tour)
 *
 * Erkennung des Players NICHT nur ueber den Pfad, sondern zusaetzlich ueber
 * die Player-DOM-Marker (#cp-complete / #cp-sidebar / #cp-menu). So greift
 * der Patch auch dann, wenn der Player unter einer anderen Route haengt.
 *
 * Es wird KEIN tour-complete an das Backend gemeldet: die grosse Tour soll
 * beim ersten Dashboard-Besuch regulaer noch laufen. Zusaetzlich wird
 * gl_cptour_done gesetzt, damit die Player-Tour nicht bei jedem Aufruf
 * erneut aufgebaut wird (spart das Flackern).
 *
 * KEIN MutationObserver auf document.body (CPU-Guard), Polling per
 * setInterval mit Guard-Flag.
 */
(function () {
'use strict';

if (window.__glPlayerTourOff) return;
window.__glPlayerTourOff = '1.0';

var PATH_RX = /^\/(courses|kurs|kurse)(\/|$)/i;
var LS_CPT  = 'gl_cptour_done';
var IDS     = ['gl-onbtour-overlay', 'gl-cptour-overlay', 'gl-tour-overlay'];

function byId(id) {
    try { return document.getElementById(id); } catch (e) { return null; }
}

/** Player-Kontext? Pfad ODER Player-DOM-Marker. */
function inPlayer() {
    try {
        if (PATH_RX.test(location.pathname || '')) return true;
    } catch (e) {}
    return !!(byId('cp-complete') || byId('cp-sidebar') || byId('cp-menu'));
}

/**
 * Spotlight-Touren heben ihre Ziele per inline z-index/position hervor.
 * Beim Entfernen des Overlays bleiben diese Reste sonst stehen und legen
 * einzelne Links ueber die Seite.
 */
function resetTargets() {
    var sel = 'a[href="/dashboard"],a[href="/chat"],a[href="/feed"],a[href="/courses"]';
    var list;
    try { list = document.querySelectorAll(sel); } catch (e) { return; }
    for (var i = 0; i < list.length; i++) {
        var el = list[i];
        if (el && el.style && el.style.zIndex === '10001') {
            el.style.zIndex = '';
            el.style.position = '';
        }
    }
}

function killAll() {
    var hit = false;
    for (var i = 0; i < IDS.length; i++) {
        var ov = byId(IDS[i]);
        if (ov) {
            try { ov.remove(); hit = true; } catch (e) {}
        }
    }
    if (hit) resetTargets();
    return hit;
}

function tick() {
    if (!inPlayer()) return;
    // Verhindert den Neuaufbau der Player-Tour bei jedem Render.
    try {
        if (localStorage.getItem(LS_CPT) !== '1') localStorage.setItem(LS_CPT, '1');
    } catch (e) {}
    killAll();
}

function boot() {
    tick();
    // 300 ms: kurz genug, dass ein Overlay nicht sichtbar aufblitzt.
    // Arbeit pro Durchlauf sind drei getElementById-Aufrufe.
    setInterval(tick, 300);
}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', boot);
} else {
    boot();
}
})();
