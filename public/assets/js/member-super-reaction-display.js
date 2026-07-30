/**
 * member-super-reaction-display.js v1.3
 * Visualisiert Super-Reaktionen auf Posts.
 *
 * v1.3 (Jul 2026): Badge war absolut positioniert (top/right) und lag ohne
 *   Boost-Ribbon direkt ueber den Header-Icons (Kommentar/Tag). Neu — analog
 *   zur Krone in member-post-boost-cf-patch v1.2.2: statische Platzierung.
 *   - Boost-Ribbon vorhanden -> Chip wird IN das Ribbon gehaengt (wie zuvor optisch)
 *   - kein Ribbon -> eigene schmale, rechtsbuendige Zeile als erstes Kind
 *   - rehome() im 1500ms-Scan haelt die Position korrekt, wenn das Ribbon
 *     spaeter erscheint oder verschwindet.
 * v1.2: Event 'gl:super-reaction' + optimistisches Rendern (sofort sichtbar).
 * v1.1: Badge-Position korrigiert.
 */
(function(){
'use strict';
if(typeof API==='undefined') return;

var processed = new Set();
var pendingIds = new Set();
var fetchTimer = null;

function injectCSS(){
    if(document.getElementById('m-sr-css')) return;
    var s = document.createElement('style');
    s.id = 'm-sr-css';
    s.textContent = [
        '.m-sr-row{display:flex;justify-content:flex-end;align-items:center;',
        'padding:6px 10px 0;box-sizing:border-box;width:100%}',
        '.m-sr-mark{background:linear-gradient(135deg,#FFD700,#FF6B35);color:#fff;',
        'padding:3px 10px;border-radius:12px;font-size:11.5px;font-weight:800;',
        'box-shadow:0 2px 8px rgba(255,107,53,.35);',
        'display:inline-flex;align-items:center;gap:4px;line-height:1;',
        'letter-spacing:.2px;white-space:nowrap;',
        'animation:m-sr-glow 2.4s ease-in-out infinite}',
        '.m-pb-crown .m-sr-mark{margin-left:8px;padding:2px 8px;font-size:10.5px}',
        '.m-sr-mark .m-sr-spark{animation:m-sr-spin 3s linear infinite;display:inline-block;font-size:12px}',
        '@keyframes m-sr-glow{0%,100%{box-shadow:0 2px 8px rgba(255,107,53,.35)}',
        '50%{box-shadow:0 3px 14px rgba(255,215,0,.6)}}',
        '@keyframes m-sr-spin{0%,100%{transform:rotate(0)}25%{transform:rotate(20deg)}75%{transform:rotate(-20deg)}}',
        '@keyframes m-sr-pop{0%{transform:scale(.4);opacity:0}60%{transform:scale(1.12)}100%{transform:scale(1);opacity:1}}',
        '.m-sr-new{animation:m-sr-pop .32s cubic-bezier(.34,1.56,.64,1)}',
        '@media (max-width:480px){.m-sr-mark{padding:3px 8px;font-size:11px}',
        '.m-sr-row{padding:5px 8px 0}.m-sr-mark .m-sr-spark{font-size:11px}}',
        '.m-sr-line{margin:6px 12px 0;padding:6px 10px;',
        'background:linear-gradient(135deg,rgba(255,215,0,.12),rgba(255,107,53,.1));',
        'border-radius:8px;font-size:11.5px;color:#92400e;font-weight:600;',
        'display:flex;align-items:center;gap:6px;line-height:1.3}',
        '.m-sr-line .m-sr-ico{font-size:13px;flex-shrink:0}',
        '@media (prefers-color-scheme: dark){.m-sr-line{color:#fbbf24;',
        'background:linear-gradient(135deg,rgba(255,215,0,.18),rgba(255,107,53,.15))}}',
    ].join('');
    document.head.appendChild(s);
}

function escHtml(s){
    return String(s||'').replace(/[&<>"']/g, function(c){
        return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c];
    });
}

function findCard(postId){
    return document.querySelector('[data-post-id="' + postId + '"]');
}

// v1.3: Chip statisch platzieren — im Boost-Ribbon oder in eigener Zeile
function placeMark(card, mark){
    var crown = card.querySelector('.m-pb-crown');
    if(crown){
        if(mark.parentNode !== crown) crown.appendChild(mark);
        var emptyRow = card.querySelector('.m-sr-row');
        if(emptyRow && !emptyRow.querySelector('.m-sr-mark')) emptyRow.remove();
        return;
    }
    var row = card.querySelector('.m-sr-row');
    if(!row){
        row = document.createElement('div');
        row.className = 'm-sr-row';
        card.insertBefore(row, card.firstChild);
    }
    if(mark.parentNode !== row) row.appendChild(mark);
    if(card.firstChild !== row) card.insertBefore(row, card.firstChild);
}

function buildMark(card, count, isNew){
    var old = card.querySelector('.m-sr-mark');
    if(old) old.remove();
    var mark = document.createElement('span');
    mark.className = 'm-sr-mark' + (isNew ? ' m-sr-new' : '');
    mark.title = count + ' Super-Reaktion' + (count === 1 ? '' : 'en');
    mark.innerHTML = '<span class="m-sr-spark">\u{2728}</span>' + (count > 1 ? count : 'Super');
    placeMark(card, mark);
}

function buildLine(card, txt, isNew){
    var old = card.querySelector('.m-sr-line');
    if(old) old.remove();
    var line = document.createElement('div');
    line.className = 'm-sr-line' + (isNew ? ' m-sr-new' : '');
    line.innerHTML = '<span class="m-sr-ico">\u{2728}</span><span>' + escHtml(txt) + '</span>';
    var anchor = card.querySelector('.wfc-actions') ||
                 card.querySelector('.cf-card-actions') ||
                 card.querySelector('.wa-reactions') ||
                 card.querySelector('.post-actions');
    if(anchor && anchor.parentNode) anchor.parentNode.insertBefore(line, anchor);
    else card.appendChild(line);
}

// v1.3: Position korrigieren wenn Ribbon spaeter kommt/geht
function rehomeMarks(){
    document.querySelectorAll('.m-sr-mark').forEach(function(mark){
        var card = mark.closest('[data-post-id]');
        if(card) placeMark(card, mark);
    });
}

function scheduleFetch(){
    if(fetchTimer) return;
    fetchTimer = setTimeout(function(){
        fetchTimer = null;
        var ids = Array.from(pendingIds);
        pendingIds.clear();
        if(!ids.length) return;
        while(ids.length){ doFetch(ids.splice(0, 50)); }
    }, 250);
}

async function doFetch(ids){
    try{
        var res = await API.get('/posts/super-reactions?ids=' + ids.join(','));
        var posts = (res && res.posts) || {};
        ids.forEach(function(id){
            var info = posts[String(id)];
            if(info && info.count > 0) renderForPost(id, info);
        });
    } catch(e){ /* silent */ }
}

function renderForPost(postId, info){
    var card = findCard(postId);
    if(!card) return;
    buildMark(card, info.count, false);
    if((info.users && info.users.length) || info.my){
        var names = (info.users || []).slice(0, 3).map(function(u){ return u.name; });
        var rest = info.count - names.length;
        var txt = info.my
            ? (info.count === 1 ? 'Du hast super-reagiert'
                                : 'Du und ' + (info.count - 1) + ' weitere haben super-reagiert')
            : 'Super-reagiert von ' + names.join(', ') + (rest > 0 ? ' +' + rest : '');
        buildLine(card, txt, false);
    }
}

function renderOptimistic(postId){
    var card = findCard(postId);
    if(!card) return;
    var cur = card.querySelector('.m-sr-mark');
    var count = 1;
    if(cur){
        var n = parseInt(String(cur.textContent).replace(/\D/g, ''), 10);
        count = (isNaN(n) ? 1 : n) + 1;
    }
    buildMark(card, count, true);
    buildLine(card, count === 1 ? 'Du hast super-reagiert'
                                : 'Du und ' + (count - 1) + ' weitere haben super-reagiert', true);
}

function refreshPost(postId){
    var id = parseInt(postId, 10);
    if(!id) return;
    var card = findCard(id);
    if(card) card.removeAttribute('data-sr-checked');
    [400, 1500].forEach(function(t){
        setTimeout(function(){
            processed.delete(id);
            pendingIds.add(id);
            scheduleFetch();
        }, t);
    });
}

function scanForPosts(){
    document.querySelectorAll('[data-post-id]:not([data-sr-checked])').forEach(function(c){
        c.setAttribute('data-sr-checked', '1');
        var id = parseInt(c.getAttribute('data-post-id'), 10);
        if(!id || processed.has(id)) return;
        processed.add(id);
        pendingIds.add(id);
    });
    if(pendingIds.size) scheduleFetch();
}

function onSuperReaction(postId){
    injectCSS();
    renderOptimistic(postId);
    refreshPost(postId);
}

function init(){
    if(typeof State === 'undefined' || !State.user) return;
    injectCSS();
    scanForPosts();
    setInterval(function(){ scanForPosts(); rehomeMarks(); }, 1500);

    // Fallback-Hook falls das Event nicht gefeuert wird
    if(typeof window.API !== 'undefined' && window.API.post){
        var origPost = window.API.post;
        window.API.post = function(){
            var args = arguments;
            var p = origPost.apply(this, args);
            try{
                var m = String(args[0] || '').match(/\/posts\/(\d+)\/super-like/);
                if(m){
                    var pid = parseInt(m[1], 10);
                    Promise.resolve(p).then(function(){ onSuperReaction(pid); }).catch(function(){});
                }
            } catch(e){}
            return p;
        };
    }
}

window.GLSuperReaction = { applied: onSuperReaction, refresh: refreshPost };
document.addEventListener('gl:super-reaction', function(e){
    var pid = e && e.detail && e.detail.postId;
    if(pid) onSuperReaction(pid);
});

var bootInt = setInterval(function(){
    if(typeof State !== 'undefined' && State.user){
        clearInterval(bootInt);
        init();
    }
}, 500);
setTimeout(function(){ clearInterval(bootInt); }, 30000);

})();
