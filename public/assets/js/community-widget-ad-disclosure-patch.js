/**
 * community-widget-ad-disclosure-patch.js v1.0
 *
 * Erkennt Recommendation-Widgets in der Sidebar und ergaenzt:
 *  - sichtbares "Werbung / Affiliate"-Label oben in der Card
 *    (Pflicht nach EU AI Act Art. 5/50 + UWG § 5a)
 *  - rel="noopener nofollow sponsored" auf dem CTA-Link
 *
 * Kein Eingriff in community-widgets-sidebar.js — laeuft als
 * MutationObserver auf den drei Render-Containern (#cw-wrap,
 * #cw-dash-col, #cw-drawer).
 *
 * Identifikation Recommendation-Card:
 *  → .cw-card mit .cw-cta[target="_blank"] (eindeutig nur dieses Widget)
 *
 * Idempotent — markiert verarbeitete Cards mit data-ad-disc="1".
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

function patchCard(card){
    if(!card || card.dataset.adDisc === '1') return;
    var cta = card.querySelector('.cw-cta[target="_blank"]');
    if(!cta) return;

    // Pflicht-rel-Attribute fuer gesponserte Links setzen
    var existingRel = (cta.getAttribute('rel') || '').toLowerCase();
    var relParts = existingRel.split(/\s+/).filter(Boolean);
    ['noopener','nofollow','sponsored'].forEach(function(r){
        if(relParts.indexOf(r) === -1) relParts.push(r);
    });
    cta.setAttribute('rel', relParts.join(' '));

    // Disclosure-Badge nach dem Header einfuegen
    var header = card.querySelector('.cw-h');
    if(header && !card.querySelector('.cw-ad-disclosure')){
        var badge = document.createElement('div');
        badge.className = 'cw-ad-disclosure';
        badge.textContent = 'Werbung \u00b7 Affiliate';
        badge.title = 'Wir erhalten ggf. eine Provision wenn du ueber diesen Link kaufst.';
        header.parentNode.insertBefore(badge, header.nextSibling);

        // Hinweis unter dem CTA
        var info = document.createElement('div');
        info.className = 'cw-ad-disclosure-info';
        info.textContent = 'Affiliate-Link \u2013 wir erhalten ggf. eine Provision.';
        cta.parentNode.insertBefore(info, cta.nextSibling);
    }

    card.dataset.adDisc = '1';
}

function scanContainer(root){
    if(!root || !root.querySelectorAll) return;
    root.querySelectorAll('.cw-card:not([data-ad-disc="1"])').forEach(patchCard);
}

function observeRoot(root){
    if(!root || root.__adDiscObs) return;
    var obs = new MutationObserver(function(muts){
        muts.forEach(function(m){
            if(m.type === 'childList'){
                m.addedNodes.forEach(function(n){
                    if(n.nodeType !== 1) return;
                    if(n.classList && n.classList.contains('cw-card')) patchCard(n);
                    else scanContainer(n);
                });
            }
        });
    });
    obs.observe(root, {childList: true, subtree: true});
    root.__adDiscObs = true;
    scanContainer(root);
}

function tick(){
    injectCSS();
    ['cw-wrap','cw-dash-col','cw-drawer'].forEach(function(id){
        var el = document.getElementById(id);
        if(el) observeRoot(el);
    });
    // Drawer wird dynamisch erzeugt — MutationObserver auf body als Fallback
    if(!document.body.__adDiscBodyObs){
        var bobs = new MutationObserver(function(){
            ['cw-wrap','cw-dash-col','cw-drawer'].forEach(function(id){
                var el = document.getElementById(id);
                if(el) observeRoot(el);
            });
        });
        bobs.observe(document.body, {childList: true});
        document.body.__adDiscBodyObs = true;
    }
}

if(document.readyState === 'loading'){
    document.addEventListener('DOMContentLoaded', tick);
} else {
    tick();
}
// Re-scan periodisch (kostet praktisch nichts, deckt SPA-Wechsel ab)
setInterval(tick, 2000);
})();
