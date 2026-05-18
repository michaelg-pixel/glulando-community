/**
 * glulando — Community Feed Event Card v1.1 (2026-05-18)
 *
 * Rendert Event-Box (Datum + Ort + RSVP-Buttons) im Hauptfeed unter dem
 * Post-Content. Pendant zu community-event-rsvp-patch.js (das nur auf
 * /posts/{id} wirkt).
 *
 * v1.1: + WhatsApp-Feed (.wfc-card.feed-post / .wfc-stats) zusaetzlich zu
 *        Card-Feed (.cf-card.feed-post / .cf-card-stats) unterstuetzt.
 *        Selektor jetzt nur noch .feed-post[data-post-id], Anchor wird
 *        zur Laufzeit anhand der vorhandenen Stats-Klasse aufgeloest.
 * v1.0: Initial.
 *
 * Datenquelle:
 *  1) API.get('/feed') Response wird gehookt -> Event-Daten in EVT_CACHE
 *  2) Fallback: GET /posts/{id} wenn Cache leer (SPA-Reload, Direct-Link)
 *
 * RSVP-Action: POST /posts/{id}/rsvp { status: going|maybe|declined|cancel }
 *
 * Greift NICHT in community-feed-cards.js / member-wa-feed-cards-patch.js ein.
 */
