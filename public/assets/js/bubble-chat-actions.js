/**
 * bubble-chat-actions.js v1.2
 * Quick-Reactions (Emojis) + Loeschen (einzeln + alles) fuer Bubble-Chat
 * Mobil-optimiert: Tap zeigt Aktions-Bar, kein Hover noetig
 * v1.2: Sichtbarer Muelleimer-Button + nutzt globale clearBubbleChat
 * v1.1: API.del() statt API.delete()
 */
(function(){
if(typeof BubbleAgent==='undefined'||typeof API==='undefined')return;

var REACTIONS = [
    {alias:'thumbs_up',emoji:'\u{1F44D}'},
    {alias:'heart',emoji:'\u{2764}\uFE0F'},
    {alias:'fire',emoji:'\u{1F525}'},
    {alias:'clap',emoji:'\u{1F44F}'}
];

// ══════════════════════════════════════════
// History-Patch: Message-IDs in DOM speichern
// ══════════════════════════════════════════
var _origSend = BubbleAgent.send;
BubbleAgent.send = async function(text){
    await _origSend.call(this, text);
    refreshMessageIds();
};

async function refreshMessageIds(){
    try {
        var res = await API.get('/bubble/history?limit=5');
        if(!res?.messages?.length) return;
        var msgs = BubbleAgent._getMsgs();
        if(!msgs) return;
        var domMsgs = msgs.querySelectorAll('.ba-msg:not(.ba-typing)');
        var apiMsgs = res.messages.slice().reverse();
        var domArr = Array.from(domMsgs).reverse();
        for(var i=0; i<Math.min(apiMsgs.length, domArr.length); i++){
            if(apiMsgs[i].id && !domArr[i].dataset.msgId){
                domArr[i].dataset.msgId = apiMsgs[i].id;
                if(apiMsgs[i].reactions?.length){
                    renderReactions(domArr[i], apiMsgs[i].reactions);
                }
            }
        }
    } catch(_){}
}

// ══════════════════════════════════════════
// Aktions-Bar: Tap auf Nachricht
// ══════════════════════════════════════════
var activeBar = null;

function createActionBar(msgEl){
    closeActionBar();
    var msgId = msgEl.dataset.msgId;
    var isUser = msgEl.classList.contains('ba-msg-user');
    var bar = document.createElement('div');
    bar.className = 'ba-action-bar' + (isUser ? ' ba-action-bar-right' : '');

    if(!isUser && msgId){
        REACTIONS.forEach(function(r){
            var btn = document.createElement('button');
            btn.className = 'ba-react-btn';
            btn.textContent = r.emoji;
            btn.addEventListener('click', function(e){
                e.stopPropagation();
                toggleReaction(msgEl, msgId, r.alias, r.emoji);
                closeActionBar();
            });
            bar.appendChild(btn);
        });
    }

    if(msgId){
        var del = document.createElement('button');
        del.className = 'ba-react-btn ba-react-del';
        del.innerHTML = '\u{1F5D1}';
        del.addEventListener('click', function(e){
            e.stopPropagation();
            deleteMessage(msgEl, msgId);
            closeActionBar();
        });
        bar.appendChild(del);
    }

    if(!bar.children.length) return;
    msgEl.style.position = 'relative';
    msgEl.appendChild(bar);
    activeBar = bar;
    setTimeout(function(){ if(activeBar === bar) closeActionBar(); }, 4000);
}

function closeActionBar(){
    if(activeBar){ activeBar.remove(); activeBar = null; }
}

// ══════════════════════════════════════════
// Reactions API
// ══════════════════════════════════════════
async function toggleReaction(msgEl, msgId, alias, emoji){
    var existing = msgEl.querySelector('.ba-reactions');
    var already = existing?.querySelector('[data-emoji="'+alias+'"]');
    if(already){
        await API.request('DELETE', '/bubble/chat/message/'+msgId+'/react', {emoji: alias});
        already.remove();
        if(existing && !existing.children.length) existing.remove();
    } else {
        await API.post('/bubble/chat/message/'+msgId+'/react', {emoji: alias});
        renderSingleReaction(msgEl, alias, emoji);
    }
}

function renderSingleReaction(msgEl, alias, emoji){
    var wrap = msgEl.querySelector('.ba-reactions');
    if(!wrap){
        wrap = document.createElement('div');
        wrap.className = 'ba-reactions';
        msgEl.appendChild(wrap);
    }
    if(wrap.querySelector('[data-emoji="'+alias+'"]')) return;
    var span = document.createElement('span');
    span.className = 'ba-reaction-pill';
    span.dataset.emoji = alias;
    span.textContent = emoji;
    wrap.appendChild(span);
}

function renderReactions(msgEl, reactions){
    if(!reactions?.length) return;
    reactions.forEach(function(r){
        var match = REACTIONS.find(function(x){ return x.emoji === r.emoji; });
        if(match) renderSingleReaction(msgEl, match.alias, match.emoji);
    });
}

// ══════════════════════════════════════════
// Delete API
// ══════════════════════════════════════════
async function deleteMessage(msgEl, msgId){
    try {
        await API.del('/bubble/chat/message/'+msgId);
        msgEl.style.transition = 'all .3s';
        msgEl.style.opacity = '0';
        msgEl.style.maxHeight = '0';
        msgEl.style.margin = '0';
        msgEl.style.padding = '0';
        setTimeout(function(){ msgEl.remove(); }, 300);
    } catch(_){ if(typeof Toast!=='undefined') Toast.error('Loeschen fehlgeschlagen'); }
}

async function clearAllChat(){
    try {
        // Nutze globale Funktion wenn verfuegbar
        if(typeof window.clearBubbleChat === 'function'){
            var ok = await window.clearBubbleChat(false);
            if(ok && typeof Toast!=='undefined') Toast.success('Chat geloescht');
            return;
        }
        // Fallback
        await API.request('DELETE', '/bubble/chat', { clear_memory: false });
        var msgs = BubbleAgent._getMsgs();
        if(msgs) msgs.innerHTML = '';
        var top = document.querySelector('.ba-home-top');
        if(top) top.classList.remove('ba-top-compact');
        if(typeof Toast!=='undefined') Toast.success('Chat geloescht');
    } catch(_){ if(typeof Toast!=='undefined') Toast.error('Loeschen fehlgeschlagen'); }
}

// ══════════════════════════════════════════
// Event Delegation: Tap auf Nachricht
// ══════════════════════════════════════════
document.addEventListener('click', function(e){
    var msg = e.target.closest('.ba-msg');
    if(!msg || msg.classList.contains('ba-typing')){
        closeActionBar(); return;
    }
    if(e.target.closest('a,button,.ba-react-btn,.ba-choice-btn,.ba-reactions,.ba-clr-yes,.ba-clr-no')) return;
    if(msg.dataset.msgId) createActionBar(msg);
}, true);

// ══════════════════════════════════════════
// "Chat leeren" Button in Home-Topbar
// ══════════════════════════════════════════
var _origRenderHome = BubbleAgent.renderHome;
BubbleAgent.renderHome = function(){
    _origRenderHome.call(this);
    var topbar = document.querySelector('.ba-topbar-home');
    if(!topbar || document.getElementById('ba-clear-chat')) return;
    var btn = document.createElement('button');
    btn.id = 'ba-clear-chat';
    btn.className = 'ba-clear-chat-btn';
    btn.innerHTML = '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M3 6h18"/><path d="M8 6V4h8v2"/><path d="M19 6v14a2 2 0 01-2 2H7a2 2 0 01-2-2V6"/><path d="M10 11v6"/><path d="M14 11v6"/></svg><span>Chat leeren</span>';
    btn.title = 'Chat leeren';
    btn.addEventListener('click', function(e){
        e.stopPropagation();
        clearAllChat();
    });
    // Einfuegen zwischen Theme-Toggle und Quick-Toggle
    var quickToggle = document.getElementById('ba-quick-toggle');
    if(quickToggle) topbar.insertBefore(btn, quickToggle);
    else topbar.appendChild(btn);
};

// ══════════════════════════════════════════
// History-Load: IDs aus Server-Response
// ══════════════════════════════════════════
var _obs2 = new MutationObserver(function(muts){
    for(var i=0; i<muts.length; i++){
        for(var j=0; j<muts[i].addedNodes.length; j++){
            var node = muts[i].addedNodes[j];
            if(node.nodeType!==1) continue;
            if(node.id==='ba-home-messages' || node.querySelector?.('#ba-home-messages')){
                setTimeout(refreshMessageIds, 200);
                return;
            }
        }
    }
});
_obs2.observe(document.body, {childList:true, subtree:true});

// ══════════════════════════════════════════
// Styles
// ══════════════════════════════════════════
var css = document.createElement('style');
css.id = 'ba-chat-actions-css';
css.textContent = [
'.ba-action-bar{position:absolute;top:-36px;left:0;display:flex;gap:4px;background:rgba(30,30,40,.92);border-radius:20px;padding:4px 6px;z-index:50;backdrop-filter:blur(8px);animation:ba-bar-in .15s ease}',
'.ba-action-bar-right{left:auto;right:0}',
'.ba-react-btn{background:none;border:none;font-size:18px;cursor:pointer;padding:4px 6px;border-radius:50%;transition:transform .15s,background .15s;line-height:1}',
'.ba-react-btn:hover,.ba-react-btn:active{transform:scale(1.25);background:rgba(255,255,255,.12)}',
'.ba-react-del{opacity:.6}',
'.ba-react-del:hover,.ba-react-del:active{opacity:1;background:rgba(239,68,68,.25)}',
'.ba-reactions{display:flex;gap:3px;margin-top:6px;flex-wrap:wrap}',
'.ba-reaction-pill{background:rgba(255,255,255,.1);border:1px solid rgba(255,255,255,.15);border-radius:12px;padding:2px 7px;font-size:14px;cursor:pointer;transition:background .15s}',
'.ba-reaction-pill:hover{background:rgba(255,255,255,.2)}',
'.ba-clear-chat-btn{display:flex;align-items:center;gap:6px;background:rgba(239,68,68,.12);border:1px solid rgba(239,68,68,.3);color:rgba(255,255,255,.75);font-size:12px;cursor:pointer;padding:6px 12px;border-radius:20px;transition:all .2s;white-space:nowrap}',
'.ba-clear-chat-btn:hover,.ba-clear-chat-btn:active{background:rgba(239,68,68,.25);color:#fff;border-color:rgba(239,68,68,.5)}',
'.ba-clear-chat-btn svg{opacity:.7;flex-shrink:0}',
'.ba-clear-chat-btn:hover svg{opacity:1}',
'@keyframes ba-bar-in{from{opacity:0;transform:translateY(6px)}to{opacity:1;transform:translateY(0)}}',
'@media(max-width:640px){.ba-react-btn{font-size:20px;padding:6px 8px}.ba-action-bar{top:-40px;padding:5px 8px}.ba-clear-chat-btn span{display:none}.ba-clear-chat-btn{padding:6px 8px}}'
].join('\n');
if(!document.getElementById('ba-chat-actions-css')) document.head.appendChild(css);

})();
