/**
 * glulando — Bubble Admin Actions v2.1
 * v2.1: + createPost — KI kann Beitrag direkt in Community posten
 *        Admin tippt Text → KI zeigt Vorschau + Space-Auswahl → 1-Klick posten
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

// ══════════════════════════════════════════
// POST ERSTELLEN — Dialog
// ══════════════════════════════════════════
async function showCreatePostDialog(prefillText) {
    BubbleAgent.setState('thinking');
    var spaces = [];
    try {
        var sd = await API.get('/admin/bubble/actions/spaces');
        spaces = sd?.spaces || [];
    } catch(e) {}
    BubbleAgent.setState('idle');

    var spaceOpts = '<option value="">Allgemeiner Feed</option>' +
        spaces.map(function(s){
            return '<option value="'+s.id+'">'+H.esc(s.name)+'</option>';
        }).join('');

    var el = showMsg(
        '<div class="ba-post-compose">'+
            '<div class="ba-pc-label">&#128172; Beitrag ver\u00f6ffentlichen</div>'+
            '<textarea id="ba-post-text" class="ba-post-ta" placeholder="Was m\u00f6chtest du posten?" rows="4">'+H.esc(prefillText||'')+'</textarea>'+
            (spaces.length ? '<select id="ba-post-space" class="ba-post-sel">'+spaceOpts+'</select>' : '')+
            '<div class="ba-post-actions">'+
                '<span id="ba-post-chars" class="ba-post-cc">0 / 5000</span>'+
                '<button id="ba-post-submit" class="ba-post-btn">&#9658; Ver\u00f6ffentlichen</button>'+
            '</div>'+
        '</div>'
    );

    if (!el) return;

    var ta = el.querySelector('#ba-post-text');
    var cc = el.querySelector('#ba-post-chars');
    var btn = el.querySelector('#ba-post-submit');

    if (ta) {
        // Zeichenzaehler
        ta.addEventListener('input', function(){
            var len = ta.value.length;
            cc.textContent = len + ' / 5000';
            cc.style.color = len > 4800 ? '#ef4444' : '';
            btn.disabled = len === 0 || len > 5000;
        });
        // Initial
        ta.dispatchEvent(new Event('input'));
        setTimeout(function(){ ta.focus(); ta.setSelectionRange(ta.value.length, ta.value.length); }, 100);
    }

    if (btn) {
        btn.addEventListener('click', async function() {
            var content = ta ? ta.value.trim() : '';
            if (!content) return;
            var spaceEl = el.querySelector('#ba-post-space');
            var spaceId = spaceEl ? (parseInt(spaceEl.value) || null) : null;

            btn.disabled = true;
            btn.innerHTML = '&#9203; Posten...';

            var res = await API.post('/admin/bubble/actions/posts', { content: content, space_id: spaceId });
            if (res) {
                el.innerHTML = '<div style="text-align:center;padding:12px">'+
                    '<div style="font-size:22px">&#9989;</div>'+
                    '<div style="font-size:13px;margin-top:6px">Beitrag ver\u00f6ffentlicht!</div>'+
                    '<div style="font-size:11px;opacity:.6;margin-top:4px">"'+H.esc(content.substring(0,60))+(content.length>60?'...':'')+'"</div>'+
                    '<a href="#" onclick="Router.navigate(\'/feed\');return false;" style="display:inline-block;margin-top:10px;font-size:12px;color:var(--primary)">Community \u00f6ffnen &#8594;</a>'+
                '</div>';
                BubbleAgent.setState('success');
                setTimeout(function(){ BubbleAgent.setState('idle'); }, 1500);
            } else {
                btn.disabled = false;
                btn.innerHTML = '&#9658; Nochmal';
            }
        });
    }
}

// ══════════════════════════════════════════
// POST-KARTEN fuer Delete/Pin
// ══════════════════════════════════════════
function renderPostCards(posts, action){
    if(!posts||!posts.length){ showMsg('Keine Beitr\u00e4ge gefunden.'); BubbleAgent.setState('idle'); return; }
    var lbl = action==='deletePost'?'L\u00f6schen':action==='pinPost'?'Pinnen':'Aktion';
    var col = action==='deletePost'?'#ef4444':'#3b82f6';
    var ico = action==='deletePost'?'&#128465;':'&#128204;';
    var html='<div style="margin-bottom:8px;font-size:13px">W\u00e4hle den Beitrag:</div><div class="ba-post-cards">';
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
            showMsg('&#9989; Beitrag gel\u00f6scht!');
        } else {
            btn.innerHTML = res.pinned?'&#128204; Gepinnt':'&#9989; Entpinnt';
            showMsg(res.pinned?'&#128204; Gepinnt!':'&#9989; Entpinnt!');
        }
        BubbleAgent.setState('success');
        setTimeout(function(){BubbleAgent.setState('idle');},1500);
    } else { btn.disabled=false; btn.innerHTML='&#9888; Nochmal'; }
}

// ══════════════════════════════════════════
// IntentRouter: Execute-Handler
// ══════════════════════════════════════════
if(typeof IntentRouter!=='undefined'){
    IntentRouter.register('admin_actions_exec', 101,
        function(text, role){
            if(role!=='admin'&&role!=='superadmin') return null;
            var lower=text.toLowerCase().replace(/[?!]/g,'').trim();
            // Post erstellen
            var hasCreate=/\b(erstell|poste?|schreib|ver\u00f6ffentlich|publizier|teile?|share)\b/.test(lower);
            var hasPost=/\b(beitrag|post|nachricht|ankuendigung|news|update|community.?beitrag)\b/.test(lower);
            if(hasCreate&&hasPost) return{type:'admin_action',fn:'createPost'};
            // Post verwalten
            var hasDelete=/\b(loesch|l[o\u00f6]sch|entfern|delete|remove)\b/.test(lower);
            var hasPin=/\b(pin|pinne|anpinn|fixier)\b/.test(lower);
            var hasList=/\b(zeig|list|show|welche)\b/.test(lower);
            if(hasDelete&&hasPost)return{type:'admin_action',fn:'deletePost'};
            if(hasPin&&hasPost)return{type:'admin_action',fn:'pinPost'};
            if(hasList&&hasPost)return{type:'admin_action',fn:'listPosts'};
            return null;
        },
        async function(intent, text){
            if(intent.fn==='createPost'){
                // Praefix-Woerter entfernen und Text extrahieren
                var content = text
                    .replace(/\b(erstell|poste?|schreib|ver\u00f6ffentlich|publizier|teile?|share)\s+(einen?\s+)?(community.?)?(beitrag|post|nachricht|ankuendigung|news|update)?:?\s*/i,'')
                    .trim();
                // Falls nichts sinnvolles uebrig → leeres Formular
                if(content.toLowerCase()===text.toLowerCase().trim()) content='';
                showCreatePostDialog(content);
                return true;
            }
            BubbleAgent.setState('thinking');
            var userId=0;
            if(/\b(meinen?|mein)\b/i.test(text)) userId=State.user?.id||State.user?.sub||0;
            var url='/admin/bubble/actions/posts?limit=6';
            if(userId)url+='&user_id='+userId;
            var res=await API.get(url);
            BubbleAgent.setState('idle');
            renderPostCards(res?.posts||[], intent.fn==='listPosts'?'deletePost':intent.fn);
            return true;
        }
    );
}

