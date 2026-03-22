/**
 * bubble-chat-persist.js v4.4
 * v4.4: FIX — nutzt renderBubbleMessage() (Actions VOR Markdown extrahieren).
 * v4.2: Message-IDs direkt beim Rendern
 * v4.1: clearCache() global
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
        // v4.4: renderBubbleMessage extrahiert ##ACTIONS## VOR Markdown
        var render = typeof renderBubbleMessage === 'function'
            ? renderBubbleMessage
            : (typeof renderMarkdown === 'function' ? renderMarkdown : H.esc);

        res.messages.forEach(function(m){
            var idAttr = m.id ? ' data-msg-id="' + m.id + '"' : '';
            if(m.role === 'user'){
                html += '<div class="ba-msg ba-msg-user"' + idAttr + '>' + H.esc(m.content) + '</div>';
            } else {
                html += '<div class="ba-msg ba-msg-ai"' + idAttr + '>' + render(m.content) + '</div>';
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

function clearCache(){ _memCache={html:'',compact:false}; _historyLoaded=false; }

window._bubbleChatCache = { clear:clearCache, saveToMemory:saveToMemory };

var _obs = new MutationObserver(function(muts){
    for(var i=0;i<muts.length;i++){
        for(var j=0;j<muts[i].addedNodes.length;j++){
            var node=muts[i].addedNodes[j];
            if(node.nodeType!==1) continue;
            var target=(node.id==='ba-home-messages')?node:(node.querySelector?node.querySelector('#ba-home-messages'):null);
            if(!target) continue;
            setTimeout(function(){
                if(_memCache.html){ restoreFromMemory(); return; }
                loadServerHistory();
            },80);
            return;
        }
    }
});
_obs.observe(document.body,{childList:true,subtree:true});

var _origNav=Router.navigate;
Router.navigate=function(p,r){if(BubbleAgent.mode==='home')saveToMemory();return _origNav.call(Router,p,r)};
window.addEventListener('popstate',function(){if(BubbleAgent.mode==='home')saveToMemory()},true);
var _origDestroy=BubbleAgent.destroy.bind(BubbleAgent);
BubbleAgent.destroy=function(){clearCache();_origDestroy()};

})();
