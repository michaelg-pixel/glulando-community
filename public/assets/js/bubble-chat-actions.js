/**
 * bubble-chat-actions.js v1.0
 * Quick-Reactions (Emojis) + Loeschen (einzeln + alles) fuer Bubble-Chat
 * Mobil-optimiert: Tap zeigt Aktions-Bar, kein Hover noetig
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
    // Nach dem Senden: letzte 2 Messages (user+ai) mit IDs versehen
    refreshMessageIds();
};

async function refreshMessageIds(){
    try {
        var res = await API.get('/bubble/history?limit=5');
        if(!res?.messages?.length) return;
        var msgs = BubbleAgent._getMsgs();
        if(!msgs) return;
        var domMsgs = msgs.querySelectorAll('.ba-msg:not(.ba-typing)');
        // Von hinten matchen (neueste)
        var apiMsgs = res.messages.slice().reverse();
        var domArr = Array.from(domMsgs).reverse();
        for(var i=0; i<Math.min(apiMsgs.length, domArr.length); i++){
            if(apiMsgs[i].id && !domArr[i].dataset.msgId){
                domArr[i].dataset.msgId = apiMsgs[i].id;
                // Reactions rendern
                if(apiMsgs[i].reactions?.length){
                    renderReactions(domArr[i], apiMsgs[i].reactions);
                }
            }
        }
    } catch(_){}
}

// ══════════════════════════════════════════
// Aktions-Bar: Tap auf Nachricht zeigt Emojis + Delete
// ══════════════════════════════════════════
var activeBar = null;

function createActionBar(msgEl){
    closeActionBar();
    var msgId = msgEl.dataset.msgId;
    var isUser = msgEl.classList.contains('ba-msg-user');

    var bar = document.createElement('div');
    bar.className = 'ba-action-bar' + (isUser ? ' ba-action-bar-right' : '');

    // Reactions (nur auf AI-Nachrichten)
    if(!isUser && msgId){
        REACTIONS.forEach(function(r){
            var btn = document.createElement('button');
            btn.className = 'ba-react-btn';
            btn.textContent = r.emoji;
            btn.title = r.alias;
            btn.addEventListener('click', function(e){
                e.stopPropagation();
                toggleReaction(msgEl, msgId, r.alias, r.emoji);
                closeActionBar();
            });
            bar.appendChild(btn);
        });
    }

    // Delete-Button
    if(msgId){
        var del = document.createElement('button');
        del.className = 'ba-react-btn ba-react-del';
        del.innerHTML = '\u{1F5D1}';
        del.title = 'Loeschen';
        del.addEventListener('click', function(e){
            e.stopPropagation();
            deleteMessage(msgEl, msgId);
            closeActionBar();
        });
        bar.appendChild(del);
    }

    if(!bar.children.length){ return; }
    msgEl.style.position = 'relative';
    msgEl.appendChild(bar);
    activeBar = bar;

    // Auto-close nach 4s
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
        await API.delete('/bubble/chat/message/'+msgId+'/react', {emoji: alias});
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
        await API.delete('/bubble/chat/message/'+msgId);
        msgEl.style.transition = 'all .3s';
        msgEl.style.opacity = '0';
        msgEl.style.maxHeight = '0';
        msgEl.style.margin = '0';
        msgEl.style.padding = '0';
        setTimeout(function(){ msgEl.remove(); }, 300);
    } catch(_){ if(typeof Toast!=='undefined') Toast.error('Loeschen fehlgeschlagen'); }
}

async function clearAllChat(){
    if(!confirm('Gesamten Chat-Verlauf loeschen?')) return;
    var clearMem = confirm('Auch das Gedaechtnis (was die KI ueber dich weiss) loeschen?');
    try {
        await API.delete('/bubble/chat', { clear_memory: clearMem });
        var msgs = BubbleAgent._getMsgs();
        if(msgs) msgs.innerHTML = '';
        // Greeting zurueck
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
    // Klick ausserhalb -> schliessen
    if(!msg || msg.classList.contains('ba-typing')){
        closeActionBar(); return;
    }
    // Nicht auf Links/Buttons reagieren
    if(e.target.closest('a,button,.ba-react-btn,.ba-choice-btn,.ba-reactions')) return;
    // Nur Messages mit ID
    if(msg.dataset.msgId) createActionBar(msg);
}, true);

// ══════════════════════════════════════════
// "Chat leeren" Button in Home-Header
// ══════════════════════════════════════════
var _origRenderHome = BubbleAgent.renderHome;
BubbleAgent.renderHome = function(){
    _origRenderHome.call(this);
    var topbar = document.querySelector('.ba-topbar-home');
    if(!topbar || document.getElementById('ba-clear-chat')) return;
    var btn = document.createElement('button');
    btn.id = 'ba-clear-chat';
    btn.className = 'ba-clear-btn';
    btn.innerHTML = '\u{1F5D1}';
    btn.title = 'Chat leeren';
    btn.addEventListener('click', clearAllChat);
    topbar.insertBefore(btn, topbar.firstChild);
};

// ══════════════════════════════════════════
// History-Load-Patch: IDs aus Server-Response speichern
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
'.ba-clear-btn{background:none;border:none;font-size:16px;cursor:pointer;opacity:.5;transition:opacity .2s;padding:4px 8px;border-radius:8px}',
'.ba-clear-btn:hover,.ba-clear-btn:active{opacity:1;background:rgba(255,255,255,.1)}',
'@keyframes ba-bar-in{from{opacity:0;transform:translateY(6px)}to{opacity:1;transform:translateY(0)}}',
'@media(max-width:640px){.ba-react-btn{font-size:20px;padding:6px 8px}.ba-action-bar{top:-40px;padding:5px 8px}}'
].join('\n');
if(!document.getElementById('ba-chat-actions-css')) document.head.appendChild(css);

})();
