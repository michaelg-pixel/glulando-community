/**
 * member-perks-vault-overlap-fix.js v1.0
 * Fix 1: ::after 🎁 Badge überlappt mit Nachbarelement links → verschiebe nach rechts oben
 * Fix 2: Nach Refresh verschwindet die Geschenkebox → Badge früher setzen via eigenem Fetch
 */
(function(){
'use strict';
if(typeof API==='undefined') return;

/* ── Fix 1: Badge-Position überschreiben ─────────────────────────── */
var CSS_ID = 'm-pv-overlap-css';
if(!document.getElementById(CSS_ID)){
    var s = document.createElement('style');
    s.id = CSS_ID;
    /* Überschreibt die left:-6px aus member-perks-vault.js → right:-6px damit
       kein Overlap mit dem Nachbarelement links vom Chip entsteht */
    s.textContent = [
        '#m-rew-chip[data-vault="1"]::after{',
        '  top:-6px !important;',
        '  left:auto !important;',
        '  right:-6px !important;',
        '}',
        /* Chip braucht position:relative damit ::after korrekt liegt */
        '#m-rew-chip{position:fixed !important}',
    ].join('');
    document.head.appendChild(s);
}

/* ── Fix 2: Frühzeitiger Badge-Set nach Refresh ──────────────────── */
function isMember(){
    return typeof State!=='undefined' && State.user && State.user.role==='member';
}

var applied = false;

async function checkVaultItems(){
    if(applied) return;
    try{
        var d = await API.get('/gamification/perks');
        var perks = (d && d.perks) || [];

        /* hasAnyVaultItem-Logik aus member-perks-vault.js erweitert:
           Alle einlösbaren Typen + event_vip + space_premium */
        var VAULT_TYPES = [
            'coaching_discount','multiplier','referral_boost',
            'super_like_voucher','post_boost_voucher','coach_dm_voucher',
            'event_vip','space_premium'
        ];
        var hasItem = perks.some(function(p){
            return VAULT_TYPES.indexOf(p.perk_type) !== -1;
        });

        /* AI-Credits prüfen */
        if(!hasItem){
            try{
                var ai = await API.get('/ai/premium-status');
                if(ai && ai.credits > 0) hasItem = true;
            } catch(e){}
        }
        /* PDFs prüfen */
        if(!hasItem){
            try{
                var pf = await API.get('/pdf-resources/my');
                if(pf && pf.pdfs && pf.pdfs.length) hasItem = true;
            } catch(e){}
        }

        var chip = document.getElementById('m-rew-chip');
        if(!chip) return;
        if(hasItem){
            chip.setAttribute('data-vault','1');
            applied = true;
        } else {
            chip.removeAttribute('data-vault');
            applied = true;
        }
    } catch(e){}
}

/* Warten bis Chip im DOM und Member eingeloggt */
var bootInt = setInterval(function(){
    if(typeof State==='undefined' || !State.user) return;
    if(!isMember()){ clearInterval(bootInt); return; }
    if(!document.getElementById('m-rew-chip')) return;
    clearInterval(bootInt);
    checkVaultItems();
}, 400);

/* Fallback: Nach 5s nochmal prüfen falls Chip später injiziert wird */
setTimeout(function(){
    if(!applied && isMember()) checkVaultItems();
}, 5000);

})();
