/**
 * community-widget-ad-disclosure-patch.js v1.3
 *
 * v1.3: MutationObserver auf cw-wrap/cw-dash-col/cw-drawer + RAF-debounced Scan.
 *       Reagiert sofort auf jeden Re-Render (refreshAll, patchEmptyCards, etc.)
 *       statt 1.5s zu warten. Tick-Intervall jetzt 500ms als Fallback.
 *       Behebt sichtbares Flackern des Hinweistexts.
 * v1.2: Flag-freie Idempotenz - Vorhandensein des Badge im DOM pruefen statt Flag.
 * v1.1: Bestseller-Widget Support (.cw-bs-item).
 * v1.0: Recommendation-Widgets via .cw-cta[target="_blank"].
 *
 * Identifikation Affiliate-Card:
 *  → .cw-card mit .cw-cta[target="_blank"]   (Recommendation, Deal, Carousel)
 *  → .cw-card mit .cw-bs-item[target="_blank"] (Bestseller-Liste)
 */
(function(){
'use strict';

var CSS_ID = 'cw-ad-disc-css';
var CONTAINERS = ['cw-wrap','cw-dash-col','cw-drawer'];
var CSS = [
    '.cw-ad-disclosure{display:flex;align-items:center;gap:6px;font-size:9px;font-weight:700;',
    'text-transform:uppercase;letter-spacing:.6px;color:#a16207;background:#fef3c7;',
    'border:1px solid #fde68a;border-radius:6px;padding:4px 7px;margin:0 0 8px;',
    'line-height:1.2;width:fit-content}',
    '.cw-ad-disclosure::before{content:"\u{1F4E2}";font-size:11px}',
    '.cw-ad-disclosure-info{display:block;font-size:10px;color:#94a3b8;font-style:italic;',
    'margin-top:6px;line-height:1.4;font-weight:400}',
    '@media (max-width:480px){.cw-ad-disclosure{font-size:8px;padding:3px 6px}}'
].join('');

function injectCSS(){
    if(document.getElementById(CSS_ID)) return;
    var s = document.createElement('style');
    s.id = CSS_ID;
    s.textContent = CSS;
    document.head.appendChild(s);
}

function setSponsoredRel(link){
    if(!link) return;
    var rel = (link.getAttribute('rel') || '').toLowerCase().split(/\s+/).filter(Boolean);
    ['noopener','nofollow','sponsored'].forEach(function(r){
        if(rel.indexOf(r) === -1) rel.push(r);
    });
    link.setAttribute('rel', rel.join(' '));
}

function patchCard(card){
    if(!card) return;
    var ctas = card.querySelectorAll('.cw-cta[target="_blank"]');
    var bsItems = card.querySelectorAll('.cw-bs-item[target="_blank"]');
    if(!ctas.length && !bsItems.length) return;

    ctas.forEach(setSponsoredRel);
    bsItems.forEach(setSponsoredRel);

    // Badge oben (idempotent: nur einfuegen wenn nicht vorhanden)
    if(!card.querySelector('.cw-ad-disclosure')){
        var header = card.querySelector('.cw-h');
        if(header && header.parentNode){
            var badge = document.createElement('div');
            badge.className = 'cw-ad-disclosure';
            badge.textContent = 'Werbung \u00b7 Affiliate';
            badge.title = 'Wir erhalten ggf. eine Provision wenn du ueber diesen Link kaufst.';
            header.parentNode.insertBefore(badge, header.nextSibling);
        }
    }

    // Hinweistext direkt unter dem einzigen CTA-Button
    if(ctas.length === 1 && !card.querySelector('.cw-ad-disclosure-info')){
        var cta = ctas[0];
        var info = document.createElement('div');
        info.className = 'cw-ad-disclosure-info';
        info.textContent = 'Affiliate-Link \u2013 wir erhalten ggf. eine Provision.';
        if(cta.parentNode) cta.parentNode.insertBefore(info, cta.nextSibling);
    }
}

function scanContainer(root){
    if(!root || !root.querySelectorAll) return;
    root.querySelectorAll('.cw-card').forEach(patchCard);
}

/* ── RAF-debounced Scan ──────────────────────────────────────────
 * Bei jedem Mutation feuert MutationObserver -> scheduleScan().
 * Mehrere Mutations innerhalb eines Frames werden zu EINEM Scan
 * zusammengefasst. patchCard ist idempotent -> kein Endlos-Loop
 * obwohl Badge-Einfuegung selbst eine Mutation triggert.
 */
var scanScheduled = false;
var rafFn = window.requestAnimationFrame || function(cb){ return setTimeout(cb, 16); };
function scheduleScan(){
    if(scanScheduled) return;
    scanScheduled = true;
    rafFn(function(){
        scanScheduled = false;
        runTick();
    });
}

function attachObserver(root){
    if(!root || root.__cwAdObs) return;
    root.__cwAdObs = true;
    try {
        var obs = new MutationObserver(scheduleScan);
        obs.observe(root, {childList: true, subtree: true});
    } catch(e){}
}

function runTick(){
    injectCSS();
    CONTAINERS.forEach(function(id){
        var el = document.getElementById(id);
        if(el){
            scanContainer(el);
            attachObserver(el);
        }
    });
}

if(document.readyState === 'loading'){
    document.addEventListener('DOMContentLoaded', runTick);
} else {
    runTick();
}
// Sicherheitsnetz: alle 500ms pruefen falls Container erst spaeter erstellt wurden
setInterval(runTick, 500);
})();
