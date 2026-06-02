/**
 * glulando — Admin Home Mobile Community Switcher v1.3
 * v1.3: renderList() setzt data-protected="1" auf .ahcm-item fuer
 *       system-geschuetzte Communities (is_system_protected=1), damit der
 *       Delete-Patch den Trash-Button zuverlaessig ueberspringt (inline,
 *       kein Timing-Problem).
 * v1.2: PERFORMANCE — setInterval(400ms) + body-MO subtree:true entfernt.
 *       Stattdessen: route-aware Bootstrap mit auto-disconnect MO auf
 *       gezieltes #ask-coms-Container (oder body als Fallback nur bis
 *       Element gefunden), popstate + Router-Hook fuer Re-Init.
 * v1.1: + "Neue Community" Button + "+" im Communities-Header
 * v1.0: Kontext-Badge klickbar, Bottom-Sheet
 */
(function(){
'use strict';

/* ── CSS ── */
var css = document.createElement('style'); css.id = 'ahc-mobile-css';
css.textContent = [
'#ahc-badge.ahc-tap{cursor:pointer;display:flex;align-items:center;gap:6px;justify-content:space-between}',
'#ahc-badge.ahc-tap::after{content:"\\25BC";font-size:8px;opacity:.6;flex-shrink:0}',
'#ahc-badge.ahc-tap:active{opacity:.7}',
'.ahcm-ov{position:fixed;inset:0;z-index:9000;background:rgba(0,0,0,.55);opacity:0;pointer-events:none;transition:opacity .25s}',
'.ahcm-ov.show{opacity:1;pointer-events:all}',
'.ahcm-sheet{position:fixed;left:0;right:0;bottom:0;z-index:9001;border-radius:18px 18px 0 0;transform:translateY(100%);transition:transform .3s cubic-bezier(.22,1,.36,1);max-height:70vh;display:flex;flex-direction:column;overflow:hidden}',
'.dark .ahcm-sheet{background:#141627;border-top:1px solid rgba(255,255,255,.1)}',
'body:not(.dark) .ahcm-sheet{background:#fff;border-top:1px solid #e2e8f0}',
'.ahcm-sheet.show{transform:translateY(0)}',
'.ahcm-handle{width:36px;height:4px;border-radius:2px;margin:10px auto 6px}',
'.dark .ahcm-handle{background:rgba(255,255,255,.15)}body:not(.dark) .ahcm-handle{background:#cbd5e1}',
'.ahcm-hdr{display:flex;align-items:center;justify-content:space-between;padding:6px 16px 10px}',
'.ahcm-title{font-size:14px;font-weight:700}',
'.dark .ahcm-title{color:#f1f5f9}body:not(.dark) .ahcm-title{color:#1e293b}',
'.ahcm-close{width:28px;height:28px;border-radius:50%;border:none;cursor:pointer;font-size:14px;display:flex;align-items:center;justify-content:center}',
'.dark .ahcm-close{background:rgba(255,255,255,.08);color:#999}body:not(.dark) .ahcm-close{background:#f1f5f9;color:#64748b}',
'.ahcm-list{overflow-y:auto;padding:0 12px;-webkit-overflow-scrolling:touch}',
'.ahcm-item{display:flex;align-items:center;gap:10px;padding:12px;border-radius:12px;margin-bottom:6px;cursor:pointer;transition:all .15s;border:1px solid transparent}',
'.dark .ahcm-item{background:rgba(255,255,255,.04)}body:not(.dark) .ahcm-item{background:#f8fafc}',
'.ahcm-item:active{transform:scale(.98)}',
'.ahcm-item.active{border-color:#f97316}',
'.dark .ahcm-item.active{background:rgba(249,115,22,.08)}body:not(.dark) .ahcm-item.active{background:rgba(249,115,22,.04)}',
'.ahcm-av{width:36px;height:36px;border-radius:10px;display:flex;align-items:center;justify-content:center;font-size:16px;flex-shrink:0}',
'.ahcm-av img{width:100%;height:100%;object-fit:cover;border-radius:10px}',
'.ahcm-info{flex:1;min-width:0}',
'.ahcm-name{font-size:13px;font-weight:600;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}',
'.dark .ahcm-name{color:#e2e8f0}body:not(.dark) .ahcm-name{color:#1e293b}',
'.ahcm-meta{font-size:11px;margin-top:1px}',
'.dark .ahcm-meta{color:#666}body:not(.dark) .ahcm-meta{color:#94a3b8}',
'.ahcm-check{width:20px;height:20px;border-radius:50%;border:2px solid;display:flex;align-items:center;justify-content:center;font-size:11px;flex-shrink:0}',
'.ahcm-check.on{background:#f97316;border-color:#f97316;color:#fff}',
'.dark .ahcm-check:not(.on){border-color:rgba(255,255,255,.15);color:transparent}',
'body:not(.dark) .ahcm-check:not(.on){border-color:#d1d5db;color:transparent}',
'.ahcm-create-btn{display:flex;align-items:center;justify-content:center;gap:8px;width:calc(100% - 24px);margin:8px 12px 16px;padding:12px;border-radius:12px;border:2px dashed #cbd5e1;background:none;cursor:pointer;font-size:13px;font-weight:600;color:#64748b;transition:all .15s}',
'.ahcm-create-btn:active{transform:scale(.98);background:#f8fafc}',
'.dark .ahcm-create-btn{border-color:rgba(255,255,255,.12);color:#94a3b8}',
'.ahcm-empty{text-align:center;padding:30px 16px}',
'.ahcm-empty-icon{font-size:32px;opacity:.3;margin-bottom:8px}',
'.ahcm-empty-text{font-size:12px}',
'.dark .ahcm-empty-text{color:#555}body:not(.dark) .ahcm-empty-text{color:#94a3b8}',
'.ahc-mob-add{background:none;border:1.5px solid #e2e8f0;width:28px;height:28px;border-radius:8px;cursor:pointer;font-size:16px;font-weight:700;color:#6366f1;display:flex;align-items:center;justify-content:center;transition:all .15s;-webkit-tap-highlight-color:transparent}',
'.ahc-mob-add:active{background:#eef2ff;transform:scale(.92)}'
].join('\n');
if(document.getElementById('ahc-mobile-css')) document.getElementById('ahc-mobile-css').remove();
document.head.appendChild(css);

var _open = false;

function injectAddButton(){
    if(window.innerWidth > 768) return;
    if(location.pathname !== '/admin/home') return;
    var header = document.querySelector('#ask-coms .ask-bh');
    if(!header || header.querySelector('.ahc-mob-add')) return;
    var btn = document.createElement('button');
    btn.className = 'ahc-mob-add';
    btn.textContent = '+';
    btn.title = 'Neue Community';
    btn.addEventListener('click', function(e){
        e.stopPropagation();
        if(typeof window.__ahcOpenCreate === 'function'){
            window.__ahcOpenCreate(function(){
                if(typeof window.__ahcReload === 'function') window.__ahcReload();
                var comList = document.getElementById('ask-com-list');
                if(comList) reloadSidebarList(comList);
            });
        } else if(typeof Toast !== 'undefined'){ Toast.error('Community-Erstellung nicht verf\u00fcgbar'); }
    });
    header.appendChild(btn);
}

async function reloadSidebarList(el){
    try {
        var data = await API.get('/admin/communities');
        var coms = data?.communities || [];
        var activeId = data?.active_webapp_id || (State.webapp?.id);
        el.innerHTML = coms.map(function(c){
            var on = c.id == activeId, col = c.primary_color || '#6b7280', ini = (c.name||'?')[0].toUpperCase();
            return '<div class="ask-com'+(on?' on':'')+'" data-wid="'+c.id+'" style="'+(on?'border-left-color:'+col:'')+'"><div class="ask-com-av" style="background:'+col+'18;color:'+col+'">'+ini+'</div><div style="flex:1;min-width:0"><div style="font-weight:600;font-size:13px">'+H.esc(c.name)+'</div><div style="font-size:11px;color:#94a3b8">'+(c.member_count||0)+' Members</div></div></div>';
        }).join('');
        el.querySelectorAll('.ask-com').forEach(function(item){
            item.addEventListener('click', function(){
                var com = coms.find(function(x){return x.id==parseInt(item.dataset.wid);});
                if(com && typeof window.__ahcSwitch === 'function') window.__ahcSwitch(com);
            });
        });
    } catch(e){}
}

function makeBadgeTappable(){
    if(window.innerWidth > 768) return;
    var badge = document.getElementById('ahc-badge');
    if(!badge || badge.classList.contains('ahc-tap')) return;
    badge.classList.add('ahc-tap');
    badge.addEventListener('click', function(e){ e.preventDefault(); e.stopPropagation(); openSheet(); });
}

function createSheet(){
    if(document.getElementById('ahcm-overlay')) return;
    var ov = document.createElement('div');
    ov.id = 'ahcm-overlay'; ov.className = 'ahcm-ov';
    ov.addEventListener('click', closeSheet);
    document.body.appendChild(ov);

    var sheet = document.createElement('div');
    sheet.id = 'ahcm-sheet'; sheet.className = 'ahcm-sheet';
    sheet.innerHTML = '<div class="ahcm-handle"></div>' +
        '<div class="ahcm-hdr"><span class="ahcm-title">Community wechseln</span>' +
        '<button class="ahcm-close" id="ahcm-close">&#10005;</button></div>' +
        '<div class="ahcm-list" id="ahcm-list"></div>' +
        '<button class="ahcm-create-btn" id="ahcm-create-btn">+ Neue Community erstellen</button>';
    document.body.appendChild(sheet);

    document.getElementById('ahcm-close').addEventListener('click', closeSheet);
    document.getElementById('ahcm-create-btn').addEventListener('click', function(){
        closeSheet();
        setTimeout(function(){
            if(typeof window.__ahcOpenCreate === 'function'){
                window.__ahcOpenCreate(function(){
                    if(typeof window.__ahcReload === 'function') window.__ahcReload();
                    var comList = document.getElementById('ask-com-list');
                    if(comList) reloadSidebarList(comList);
                });
            }
        }, 400);
    });

    var sy = 0;
    sheet.addEventListener('touchstart', function(e){ sy = e.touches[0].clientY; }, {passive:true});
    sheet.addEventListener('touchend', function(e){ if(e.changedTouches[0].clientY - sy > 60) closeSheet(); }, {passive:true});
}

async function openSheet(){
    createSheet();
    var list = document.getElementById('ahcm-list');
    if(!list) return;
    list.innerHTML = '<div style="text-align:center;padding:20px"><span class="ah-typing"><span></span><span></span><span></span></span></div>';
    requestAnimationFrame(function(){
        document.getElementById('ahcm-overlay')?.classList.add('show');
        document.getElementById('ahcm-sheet')?.classList.add('show');
    });
    _open = true;
    try {
        var data = await API.get('/admin/communities');
        var communities = data?.communities || [];
        var activeId = data?.active_webapp_id || (State.webapp?.id);
        renderList(list, communities, activeId);
    } catch(e){
        list.innerHTML = '<div class="ahcm-empty"><div class="ahcm-empty-icon">&#9888;</div><div class="ahcm-empty-text">Fehler beim Laden</div></div>';
    }
}

function renderList(el, communities, activeId){
    if(!communities.length){
        el.innerHTML = '<div class="ahcm-empty"><div class="ahcm-empty-icon">&#x1F680;</div><div class="ahcm-empty-text">Noch keine Communities</div></div>';
        return;
    }
    el.innerHTML = communities.map(function(c){
        var on = c.id == activeId, color = c.primary_color || '#6b7280';
        var prot = parseInt(c.is_system_protected) === 1 ? ' data-protected="1"' : '';
        var av = c.logo_url ? '<img src="'+H.esc(c.logo_url)+'">' : (c.emoji || c.name.charAt(0));
        return '<div class="ahcm-item'+(on?' active':'')+'" data-id="'+c.id+'"'+prot+'>' +
            '<div class="ahcm-av" style="background:'+color+'20;color:'+color+'">'+av+'</div>' +
            '<div class="ahcm-info"><div class="ahcm-name">'+H.esc(c.name)+'</div>' +
            '<div class="ahcm-meta">'+(c.member_count||0)+' Members</div></div>' +
            '<div class="ahcm-check'+(on?' on':'')+'">&#10003;</div></div>';
    }).join('');
    el.querySelectorAll('.ahcm-item').forEach(function(item){
        item.addEventListener('click', function(){
            var id = parseInt(item.dataset.id);
            var c = communities.find(function(x){ return x.id === id; });
            if(!c) return;
            closeSheet();
            if(typeof window.__ahcSwitch === 'function') window.__ahcSwitch(c);
        });
    });
}

function closeSheet(){
    document.getElementById('ahcm-overlay')?.classList.remove('show');
    document.getElementById('ahcm-sheet')?.classList.remove('show');
    _open = false;
    setTimeout(function(){
        document.getElementById('ahcm-overlay')?.remove();
        document.getElementById('ahcm-sheet')?.remove();
    }, 350);
}

/* v1.2: Route-aware Bootstrap mit auto-disconnect MO */
var _bootObs = null;
function tryBoot(){
    var didBadge = false, didBtn = false;
    var badge = document.getElementById('ahc-badge');
    if(badge){ makeBadgeTappable(); didBadge = badge.classList.contains('ahc-tap'); }
    var header = document.querySelector('#ask-coms .ask-bh');
    if(header){ injectAddButton(); didBtn = !!header.querySelector('.ahc-mob-add'); }
    return didBadge && didBtn;
}

function bootstrap(){
    if(location.pathname !== '/admin/home'){
        if(_open) closeSheet();
        if(_bootObs){ _bootObs.disconnect(); _bootObs = null; }
        return;
    }
    if(tryBoot()) return;
    if(_bootObs) return;
    _bootObs = new MutationObserver(function(){
        if(location.pathname !== '/admin/home'){
            _bootObs.disconnect(); _bootObs = null; return;
        }
        if(tryBoot()){ _bootObs.disconnect(); _bootObs = null; }
    });
    _bootObs.observe(document.body, {childList:true, subtree:true});
    setTimeout(function(){
        if(_bootObs){ _bootObs.disconnect(); _bootObs = null; }
    }, 10000);
}

window.addEventListener('popstate', function(){ setTimeout(bootstrap, 100); });
if(typeof Router !== 'undefined' && Router.navigate){
    var _origNav = Router.navigate.bind(Router);
    Router.navigate = function(p, r){
        var res = _origNav(p, r);
        if(res && typeof res.then === 'function') res.then(function(){ setTimeout(bootstrap, 50); });
        else setTimeout(bootstrap, 100);
        return res;
    };
}

setTimeout(bootstrap, 600);

})();
