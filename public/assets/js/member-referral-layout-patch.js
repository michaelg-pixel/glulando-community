/**
 * member-referral-layout-patch.js v1.1 (18.08.2026)
 *
 * Problem: member-referral-back-btn-patch.js blendet auf /referral die
 * Sidebar aus und setzt .main-content auf width/max-width:100%. Die
 * Referral-Seite bringt anders als /rewards keine eigene Breitenbegrenzung
 * mit — app.css setzt .page-content auf max-width:1200px; margin:0 (bewusst
 * linksbuendig). Ergebnis: Inhalt klebt links und laeuft breit auseinander.
 *
 * v1.1: Selektor zusaetzlich auf #page-content (ID, vgl. layout-shell-patch),
 *       KPI-Kacheln bleiben auch <=480px vertikal (app.css schaltet dort auf
 *       flex-row + 1 Spalte -> in 3 schmalen Spalten unlesbar), Reward- und
 *       Schritt-Grids mit sauberem Mobile-Umbruch.
 *
 * Rein additiv: nur CSS, kein DOM-Umbau, kein MutationObserver (CPU-Freeze!),
 * 500ms-Poll mit Guard, Body-Marker mit gl-Prefix.
 */
(function () {
'use strict';

var BODY_CL = 'gl-refpg';
var CSS_ID  = 'gl-refpg-css';
var B  = 'body.' + BODY_CL + ' ';
var PC = B + '.page-content,' + B + '#page-content';

function isReferral() {
    var p = window.location.pathname || '';
    return p === '/referral' || p.indexOf('/referral/') === 0;
}

function injectCSS() {
    if (document.getElementById(CSS_ID)) return;
    var s = document.createElement('style');
    s.id = CSS_ID;
    s.textContent =
        /* Zentrierte Lesespalte — wirkt mit und ohne Sidebar */
        PC + '{max-width:720px!important;margin-left:auto!important;' +
        'margin-right:auto!important;width:100%!important;' +
        'box-sizing:border-box;padding-bottom:40px}' +

        /* Titel + Intro mittig, Intro-Breite begrenzt */
        B + '.page-title{text-align:center;margin:4px 0 12px}' +
        B + '.page-title+p{text-align:center;max-width:560px;' +
        'margin-left:auto!important;margin-right:auto!important}' +

        /* KPI-Kacheln: 3 gleiche Spalten, mittig, immer vertikal */
        B + '.kpi-grid{grid-template-columns:repeat(3,1fr)!important;' +
        'gap:10px!important;margin-bottom:16px!important}' +
        B + '.kpi-card{flex-direction:column!important;align-items:center!important;' +
        'justify-content:center!important;text-align:center;' +
        'padding:14px 8px!important;gap:4px}' +
        B + '.kpi-label{font-size:12px;line-height:1.3}' +
        B + '.kpi-value{font-size:22px;line-height:1.2}' +

        /* Karten einheitlich */
        B + '.card{border-radius:14px}' +

        /* QR-Bild nie breiter als die Karte */
        B + '#ref-qr-panel img{max-width:100%;height:auto;margin:0 auto}' +

        /* Mobil: Linkfeld + Kopieren-Button gestapelt, volle Breite */
        '@media(max-width:520px){' +
        B + '#ref-link{flex:1 1 100%!important;min-width:100%!important;' +
        'text-align:center}' +
        B + '#ref-copy{width:100%}' +
        B + '.kpi-value{font-size:17px}' +
        B + '.kpi-label{font-size:11px}' +
        B + '.kpi-card{padding:12px 5px!important}' +
        B + '.card-body{padding:16px 14px}' +
        '}' +

        /* Sehr schmal: Reward-/Schritt-Grids auf 2 Spalten statt 160px-Minimum */
        '@media(max-width:400px){' +
        B + '.card-body>div[style*="minmax(160px"]{' +
        'grid-template-columns:1fr 1fr!important}' +
        '}';
    document.head.appendChild(s);
}

function tick() {
    if (isReferral()) {
        injectCSS();
        if (!document.body.classList.contains(BODY_CL)) {
            document.body.classList.add(BODY_CL);
        }
    } else if (document.body.classList.contains(BODY_CL)) {
        document.body.classList.remove(BODY_CL);
    }
}

setInterval(function () {
    try { tick(); } catch (e) {}
}, 500);

try { tick(); } catch (e) {}

})();
