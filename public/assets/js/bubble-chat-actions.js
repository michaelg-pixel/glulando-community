/**
 * bubble-chat-actions.js v1.8
 * v1.8: FIX — Cache leeren nach Delete + ClearAll (kein stale Chat nach Refresh)
 *        "Chat leeren" loescht alles auf einmal (Server + DOM + Cache)
 * v1.7: Action-Bar flippt nach unten
 * v1.6: limit 50, refreshIDs nach Delete
 */
(function(){
if(typeof BubbleAgent==='undefined'||typeof API==='undefined')return;

var TRASH_SVG = '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M3 6h18"/><path d="M8 6V4h8v2"/><path d="M19 6v14a2 2 0 01-2 2H7a2 2 0 01-2-2V6"/><path d="M10 11v6"/><path d="M14 11v6"/></svg>';

var REACTIONS = [
    {alias:'thumbs_up',emoji:'\u{1F44D}'},
    {alias:'heart',emoji:'\u{2764}\uFE0F'},
    {alias:'fire',emoji:'\u{1F525}'},
    {alias:'clap',emoji:'\u{1F44F}'}
];

var _origSend = BubbleAgent.send;
BubbleAgent.send = async function(text){
    await _origSend.call(this, text);
    refreshMessageIds();
};

async function refreshMessageIds(){
    try {
        var res = await API.get('/bubble/history?limit=50');
        if(!res?.messages?.length) return;
        var msgs = BubbleAgent._getMsgs();
        if(!msgs) return;
        var domMsgs = msgs.querySelectorAll('.ba-msg:not(.ba-typing)');
        var apiMsgs = res.messages.slice().reverse();
        var domArr = Array.from(domMsgs);
        var apiIdx = 0;
        for(var d = 0; d < domArr.length && apiIdx < apiMsgs.length; d++){
            var isUser = domArr[d].classList.contains('ba-msg-user');
            var apiIsUser = apiMsgs[apiIdx].role === 'user';
            if(isUser === apiIsUser){
                if(apiMsgs[apiIdx].id){
                    domArr[d].dataset.msgId = apiMsgs[apiIdx].id;
                    if(apiMsgs[apiIdx].reactions?.length) renderReactions(domArr[d], apiMsgs[apiIdx].reactions);
                }
                apiIdx++;
            }
        }
    } catch(_){}
}

/** v1.8: In-Memory-Cache leeren damit Refresh frisch vom Server laedt */
function invalidateCache(){
    if(window._bubbleChatCache && window._bubbleChatCache.clear){
        window._bubbleChatCache.clear();
    }
}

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
        del.innerHTML = TRASH_SVG;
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

    // v1.7: Flip nach unten wenn oben kein Platz
    requestAnimationFrame(function(){
        var barRect = bar.getBoundingClientRect();
        var scrollParent = msgEl.closest('#ba-home-messages, #ba-panel-msgs, .ba-home');
        var tooHigh = barRect.top < 0;
        if(!tooHigh && scrollParent){
            var parentRect = scrollParent.getBoundingClientRect();
            tooHigh = barRect.top < parentRect.top;
        }
        if(tooHigh){
            bar.style.top = 'auto';
            bar.style.bottom = '-40px';
        }
    });

    setTimeout(function(){ if(activeBar === bar) closeActionBar(); }, 4000);
}

function closeActionBar(){
    if(activeBar){ activeBar.remove(); activeBar = null; }
}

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

/**
 * v1.8: Einzelne Nachricht loeschen + Cache invalidieren
 */
async function deleteMessage(msgEl, msgId){
    try {
        await API.del('/bubble/chat/message/'+msgId);
        msgEl.style.transition = 'all .3s';
        msgEl.style.opacity = '0';
        msgEl.style.maxHeight = '0';
        msgEl.style.margin = '0';
        msgEl.style.padding = '0';
        setTimeout(function(){
            msgEl.remove();
            invalidateCache(); // v1.8: Cache leeren!
            refreshMessageIds();
        }, 350);
    } catch(_){ if(typeof Toast!=='undefined') Toast.error('Loeschen fehlgeschlagen'); }
}

/**
 * v1.8: Gesamten Chat loeschen — Server + DOM + Cache
 */
async function clearAllChat(){
    try {
        // Server: Beide Tabellen loeschen
        await API.request('DELETE', '/bubble/chat', {});

        // DOM leeren
        var msgs = BubbleAgent._getMsgs();
        if(msgs) msgs.innerHTML = '';

        // Greeting zuruecksetzen
        var top = document.querySelector('.ba-home-top');
        if(top) top.classList.remove('ba-top-compact');

        // v1.8: Cache leeren! Verhindert stale Daten nach Refresh
        invalidateCache();

        if(typeof Toast!=='undefined') Toast.success('Chat geloescht');
    } catch(_){ if(typeof Toast!=='undefined') Toast.error('Loeschen fehlgeschlagen'); }
}

// ══════════════════════════════════════════
// Globale clearBubbleChat Funktion (fuer andere Scripts)
// ══════════════════════════════════════════
window.clearBubbleChat = async function(clearMemory){
    try {
        await API.request('DELETE', '/bubble/chat', { clear_memory: !!clearMemory });
        var msgs = BubbleAgent._getMsgs();
        if(msgs) msgs.innerHTML = '';
        var top = document.querySelector('.ba-home-top');
        if(top) top.classList.remove('ba-top-compact');
        invalidateCache();
        return true;
    } catch(_){ return false; }
};

document.addEventListener('click', function(e){
    var msg = e.target.closest('.ba-msg');
    if(!msg || msg.classList.contains('ba-typing')){
        closeActionBar(); return;
    }
    if(e.target.closest('a,button,.ba-react-btn,.ba-choice-btn,.ba-reactions,.ba-clr-yes,.ba-clr-no')) return;
    if(msg.dataset.msgId) createActionBar(msg);
}, true);

var _origRenderHome = BubbleAgent.renderHome;
BubbleAgent.renderHome = function(){
    _origRenderHome.call(this);
    var topbar = document.querySelector('.ba-topbar-home');
    if(!topbar || document.getElementById('ba-clear-chat')) return;
    var btn = document.createElement('button');
    btn.id = 'ba-clear-chat';
    btn.className = 'ba-clear-chat-btn';
    btn.innerHTML = TRASH_SVG + '<span>Chat leeren</span>';
    btn.title = 'Gesamten Chat loeschen';
    btn.addEventListener('click', function(e){
        e.stopPropagation();
        clearAllChat();
    });
    var quickToggle = document.getElementById('ba-quick-toggle');
    if(quickToggle) topbar.insertBefore(btn, quickToggle);
    else topbar.appendChild(btn);
};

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

var css = document.createElement('style');
css.id = 'ba-chat-actions-css';
css.textContent = [
'.ba-action-bar{position:absolute;top:-40px;left:0;display:flex;gap:4px;border-radius:20px;padding:4px 6px;z-index:50;backdrop-filter:blur(12px);animation:ba-bar-in .15s ease}',
'.ba-action-bar-right{left:auto;right:0}',
'.dark .ba-action-bar, body:not(.light) .ba-action-bar{background:rgba(255,255,255,.15);border:1px solid rgba(255,255,255,.2)}',
'.light .ba-action-bar, body:not(.dark) .ba-action-bar{background:rgba(0,0,0,.08);border:1px solid rgba(0,0,0,.12)}',
'@media(prefers-color-scheme:dark){.ba-action-bar{background:rgba(255,255,255,.15)!important;border-color:rgba(255,255,255,.2)!important}}',
'.ba-react-btn{background:none;border:none;font-size:18px;cursor:pointer;padding:4px 6px;border-radius:50%;transition:transform .15s,background .15s;line-height:1;display:flex;align-items:center;justify-content:center}',
'.ba-react-btn:hover,.ba-react-btn:active{transform:scale(1.25);background:rgba(255,255,255,.15)}',
'.ba-react-del{opacity:1}',
'.ba-react-del svg{width:16px;height:16px}',
'.dark .ba-react-del svg, body:not(.light) .ba-react-del svg{stroke:#ff6b6b}',
'.light .ba-react-del svg, body:not(.dark) .ba-react-del svg{stroke:#dc2626}',
'@media(prefers-color-scheme:dark){.ba-react-del svg{stroke:#ff6b6b!important}}',
'.ba-react-del:hover,.ba-react-del:active{background:rgba(239,68,68,.25)}',
'.ba-react-del:hover svg{stroke:#ff4444!important}',
'.ba-reactions{display:flex;gap:3px;margin-top:6px;flex-wrap:wrap}',
'.ba-reaction-pill{background:rgba(255,255,255,.1);border:1px solid rgba(255,255,255,.15);border-radius:12px;padding:2px 7px;font-size:14px;cursor:pointer;transition:background .15s}',
'.ba-reaction-pill:hover{background:rgba(255,255,255,.2)}',
'.ba-clear-chat-btn{display:flex;align-items:center;gap:6px;background:#ef4444;border:none;color:#fff;font-size:12px;font-weight:600;cursor:pointer;padding:6px 14px;border-radius:20px;transition:all .2s;white-space:nowrap;box-shadow:0 2px 8px rgba(239,68,68,.35)}',
'.ba-clear-chat-btn:hover,.ba-clear-chat-btn:active{background:#dc2626;transform:scale(1.03);box-shadow:0 2px 14px rgba(239,68,68,.5)}',
'.ba-clear-chat-btn svg{flex-shrink:0;width:16px;height:16px;stroke:#fff}',
'@keyframes ba-bar-in{from{opacity:0;transform:translateY(6px)}to{opacity:1;transform:translateY(0)}}',
'@media(max-width:640px){.ba-react-btn{font-size:20px;padding:6px 8px}.ba-action-bar{top:-44px;padding:5px 8px}.ba-clear-chat-btn{padding:8px 10px}.ba-clear-chat-btn span{display:none}}'
].join('\n');
if(document.getElementById('ba-chat-actions-css')) document.getElementById('ba-chat-actions-css').remove();
document.head.appendChild(css);

})();
