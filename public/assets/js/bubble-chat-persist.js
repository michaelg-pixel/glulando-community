/**
 * bubble-chat-persist.js v4.0
 * Laedt den Chat-Verlauf vom Server wenn die Bubble-Home geoeffnet wird.
 * Dadurch bleibt das Gespraech auch nach Browser-Neustart erhalten.
 *
 * v4: Server-basierte History (GET /bubble/history) + In-Memory Cache
 */
(function(){
if(typeof BubbleAgent==='undefined'||typeof Router==='undefined')return;

var _memCache = { html:'', compact:false };
var _historyLoaded = false;

// ══════════════════════════════════════════
// Server-History laden und rendern
// ══════════════════════════════════════════
async function loadServerHistory(){
    if(_historyLoaded) return; // nur einmal pro Session
    try {
        var res = await API.get('/bubble/history?limit=20');
        if(!res?.messages?.length) return;
        var el = document.getElementById('ba-home-messages');
        if(!el) return;

        var html = '';
        var renderFn = typeof renderMarkdown === 'function' ? renderMarkdown : H.esc;

        res.messages.forEach(function(m){
            if(m.role === 'user'){
                html += '<div class="ba-msg ba-msg-user">' + H.esc(m.content) + '</div>';
            } else {
                html += '<div class="ba-msg ba-msg-ai">' + renderFn(m.content) + '</div>';
            }
        });

        if(html){
            el.innerHTML = html;
            // Kompakt-Modus aktivieren (Greeting kleiner)
            var top = document.querySelector('.ba-home-top');
            if(top) top.classList.add('ba-top-compact');
            BubbleAgent._scrollToBottom(el);
        }
        _historyLoaded = true;
    } catch(e) {
        // Silent — kein Toast
    }
}

// ══════════════════════════════════════════
// In-Memory: Chat sichern bei Navigation
// ══════════════════════════════════════════
function saveToMemory(){
    var el = document.getElementById('ba-home-messages');
    if(!el || !el.querySelector('.ba-msg')) return;
    el.querySelector('.ba-typing')?.remove();
    _memCache.html = el.innerHTML;
    var top = document.querySelector('.ba-home-top');
    _memCache.compact = !!(top && top.classList.contains('ba-top-compact'));
}

function restoreFromMemory(){
    if(!_memCache.html) return false;
    var el = document.getElementById('ba-home-messages');
    if(!el) return false;
    el.innerHTML = _memCache.html;
    if(_memCache.compact){
        var top = document.querySelector('.ba-home-top');
        if(top) top.classList.add('ba-top-compact');
    }
    BubbleAgent._scrollToBottom(el);
    return true;
}

// ══════════════════════════════════════════
// MutationObserver: reagiert auf #ba-home-messages
// ══════════════════════════════════════════
var _obs = new MutationObserver(function(muts){
    for(var i = 0; i < muts.length; i++){
        var added = muts[i].addedNodes;
        for(var j = 0; j < added.length; j++){
            var node = added[j];
            if(node.nodeType !== 1) continue;
            var target = (node.id === 'ba-home-messages')
                ? node
                : (node.querySelector ? node.querySelector('#ba-home-messages') : null);
            if(!target) continue;
            // Warten bis alle renderHome-Patches durch sind
            setTimeout(function(){
                // 1. Erst In-Memory-Cache versuchen (gleiche Session)
                if(_memCache.html){
                    restoreFromMemory();
                    return;
                }
                // 2. Sonst vom Server laden (nach Browser-Neustart)
                loadServerHistory();
            }, 80);
            return;
        }
    }
});
_obs.observe(document.body, { childList:true, subtree:true });

// ══════════════════════════════════════════
// Router.navigate patchen: Chat sichern VOR Navigation
// ══════════════════════════════════════════
var _origNav = Router.navigate;
Router.navigate = function(path, replace){
    if(BubbleAgent.mode === 'home') saveToMemory();
    return _origNav.call(Router, path, replace);
};

// popstate: auch bei Browser-Back sichern
window.addEventListener('popstate', function(){
    if(BubbleAgent.mode === 'home') saveToMemory();
}, true);

// ══════════════════════════════════════════
// Logout: alles leeren
// ══════════════════════════════════════════
var _origDestroy = BubbleAgent.destroy.bind(BubbleAgent);
BubbleAgent.destroy = function(){
    _memCache = { html:'', compact:false };
    _historyLoaded = false;
    _origDestroy();
};

})();
