/**
 * bubble-chat-persist.js v4.3
 * v4.3: FIX — ##ACTIONS## werden jetzt auch in History-Messages geparst
 * v4.2: FIX — Message-IDs werden DIREKT beim Rendern gesetzt
 * v4.1: clearCache() global
 * v4.0: Server-basierte History + In-Memory Cache
 */
(function(){
if(typeof BubbleAgent==='undefined'||typeof Router==='undefined')return;

var _memCache = { html:'', compact:false };
var _historyLoaded = false;

async function loadServerHistory(){
    if(_historyLoaded) return;
    try {
        var res = await API.get('/bubble/history?limit=50');
        if(!res?.messages?.length) return;
        var el = document.getElementById('ba-home-messages');
        if(!el) return;

        var html = '';
        var renderFn = typeof renderMarkdown === 'function' ? renderMarkdown : H.esc;
        var actionsFn = typeof window.parseAndRenderActions === 'function' ? window.parseAndRenderActions : null;

        res.messages.forEach(function(m){
            var idAttr = m.id ? ' data-msg-id="' + m.id + '"' : '';
            if(m.role === 'user'){
                html += '<div class="ba-msg ba-msg-user"' + idAttr + '>' + H.esc(m.content) + '</div>';
            } else {
                var rendered = renderFn(m.content);
                if(actionsFn) rendered = actionsFn(rendered);
                html += '<div class="ba-msg ba-msg-ai"' + idAttr + '>' + rendered + '</div>';
            }
        });

        if(html){
            el.innerHTML = html;
            var top = document.querySelector('.ba-home-top');
            if(top) top.classList.add('ba-top-compact');
            BubbleAgent._scrollToBottom(el);
        }
        _historyLoaded = true;
    } catch(e) {}
}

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

function clearCache(){
    _memCache = { html:'', compact:false };
    _historyLoaded = false;
}

window._bubbleChatCache = {
    clear: clearCache,
    saveToMemory: saveToMemory,
};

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
            setTimeout(function(){
                if(_memCache.html){
                    restoreFromMemory();
                    return;
                }
                loadServerHistory();
            }, 80);
            return;
        }
    }
});
_obs.observe(document.body, { childList:true, subtree:true });

var _origNav = Router.navigate;
Router.navigate = function(path, replace){
    if(BubbleAgent.mode === 'home') saveToMemory();
    return _origNav.call(Router, path, replace);
};

window.addEventListener('popstate', function(){
    if(BubbleAgent.mode === 'home') saveToMemory();
}, true);

var _origDestroy = BubbleAgent.destroy.bind(BubbleAgent);
BubbleAgent.destroy = function(){
    clearCache();
    _origDestroy();
};

})();
