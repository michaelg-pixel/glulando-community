/**
 * member-referral-layout-patch.js v1.0 (18.08.2026)
 *
 * Problem: member-referral-back-btn-patch.js blendet auf /referral die
 * Sidebar aus und setzt .main-content auf width/max-width:100%. Anders als
 * /rewards (dort max-width:680px direkt in der Page) bringt die Referral-
 * Seite keine eigene Breitenbegrenzung mit — der Inhalt klebt dadurch links
 * und laeuft auf Desktop ueber die volle Fensterbreite auseinander.
 *
 * Dieser Patch zentriert den Seiteninhalt (max-width 720px), vereinheitlicht
 * die KPI-Kacheln und macht die Link-Zeile auf schmalen Screens stapelbar.
 * Rein additiv: nur CSS, kein DOM-Umbau, kein MutationObserver (CPU-Freeze!),
 * 500ms-Poll mit Guard, Body-Marker mit gl-Prefix.
 */
(function () {
'use strict';

var BODY_CL = 'gl-refpg';
var CSS_ID  = 'gl-refpg-css';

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
        'body.' + BODY_CL + ' .page-content{max-width:720px!important;' +
        'margin-left:auto!important;margin-right:auto!important;' +
        'width:100%!important;box-sizing:border-box;padding-bottom:40px}' +

        /* Titel + Intro mittig, Intro-Breite begrenzt (inline max-width bleibt) */
        'body.' + BODY_CL + ' .page-content>h1.page-title{text-align:center;' +
        'margin:4px 0 10px}' +
        'body.' + BODY_CL + ' .page-content>h1.page-title+p{text-align:center;' +
        'margin-left:auto!important;margin-right:auto!important}' +

        /* KPI-Kacheln: immer 3 gleiche Spalten, mittig, kompakt */
        'body.' + BODY_CL + ' .kpi-grid{grid-template-columns:repeat(3,1fr)!important;' +
        'gap:10px!important}' +
        'body.' + BODY_CL + ' .kpi-card{text-align:center;padding:14px 8px}' +
        'body.' + BODY_CL + ' .kpi-label{font-size:12px}' +
        'body.' + BODY_CL + ' .kpi-value{font-size:22px;line-height:1.2}' +

        /* Karten-Abstaende vereinheitlichen */
        'body.' + BODY_CL + ' .card{border-radius:14px}' +

        /* QR-Bild nie breiter als die Karte */
        'body.' + BODY_CL + ' #ref-qr-panel img{max-width:100%;height:auto}' +

        /* Mobil: Linkfeld + Kopieren-Button gestapelt, volle Breite */
        '@media(max-width:520px){' +
        'body.' + BODY_CL + ' #ref-link{flex:1 1 100%!important;min-width:100%!important;' +
        'text-align:center}' +
        'body.' + BODY_CL + ' #ref-copy{width:100%}' +
        'body.' + BODY_CL + ' .kpi-value{font-size:18px}' +
        'body.' + BODY_CL + ' .kpi-label{font-size:11px}' +
        'body.' + BODY_CL + ' .kpi-card{padding:12px 6px}' +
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
