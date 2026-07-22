/**
 * member-avatar-points-badge.js v1.0 (22.07.2026)
 *
 * Bug 2: Ab 100 Punkten soll ein Punkte-Abzeichen NEBEN dem Avatarfoto
 *        erscheinen — sowohl im Feed (bei jedem Post-Avatar) als auch beim
 *        eigenen Avatar (Header/Profil).
 *
 * Umsetzung:
 *  - Feed: Autoren-IDs aus [data-author-id] sammeln, Punktestaende gebatcht
 *    ueber GET /gamification/points-badges?uids=... holen (nur >=100 P kommen
 *    zurueck). Badge wird an den .wfc-av / .wa-avatar / .cf-av Container gehaengt.
 *  - Eigener Avatar (Header/Profil): eigener Punktestand aus dem Reward-Chip
 *    (#m-rew-bal) oder /gamification/balance. Badge an bekannte Selfavatar-
 *    Container.
 *
 * Tiers (vom Backend geliefert): bronze (100–499), silver (500–999), gold (1000+).
 * Fail-silent, mobil-optimiert, kein Eingriff in Hauptdateien.
 */
(function(){
'use strict';
if(typeof API==='undefined') return;

var MIN = 100;
var badgeCache = {};           // uid -> {points,tier} | false (unter 100 / unbekannt)
var pending = new Set();
var fetchTimer = null;
var selfDone = false;

function injectCSS(){
    if(document.getElementById('m-apb-css')) return;
    var s=document.createElement('style'); s.id='m-apb-css';
    s.textContent=[
        // Avatar-Container muss relativ sein, damit das Badge absolut sitzt
        '.m-apb-host{position:relative}',
        '.m-apb{position:absolute;bottom:-3px;right:-3px;z-index:4;',
        'min-width:16px;height:16px;padding:0 4px;border-radius:9px;',
        'display:inline-flex;align-items:center;justify-content:center;gap:2px;',
        'font-size:9.5px;font-weight:800;line-height:1;color:#fff;',
        'border:1.5px solid #fff;box-shadow:0 1px 3px rgba(0,0,0,.25);',
        'white-space:nowrap;pointer-events:none}',
        '.m-apb-bronze{background:linear-gradient(135deg,#CD7F32,#E8A15C)}',
        '.m-apb-silver{background:linear-gradient(135deg,#8E9BAE,#C4CDD9);color:#31404f}',
        '.m-apb-gold{background:linear-gradient(135deg,#FFD700,#FF9E00);color:#5a3a00}',
        '.m-apb .m-apb-ic{font-size:9px}',
        // Etwas groesser wenn am eigenen (grossen) Profil-Avatar
        '.m-apb-lg{bottom:0;right:0;min-width:20px;height:20px;font-size:11px;padding:0 6px;border-radius:11px}',
        '@media(max-width:480px){.m-apb{font-size:9px;height:15px;min-width:15px}}'
    ].join('');
    document.head.appendChild(s);
}

function tierIcon(tier){
    if(tier==='gold')   return '\u{1F451}'; // Krone
    if(tier==='silver') return '\u{1F948}'; // Silbermedaille
    return '\u{2B50}';                       // Stern (bronze)
}

function fmtPts(n){
    n=parseInt(n,10)||0;
    if(n>=1000) return (n/1000).toFixed(n%1000===0?0:1).replace('.0','')+'k';
    return String(n);
}

// Badge in einen Avatar-Container einsetzen (idempotent)
function placeBadge(host, info, large){
    if(!host || !info) return;
    if(host.querySelector(':scope > .m-apb')) return;
    host.classList.add('m-apb-host');
    var b=document.createElement('span');
    b.className='m-apb m-apb-'+(info.tier||'bronze')+(large?' m-apb-lg':'');
    b.title=info.points+' Punkte';
    b.innerHTML='<span class="m-apb-ic">'+tierIcon(info.tier)+'</span>'+fmtPts(info.points);
    host.appendChild(b);
}

// Avatar-Container innerhalb einer Post-Card finden
function avatarHost(card){
    return card.querySelector('.wfc-av') ||
           card.querySelector('.wa-avatar') ||
           card.querySelector('.cf-av') ||
           card.querySelector('.wa-bubble-av') ||
           card.querySelector('.post-avatar');
}

function scheduleFetch(){
    if(fetchTimer) return;
    fetchTimer=setTimeout(function(){
        fetchTimer=null;
        var ids=[];
        pending.forEach(function(id){ if(!(id in badgeCache)) ids.push(id); });
        pending.clear();
        if(!ids.length){ applyKnown(); return; }
        while(ids.length){
            var chunk=ids.splice(0,60);
            doFetch(chunk);
        }
    },300);
}

async function doFetch(ids){
    try{
        var res=await API.get('/gamification/points-badges?uids='+ids.join(','));
        var badges=(res&&res.badges)||{};
        ids.forEach(function(id){
            var info=badges[String(id)];
            badgeCache[id]=(info&&info.points>=MIN)?info:false;
        });
    }catch(e){
        ids.forEach(function(id){ badgeCache[id]=false; });
    }
    applyKnown();
}

// Bekannte Badges auf alle noch nicht markierten Feed-Avatare anwenden
function applyKnown(){
    document.querySelectorAll('[data-author-id]:not([data-apb-done])').forEach(function(card){
        var uid=parseInt(card.getAttribute('data-author-id'),10);
        if(!uid) return;
        if(!(uid in badgeCache)){ pending.add(uid); return; }
        card.setAttribute('data-apb-done','1');
        var info=badgeCache[uid];
        if(!info) return; // unter 100 P -> kein Badge
        var host=avatarHost(card);
        if(host) placeBadge(host, info, false);
    });
    if(pending.size) scheduleFetch();
}

function scanFeed(){
    var cards=document.querySelectorAll('[data-author-id]:not([data-apb-scan])');
    cards.forEach(function(c){
        c.setAttribute('data-apb-scan','1');
        var uid=parseInt(c.getAttribute('data-author-id'),10);
        if(uid) pending.add(uid);
    });
    if(pending.size) scheduleFetch();
    applyKnown();
}

// ── Eigener Avatar (Header/Profil) ──
function readSelfPoints(){
    // 1) aus Reward-Chip im Header
    var bal=document.getElementById('m-rew-bal');
    if(bal){
        var raw=(bal.getAttribute('title')||bal.textContent||'').replace(/[^\d]/g,'');
        var n=parseInt(raw,10);
        if(!isNaN(n)) return Promise.resolve(n);
    }
    // 2) Fallback: API
    return API.get('/gamification/balance').then(function(r){
        return (r&&typeof r.points==='number')?r.points:null;
    }).catch(function(){ return null; });
}

function selfHosts(){
    // Bekannte Container fuer den eigenen Avatar (Header + Profilseite)
    var sels=[
        '.wa-rail-avatar','.wa-me-avatar','#m-profile-avatar',
        '.member-profile-avatar','.mp-avatar','.profile-avatar-lg',
        '[data-self-avatar]'
    ];
    var out=[];
    sels.forEach(function(s){
        document.querySelectorAll(s).forEach(function(el){ out.push(el); });
    });
    return out;
}

async function applySelf(){
    var hosts=selfHosts();
    if(!hosts.length) return;
    // Wenn alle schon ein Badge haben -> fertig
    var need=hosts.filter(function(h){ return !h.querySelector(':scope > .m-apb'); });
    if(!need.length){ selfDone=true; return; }

    var pts=await readSelfPoints();
    if(pts==null || pts<MIN) return; // kein Badge unter 100
    var tier = pts>=1000?'gold':(pts>=500?'silver':'bronze');
    var info={points:pts,tier:tier};
    need.forEach(function(h){
        var large = h.classList.contains('mp-avatar') ||
                    h.classList.contains('profile-avatar-lg') ||
                    h.classList.contains('member-profile-avatar');
        placeBadge(h, info, large);
    });
    selfDone=true;
}

function isMember(){
    return typeof State!=='undefined' && State.user &&
        (State.user.role==='member' || State.user.role==='free');
}

function tick(){
    if(!isMember()) return;
    scanFeed();
    applySelf();
}

function boot(){
    injectCSS();
    tick();
    setInterval(tick, 1600);
    // Nach Punkte-Aenderung eigenen Badge neu bewerten
    window.addEventListener('gulu:points-changed', function(){
        selfDone=false;
        setTimeout(function(){
            selfHosts().forEach(function(h){
                var old=h.querySelector(':scope > .m-apb');
                if(old) old.remove();
            });
            applySelf();
        }, 600);
    });
}

var bi=setInterval(function(){
    if(typeof State!=='undefined' && State.user){
        clearInterval(bi);
        boot();
    }
},400);
setTimeout(function(){ clearInterval(bi); }, 30000);

window.__glAvatarBadgeLoaded='1.0';
})();
