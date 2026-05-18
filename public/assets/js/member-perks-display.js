/**
 * member-perks-display.js v1.1
 * v1.1: + window.RefreshPerksOnDom = applyToDom (Race-Fix beim First-Login).
 *       Erlaubt es community-avatar-userid-patch.js, Perks-Display direkt
 *       nach dem data-user-id-Mapping zu triggern, statt auf den naechsten
 *       1.2s-Interval-Tick zu warten. Vorher: Badges erschienen erst nach
 *       Page-Refresh.
 * v1.0: Rendert eingeloeste Perks (Badge, Avatar-Frame) im UI.
 * - Eigene Perks: holt /gamification/perks bei Login + nach Redemption
 * - Fremde Perks: holt /gamification/perks/public on-demand fuer Feed-User
 * - DOM-Observer fuegt Badge/Frame an Avatars + Username hinzu (idempotent)
 *
 * BADGE-Designs (perk_value = reward_reference_id):
 *   1 = Top-Contributor (gold)
 *   2 = Streak-King (orange)
 *
 * FRAME-Designs:
 *   1 = Gold (#FFD700)
 *   2 = Blue (#4F8EF7)
 */
(function(){
'use strict';
if(typeof API==='undefined') return;

var BADGE_STYLES = {
    '1': { emoji: '\u{1F3C6}', label: 'Top-Contributor', bg: 'linear-gradient(135deg,#FFD700,#FFA500)' },
    '2': { emoji: '\u{1F525}', label: 'Streak-King',     bg: 'linear-gradient(135deg,#FF6B35,#F7931E)' }
};
var FRAME_STYLES = {
    '1': { color: '#FFD700', shadow: 'rgba(255,215,0,.6)', name: 'Gold' },
    '2': { color: '#4F8EF7', shadow: 'rgba(79,142,247,.6)', name: 'Blue' }
};

var myPerks = { badges: [], frame: null };
var publicCache = {}; // userId → {badges, frame}
var lastFetch = 0;
var booted = false;

function getMyId(){
    return (typeof State!=='undefined' && State.user) ? parseInt(State.user.id||0,10) : 0;
}
function isMember(){
    return typeof State!=='undefined' && State.user && State.user.role==='member';
}

function injectCSS(){
    if(document.getElementById('m-perks-css')) return;
    var s = document.createElement('style');
    s.id = 'm-perks-css';
    s.textContent = [
        // Badge inline neben Username
        '.m-perk-badge{display:inline-flex;align-items:center;gap:3px;padding:2px 7px;border-radius:10px;',
        'font-size:11px;font-weight:700;color:#fff;margin-left:6px;line-height:1.2;vertical-align:middle;',
        'box-shadow:0 1px 3px rgba(0,0,0,.15);user-select:none;white-space:nowrap}',
        '.m-perk-badge .m-perk-emoji{font-size:11px}',
        // Avatar-Frame als Wrapper-Outline
        '.m-perk-frame{position:relative;display:inline-block;border-radius:50%;padding:2px;',
        'box-sizing:content-box;transition:box-shadow .2s ease}',
        '.m-perk-frame.frame-gold{background:linear-gradient(135deg,#FFD700,#FFA500);',
        'box-shadow:0 0 8px rgba(255,215,0,.5)}',
        '.m-perk-frame.frame-blue{background:linear-gradient(135deg,#4F8EF7,#22d3ee);',
        'box-shadow:0 0 8px rgba(79,142,247,.5)}',
        // Mobile: Badge etwas kompakter
        '@media(max-width:600px){.m-perk-badge{font-size:10px;padding:1px 5px}}',
    ].join('');
    document.head.appendChild(s);
}

function renderBadgeHtml(badgeValue){
    var st = BADGE_STYLES[String(badgeValue)] || BADGE_STYLES['1'];
    return '<span class="m-perk-badge" style="background:' + st.bg + '" title="' + st.label + '">' +
           '<span class="m-perk-emoji">' + st.emoji + '</span>' + st.label + '</span>';
}

function frameClassFor(value){
    var key = String(value);
    if(key === '1') return 'frame-gold';
    if(key === '2') return 'frame-blue';
    return '';
}

// ─── Fetch eigene Perks ─────────────────────────────────────
async function fetchMyPerks(){
    try{
        var data = await API.get('/gamification/perks');
        var perks = (data && data.perks) || [];
        myPerks = { badges: [], frame: null };
        perks.forEach(function(p){
            if(p.perk_type === 'badge') myPerks.badges.push(p.perk_value || '1');
            if(p.perk_type === 'avatar_frame') myPerks.frame = p.perk_value || '1';
        });
        var myId = getMyId();
        if(myId) publicCache[myId] = myPerks;
    } catch(e){ /* silent */ }
}

// ─── Fetch fremde Perks (Batch) ─────────────────────────────
async function fetchPublicPerks(userIds){
    var fresh = userIds.filter(function(id){ return !(id in publicCache); });
    if(!fresh.length) return;
    // Cache-Slot reservieren um Doppel-Calls zu verhindern
    fresh.forEach(function(id){ publicCache[id] = { badges: [], frame: null, _pending: true }; });
    try{
        var data = await API.get('/gamification/perks/public?user_ids=' + fresh.join(','));
        var perks = (data && data.perks) || [];
        // Reset
        fresh.forEach(function(id){ publicCache[id] = { badges: [], frame: null }; });
        perks.forEach(function(p){
            var uid = parseInt(p.user_id,10);
            if(!publicCache[uid]) publicCache[uid] = { badges: [], frame: null };
            if(p.perk_type === 'badge') publicCache[uid].badges.push(p.perk_value || '1');
            if(p.perk_type === 'avatar_frame') publicCache[uid].frame = p.perk_value || '1';
        });
    } catch(e){
        fresh.forEach(function(id){ publicCache[id] = { badges: [], frame: null }; });
    }
}

// ─── DOM-Observer: an Avatars + Usernamen anwenden ──────────
function applyToDom(){
    // 1. Sammeln aller User-IDs im DOM die Perks haben koennten
    var nodes = document.querySelectorAll('[data-user-id]:not([data-perk-applied])');
    if(!nodes.length) return;
    var pendingIds = [];
    nodes.forEach(function(n){
        var uid = parseInt(n.getAttribute('data-user-id'),10);
        if(!uid || uid >= 900000) return; // Fake-Members ueberspringen
        if(!(uid in publicCache)) pendingIds.push(uid);
    });
    if(pendingIds.length){
        // Dedupliziert + max 30 pro Call
        var unique = pendingIds.filter(function(v,i,a){ return a.indexOf(v)===i; }).slice(0,30);
        fetchPublicPerks(unique).then(function(){ applyToDomNow(nodes); });
    } else {
        applyToDomNow(nodes);
    }
}

function applyToDomNow(nodes){
    nodes.forEach(function(n){
        var uid = parseInt(n.getAttribute('data-user-id'),10);
        if(!uid) return;
        var perks = publicCache[uid];
        if(!perks || perks._pending) return;
        n.setAttribute('data-perk-applied','1');

        // Badge: nur an Username-Knoten (data-perk-slot="username") oder erkennbarem Class-Pattern
        if(perks.badges && perks.badges.length){
            var nameEl = n.querySelector('[data-perk-slot="username"]') ||
                         n.querySelector('.wa-msg-name, .wa-it-name, .post-author, .author-name');
            if(nameEl && !nameEl.querySelector('.m-perk-badge')){
                // Nur erstes Badge inline (kompakt halten)
                nameEl.insertAdjacentHTML('beforeend', renderBadgeHtml(perks.badges[0]));
            }
        }

        // Frame: an Avatar-Image
        if(perks.frame){
            var img = n.querySelector('img.wa-it-av-img, img.avatar, img.wa-msg-av, .wa-it-av img, [data-perk-slot="avatar"] img');
            if(img && !img.parentElement.classList.contains('m-perk-frame')){
                var fc = frameClassFor(perks.frame);
                if(fc){
                    var wrap = document.createElement('span');
                    wrap.className = 'm-perk-frame ' + fc;
                    img.parentNode.insertBefore(wrap, img);
                    wrap.appendChild(img);
                }
            }
        }
    });
}

// ─── Re-fetch nach Redemption (Toast oder Polling triggern) ─
function refreshAfterRedemption(){
    var now = Date.now();
    if(now - lastFetch < 3000) return;
    lastFetch = now;
    fetchMyPerks().then(function(){
        // Re-apply auf eigenes Avatar
        document.querySelectorAll('[data-user-id="' + getMyId() + '"][data-perk-applied]').forEach(function(n){
            n.removeAttribute('data-perk-applied');
        });
        applyToDom();
    });
}

// ─── Init ──────────────────────────────────────────────────
async function init(){
    if(booted) return;
    if(!isMember()) return;
    booted = true;
    injectCSS();
    await fetchMyPerks();

    // DOM-Scan alle 1.2s (haelt Schritt mit SPA re-renders)
    setInterval(applyToDom, 1200);

    // Re-fetch bei Tab-Focus
    document.addEventListener('visibilitychange', function(){
        if(!document.hidden) refreshAfterRedemption();
    });

    // Hook in API.post fuer redeem-Response → automatisch refreshen
    if(typeof window.API !== 'undefined' && window.API.post){
        var origPost = window.API.post;
        window.API.post = function(){
            var args = arguments;
            var p = origPost.apply(this, args);
            try{
                var url = String(args[0]||'');
                if(url.indexOf('/gamification/redeem') !== -1){
                    Promise.resolve(p).then(function(){ setTimeout(refreshAfterRedemption, 400); });
                }
            } catch(e){}
            return p;
        };
    }
}

var bootInt = setInterval(function(){
    if(typeof State!=='undefined' && State.user){
        clearInterval(bootInt);
        init();
    }
}, 500);

// Globale Trigger-Funktionen fuer andere Patches
window.RefreshMyPerks = refreshAfterRedemption;
// v1.1: Direkter DOM-Trigger ohne Re-Fetch (genutzt von community-avatar-userid-patch.js
// nach Mapping data-author-id → data-user-id, damit Badges sofort beim First-Login
// erscheinen statt erst beim naechsten 1.2s-Interval-Tick)
window.RefreshPerksOnDom = applyToDom;

})();
