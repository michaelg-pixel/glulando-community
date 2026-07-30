/**
 * member-super-reaction-display.js v1.2
 * Visualisiert Super-Reaktionen auf Posts:
 *  - Goldener funkelnder Marker oben rechts INNERHALB der Post-Card
 *  - Kleine Zeile unter dem Post-Body: "Super-reagiert von X, Y"
 *
 * v1.2 (Jul 2026): Fix — Badge erschien erst nach Seiten-Refresh.
 *   Ursache: Anzeige haing allein am API.post-Monkey-Patch. Mehrere Skripte
 *   (gamification-post-refresh-patch, member-perks-active) wrappen API.post;
 *   je nach Boot-Reihenfolge wurde der Hook ueberschrieben -> kein Re-Fetch.
 *   Fix: (a) oeffentliches Event 'gl:super-reaction' + window.GLSuperReaction API,
 *        (b) optimistisches Rendern -> Badge sofort sichtbar, danach Korrektur
 *            durch echten Fetch. API.post-Hook bleibt als Fallback.
 * v1.1: Badge-Position korrigiert (top:8px statt -8px wegen overflow:hidden).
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
        '[data-post-id]{position:relative}',
        '.m-sr-mark{position:absolute;top:8px;right:8px;z-index:5;',
        'background:linear-gradient(135deg,#FFD700,#FF6B35);color:#fff;',
        'padding:4px 10px;border-radius:14px;font-size:12px;font-weight:800;',
        'box-shadow:0 2px 8px rgba(255,107,53,.35);',
        'display:inline-flex;align-items:center;gap:4px;line-height:1;',
        'letter-spacing:.2px;',
        'animation:m-sr-glow 2.4s ease-in-out infinite}',
        '.m-sr-mark .m-sr-spark{animation:m-sr-spin 3s linear infinite;display:inline-block;font-size:13px}',
        '@keyframes m-sr-glow{0%,100%{box-shadow:0 2px 8px rgba(255,107,53,.35)}',
        '50%{box-shadow:0 3px 14px rgba(255,215,0,.6)}}',
        '@keyframes m-sr-spin{0%,100%{transform:rotate(0)}25%{transform:rotate(20deg)}75%{transform:rotate(-20deg)}}',
        '@keyframes m-sr-pop{0%{transform:scale(.4);opacity:0}60%{transform:scale(1.12)}100%{transform:scale(1);opacity:1}}',
        '.m-sr-new{animation:m-sr-pop .32s cubic-bezier(.34,1.56,.64,1)}',
        '@media (max-width:480px){.m-sr-mark{top:6px;right:6px;padding:3px 8px;font-size:11px;border-radius:12px}.m-sr-mark .m-sr-spark{font-size:12px}}',
        '.m-sr-line{margin:6px 12px 0;padding:6px 10px;',
        'background:linear-gradient(135deg,rgba(255,215,0,.12),rgba(255,107,53,.1));',
        'border-radius:8px;font-size:11.5px;color:#92400e;font-weight:600;',
        'display:flex;align-items:center;gap:6px;line-height:1.3}',
        '.m-sr-line .m-sr-ico{font-size:13px;flex-shrink:0}',
        '.m-sr-line a{color:#92400e;text-decoration:none;font-weight:700}',
        '@media (prefers-color-scheme: dark){.m-sr-line{color:#fbbf24;background:linear-gradient(135deg,rgba(255,215,0,.18),rgba(255,107,53,.15))}.m-sr-line a{color:#fbbf24}}',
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

function buildMark(card, count, isNew){
    var old = card.querySelector('.m-sr-mark');
    if(old) old.remove();
    var mark = document.createElement('div');
    mark.className = 'm-sr-mark' + (isNew ? ' m-sr-new' : '');
    mark.title = count + ' Super-Reaktion' + (count === 1 ? '' : 'en');
    mark.innerHTML = '<span class="m-sr-spark">\u{2728}</span>' + (count > 1 ? count : 'Super');
    card.appendChild(mark);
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
    if(info.users && info.users.length || info.my){
        var names = (info.users || []).slice(0, 3).map(function(u){ return u.name; });
        var rest = info.count - names.length;
        var txt = info.my
            ? (info.count === 1 ? 'Du hast super-reagiert'
                                : 'Du und ' + (info.count - 1) + ' weitere haben super-reagiert')
            : 'Super-reagiert von ' + names.join(', ') + (rest > 0 ? ' +' + rest : '');
        buildLine(card, txt, false);
    }
}

// v1.2: Sofort-Anzeige ohne auf den Server zu warten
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

// v1.2: Server-Wahrheit nachziehen (korrigiert die optimistische Anzeige)
function refreshPost(postId){
    var id = parseInt(postId, 10);
    if(!id) return;
    processed.delete(id);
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
    var cards = document.querySelectorAll('[data-post-id]:not([data-sr-checked])');
    cards.forEach(function(c){
        c.setAttribute('data-sr-checked', '1');
        var id = parseInt(c.getAttribute('data-post-id'), 10);
        if(!id || processed.has(id)) return;
        processed.add(id);
        pendingIds.add(id);
    });
    if(pendingIds.size) scheduleFetch();
}

function onSuperReaction(postId){
    renderOptimistic(postId);
    refreshPost(postId);
}

function init(){
    if(typeof State === 'undefined' || !State.user) return;
    injectCSS();
    scanForPosts();
    setInterval(scanForPosts, 1500);

    // Fallback-Hook (falls Event nicht gefeuert wird)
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

// Oeffentliche API + Event-Bus (unabhaengig von API.post-Wrapping)
window.GLSuperReaction = {
    applied: onSuperReaction,
    refresh: refreshPost
};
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
