/**
 * member-perks-active.js v1.4
 * v1.4: Race-Condition-Fix beim ersten /dashboard-Mount.
 *       WaContent.open() ueberschreibt #wa-ct.innerHTML komplett → entfernt die Pills.
 *       Loesung: Hook in WaContent.open + Initial-Retries beim init.
 *       Exposed window._renderActivePerks() fuer externe Trigger.
 * v1.3: Selector um .wfc-actions erweitert (member-wa-feed-cards-patch v6.2 Layout).
 *       Das ist der tatsaechlich aktive Card-Renderer im Lite-Feed.
 * v1.2: Selector erweitert um Card-Feed (.cf-card-actions)
 * v1.1: Selector-Fix WA-Feed (.wa-reactions) + Voucher-Fallback aus /perks
 * v1.0: Sichtbar machen aktiver Boost-Perks + Super-Like-Aktion.
 */
(function(){
'use strict';
if(typeof API==='undefined') return;

var activePerks = { multiplier: null, referral_boost: null };
var superLikeCount = 0;
var lastFetch = 0;
var booted = false;
var statusBar = null;
var waOpenHooked = false;

function isMember(){
    return typeof State!=='undefined' && State.user && State.user.role==='member';
}

function injectCSS(){
    if(document.getElementById('m-pa-css')) return;
    var s = document.createElement('style');
    s.id = 'm-pa-css';
    s.textContent = [
        '.m-pa-bar{display:flex;flex-wrap:wrap;gap:6px;padding:8px 12px;align-items:center;background:transparent}',
        '.m-pa-pill{display:inline-flex;align-items:center;gap:6px;padding:5px 11px;border-radius:14px;',
        'font-size:12px;font-weight:700;color:#fff;line-height:1.2;box-shadow:0 2px 6px rgba(0,0,0,.12)}',
        '.m-pa-pill-mult{background:linear-gradient(135deg,#7C3AED,#EC4899)}',
        '.m-pa-pill-ref{background:linear-gradient(135deg,#10B981,#06B6D4)}',
        '.m-pa-pill .m-pa-ico{font-size:13px}',
        '.m-pa-pill .m-pa-time{opacity:.85;font-weight:500;font-size:11px}',
        '.wfc-actions .m-pa-super,.cf-card-actions .m-pa-super{',
        'flex:0 0 auto !important;display:inline-flex;align-items:center;gap:5px;',
        'padding:6px 12px;margin:4px 0 4px 6px;background:linear-gradient(135deg,#FFD700,#FF6B35) !important;',
        'color:#fff !important;border:none;border-radius:14px;font-size:12px;font-weight:700;',
        'font-family:inherit;cursor:pointer;line-height:1;box-shadow:0 2px 6px rgba(255,107,53,.4);',
        'transition:transform .15s ease}',
        '.wfc-actions .m-pa-super:hover,.cf-card-actions .m-pa-super:hover{transform:translateY(-1px);color:#fff !important}',
        '.wfc-actions .m-pa-super:active,.cf-card-actions .m-pa-super:active{transform:scale(.95)}',
        '.wa-reactions .m-pa-super,.wa-msg-actions .m-pa-super,.post-actions .m-pa-super{',
        'display:inline-flex;align-items:center;gap:4px;padding:4px 9px;',
        'background:linear-gradient(135deg,#FFD700,#FF6B35);color:#fff;border:none;',
        'border-radius:14px;font-size:11px;font-weight:700;cursor:pointer;line-height:1;',
        'box-shadow:0 2px 6px rgba(255,107,53,.4);font-family:inherit;transition:transform .15s ease}',
        '.wa-reactions .m-pa-super:hover{transform:translateY(-1px)}',
        '.m-pa-super .m-pa-ico{animation:m-pa-twinkle 2s ease-in-out infinite}',
        '@keyframes m-pa-twinkle{0%,100%{transform:rotate(0)}25%{transform:rotate(15deg)}75%{transform:rotate(-15deg)}}',
    ].join('');
    document.head.appendChild(s);
}

function daysLeft(expiresAt){
    if(!expiresAt) return null;
    var ms = new Date(expiresAt).getTime() - Date.now();
    if(ms <= 0) return 0;
    return Math.max(1, Math.ceil(ms / (24 * 3600 * 1000)));
}

async function refreshPerks(force){
    var now = Date.now();
    if(!force && now - lastFetch < 60000) return;
    lastFetch = now;
    try{
        var data = await API.get('/gamification/perks');
        var perks = (data && data.perks) || [];
        activePerks = { multiplier: null, referral_boost: null };
        perks.forEach(function(p){
            if(p.perk_type === 'multiplier' && !activePerks.multiplier){
                activePerks.multiplier = { expires_at: p.expires_at };
            }
            if(p.perk_type === 'referral_boost' && !activePerks.referral_boost){
                activePerks.referral_boost = { expires_at: p.expires_at };
            }
        });
        var sl = perks.filter(function(p){ return p.perk_type === 'super_like_voucher'; }).length;
        superLikeCount = sl;
        renderStatus();
    } catch(e){}

    try{
        var sd = await API.get('/me/super-like-status');
        if(sd && typeof sd.available_vouchers === 'number') superLikeCount = sd.available_vouchers;
    } catch(e){}
}

function renderStatus(){
    if(statusBar) statusBar.remove();
    statusBar = null;

    var items = [];
    if(activePerks.multiplier){
        var d = daysLeft(activePerks.multiplier.expires_at);
        items.push({ cls:'m-pa-pill-mult', ico:'\u{1F680}', txt:'2x Punkte aktiv',
            time: d ? ('noch '+d+' Tag'+(d===1?'':'e')) : '' });
    }
    if(activePerks.referral_boost){
        var dr = daysLeft(activePerks.referral_boost.expires_at);
        items.push({ cls:'m-pa-pill-ref', ico:'\u{1F465}', txt:'2x Referral-Punkte',
            time: dr ? ('noch '+dr+' Tag'+(dr===1?'':'e')) : '' });
    }
    if(!items.length) return;

    var slot = document.getElementById('wa-ct') ||
               document.querySelector('.wa-feed-top') ||
               document.querySelector('[data-feed-top]') ||
               document.querySelector('.cf-body') ||
               document.querySelector('.wfc-scroll');
    if(!slot) return;
    statusBar = document.createElement('div');
    statusBar.className = 'm-pa-bar';
    statusBar.id = 'm-pa-bar';
    items.forEach(function(it){
        var p = document.createElement('span');
        p.className = 'm-pa-pill ' + it.cls;
        p.innerHTML = '<span class="m-pa-ico">' + it.ico + '</span>' + it.txt +
                      (it.time ? ('<span class="m-pa-time"> \u2022 ' + it.time + '</span>') : '');
        statusBar.appendChild(p);
    });
    slot.insertBefore(statusBar, slot.firstChild);
}

function injectSuperLikeButtons(){
    if(superLikeCount <= 0) return;
    var posts = document.querySelectorAll('[data-post-id]:not([data-super-checked])');
    posts.forEach(function(p){
        p.setAttribute('data-super-checked','1');
        var slot = p.querySelector('.wfc-actions') ||
                   p.querySelector('.cf-card-actions') ||
                   p.querySelector('.wa-reactions') ||
                   p.querySelector('[data-post-actions]') ||
                   p.querySelector('.post-actions') ||
                   p.querySelector('.wa-msg-actions');
        if(!slot) return;
        if(slot.querySelector('.m-pa-super')) return;
        var btn = document.createElement('button');
        btn.className = 'm-pa-super';
        btn.type = 'button';
        btn.title = 'Super-Reaktion (verbraucht 1 Voucher)';
        btn.innerHTML = '<span class="m-pa-ico">\u{2728}</span>Super';
        btn.addEventListener('click', async function(e){
            e.stopPropagation();
            if(!confirm('Super-Reaktion auf diesen Post anwenden? Verbraucht 1 Voucher.')) return;
            var postId = parseInt(p.getAttribute('data-post-id'),10);
            if(!postId) return;
            btn.disabled = true;
            try{
                var res = await API.post('/posts/' + postId + '/super-like');
                if(res){
                    if(typeof Toast !== 'undefined') Toast.success(res.message || 'Super-Reaktion! \u{2728}');
                    superLikeCount = Math.max(0, superLikeCount - 1);
                    btn.remove();
                    if(superLikeCount === 0){
                        document.querySelectorAll('.m-pa-super').forEach(function(b){ b.remove(); });
                    }
                }
            } catch(err){
                if(typeof Toast !== 'undefined') Toast.error('Fehler');
                btn.disabled = false;
            }
        });
        slot.appendChild(btn);
    });
}

// v1.4: Hook in WaContent.open — re-render Pills nach Slot-Wechsel
function hookWaContent(){
    if(waOpenHooked) return;
    if(typeof window.WaContent === 'undefined' || !window.WaContent.open) return;
    waOpenHooked = true;
    var origOpen = window.WaContent.open;
    window.WaContent.open = function(){
        var r = origOpen.apply(this, arguments);
        setTimeout(function(){ renderStatus(); injectSuperLikeButtons(); }, 80);
        setTimeout(function(){ renderStatus(); injectSuperLikeButtons(); }, 400);
        return r;
    };
}

function init(){
    if(booted) return;
    if(!isMember()) return;
    booted = true;
    injectCSS();
    refreshPerks(true);

    setInterval(function(){
        renderStatus();
        injectSuperLikeButtons();
    }, 1500);

    // v1.4: Initial-Retries beim Dashboard-Mount (Race-Condition mit WaContent.open)
    [300, 700, 1200, 2000].forEach(function(t){
        setTimeout(function(){ renderStatus(); injectSuperLikeButtons(); }, t);
    });

    // v1.4: WaContent-Hook installieren (mit Retry falls WaContent noch nicht da)
    hookWaContent();
    if(!waOpenHooked){
        var hookIv = setInterval(function(){
            hookWaContent();
            if(waOpenHooked) clearInterval(hookIv);
        }, 200);
        setTimeout(function(){ clearInterval(hookIv); }, 10000);
    }

    if(typeof window.API !== 'undefined' && window.API.post){
        var origPost = window.API.post;
        window.API.post = function(){
            var args = arguments;
            var p = origPost.apply(this, args);
            try{
                var url = String(args[0]||'');
                if(url.indexOf('/gamification/redeem') !== -1){
                    Promise.resolve(p).then(function(){ setTimeout(function(){ refreshPerks(true); }, 500); });
                }
            } catch(e){}
            return p;
        };
    }

    document.addEventListener('visibilitychange', function(){
        if(!document.hidden) refreshPerks(false);
    });
}

var bootInt = setInterval(function(){
    if(typeof State!=='undefined' && State.user){
        clearInterval(bootInt);
        init();
    }
}, 500);

// v1.4: Exposed fuer externe Trigger (z.B. nach Redemption / Navigation)
window._renderActivePerks = function(){ renderStatus(); injectSuperLikeButtons(); };

})();
