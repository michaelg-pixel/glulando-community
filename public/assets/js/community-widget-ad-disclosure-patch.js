/**
 * community-widget-ad-disclosure-patch.js v1.2
 *
 * v1.2: Flag-freie Idempotenz - Patch prueft Vorhandensein des Badge im DOM
 *       statt eines dataset-Flags. Verhindert dass Badge/Hinweis dauerhaft weg
 *       sind nachdem ein anderer Patch den Card-Inhalt re-rendert (refreshAll,
 *       patchEmptyCards usw.). Tick-Intervall 1.5s statt 2s.
 * v1.1: + Erkennung fuer Bestseller-Widget (.cw-bs-item) - mehrere Affiliate-Items
 *       pro Card, alle bekommen rel="sponsored". Disclosure-Badge einmal pro Card.
 * v1.0: Recommendation-Widgets via .cw-cta[target="_blank"] erkennen.
 *
 * Identifikation Affiliate-Card:
 *  → .cw-card mit .cw-cta[target="_blank"] (Recommendation, Deal, Carousel)
 *  → .cw-card mit .cw-bs-item[target="_blank"] (Bestseller-Liste)
 */
(function(){
'use strict';

var CSS_ID = 'cw-ad-disc-css';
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
    var existingRel = (link.getAttribute('rel') || '').toLowerCase();
    var relParts = existingRel.split(/\s+/).filter(Boolean);
    ['noopener','nofollow','sponsored'].forEach(function(r){
        if(relParts.indexOf(r) === -1) relParts.push(r);
    });
    link.setAttribute('rel', relParts.join(' '));
}

function patchCard(card){
    if(!card) return;

    // Affiliate-Links sammeln
    var ctas = card.querySelectorAll('.cw-cta[target="_blank"]');
    var bsItems = card.querySelectorAll('.cw-bs-item[target="_blank"]');
    if(!ctas.length && !bsItems.length) return;

    // rel-Attribute immer setzen (idempotent)
    ctas.forEach(setSponsoredRel);
    bsItems.forEach(setSponsoredRel);

    // Badge nur einfuegen wenn nicht vorhanden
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

    // Hinweistext unter CTA nur bei single .cw-cta (nicht bei Bestseller-Liste)
    // und nur wenn noch nicht vorhanden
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

function tick(){
    injectCSS();
    ['cw-wrap','cw-dash-col','cw-drawer'].forEach(function(id){
        var el = document.getElementById(id);
        if(el) scanContainer(el);
    });
}

if(document.readyState === 'loading'){
    document.addEventListener('DOMContentLoaded', tick);
} else {
    tick();
}
// Periodisch alle Cards neu pruefen - deckt jeden Re-Render ab
setInterval(tick, 1500);
})();
