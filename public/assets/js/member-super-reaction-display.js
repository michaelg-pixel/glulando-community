/**
 * member-super-reaction-display.js v1.1
 * Visualisiert Super-Reaktionen auf Posts:
 *  - Goldener funkelnder Marker oben rechts INNERHALB der Post-Card (nicht mehr abgeschnitten)
 *  - Kleine Zeile unter dem Post-Body: "Super-reagiert von X, Y"
 *
 * Fetcht Daten batched via GET /posts/super-reactions?ids=1,2,3
 * Hooked in alle gaengigen Card-Layouts (.wfc-card / .cf-card / .feed-post / .wa-bubble-wrap).
 *
 * v1.1 (Mai 2026): Badge-Position korrigiert (vorher top:-8px → durch overflow:hidden
 *                  abgeschnitten). Jetzt top:8px, leicht groesser, bessere Lesbarkeit.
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
        // Mobile: kompakter, aber lesbar
        '@media (max-width:480px){.m-sr-mark{top:6px;right:6px;padding:3px 8px;font-size:11px;border-radius:12px}.m-sr-mark .m-sr-spark{font-size:12px}}',
        '.m-sr-line{margin:6px 12px 0;padding:6px 10px;',
        'background:linear-gradient(135deg,rgba(255,215,0,.12),rgba(255,107,53,.1));',
        'border-radius:8px;font-size:11.5px;color:#92400e;font-weight:600;',
        'display:flex;align-items:center;gap:6px;line-height:1.3}',
        '.m-sr-line .m-sr-ico{font-size:13px;flex-shrink:0}',
        '.m-sr-line a{color:#92400e;text-decoration:none;font-weight:700}',
        // dark-mode: leichte Anpassung
        '@media (prefers-color-scheme: dark){.m-sr-line{color:#fbbf24;background:linear-gradient(135deg,rgba(255,215,0,.18),rgba(255,107,53,.15))}.m-sr-line a{color:#fbbf24}}',
    ].join('');
    document.head.appendChild(s);
}

function escHtml(s){
    return String(s||'').replace(/[&<>"']/g, function(c){
        return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c];
    });
}

function scheduleFetch(){
    if(fetchTimer) return;
    fetchTimer = setTimeout(function(){
        fetchTimer = null;
        var ids = Array.from(pendingIds);
        pendingIds.clear();
        if(!ids.length) return;
        // Batch-Limit: 50 IDs pro Request
        while(ids.length){
            var chunk = ids.splice(0, 50);
            doFetch(chunk);
        }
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
    var card = document.querySelector('[data-post-id="' + postId + '"]');
    if(!card) return;

    // 1) Goldener Marker oben rechts (Card-Header) — nur wenn nicht schon da
    if(!card.querySelector('.m-sr-mark')){
        var mark = document.createElement('div');
        mark.className = 'm-sr-mark';
        mark.title = info.count + ' Super-Reaktion' + (info.count === 1 ? '' : 'en');
        mark.innerHTML = '<span class="m-sr-spark">\u{2728}</span>' + (info.count > 1 ? info.count : 'Super');
        card.appendChild(mark);
    }

    // 2) Liker-Zeile unter dem Post-Body (vor der Action-Bar)
    if(!card.querySelector('.m-sr-line') && info.users && info.users.length){
        var line = document.createElement('div');
        line.className = 'm-sr-line';
        var names = info.users.slice(0, 3).map(function(u){ return escHtml(u.name); });
        var rest = info.count - names.length;
        var txt = info.my
            ? (info.count === 1 ? 'Du hast super-reagiert' : 'Du und ' + (info.count - 1) + ' weitere haben super-reagiert')
            : 'Super-reagiert von ' + names.join(', ') + (rest > 0 ? ' +' + rest : '');
        line.innerHTML = '<span class="m-sr-ico">\u{2728}</span><span>' + txt + '</span>';

        // Einfuegen vor der Action-Bar
        var anchor = card.querySelector('.wfc-actions') ||
                     card.querySelector('.cf-card-actions') ||
                     card.querySelector('.wa-reactions') ||
                     card.querySelector('.post-actions');
        if(anchor) anchor.parentNode.insertBefore(line, anchor);
        else card.appendChild(line);
    }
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

function init(){
    if(typeof State === 'undefined' || !State.user) return;
    injectCSS();

    // Initialer Scan + periodisches Re-Scan (fuer Infinite-Scroll, Tab-Wechsel etc.)
    scanForPosts();
    setInterval(scanForPosts, 1500);

    // Nach erfolgreicher Super-Reaktion: lokal aktualisieren
    if(typeof window.API !== 'undefined' && window.API.post){
        var origPost = window.API.post;
        window.API.post = function(){
            var args = arguments;
            var p = origPost.apply(this, args);
            try{
                var url = String(args[0] || '');
                var match = url.match(/\/posts\/(\d+)\/super-like/);
                if(match){
                    var pid = parseInt(match[1], 10);
                    Promise.resolve(p).then(function(){
                        setTimeout(function(){
                            // Re-fetch fuer den einen Post
                            processed.delete(pid);
                            var card = document.querySelector('[data-post-id="' + pid + '"]');
                            if(card){
                                card.removeAttribute('data-sr-checked');
                                var oldMark = card.querySelector('.m-sr-mark');
                                var oldLine = card.querySelector('.m-sr-line');
                                if(oldMark) oldMark.remove();
                                if(oldLine) oldLine.remove();
                            }
                            scanForPosts();
                        }, 400);
                    });
                }
            } catch(e){}
            return p;
        };
    }
}

var bootInt = setInterval(function(){
    if(typeof State !== 'undefined' && State.user){
        clearInterval(bootInt);
        init();
    }
}, 500);

})();
