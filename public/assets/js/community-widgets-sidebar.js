/**
 * community-widgets-sidebar.js v4.2
 * v4.2: + Video-Widget (YouTube/Vimeo/Bunny/Wistia) als iframe (16:9 responsive).
 * v4.1: tickBoostCountdowns() Endlosschleife gestoppt.
 *       Wenn boost_expires_at NULL/ungueltig/abgelaufen war, lief jede Sekunde
 *       loadUserWidgets() + refreshAll() -> Sidebar wurde komplett neu gerendert
 *       -> Tagesdeal-Card (und alle anderen) sprangen jede Sekunde.
 *       Fix:
 *       - exp <= 0 (ungueltiges Datum) wird ignoriert, kein Reload
 *       - Rate-Limit: max 1 reload pro 5 Minuten
 *       - firstChild.nodeValue statt textContent (kein childList-Trigger)
 * v4.0: renderRecommendation() Affiliate-Badge inline.
 * v3.9: Empfehlungs-Bild nicht mehr croppen.
 * v3.8-3.2: aeltere Versionen.
 */
(function(){
'use strict';

var WRAP_ID = 'cw-wrap';
var TOGGLE_ID = 'cw-toggle';
var DASH_COL_ID = 'cw-dash-col';
var _community = [];
var _userWidgets = [];
var _communityCatalog = [];
var _userCatalog = [];
var _activeTab = 'community';
var _lastWebappId = null;
var _ROUTES_PIN = ['/feed'];
var _ROUTES_DASHBOARD = ['/dashboard'];
var _ROUTES_DRAWER_ALL = ['/feed','/dashboard','/community'];
var _ROUTES_DRAWER_PREFIX = ['/spaces/'];
var _boostTickHandle = null;

function isAdmin(){ return typeof State!=='undefined' && State.user && (State.user.role==='admin'||State.user.role==='superadmin'); }
function esc(s){ return !s?'':String(s).replace(/[&<>"']/g,function(c){return{'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c];}); }
function isDrawerRoute(p){
    if(_ROUTES_DRAWER_ALL.indexOf(p) >= 0) return true;
    return _ROUTES_DRAWER_PREFIX.some(function(pref){ return p.indexOf(pref) === 0; });
}
function isPinRoute(p){ return _ROUTES_PIN.indexOf(p) >= 0; }
function isDashRoute(p){ return _ROUTES_DASHBOARD.indexOf(p) >= 0; }
function getCurrentWebappId(){ try{ return localStorage.getItem('gl_last_community') || null; }catch(e){ return null; } }
function widParam(){ var w = getCurrentWebappId(); return w ? '?webapp_id=' + w : ''; }

function injectCSS(){
    if(document.getElementById('cw-css')) return;
    var s = document.createElement('style'); s.id = 'cw-css';
    s.textContent = [
        '#cw-wrap{position:fixed;top:70px;right:16px;width:280px;max-height:calc(100vh - 100px);overflow-y:auto;z-index:25;display:none;padding-bottom:90px;background:transparent}',
        '@media(min-width:1280px){#cw-wrap.cw-on{display:block}}',
        '#cw-dash-col{display:none;width:260px;flex-shrink:0;overflow-y:auto;padding:14px 12px 80px;border-left:1px solid #e9edef;background:#f0f2f5}',
        '@media(min-width:1280px){#cw-dash-col.cw-on{display:block}}',
        '@media(max-width:1279px){#cw-dash-col{display:none !important}}',
        '@media(min-width:1280px){body[data-cw-pinned="1"] .wa-list{width:clamp(240px,22vw,320px) !important}}',
        '.cw-section-label{font-size:10px;font-weight:700;text-transform:uppercase;letter-spacing:.6px;color:#94a3b8;padding:4px 4px 8px;margin-top:4px}',
        '.cw-section-label:first-child{margin-top:0}',
        '#cw-toggle{position:absolute;top:16px;right:16px;z-index:31;width:44px;height:44px;border-radius:50%;background:#00a884;color:#fff;border:none;cursor:pointer;font-size:20px;display:flex;align-items:center;justify-content:center;box-shadow:0 4px 14px rgba(0,168,132,.4);transition:all .2s}',
        '#cw-toggle:hover{transform:scale(1.08);background:#008f70}',
        '#cw-toggle.cw-pulse{animation:cw-pulse 1.5s infinite}',
        '@keyframes cw-pulse{0%,100%{box-shadow:0 4px 14px rgba(0,168,132,.4)}50%{box-shadow:0 4px 24px rgba(0,168,132,.7)}}',
        '@media(min-width:1280px){body[data-cw-pinned="1"] #cw-toggle{display:none}}',
        '#cw-drawer{position:fixed;top:0;right:-380px;width:360px;max-width:92vw;height:100vh;background:#fff;color:#1e293b;z-index:50;transition:right .25s ease;overflow-y:auto;box-shadow:-4px 0 20px rgba(0,0,0,.2);display:flex;flex-direction:column}',
        '#cw-drawer.cw-d-open{right:0}',
        '#cw-backdrop{position:fixed;inset:0;background:rgba(0,0,0,.4);z-index:45;display:none}',
        '#cw-backdrop.cw-d-open{display:block}',
        '.cw-drawer-head{padding:14px 18px;border-bottom:1px solid #e2e8f0;display:flex;justify-content:space-between;align-items:center;flex-shrink:0}',
        '.cw-drawer-head h3{margin:0;font-size:17px;font-weight:700}',
        '.cw-drawer-close{background:none;border:none;color:#64748b;font-size:24px;cursor:pointer;padding:0 6px;line-height:1}',
        '.cw-tabs{display:flex;border-bottom:1px solid #e2e8f0;flex-shrink:0}',
        '.cw-tab{flex:1;padding:12px;background:none;border:none;cursor:pointer;font-size:13px;font-weight:600;color:#64748b;border-bottom:3px solid transparent;transition:all .15s}',
        '.cw-tab.active{color:#00a884;border-bottom-color:#00a884;background:#f0fdf6}',
        '.cw-drawer-body{flex:1;overflow-y:auto;padding:14px 18px 80px}',
        '.cw-card{background:#fff;border:1px solid #e2e8f0;border-radius:12px;padding:12px;margin-bottom:10px;position:relative;transition:transform .12s,opacity .12s,box-shadow .15s}',
        '.cw-card.cw-dragging{opacity:.4;transform:scale(.98)}',
        '.cw-card.cw-drag-over{box-shadow:0 0 0 2px #00a884}',
        '.cw-card[draggable="true"]{cursor:grab}',
        '.cw-card[draggable="true"]:active{cursor:grabbing}',
        '.cw-h{display:flex;align-items:center;gap:6px;margin-bottom:10px;font-size:12px;font-weight:700;color:#475569}',
        '.cw-h-handle{cursor:grab;color:#cbd5e1;font-size:14px;padding:0 1px;user-select:none;letter-spacing:-1px;flex-shrink:0}',
        '.cw-h-handle:hover{color:#00a884}',
        '.cw-h-icon{font-size:15px;flex-shrink:0}',
        '.cw-h>span:not(.cw-h-handle):not(.cw-h-icon){flex:1;min-width:0;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}',
        '.cw-h-actions{margin-left:auto;display:flex;gap:1px;flex-shrink:0}',
        '.cw-h-actions button{background:none;border:none;color:#94a3b8;cursor:pointer;font-size:12px;padding:2px 5px;border-radius:4px;line-height:1}',
        '.cw-h-actions button:hover{background:#f8fafc;color:#1e293b}',
        '.cw-h-actions .cw-rm:hover{background:#fef2f2;color:#ef4444}',
        '.cw-add-btn{display:flex;align-items:center;justify-content:center;gap:6px;width:100%;padding:10px;background:#fff;border:2px dashed #cbd5e1;border-radius:12px;color:#64748b;cursor:pointer;font-size:12px;font-weight:600;transition:all .15s;margin-top:6px;margin-bottom:6px}',
        '.cw-add-btn:hover{border-color:#00a884;color:#00a884;background:#f0fdf6}',
        '.cw-row{display:flex;align-items:center;gap:8px;padding:5px 0;font-size:12px}',
        '.cw-row .cw-av{width:26px;height:26px;border-radius:50%;background:#e2e8f0;display:flex;align-items:center;justify-content:center;font-size:11px;font-weight:700;flex-shrink:0;overflow:hidden;color:#475569}',
        '.cw-row .cw-av img{width:100%;height:100%;object-fit:cover}',
        '.cw-row .cw-name{flex:1;min-width:0;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}',
        '.cw-row .cw-meta{font-size:10px;color:#94a3b8;flex-shrink:0}',
        '.cw-bar{height:6px;background:#e2e8f0;border-radius:3px;overflow:hidden;margin-top:6px}',
        '.cw-bar-fill{height:100%;background:linear-gradient(90deg,#00a884,#22d3ee);transition:width .3s}',
        '.cw-rec-img{width:100%;height:auto;max-height:280px;object-fit:contain;border-radius:8px;margin-bottom:8px;background:#f8fafc;display:block}',
        '.cw-video{position:relative;width:100%;padding-top:56.25%;border-radius:8px;overflow:hidden;background:#000}',
        '.cw-video iframe{position:absolute;inset:0;width:100%;height:100%;border:0}',
        '.cw-video-title{font-size:12px;font-weight:600;color:#1e293b;margin-top:8px;line-height:1.3}',
        '.cw-cta{display:block;width:100%;padding:8px;background:#00a884;color:#fff;border-radius:8px;text-align:center;text-decoration:none;font-size:12px;font-weight:600;margin-top:8px;border:none;cursor:pointer}',
        '.cw-online-dot{width:7px;height:7px;border-radius:50%;background:#22c55e;flex-shrink:0;display:inline-block;margin-right:4px}',
        '.cw-empty{text-align:center;padding:12px 10px;color:#94a3b8;font-size:11px}',
        '.cw-ev-row{display:flex;align-items:center;gap:9px;padding:6px;margin:0 -4px 4px;border-radius:8px;text-decoration:none;color:inherit;cursor:pointer;transition:background .15s}',
        '.cw-ev-row:hover{background:#f1f5f9}',
        '.cw-ev-row:last-child{margin-bottom:0}',
        '.cw-ev-thumb{width:44px;height:44px;border-radius:8px;background:#e2e8f0 center/cover no-repeat;flex-shrink:0;display:flex;align-items:center;justify-content:center;font-size:18px;color:#94a3b8}',
        '.cw-ev-meta{flex:1;min-width:0}',
        '.cw-ev-title{font-size:12px;font-weight:600;color:#1e293b;line-height:1.3;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;margin-bottom:2px}',
        '.cw-ev-date{font-size:10px;color:#00a884;font-weight:600}',
        '.cw-post-hl{animation:cw-flash 2.2s ease}',
        '@keyframes cw-flash{0%{box-shadow:0 0 0 0 rgba(0,168,132,.55),0 0 0 0 rgba(0,168,132,.4)}40%{box-shadow:0 0 0 4px rgba(0,168,132,.55),0 0 24px 6px rgba(0,168,132,.25)}100%{box-shadow:0 0 0 0 rgba(0,168,132,0),0 0 0 0 rgba(0,168,132,0)}}',
        '.cw-modal{position:fixed;inset:0;background:rgba(0,0,0,.5);z-index:60;display:flex;align-items:center;justify-content:center;padding:16px}',
        '.cw-modal-inner{background:#fff;border-radius:14px;max-width:420px;width:100%;max-height:80vh;overflow-y:auto;color:#1e293b}',
        '.cw-modal-head{padding:14px 18px;border-bottom:1px solid #e2e8f0;display:flex;justify-content:space-between;align-items:center}',
        '.cw-modal-body{padding:14px 18px 18px}',
        '.cw-cat-item{display:flex;gap:10px;padding:12px;border:1px solid #e2e8f0;border-radius:10px;margin-bottom:8px;cursor:pointer;align-items:center;transition:all .15s}',
        '.cw-cat-item:hover{border-color:#00a884;background:#f0fdf6}',
        '.cw-cat-item.cw-disabled{opacity:.4;pointer-events:none}',
        '.cw-cat-icon{font-size:24px;flex-shrink:0}',
        '.cw-input{width:100%;padding:8px 10px;border:1px solid #e2e8f0;border-radius:8px;font-size:13px;outline:none;background:#fff;color:#1e293b;box-sizing:border-box;font-family:inherit}',
        '.cw-input:focus{border-color:#00a884}',
        'textarea.cw-input{min-height:80px;resize:vertical}',
        '.cw-link-row{display:flex;gap:6px;margin-bottom:6px;align-items:center}',
        '.cw-link-row .cw-input{flex:1}',
        '.cw-link-rm{background:none;border:none;color:#ef4444;font-size:14px;cursor:pointer;padding:0 4px}',
        '.cw-quick-link{display:block;padding:7px 10px;background:#fff;border:1px solid #e2e8f0;border-radius:8px;font-size:12px;font-weight:600;color:#1e293b;text-decoration:none;margin-bottom:6px;text-align:center;transition:all .15s}',
        '.cw-quick-link:hover{border-color:#00a884;color:#00a884}',
        '.cw-boost-badge{display:flex;align-items:center;gap:6px;background:linear-gradient(90deg,#f59e0b,#ef4444);color:#fff;padding:6px 9px;border-radius:8px;margin-bottom:6px;font-size:11px;font-weight:700;box-shadow:0 2px 6px rgba(239,68,68,.25)}',
        '.cw-boost-badge .cw-boost-icon{font-size:14px;line-height:1}',
        '.cw-boost-cd{margin-left:auto;font-variant-numeric:tabular-nums;background:rgba(255,255,255,.22);padding:2px 6px;border-radius:5px;font-size:10px}',
        '.cw-ref-pts{font-size:12px;color:#64748b;margin-bottom:6px;display:flex;align-items:center;gap:4px;flex-wrap:wrap}',
        '.cw-ref-pts strong{color:#0f172a;font-weight:700}',
        '.cw-ref-pts .cw-old-pts{text-decoration:line-through;color:#cbd5e1;font-size:11px;font-weight:500}',
        '.cw-ref-pts .cw-campaign-tag{font-size:10px;background:#fef3c7;color:#b45309;padding:1px 6px;border-radius:4px;font-weight:600}',
    ].join('\n');
    document.head.appendChild(s);
}

async function loadCommunity(){
    try{ var r = await API.get('/community/widgets' + widParam()); _community = (r && r.widgets) ? r.widgets : []; }catch(e){ _community = []; }
}
async function loadUserWidgets(){
    try{ var r = await API.get('/me/widgets' + widParam()); _userWidgets = (r && r.widgets) ? r.widgets : []; }catch(e){ _userWidgets = []; }
}
async function loadCommunityCatalog(){
    if(_communityCatalog.length) return;
    try{ var r = await API.get('/community/widgets/catalog'); _communityCatalog = (r && r.catalog) ? r.catalog : []; }catch(e){}
}
async function loadUserCatalog(){
    if(_userCatalog.length) return;
    try{ var r = await API.get('/me/widgets/catalog'); _userCatalog = (r && r.catalog) ? r.catalog : []; }catch(e){}
}

function renderCommunityWidget(w){
    var d = w.data || {};
    var canEdit = isAdmin();
    var handle = canEdit ? '<span class="cw-h-handle" title="Verschieben">::</span>' : '';
    var actions = canEdit ? '<div class="cw-h-actions"><button class="cw-rm" data-rm-cmty="' + w.id + '" title="Entfernen">&times;</button></div>' : '';
    var head = '<div class="cw-h">' + handle + '<span class="cw-h-icon">' + (w.icon||'') + '</span><span>' + esc(w.label) + '</span>' + actions + '</div>';
    var body = '';
    switch(w.type){
        case 'about_admin': body = renderAboutAdmin(d); break;
        case 'leaderboard': body = renderLeaderboard(d); break;
        case 'my_points':   body = renderMyPoints(d); break;
        case 'online_now':  body = renderOnlineNow(d); break;
        case 'recommendation': body = renderRecommendation(d); break;
        case 'next_events': body = renderNextEvents(d); break;
        case 'video':       body = renderVideo(d); break;
        default: body = '<div class="cw-empty">' + esc(w.type) + '</div>';
    }
    return '<div class="cw-card" data-w-kind="cmty" data-w-id="' + w.id + '"' + (canEdit?' draggable="true"':'') + '>' + head + body + '</div>';
}
function renderAboutAdmin(d){
    var ini = (d.name||'?').substring(0,1).toUpperCase();
    var av = d.avatar ? '<img src="'+esc(d.avatar)+'">' : ini;
    return '<div style="display:flex;gap:10px;align-items:center;margin-bottom:6px"><div class="cw-av" style="width:42px;height:42px;font-size:16px">'+av+'</div>' +
        '<div style="flex:1;min-width:0"><div style="font-weight:700;font-size:13px">'+esc(d.name)+'</div><div style="opacity:.6;font-size:11px">Coach</div></div></div>' +
        (d.bio ? '<div style="font-size:11px;line-height:1.4;color:#475569">'+esc(d.bio)+'</div>' : '');
}
function renderLeaderboard(d){
    var top = d.top || [];
    if(!top.length) return '<div class="cw-empty">Noch kein Ranking</div>';
    return top.map(function(m,i){
        var ini = (m.name||'?').substring(0,1).toUpperCase();
        var av = m.avatar ? '<img src="'+esc(m.avatar)+'">' : ini;
        return '<div class="cw-row"><span class="cw-meta" style="width:16px;text-align:center;font-weight:700;color:#64748b">'+(i+1)+'</span><span class="cw-av">'+av+'</span><span class="cw-name">'+esc(m.name)+'</span><span class="cw-meta">'+m.xp+'</span></div>';
    }).join('');
}
function renderMyPoints(d){
    var pct = Math.min(100, Math.round((d.xp_total / Math.max(d.next_level_xp,1)) * 100));
    return '<div style="font-size:22px;font-weight:800">'+d.xp_total+' <span style="font-size:11px;color:#94a3b8;font-weight:500">XP</span></div>' +
           '<div style="font-size:10px;color:#64748b;margin-top:2px">Level '+d.level+' &middot; '+esc(d.level_name)+'</div>' +
           '<div class="cw-bar"><div class="cw-bar-fill" style="width:'+pct+'%"></div></div>' +
           '<div style="font-size:10px;color:#94a3b8;margin-top:4px">'+d.xp_total+' / '+d.next_level_xp+'</div>' +
           (d.streak_days>0?'<div style="font-size:11px;margin-top:6px">&#128293; '+d.streak_days+' Tage</div>':'');
}
function renderOnlineNow(d){
    var list = d.online || [];
    if(!list.length) return '<div class="cw-empty">Niemand online</div>';
    return '<div style="font-size:11px;color:#64748b;margin-bottom:4px"><span class="cw-online-dot"></span>'+d.total+' aktiv</div>' +
        list.slice(0,6).map(function(m){
            var ini = (m.name||'?').substring(0,1).toUpperCase();
            var av = m.avatar ? '<img src="'+esc(m.avatar)+'">' : ini;
            return '<div class="cw-row"><span class="cw-av">'+av+'</span><span class="cw-name">'+esc(m.name)+'</span></div>';
        }).join('');
}
function renderRecommendation(d){
    if(!d || !d.name) return '<div class="cw-empty">Keine Empfehlung</div>';
    var badge = '<div class="cw-ad-disclosure" title="Wir erhalten ggf. eine Provision wenn du ueber diesen Link kaufst.">Werbung \u00b7 Affiliate</div>';
    var img = d.image ? '<img class="cw-rec-img" src="'+esc(d.image)+'">' : '';
    var price = d.price>0 ? Math.round(d.price)+' '+(d.currency||'EUR').toUpperCase() : '';
    var cta = d.url ? '<a class="cw-cta" href="'+esc(d.url)+'" target="_blank" rel="sponsored nofollow noopener">Anschauen'+(price?' &middot; '+price:'')+'</a>' : '';
    var info = d.url ? '<div class="cw-ad-disclosure-info">Affiliate-Link \u2013 wir erhalten ggf. eine Provision.</div>' : '';
    return badge + img + '<div style="font-weight:700;font-size:12px;line-height:1.3">'+esc(d.name.substring(0,60))+'</div>' + cta + info;
}
/* v4.2: Video-Widget. embed_url kommt serverseitig vom Provider-Parser. */
function renderVideo(d){
    if(!d || !d.embed_url) return '<div class="cw-empty">Kein g\u00FCltiger Video-Link</div>';
    var allow = 'accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture; fullscreen';
    var iframe = '<iframe src="'+esc(d.embed_url)+'" allow="'+allow+'" allowfullscreen loading="lazy" referrerpolicy="strict-origin-when-cross-origin"></iframe>';
    var title = d.title ? '<div class="cw-video-title">'+esc(d.title)+'</div>' : '';
    return '<div class="cw-video">'+iframe+'</div>'+title;
}
function renderNextEvents(d){
    var ev = d.events || [];
    if(!ev.length) return '<div class="cw-empty">Keine Events</div>';
    return ev.map(function(e){
        var pid = e.post_id || 0;
        var url = e.post_url || (pid ? ('/posts/' + pid) : '#');
        var thumb;
        if(e.image){
            var safeImg = String(e.image).replace(/'/g, '%27').replace(/"/g, '%22');
            thumb = '<div class="cw-ev-thumb" style="background-image:url(\''+safeImg+'\')"></div>';
        } else {
            thumb = '<div class="cw-ev-thumb">&#128197;</div>';
        }
        return '<a class="cw-ev-row" href="'+esc(url)+'" data-link data-event-post="'+pid+'">' +
            thumb +
            '<div class="cw-ev-meta">' +
                '<div class="cw-ev-title">'+esc(e.title||'Termin')+'</div>' +
                '<div class="cw-ev-date">'+esc(e.date||'')+'</div>' +
            '</div>' +
        '</a>';
    }).join('');
}

function tryScrollToPostInFeed(postId){
    if(!postId) return false;
    var el = document.querySelector('[data-post-id="'+postId+'"]');
    if(!el) return false;
    try{ el.scrollIntoView({behavior:'smooth', block:'center'}); }catch(_){ el.scrollIntoView(); }
    el.classList.remove('cw-post-hl');
    void el.offsetWidth;
    el.classList.add('cw-post-hl');
    setTimeout(function(){ el.classList.remove('cw-post-hl'); }, 2400);
    return true;
}

function renderUserWidget(w){
    var handle = '<span class="cw-h-handle" title="Verschieben">::</span>';
    var actions = '<div class="cw-h-actions"><button class="cw-edit" data-edit-user="' + w.id + '" data-type="' + w.type + '" title="Bearbeiten">&#9998;</button><button class="cw-rm" data-rm-user="' + w.id + '" title="Entfernen">&times;</button></div>';
    var head = '<div class="cw-h">' + handle + '<span class="cw-h-icon">' + (w.icon||'') + '</span><span>' + esc(w.label) + '</span>' + actions + '</div>';
    var body = '';
    switch(w.type){
        case 'my_notes':     body = renderMyNotes(w); break;
        case 'my_bookmarks': body = renderMyBookmarks(w); break;
        case 'my_profile':   body = renderMyProfile(w); break;
        case 'my_streak':    body = renderMyStreak(w); break;
        case 'my_referral':  body = renderMyReferral(w); break;
        case 'quick_links':  body = renderQuickLinks(w); break;
        default: body = '<div class="cw-empty">' + esc(w.type) + '</div>';
    }
    return '<div class="cw-card" data-w-kind="user" data-w-id="' + w.id + '" draggable="true">' + head + body + '</div>';
}
function renderMyNotes(w){
    var t = (w.config && w.config.text) || '';
    if(!t) return '<div class="cw-empty">Klick &#9998; um Notiz zu schreiben</div>';
    return '<div style="font-size:12px;line-height:1.5;color:#475569;white-space:pre-wrap">' + esc(t) + '</div>';
}
function renderMyBookmarks(w){
    var posts = (w.data && w.data.posts) || [];
    if(!posts.length) return '<div class="cw-empty">Noch keine Bookmarks</div>';
    return posts.map(function(p){
        return '<div style="padding:5px 0;font-size:11px;border-bottom:1px solid #f1f5f9"><a href="/posts/' + p.id + '" data-link style="color:#475569;text-decoration:none">' + esc(p.snippet || '') + '...</a></div>';
    }).join('');
}
function renderMyProfile(w){
    var d = w.data || {};
    var ini = (d.name||'?').substring(0,1).toUpperCase();
    var av = d.avatar ? '<img src="'+esc(d.avatar)+'">' : ini;
    return '<div style="display:flex;gap:10px;align-items:center"><div class="cw-av" style="width:38px;height:38px;font-size:14px">'+av+'</div><div style="flex:1;min-width:0"><div style="font-weight:700;font-size:12px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis">'+esc(d.name)+'</div>' + (d.bio ? '<div style="font-size:10px;color:#64748b;margin-top:2px">'+esc(d.bio.substring(0,60))+'</div>' : '<div style="font-size:10px;color:#94a3b8">Profil bearbeiten...</div>') + '</div></div>';
}
function renderMyStreak(w){
    var d = w.data || {};
    var s = d.streak_days || 0;
    return '<div style="text-align:center;padding:4px 0"><div style="font-size:28px">&#128293;</div><div style="font-size:22px;font-weight:800;margin-top:2px">'+s+'</div><div style="font-size:10px;color:#64748b">Tage in Folge</div></div>';
}
function renderMyReferral(w){
    var d = w.data || {};
    if(!d.url) return '<div class="cw-empty">Kein Referral-Link</div>';
    var short = d.url.replace(/^https?:\/\//,'');
    var base = parseInt(d.points_per_referral || 0, 10);
    var eff  = parseInt(d.effective_points || base, 10);
    var boost = !!d.boost_active;
    var factor = parseFloat(d.boost_factor || 1);

    var boostHtml = '';
    if(boost && d.boost_expires_at){
        var expTs = Date.parse(d.boost_expires_at);
        var factorStr = (factor % 1 === 0) ? factor.toFixed(0) : factor.toFixed(1);
        boostHtml = '<div class="cw-boost-badge" data-boost-expires="'+expTs+'">' +
            '<span class="cw-boost-icon">&#128640;</span>' +
            '<span>'+factorStr+'x Referral-Boost aktiv</span>' +
            '<span class="cw-boost-cd">&hellip;</span>' +
        '</div>';
    }

    var ptsLine = '';
    if(boost && eff > base){
        ptsLine = '<div class="cw-ref-pts">Pro Beitritt: <strong>+'+eff+' Punkte</strong> <span class="cw-old-pts">+'+base+'</span></div>';
    } else if(eff > base){
        ptsLine = '<div class="cw-ref-pts">Pro Beitritt: <strong>+'+eff+' Punkte</strong> <span class="cw-campaign-tag">Aktion</span></div>';
    } else if(base > 0){
        ptsLine = '<div class="cw-ref-pts">Pro Beitritt: <strong>+'+base+' Punkte</strong></div>';
    }

    var safeUrl = String(d.url).replace(/'/g, "\\'");
    return boostHtml + ptsLine +
        '<div style="font-size:10px;font-family:monospace;background:#f8fafc;padding:6px;border-radius:6px;border:1px solid #e2e8f0;word-break:break-all;margin-bottom:6px">'+esc(short)+'</div>' +
        '<button class="cw-cta" onclick="navigator.clipboard.writeText(\''+safeUrl+'\');if(typeof Toast!==\'undefined\')Toast.success(\'Link kopiert!\')">Link kopieren</button>';
}
function renderQuickLinks(w){
    var links = (w.config && w.config.links) || [];
    if(!links.length) return '<div class="cw-empty">Klick &#9998; um Links hinzuzufuegen</div>';
    return links.map(function(l){
        var url = l.url || '#';
        var label = l.label || url;
        return '<a class="cw-quick-link" href="'+esc(url)+'" target="_blank" rel="noopener">'+esc(label)+'</a>';
    }).join('');
}

function fmtCountdown(ms){
    if(ms <= 0) return 'abgelaufen';
    var s = Math.floor(ms/1000);
    var d = Math.floor(s/86400); s -= d*86400;
    var h = Math.floor(s/3600); s -= h*3600;
    var m = Math.floor(s/60); s -= m*60;
    if(d > 0) return d+'d '+h+'h';
    if(h > 0) return h+'h '+(m<10?'0':'')+m+'m';
    return m+'m '+(s<10?'0':'')+s+'s';
}

/* v4.1: characterData-Mutation statt childList (kein Observer-Trigger) */
function setCdText(el, txt){
    var t = el.firstChild;
    if(t && t.nodeType === 3) t.nodeValue = txt;
    else el.textContent = txt;
}

/**
 * v4.1: BUGFIX Endlosschleife.
 * Vorher: rem<=0 -> anyExpired=true -> refreshAll() JEDE SEKUNDE wenn
 *         boost_expires_at NULL/ungueltig/bereits abgelaufen war.
 * Jetzt: exp<=0 (ungueltig) wird ignoriert. Reload nur 1x pro 5 Minuten.
 */
var _reloadingForExpiredBoost = false;
var _lastBoostReload = 0;
var BOOST_RELOAD_COOLDOWN_MS = 5 * 60 * 1000;
function tickBoostCountdowns(){
    if(_reloadingForExpiredBoost) return;
    var badges = document.querySelectorAll('.cw-boost-badge[data-boost-expires]');
    if(!badges.length) return;
    var now = Date.now();
    var anyExpired = false;
    badges.forEach(function(b){
        var exp = parseInt(b.getAttribute('data-boost-expires'), 10) || 0;
        if(exp <= 0) return; // v4.1: ungueltiges Datum ignorieren
        var rem = exp - now;
        var cd = b.querySelector('.cw-boost-cd');
        if(cd) setCdText(cd, fmtCountdown(rem));
        if(rem <= 0) anyExpired = true;
    });
    if(anyExpired && (now - _lastBoostReload) > BOOST_RELOAD_COOLDOWN_MS){
        _lastBoostReload = now;
        _reloadingForExpiredBoost = true;
        (async function(){
            try{ await loadUserWidgets(); refreshAll(); }
            finally{ _reloadingForExpiredBoost = false; }
        })();
    }
}
function startBoostTicker(){
    if(_boostTickHandle) return;
    tickBoostCountdowns();
    _boostTickHandle = setInterval(tickBoostCountdowns, 1000);
}

var _dragSrc = null;
function bindDragDrop(scope){
    scope.querySelectorAll('.cw-card[draggable="true"]').forEach(function(card){
        card.ondragstart = function(e){
            _dragSrc = card;
            card.classList.add('cw-dragging');
            e.dataTransfer.effectAllowed = 'move';
            try{ e.dataTransfer.setData('text/plain', card.dataset.wId); }catch(_){}
        };
        card.ondragend = function(){
            card.classList.remove('cw-dragging');
            scope.querySelectorAll('.cw-card').forEach(function(c){ c.classList.remove('cw-drag-over'); });
            _dragSrc = null;
        };
        card.ondragover = function(e){
            if(!_dragSrc || _dragSrc === card) return;
            if(_dragSrc.dataset.wKind !== card.dataset.wKind) return;
            e.preventDefault();
            e.dataTransfer.dropEffect = 'move';
            card.classList.add('cw-drag-over');
        };
        card.ondragleave = function(){ card.classList.remove('cw-drag-over'); };
        card.ondrop = async function(e){
            e.preventDefault();
            card.classList.remove('cw-drag-over');
            if(!_dragSrc || _dragSrc === card) return;
            if(_dragSrc.dataset.wKind !== card.dataset.wKind) return;
            var parent = card.parentNode;
            var srcIdx = Array.prototype.indexOf.call(parent.children, _dragSrc);
            var dstIdx = Array.prototype.indexOf.call(parent.children, card);
            if(srcIdx < dstIdx){ parent.insertBefore(_dragSrc, card.nextSibling); }
            else { parent.insertBefore(_dragSrc, card); }
            await persistOrder(card.dataset.wKind);
        };
    });
}

async function persistOrder(kind){
    var endpoint = kind === 'user' ? '/me/widgets/' : '/admin/community/widgets/';
    var cards = document.querySelectorAll('[data-w-kind="' + kind + '"]');
    var promises = [];
    cards.forEach(function(card, idx){
        promises.push(API.patch(endpoint + card.dataset.wId, {position: idx + 1}));
    });
    try{
        await Promise.all(promises);
        if(typeof Toast !== 'undefined') Toast.success('Reihenfolge gespeichert');
    }catch(e){ if(typeof Toast !== 'undefined') Toast.error('Speichern fehlgeschlagen'); }
}

function drawerHtml(){
    var commCount = _community.length;
    var userCount = _userWidgets.length;
    var content = '';
    if(_activeTab === 'community'){
        content = _community.length
            ? _community.map(renderCommunityWidget).join('')
            : '<div class="cw-empty">Hier erscheinen Widgets sobald der Coach welche aktiviert.</div>';
        if(isAdmin()) content += '<button class="cw-add-btn" id="cw-add-cmty">&#43; Community-Widget</button>';
    } else {
        content = _userWidgets.length
            ? _userWidgets.map(renderUserWidget).join('')
            : '<div class="cw-empty">Erstelle deine eigenen Widgets &mdash; nur fuer dich sichtbar.</div>';
        content += '<button class="cw-add-btn" id="cw-add-user">&#43; Mein Widget</button>';
    }
    return '<div class="cw-drawer-head"><h3>Widgets</h3><button class="cw-drawer-close" id="cw-d-close">&times;</button></div>' +
        '<div class="cw-tabs">' +
            '<button class="cw-tab' + (_activeTab==='community'?' active':'') + '" data-tab="community">Community ' + (commCount?'<span style="opacity:.6">('+commCount+')</span>':'') + '</button>' +
            '<button class="cw-tab' + (_activeTab==='user'?' active':'') + '" data-tab="user">Meine ' + (userCount?'<span style="opacity:.6">('+userCount+')</span>':'') + '</button>' +
        '</div>' +
        '<div class="cw-drawer-body">' + content + '</div>';
}
function refreshDrawer(){
    var d = document.getElementById('cw-drawer');
    if(d && d.classList.contains('cw-d-open')){
        d.innerHTML = drawerHtml();
        bindAllEvents(d); bindTabEvents(d);
        startBoostTicker();
    }
}
function bindTabEvents(scope){
    var c = scope.querySelector('#cw-d-close'); if(c) c.onclick = closeDrawer;
    scope.querySelectorAll('.cw-tab').forEach(function(t){
        t.onclick = function(){ _activeTab = t.dataset.tab; refreshDrawer(); };
    });
    var addCmty = scope.querySelector('#cw-add-cmty'); if(addCmty) addCmty.onclick = openCommunityCatalog;
    var addUser = scope.querySelector('#cw-add-user'); if(addUser) addUser.onclick = openUserCatalog;
}
function bindAllEvents(scope){
    scope.querySelectorAll('.cw-rm[data-rm-cmty]').forEach(function(b){
        b.onclick = async function(){
            if(!confirm('Widget entfernen?')) return;
            await API.del('/admin/community/widgets/' + b.dataset.rmCmty);
            await loadCommunity(); refreshAll();
            if(typeof Toast !== 'undefined') Toast.success('Widget entfernt');
        };
    });
    scope.querySelectorAll('.cw-rm[data-rm-user]').forEach(function(b){
        b.onclick = async function(){
            if(!confirm('Widget entfernen?')) return;
            await API.del('/me/widgets/' + b.dataset.rmUser);
            await loadUserWidgets(); refreshAll();
            if(typeof Toast !== 'undefined') Toast.success('Widget entfernt');
        };
    });
    scope.querySelectorAll('.cw-edit[data-edit-user]').forEach(function(b){
        b.onclick = function(){ openEditor(b.dataset.editUser, b.dataset.type); };
    });
    scope.querySelectorAll('.cw-ev-row[data-event-post]').forEach(function(row){
        row.addEventListener('click', function(e){
            var pid = parseInt(row.getAttribute('data-event-post'), 10) || 0;
            if(!pid) return;
            var drawerOpen = document.getElementById('cw-drawer') && document.getElementById('cw-drawer').classList.contains('cw-d-open');
            if(tryScrollToPostInFeed(pid)){
                e.preventDefault(); e.stopPropagation();
                if(drawerOpen) closeDrawer();
            }
        });
    });
    bindDragDrop(scope);
}

function refreshAll(){
    var w = document.getElementById(WRAP_ID);
    if(w){ w.innerHTML = pinSidebarHtml(); bindAllEvents(w); bindPinAddBtns(w); }
    var dc = document.getElementById(DASH_COL_ID);
    if(dc){ dc.innerHTML = pinSidebarHtml(); bindAllEvents(dc); bindPinAddBtns(dc); }
    refreshDrawer();
    startBoostTicker();
}

async function openCommunityCatalog(){
    await Promise.all([loadCommunityCatalog(), loadCommunity()]);
    var existing = _community.map(function(w){return w.type;});
    showCatalogModal('Community-Widget hinzufuegen', _communityCatalog, existing, async function(type){
        var ok = true;
        try { await API.post('/admin/community/widgets', {widget_type: type}); }
        catch(e) { ok = false; }
        await loadCommunity(); refreshAll();
        if(typeof Toast !== 'undefined'){
            if(ok) Toast.success('Widget hinzugefuegt');
            else Toast.info('Widget bereits vorhanden — wird angezeigt');
        }
    });
}
async function openUserCatalog(){
    await Promise.all([loadUserCatalog(), loadUserWidgets()]);
    var existing = _userWidgets.map(function(w){return w.type;});
    showCatalogModal('Eigenes Widget hinzufuegen', _userCatalog, existing, async function(type){
        var ok = true;
        try { await API.post('/me/widgets' + widParam(), {widget_type: type}); }
        catch(e) { ok = false; }
        await loadUserWidgets(); refreshAll();
        if(typeof Toast !== 'undefined'){
            if(ok) Toast.success('Widget hinzugefuegt');
            else Toast.info('Widget bereits vorhanden — wird angezeigt');
        }
        if(type === 'my_notes' || type === 'quick_links'){
            var fresh = _userWidgets.find(function(w){ return w.type === type; });
            if(fresh) setTimeout(function(){ openEditor(fresh.id, type); }, 200);
        }
    });
}
function showCatalogModal(title, catalog, existing, onPick){
    var html = '<div class="cw-modal" id="cw-modal-cat"><div class="cw-modal-inner"><div class="cw-modal-head"><div style="font-weight:700;font-size:16px">'+esc(title)+'</div><button onclick="document.getElementById(\'cw-modal-cat\').remove()" style="background:none;border:none;font-size:22px;cursor:pointer;color:#64748b">&times;</button></div><div class="cw-modal-body">';
    html += catalog.map(function(c){
        var disabled = existing.indexOf(c.type) >= 0;
        return '<div class="cw-cat-item' + (disabled?' cw-disabled':'') + '" data-add-type="' + c.type + '"><div class="cw-cat-icon">' + c.icon + '</div><div style="flex:1"><div style="font-weight:600;font-size:13px">' + esc(c.label) + (disabled?' &#10003;':'') + '</div><div style="font-size:11px;color:#64748b">' + esc(c.desc) + '</div></div></div>';
    }).join('');
    html += '</div></div></div>';
    var div = document.createElement('div'); div.innerHTML = html;
    document.body.appendChild(div.firstChild);
    document.querySelectorAll('[data-add-type]').forEach(function(el){
        if(el.classList.contains('cw-disabled')) return;
        el.onclick = async function(){
            var modal = document.getElementById('cw-modal-cat'); if(modal) modal.remove();
            await onPick(el.dataset.addType);
        };
    });
}

function openEditor(id, type){
    var w = _userWidgets.find(function(x){ return x.id == id; });
    if(!w) return;
    var cfg = w.config || {};
    var formHtml = '';
    if(type === 'my_notes'){
        formHtml = '<label style="display:block;font-size:12px;color:#64748b;margin-bottom:6px">Notizen</label><textarea class="cw-input" id="cw-ed-text" placeholder="Hier schreiben...">' + esc(cfg.text || '') + '</textarea>';
    } else if(type === 'quick_links'){
        formHtml = '<label style="display:block;font-size:12px;color:#64748b;margin-bottom:6px">Schnell-Links</label><div id="cw-ed-links">' + (cfg.links||[]).map(linkRowHtml).join('') + '</div><button class="cw-add-btn" id="cw-ed-add-link" style="padding:8px;margin-top:6px">+ Link hinzufuegen</button>';
    } else {
        formHtml = '<div class="cw-empty">Dieses Widget hat keine Einstellungen.</div>';
    }
    var html = '<div class="cw-modal" id="cw-modal-ed"><div class="cw-modal-inner"><div class="cw-modal-head"><div style="font-weight:700;font-size:16px">' + esc(w.label) + ' bearbeiten</div><button id="cw-ed-cancel" style="background:none;border:none;font-size:22px;cursor:pointer;color:#64748b">&times;</button></div><div class="cw-modal-body">' + formHtml + '<button class="cw-cta" id="cw-ed-save" style="margin-top:14px">Speichern</button></div></div></div>';
    var div = document.createElement('div'); div.innerHTML = html;
    document.body.appendChild(div.firstChild);
    document.getElementById('cw-ed-cancel').onclick = function(){ document.getElementById('cw-modal-ed').remove(); };
    if(type === 'quick_links'){
        document.getElementById('cw-ed-add-link').onclick = function(){
            var c = document.getElementById('cw-ed-links');
            var d = document.createElement('div'); d.innerHTML = linkRowHtml({});
            c.appendChild(d.firstChild);
            bindLinkRowRemovers();
        };
        bindLinkRowRemovers();
    }
    document.getElementById('cw-ed-save').onclick = async function(){
        var newConfig = {};
        if(type === 'my_notes'){
            newConfig.text = document.getElementById('cw-ed-text').value;
        } else if(type === 'quick_links'){
            var links = [];
            document.querySelectorAll('#cw-ed-links .cw-link-row').forEach(function(row){
                var label = row.querySelector('.cw-link-label').value.trim();
                var url = row.querySelector('.cw-link-url').value.trim();
                if(url) links.push({label: label || url, url: url});
            });
            newConfig.links = links;
        }
        await API.patch('/me/widgets/' + id, {config: newConfig});
        document.getElementById('cw-modal-ed').remove();
        await loadUserWidgets(); refreshAll();
        if(typeof Toast !== 'undefined') Toast.success('Gespeichert');
    };
}
function linkRowHtml(l){
    return '<div class="cw-link-row"><input class="cw-input cw-link-label" placeholder="Label" value="'+esc((l&&l.label)||'')+'"><input class="cw-input cw-link-url" placeholder="https://..." value="'+esc((l&&l.url)||'')+'"><button class="cw-link-rm" type="button">&times;</button></div>';
}
function bindLinkRowRemovers(){
    document.querySelectorAll('.cw-link-rm').forEach(function(b){
        b.onclick = function(){ b.parentNode.remove(); };
    });
}

function pinSidebarHtml(){
    var html = '';
    if(_community.length){
        html += '<div class="cw-section-label">Community</div>';
        html += _community.map(renderCommunityWidget).join('');
    }
    if(isAdmin()){
        html += '<button class="cw-add-btn" id="cw-pin-add-cmty">&#43; Community-Widget</button>';
    }
    if(_userWidgets.length){
        html += '<div class="cw-section-label">Meine Widgets</div>';
        html += _userWidgets.map(renderUserWidget).join('');
    }
    html += '<button class="cw-add-btn" id="cw-pin-add-user">&#43; Mein Widget</button>';
    return html;
}
function bindPinAddBtns(scope){
    var addCmty = scope.querySelector('#cw-pin-add-cmty');
    if(addCmty) addCmty.onclick = openCommunityCatalog;
    var addUser = scope.querySelector('#cw-pin-add-user');
    if(addUser) addUser.onclick = openUserCatalog;
}

async function attachToPage(){
    var path = location.pathname;
    if(!isDrawerRoute(path)){
        removeAll();
        document.body.removeAttribute('data-cw-pinned');
        return;
    }

    await Promise.all([loadCommunity(), loadUserWidgets()]);

    if(isDashRoute(path)){
        var shell = document.querySelector('.wa-shell');
        if(shell){
            document.body.setAttribute('data-cw-pinned', '1');
            var col = document.getElementById(DASH_COL_ID);
            if(!col){
                col = document.createElement('aside');
                col.id = DASH_COL_ID; col.className = 'cw-on';
                shell.appendChild(col);
            }
            col.innerHTML = pinSidebarHtml();
            bindAllEvents(col);
            bindPinAddBtns(col);
        } else {
            document.body.removeAttribute('data-cw-pinned');
        }
        var fw = document.getElementById(WRAP_ID); if(fw) fw.remove();
    }
    else if(isPinRoute(path)){
        document.body.setAttribute('data-cw-pinned', '1');
        var existing = document.getElementById(WRAP_ID);
        if(!existing){
            existing = document.createElement('aside');
            existing.id = WRAP_ID; existing.className = 'cw-on';
            document.body.appendChild(existing);
        }
        existing.innerHTML = pinSidebarHtml();
        bindAllEvents(existing);
        bindPinAddBtns(existing);
        var dc = document.getElementById(DASH_COL_ID); if(dc) dc.remove();
    }
    else {
        document.body.removeAttribute('data-cw-pinned');
        ['cw-wrap', DASH_COL_ID].forEach(function(id){var e=document.getElementById(id);if(e)e.remove();});
    }

    placeToggle();
    startBoostTicker();
}

function placeToggle(){
    var container;
    if(location.pathname === '/dashboard'){ container = document.querySelector('.wa-ct'); }
    if(!container) container = document.querySelector('.page-content') || document.body;

    if(document.getElementById(TOGGLE_ID) && container.contains(document.getElementById(TOGGLE_ID))) return;
    var old = document.getElementById(TOGGLE_ID); if(old) old.remove();

    var btn = document.createElement('button');
    btn.id = TOGGLE_ID;
    btn.className = 'cw-pulse';
    btn.innerHTML = '&#9881;';
    btn.title = 'Widgets';
    btn.onclick = openDrawer;
    if(container === document.body){ btn.style.cssText = 'position:fixed;bottom:90px;right:24px;top:auto'; }
    container.appendChild(btn);
    if(container !== document.body){
        var pos = window.getComputedStyle(container).position;
        if(pos === 'static') container.style.position = 'relative';
    }
    setTimeout(function(){ btn.classList.remove('cw-pulse'); }, 4000);
}

function removeAll(){
    [WRAP_ID, DASH_COL_ID, TOGGLE_ID, 'cw-drawer', 'cw-backdrop'].forEach(function(id){
        var e = document.getElementById(id); if(e) e.remove();
    });
}

function openDrawer(){
    var d = document.getElementById('cw-drawer');
    if(!d){
        d = document.createElement('div'); d.id = 'cw-drawer';
        var bd = document.createElement('div'); bd.id = 'cw-backdrop';
        bd.onclick = closeDrawer;
        document.body.appendChild(bd); document.body.appendChild(d);
    }
    d.innerHTML = drawerHtml();
    bindAllEvents(d); bindTabEvents(d);
    setTimeout(function(){
        d.classList.add('cw-d-open');
        document.getElementById('cw-backdrop').classList.add('cw-d-open');
    }, 10);
    startBoostTicker();
}
function closeDrawer(){
    var d = document.getElementById('cw-drawer'); var bd = document.getElementById('cw-backdrop');
    if(d) d.classList.remove('cw-d-open'); if(bd) bd.classList.remove('cw-d-open');
}

async function init(){
    if(typeof State === 'undefined' || !State.user) return;
    if(State.user.role === 'superadmin') return;
    injectCSS();
    await attachToPage();
}

var _lastPath = '';
setInterval(function(){
    if(typeof State === 'undefined' || !State.user) return;
    var wid = getCurrentWebappId();
    var widChanged = wid !== _lastWebappId;
    _lastWebappId = wid;
    if(location.pathname !== _lastPath){
        _lastPath = location.pathname;
        if(isDrawerRoute(location.pathname)){ init(); }
        else { removeAll(); }
    } else if(widChanged && isDrawerRoute(location.pathname)){
        init();
    } else if(isDrawerRoute(location.pathname)){
        var pinExpected = isPinRoute(location.pathname) || isDashRoute(location.pathname);
        if(pinExpected){
            var hasWrap = document.getElementById(WRAP_ID) || document.getElementById(DASH_COL_ID);
            if(!hasWrap) attachToPage();
        }
        if(!document.getElementById(TOGGLE_ID)) placeToggle();
    }
}, 500);
})();