(function(){
'use strict';

var EVT_CACHE = {};        // postId -> event-Object
var MOUNTED   = {};        // postId -> true (verhindert Doppel-Inject)
var FETCHING  = {};        // postId -> true (Fallback-Race-Schutz)

function injectCSS(){
    if(document.getElementById('cf-ev-css')) return;
    var s = document.createElement('style'); s.id = 'cf-ev-css';
    s.textContent = [
        '.cf-ev-box{margin:10px 12px 0;padding:12px;background:#f8fafc;border:1px solid #e2e8f0;border-radius:10px}',
        '.cf-ev-meta{display:flex;align-items:flex-start;gap:10px;margin-bottom:10px;font-size:13px;color:#1e293b}',
        '.cf-ev-ic{font-size:18px;flex-shrink:0;line-height:1.2}',
        '.cf-ev-when{font-weight:700;line-height:1.2}',
        '.cf-ev-loc{color:#64748b;font-size:12px;margin-top:2px;word-break:break-word}',
        '.cf-ev-bar{display:grid;grid-template-columns:repeat(3,1fr);gap:6px}',
        '.cf-ev-btn{min-height:42px;padding:8px 6px;border:1.5px solid #e2e8f0;background:#fff;border-radius:9px;cursor:pointer;font-size:12px;font-weight:600;color:#475569;display:flex;flex-direction:column;align-items:center;justify-content:center;gap:1px;line-height:1.15;transition:all .12s;-webkit-tap-highlight-color:transparent;font-family:inherit}',
        '.cf-ev-btn:hover{border-color:#cbd5e1;background:#f1f5f9}',
        '.cf-ev-btn:active{transform:scale(.97)}',
        '.cf-ev-btn[disabled]{opacity:.55;cursor:wait}',
        '.cf-ev-cnt{font-size:10px;color:#94a3b8;font-weight:500}',
        '.cf-ev-btn.on{color:#fff;border-color:transparent}',
        '.cf-ev-btn.on .cf-ev-cnt{color:rgba(255,255,255,.85)}',
        '.cf-ev-btn[data-rsvp="going"].on{background:#10b981}',
        '.cf-ev-btn[data-rsvp="maybe"].on{background:#f59e0b}',
        '.cf-ev-btn[data-rsvp="declined"].on{background:#94a3b8}',
        '@media(max-width:640px){.cf-ev-box{margin:8px 10px 0;padding:10px}.cf-ev-btn{font-size:11px;padding:7px 4px}}',
    ].join('\n');
    document.head.appendChild(s);
}

function esc(s){ return !s?'':String(s).replace(/[&<>"']/g,function(c){return{'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c];}); }

function fmtWhen(iso, durMin){
    try{
        var d = new Date(iso);
        if(isNaN(d.getTime())) return iso || '';
        var p = function(n){ return n<10?'0'+n:''+n; };
        var datum = p(d.getDate())+'.'+p(d.getMonth()+1)+'.'+d.getFullYear();
        var zeit  = p(d.getHours())+':'+p(d.getMinutes());
        var out   = datum+' \u00b7 '+zeit+' Uhr';
        if(durMin && durMin>0) out += ' ('+durMin+' Min)';
        return out;
    }catch(_){ return iso || ''; }
}

function locLabel(ev){
    var t = ev.location_type || 'online';
    var icon  = t==='online' ? '\uD83D\uDCBB' : t==='offline' ? '\uD83D\uDCCD' : '\uD83D\uDD17';
    var label = t==='online' ? 'Online'      : t==='offline' ? 'Vor Ort'      : 'Hybrid';
    if(ev.location) label += ' \u00b7 '+esc(ev.location);
    return icon+' '+label;
}

function renderBox(ev){
    var counts = ev.rsvp_counts || {};
    var mine   = ev.my_rsvp || null;
    var btn = function(key, label, emoji){
        var c = counts[key] || 0;
        var on = mine===key ? ' on' : '';
        return '<button type="button" class="cf-ev-btn'+on+'" data-rsvp="'+key+'">'+
               '<span>'+emoji+' '+label+'</span><span class="cf-ev-cnt">'+c+'</span></button>';
    };
    var bar = ev.rsvp_enabled
        ? ('<div class="cf-ev-bar">'+btn('going','Zusagen','\u2705')+btn('maybe','Vielleicht','\uD83E\uDD14')+btn('declined','Absagen','\u274C')+'</div>')
        : '';
    return '<div class="cf-ev-box" data-cf-ev="1">'+
           '<div class="cf-ev-meta"><span class="cf-ev-ic">\uD83D\uDCC5</span>'+
               '<div><div class="cf-ev-when">'+esc(fmtWhen(ev.starts_at, ev.duration_min))+'</div>'+
               '<div class="cf-ev-loc">'+locLabel(ev)+'</div></div>'+
           '</div>'+bar+'</div>';
}

function bindClicks(box, postId, ev){
    box.querySelectorAll('.cf-ev-btn').forEach(function(b){
        b.addEventListener('click', async function(e){
            e.stopPropagation();
            if(b.disabled) return;
            var status  = b.getAttribute('data-rsvp');
            var current = ev.my_rsvp || null;
            var send    = current===status ? 'cancel' : status;
            box.querySelectorAll('.cf-ev-btn').forEach(function(x){ x.disabled = true; });
            try{
                var r = await API.post('/posts/'+postId+'/rsvp', { status: send });
                var d = (r && (r.data || r)) || {};
                ev.rsvp_counts = d.counts  || ev.rsvp_counts || {};
                ev.my_rsvp     = d.my_rsvp || null;
                EVT_CACHE[postId] = ev;
                var holder = document.createElement('div');
                holder.innerHTML = renderBox(ev);
                var fresh = holder.firstChild;
                box.parentNode.replaceChild(fresh, box);
                bindClicks(fresh, postId, ev);
                if(typeof Toast!=='undefined'){
                    if(send==='cancel')        Toast.success('R\u00fcckmeldung entfernt');
                    else if(send==='going')    Toast.success('Zugesagt');
                    else if(send==='maybe')    Toast.success('Als Vielleicht gespeichert');
                    else                        Toast.success('Abgesagt');
                }
            }catch(_){
                box.querySelectorAll('.cf-ev-btn').forEach(function(x){ x.disabled = false; });
                if(typeof Toast!=='undefined') Toast.error('Konnte nicht gespeichert werden');
            }
        });
    });
}

/* v1.1: Anchor flexibel - Card-Feed nutzt .cf-card-stats, WA-Feed nutzt .wfc-stats */
function findAnchor(card){
    return card.querySelector(':scope > .cf-card-stats')
        || card.querySelector(':scope > .wfc-stats')
        || null;
}

function inject(card, postId, ev){
    if(MOUNTED[postId]) return;
    if(!ev || !ev.starts_at) return;
    if(card.querySelector(':scope > [data-cf-ev="1"]')) { MOUNTED[postId] = true; return; }
    var anchor = findAnchor(card);
    var holder = document.createElement('div');
    holder.innerHTML = renderBox(ev);
    var box = holder.firstChild;
    if(anchor) card.insertBefore(box, anchor);
    else card.appendChild(box);
    bindClicks(box, postId, ev);
    MOUNTED[postId] = true;
}

async function fetchEvent(postId){
    if(FETCHING[postId]) return null;
    FETCHING[postId] = true;
    try{
        var r = await API.get('/posts/'+postId);
        var p = r && r.post;
        return (p && p.event) || null;
    }catch(_){ return null; }
    finally{ FETCHING[postId] = false; }
}

function scan(root){
    /* v1.1: matched .cf-card.feed-post UND .wfc-card.feed-post */
    var cards = (root || document).querySelectorAll('.feed-post[data-post-id]');
    cards.forEach(function(card){
        var pid = parseInt(card.getAttribute('data-post-id'), 10) || 0;
        if(!pid || MOUNTED[pid]) return;
        var ev = EVT_CACHE[pid];
        if(ev){ inject(card, pid, ev); return; }
        fetchEvent(pid).then(function(fresh){
            if(!fresh) return;
            EVT_CACHE[pid] = fresh;
            if(card.isConnected) inject(card, pid, fresh);
        });
    });
}

function hookFeedAPI(){
    if(typeof API === 'undefined' || !API.get || API.__cfEvHooked) return;
    var orig = API.get.bind(API);
    API.get = function(url){
        var p = orig.apply(API, arguments);
        if(typeof url === 'string' && (url === '/feed' || url.indexOf('/feed?') === 0 || url.indexOf('/feed/bookmarks') === 0)){
            Promise.resolve(p).then(function(data){
                var posts = (data && data.posts) || [];
                posts.forEach(function(post){
                    if(post && post.event && post.id) EVT_CACHE[post.id] = post.event;
                });
                setTimeout(scan, 50);
                setTimeout(scan, 250);
                setTimeout(scan, 800);
            }).catch(function(){});
        }
        return p;
    };
    API.__cfEvHooked = true;
}

var _scanT = null;
function scheduleScan(){
    clearTimeout(_scanT);
    _scanT = setTimeout(function(){ scan(); }, 80);
}

function init(){
    if(typeof API === 'undefined') return setTimeout(init, 300);
    injectCSS();
    hookFeedAPI();
    new MutationObserver(scheduleScan).observe(document.body, { childList: true, subtree: true });
    setTimeout(scan, 500);
    setTimeout(scan, 1500);
}

if(document.readyState === 'loading'){
    document.addEventListener('DOMContentLoaded', init);
} else {
    init();
}
})();