// CSS
var css=document.createElement('style');css.id='ba-admin-actions-css';
css.textContent=[
// Post-Karten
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
// Compose
'.ba-post-compose{display:flex;flex-direction:column;gap:10px}',
'.ba-pc-label{font-size:13px;font-weight:600;display:flex;align-items:center;gap:6px}',
'.ba-post-ta{width:100%;border-radius:10px;padding:10px 12px;font-size:13px;line-height:1.5;resize:vertical;min-height:80px;box-sizing:border-box;font-family:inherit}',
'.dark .ba-post-ta{background:rgba(255,255,255,0.06);border:1px solid rgba(255,255,255,0.15);color:#f1f5f9}',
'body:not(.dark) .ba-post-ta{background:#f8fafc;border:1px solid #cbd5e1;color:#1e293b}',
'.ba-post-ta:focus{outline:none;border-color:var(--primary,#3b82f6)}',
'.ba-post-sel{width:100%;padding:8px 10px;border-radius:8px;font-size:13px}',
'.dark .ba-post-sel{background:rgba(255,255,255,0.06);border:1px solid rgba(255,255,255,0.15);color:#f1f5f9}',
'body:not(.dark) .ba-post-sel{background:#f8fafc;border:1px solid #cbd5e1;color:#1e293b}',
'.ba-post-actions{display:flex;justify-content:space-between;align-items:center}',
'.ba-post-cc{font-size:11px;color:rgba(255,255,255,0.35)}body:not(.dark) .ba-post-cc{color:#94a3b8}',
'.ba-post-btn{padding:9px 18px;border:none;border-radius:9px;background:var(--primary,#3b82f6);color:#fff;font-size:13px;font-weight:600;cursor:pointer;transition:all .15s}',
'.ba-post-btn:hover{filter:brightness(1.12)}.ba-post-btn:disabled{opacity:.5;cursor:not-allowed}',
'@media(max-width:640px){.ba-post-cards{max-height:240px}}'
].join('\n');
if(document.getElementById('ba-admin-actions-css'))document.getElementById('ba-admin-actions-css').remove();
document.head.appendChild(css);
console.log('[AdminActions] v2.1 — createPost aktiv');
})();
