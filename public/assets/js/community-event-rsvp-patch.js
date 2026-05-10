/**
 * glulando — Community Event RSVP Patch v1.0
 * Injiziert RSVP-Buttons (Zusagen / Vielleicht / Absagen) auf der Post-Detail-Seite
 * fuer Posts mit metadata.event.rsvp_enabled = true.
 *
 * Quelle der Daten: GET /api/v1/posts/{id} -> post.event { starts_at, duration_min,
 *                   location, location_type, rsvp_counts, my_rsvp }
 * Aktion:           POST /api/v1/posts/{id}/rsvp { status: going|maybe|declined|cancel }
 *
 * Kein Eingriff in community-post-detail.js — nur DOM-Beobachtung + Inject.
 */
(function(){
'use strict';

var POLL_MS = 600;
var _injectedFor = null;
var _loading = false;

function injectCSS(){
    if(document.getElementById('ev-rsvp-css')) return;
    var s = document.createElement('style'); s.id = 'ev-rsvp-css';
    s.textContent = [
        '.ev-rsvp-block{margin-top:12px;padding:14px;background:#f8fafc;border:1px solid #e2e8f0;border-radius:12px}',
        '.ev-rsvp-meta{display:flex;align-items:center;gap:10px;margin-bottom:12px;font-size:13px;color:#1e293b}',
        '.ev-rsvp-meta .ev-ic{font-size:18px;flex-shrink:0}',
        '.ev-rsvp-meta .ev-when{font-weight:700}',
        '.ev-rsvp-meta .ev-loc{color:#64748b;font-size:12px}',
        '.ev-rsvp-bar{display:grid;grid-template-columns:repeat(3,1fr);gap:8px}',
        '.ev-rsvp-btn{min-height:44px;padding:10px 8px;border:1.5px solid #e2e8f0;background:#fff;border-radius:10px;cursor:pointer;font-size:13px;font-weight:600;color:#475569;display:flex;flex-direction:column;align-items:center;justify-content:center;gap:2px;line-height:1.2;transition:all .12s;-webkit-tap-highlight-color:transparent}',
        '.ev-rsvp-btn:hover{border-color:#cbd5e1;background:#f1f5f9}',
        '.ev-rsvp-btn:active{transform:scale(.97)}',
        '.ev-rsvp-btn[disabled]{opacity:.55;cursor:wait}',
        '.ev-rsvp-btn .ev-cnt{font-size:11px;color:#94a3b8;font-weight:500}',
        '.ev-rsvp-btn.is-active{color:#fff;border-color:transparent}',
        '.ev-rsvp-btn.is-active .ev-cnt{color:rgba(255,255,255,.85)}',
        '.ev-rsvp-btn[data-rsvp="going"].is-active{background:#10b981}',
        '.ev-rsvp-btn[data-rsvp="maybe"].is-active{background:#f59e0b}',
        '.ev-rsvp-btn[data-rsvp="declined"].is-active{background:#94a3b8}',
        '.ev-rsvp-hint{margin-top:8px;font-size:11px;color:#94a3b8;text-align:center}',
        '@media(max-width:380px){.ev-rsvp-btn{font-size:12px;padding:8px 4px}}'
    ].join('\n');
    document.head.appendChild(s);
}

function fmtWhen(iso, durMin){
    try{
        var d = new Date(iso);
        if(isNaN(d.getTime())) return iso || '';
        var pad = function(n){ return n < 10 ? '0' + n : '' + n; };
        var datum = pad(d.getDate()) + '.' + pad(d.getMonth() + 1) + '.' + d.getFullYear();
        var zeit = pad(d.getHours()) + ':' + pad(d.getMinutes());
        var out = datum + ' \u00b7 ' + zeit + ' Uhr';
        if(durMin && durMin > 0) out += ' (' + durMin + ' Min)';
        return out;
    }catch(_){ return iso || ''; }
}

function locLabel(ev){
    var t = ev.location_type || 'online';
    var icon = t === 'online' ? '\uD83D\uDCBB' : t === 'offline' ? '\uD83D\uDCCD' : '\uD83D\uDD17';
    var label = t === 'online' ? 'Online' : t === 'offline' ? 'Vor Ort' : 'Hybrid';
    if(ev.location) label += ' \u00b7 ' + ev.location;
    return icon + ' ' + label;
}

function renderBlock(ev){
    var counts = ev.rsvp_counts || {};
    var mine = ev.my_rsvp || null;
    var btn = function(key, label, emoji){
        var c = counts[key] || 0;
        var active = mine === key ? ' is-active' : '';
        return '<button type="button" class="ev-rsvp-btn' + active + '" data-rsvp="' + key + '">' +
               '<span>' + emoji + ' ' + label + '</span>' +
               '<span class="ev-cnt">' + c + '</span></button>';
    };
    var hint = mine
        ? 'Deine Antwort: <strong>' + (mine === 'going' ? 'Zugesagt' : mine === 'maybe' ? 'Vielleicht' : 'Abgesagt') + '</strong> \u00b7 erneut tippen zum Zur\u00fccknehmen'
        : 'Sag Bescheid, ob du dabei bist \u2014 du bekommst rechtzeitig eine Erinnerung.';
    return '<div class="ev-rsvp-block" data-ev-block="1">' +
           '<div class="ev-rsvp-meta">' +
               '<span class="ev-ic">\uD83D\uDCC5</span>' +
               '<div><div class="ev-when">' + fmtWhen(ev.starts_at, ev.duration_min) + '</div>' +
               '<div class="ev-loc">' + locLabel(ev) + '</div></div>' +
           '</div>' +
           '<div class="ev-rsvp-bar">' +
               btn('going', 'Zusagen', '\u2705') +
               btn('maybe', 'Vielleicht', '\uD83E\uDD14') +
               btn('declined', 'Absagen', '\u274C') +
           '</div>' +
           '<div class="ev-rsvp-hint">' + hint + '</div>' +
           '</div>';
}

function bindClicks(block, postId, ev){
    block.querySelectorAll('.ev-rsvp-btn').forEach(function(btn){
        btn.addEventListener('click', async function(){
            if(btn.disabled) return;
            var status = btn.getAttribute('data-rsvp');
            var current = ev.my_rsvp || null;
            var sendStatus = current === status ? 'cancel' : status;
            block.querySelectorAll('.ev-rsvp-btn').forEach(function(b){ b.disabled = true; });
            try{
                var r = await API.post('/posts/' + postId + '/rsvp', { status: sendStatus });
                var data = (r && (r.data || r)) || {};
                ev.rsvp_counts = data.counts || ev.rsvp_counts || {};
                ev.my_rsvp     = data.my_rsvp || null;
                var fresh = document.createElement('div');
                fresh.innerHTML = renderBlock(ev);
                var newBlock = fresh.firstChild;
                block.parentNode.replaceChild(newBlock, block);
                bindClicks(newBlock, postId, ev);
                if(typeof Toast !== 'undefined'){
                    if(sendStatus === 'cancel') Toast.success('R\u00fcckmeldung entfernt');
                    else if(sendStatus === 'going') Toast.success('Zugesagt \u2014 du bekommst eine Erinnerung');
                    else if(sendStatus === 'maybe') Toast.success('Als Vielleicht gespeichert');
                    else Toast.success('Abgesagt');
                }
            }catch(e){
                block.querySelectorAll('.ev-rsvp-btn').forEach(function(b){ b.disabled = false; });
                if(typeof Toast !== 'undefined') Toast.error('Konnte nicht gespeichert werden');
            }
        });
    });
}

function findAnchor(){
    // Erste card-body ist der Post selbst (community-post-detail.js Layout).
    var firstCard = document.querySelector('.card .card-body');
    if(!firstCard) return null;
    if(firstCard.querySelector('[data-ev-block="1"]')) return null;
    return firstCard;
}

async function tryInject(postId){
    if(_loading) return;
    var anchor = findAnchor();
    if(!anchor) return;
    _loading = true;
    try{
        var data = await API.get('/posts/' + postId);
        var post = data && data.post;
        if(!post || !post.event || !post.event.rsvp_enabled) { _injectedFor = postId; return; }
        // Anchor erneut pruefen (DOM koennte sich waehrend des Calls geaendert haben)
        anchor = findAnchor();
        if(!anchor) return;
        var holder = document.createElement('div');
        holder.innerHTML = renderBlock(post.event);
        var block = holder.firstChild;
        anchor.appendChild(block);
        bindClicks(block, postId, post.event);
        _injectedFor = postId;
    }catch(e){
        // bei Fehler nicht permanent als injected markieren -> Retry beim naechsten Tick
    }finally{
        _loading = false;
    }
}

function tick(){
    var m = location.pathname.match(/^\/posts\/(\d+)\/?$/);
    if(!m){
        if(_injectedFor !== null) _injectedFor = null;
        return;
    }
    var postId = m[1];
    if(_injectedFor === postId && document.querySelector('[data-ev-block="1"]')) return;
    if(_injectedFor === postId && !document.querySelector('[data-ev-block="1"]')){
        // Re-Render durch SPA-Navigation -> erneut injecten
        _injectedFor = null;
    }
    tryInject(postId);
}

function init(){
    if(typeof API === 'undefined') return setTimeout(init, 300);
    injectCSS();
    setInterval(tick, POLL_MS);
}

if(document.readyState === 'loading'){
    document.addEventListener('DOMContentLoaded', init);
} else {
    init();
}
})();
