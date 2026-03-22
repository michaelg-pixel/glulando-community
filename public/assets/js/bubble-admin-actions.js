/**
 * glulando — Bubble Admin Actions v2.0
 * v2.0: Nutzt IntentRouter statt eigene detectIntent/send Patches.
 *        Registriert sich als Execute-Handler fuer admin_actions.
 */
(function(){
if(typeof API==='undefined'||typeof BubbleAgent==='undefined') return;

function showMsg(html){
    var msgs = BubbleAgent._getMsgs(); if(!msgs) return null;
    var div = document.createElement('div');
    div.className = 'ba-msg ba-msg-ai';
    div.innerHTML = html;
    msgs.appendChild(div);
    BubbleAgent._scrollToBottom(msgs);
    return div;
}

function timeAgo(d){
    var s=Math.floor((Date.now()-new Date(d))/1000);
    if(s<60)return'gerade';if(s<3600)return Math.floor(s/60)+'m';
    if(s<86400)return Math.floor(s/3600)+'h';return Math.floor(s/86400)+'d';
}

function renderPostCards(posts, action){
    if(!posts||!posts.length){ showMsg('Keine Beitr&auml;ge gefunden.'); BubbleAgent.setState('idle'); return; }
    var lbl = action==='deletePost'?'L&ouml;schen':action==='pinPost'?'Pinnen':'Aktion';
    var col = action==='deletePost'?'#ef4444':'#3b82f6';
    var ico = action==='deletePost'?'&#128465;':'&#128204;';
    var html='<div style="margin-bottom:8px;font-size:13px">W&auml;hle den Beitrag:</div><div class="ba-post-cards">';
    posts.forEach(function(p){
        html+='<div class="ba-post-card" data-post-id="'+p.id+'" data-action="'+action+'">';
        html+='<div class="ba-pc-head"><span class="ba-pc-author">'+(p.author||'?')+'</span><span class="ba-pc-time">'+timeAgo(p.created_at)+'</span></div>';
        html+='<div class="ba-pc-text">'+(p.preview||'(leer)')+'</div>';
        html+='<div class="ba-pc-meta"><span>&#10084; '+(p.likes||0)+'</span><span>&#128172; '+(p.comments||0)+'</span>'+(p.pinned?'<span>&#128204;</span>':'')+'</div>';
        html+='<button class="ba-pc-btn" style="background:'+col+'">'+ico+' '+lbl+'</button></div>';
    });
    html+='</div>';
    var el = showMsg(html);
    if(el) el.querySelectorAll('.ba-pc-btn').forEach(function(btn){
        btn.addEventListener('click',function(e){
            e.stopPropagation();
            var card=btn.closest('.ba-post-card');
            execAction(card.dataset.action, card.dataset.postId, card, btn);
        });
    });
}

async function execAction(action, postId, cardEl, btn){
    btn.disabled=true; btn.innerHTML='&#9203;...';
    var res = action==='deletePost' ? await API.del('/admin/bubble/actions/posts/'+postId)
        : await API.patch('/admin/bubble/actions/posts/'+postId+'/pin');
    if(res){
        if(action==='deletePost'){
            cardEl.style.transition='all .3s'; cardEl.style.opacity='0'; cardEl.style.maxHeight='0';
            setTimeout(function(){cardEl.remove();},300);
            showMsg('&#9989; Beitrag gel&ouml;scht!');
            if(window.BubbleUndo) BubbleUndo.show('Beitrag gel&ouml;scht',null);
        } else {
            btn.innerHTML = res.pinned?'&#128204; Gepinnt':'&#9989; Entpinnt';
            showMsg(res.pinned?'&#128204; Gepinnt!':'&#9989; Entpinnt!');
        }
        BubbleAgent.setState('success');
        setTimeout(function(){BubbleAgent.setState('idle');},1500);
    } else { btn.disabled=false; btn.innerHTML='&#9888; Nochmal'; }
}

// ══════════════════════════════════════════
// IntentRouter: Execute-Handler registrieren
// ══════════════════════════════════════════
if(typeof IntentRouter!=='undefined'){
    // Ueberschreibe den admin_actions Execute-Handler
    IntentRouter.register('admin_actions_exec', 101,
        function(text, role){
            if(role!=='admin'&&role!=='superadmin') return null;
            var lower=text.toLowerCase().replace(/[?!.,]/g,'').trim();
            var hasDelete=/\b(loesch|l[oö]sch|entfern|delete|remove)\b/.test(lower);
            var hasPin=/\b(pin|pinne|anpinn|fixier)\b/.test(lower);
            var hasList=/\b(zeig|list|show|welche)\b/.test(lower);
            var hasPost=/\b(beitrag|beitr[aä]ge|post|posts|community.?beitrag)\b/.test(lower);
            if(hasDelete&&hasPost)return{type:'admin_action',fn:'deletePost'};
            if(hasPin&&hasPost)return{type:'admin_action',fn:'pinPost'};
            if(hasList&&hasPost)return{type:'admin_action',fn:'listPosts'};
            return null;
        },
        async function(intent, text){
            BubbleAgent.setState('thinking');
            var userId=0;
            if(/\b(meinen?|mein)\b/i.test(text)) userId=State.user?.id||State.user?.sub||0;
            var url='/admin/bubble/actions/posts?limit=6';
            if(userId)url+='&user_id='+userId;
            var res=await API.get(url);
            BubbleAgent.setState('idle');
            var act=intent.fn==='listPosts'?'deletePost':intent.fn;
            renderPostCards(res?.posts||[], act);
            return true;
        }
    );
}

// CSS
var css=document.createElement('style');css.id='ba-admin-actions-css';
css.textContent=[
'.ba-post-cards{display:flex;flex-direction:column;gap:8px;max-height:300px;overflow-y:auto}',
'.ba-post-card{border-radius:12px;padding:10px 12px;transition:all .2s}',
'.dark .ba-post-card{background:rgba(255,255,255,0.07);border:1px solid rgba(255,255,255,0.13)}',
'body:not(.dark) .ba-post-card{background:#fff;border:1px solid #e2e8f0}',
'.ba-pc-head{display:flex;justify-content:space-between;margin-bottom:4px}',
'.ba-pc-author{font-weight:600;font-size:12px}.dark .ba-pc-author{color:#e2e8f0}',
'.ba-pc-time{font-size:11px;color:rgba(255,255,255,0.4)}body:not(.dark) .ba-pc-time{color:#94a3b8}',
'.ba-pc-text{font-size:12px;line-height:1.4;margin-bottom:6px;display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical;overflow:hidden}',
'.dark .ba-pc-text{color:rgba(255,255,255,0.65)}body:not(.dark) .ba-pc-text{color:#475569}',
'.ba-pc-meta{display:flex;gap:10px;font-size:11px;margin-bottom:8px;color:rgba(255,255,255,0.35)}',
'.ba-pc-btn{width:100%;padding:7px;border:none;border-radius:8px;color:#fff;font-size:12px;font-weight:600;cursor:pointer;transition:all .15s}',
'.ba-pc-btn:hover{filter:brightness(1.15)}.ba-pc-btn:disabled{opacity:.5;cursor:not-allowed}',
'@media(max-width:640px){.ba-post-cards{max-height:240px}}'
].join('\n');
if(document.getElementById('ba-admin-actions-css'))document.getElementById('ba-admin-actions-css').remove();
document.head.appendChild(css);
console.log('[AdminActions] v2.0 mit IntentRouter');
})();
