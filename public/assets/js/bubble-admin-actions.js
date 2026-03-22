/**
 * glulando — Bubble Admin Actions v1.1
 * v1.1: FIX — Flexiblere Patterns (Aktionswort kann am Anfang ODER Ende stehen)
 *        "kannst du meinen Beitrag löschen" funktioniert jetzt
 * v1.0: Post loeschen/pinnen via Bubble
 */
(function(){
if(typeof BubbleAgent==='undefined'||typeof API==='undefined')return;

/**
 * Erkennt Admin-Aktionen. Flexibel: Aktionswort am Anfang oder Ende.
 */
function detectAction(text){
    var lower = text.toLowerCase().replace(/[?!.,]/g,'').trim();

    // Enthält Aktionswörter?
    var hasDelete = /\b(loesch|l[oö]sch|entfern|delete|remove)\b/.test(lower);
    var hasPin = /\b(pin|pinne|anpinn|anhefte|fixier)\b/.test(lower);
    var hasUnpin = /\b(unpin|entpin|abhefte|abpinn)\b/.test(lower);
    var hasList = /\b(zeig|list|show|welche)\b/.test(lower);

    // Enthält Post/Beitrag?
    var hasPost = /\b(beitrag|beitr[aä]ge|post|posts|community.?beitrag|community.?post)\b/.test(lower);
    var hasComment = /\b(kommentar|comment|kommentare)\b/.test(lower);

    // Kombinationen
    if(hasDelete && hasPost) return 'deletePost';
    if(hasDelete && hasComment) return 'deleteComment';
    if(hasUnpin && hasPost) return 'unpinPost';
    if(hasPin && hasPost) return 'pinPost';
    if(hasList && hasPost) return 'listPosts';

    return null;
}

function isAdmin(){
    return State.user?.role === 'admin' || State.user?.role === 'superadmin';
}

function showMsg(html){
    var msgs = BubbleAgent._getMsgs(); if(!msgs) return;
    var div = document.createElement('div');
    div.className = 'ba-msg ba-msg-ai';
    div.innerHTML = html;
    msgs.appendChild(div);
    BubbleAgent._scrollToBottom(msgs);
    return div;
}

function timeAgo(dateStr){
    var s = Math.floor((Date.now() - new Date(dateStr)) / 1000);
    if(s < 60) return 'gerade';
    if(s < 3600) return Math.floor(s/60) + ' Min';
    if(s < 86400) return Math.floor(s/3600) + ' Std';
    return Math.floor(s/86400) + ' Tage';
}

function renderPostCards(posts, action){
    if(!posts || !posts.length){
        showMsg('Keine Beitr&auml;ge gefunden.');
        BubbleAgent.setState('idle');
        return;
    }

    var actionLabel = action === 'deletePost' ? 'L&ouml;schen' : action === 'pinPost' ? 'Pinnen' : 'Aktion';
    var actionColor = action === 'deletePost' ? '#ef4444' : '#3b82f6';
    var actionIcon = action === 'deletePost' ? '&#128465;' : '&#128204;';

    var html = '<div style="margin-bottom:8px;font-size:13px">W&auml;hle den Beitrag:</div>';
    html += '<div class="ba-post-cards">';

    posts.forEach(function(p){
        html += '<div class="ba-post-card" data-post-id="' + p.id + '" data-action="' + action + '">';
        html += '<div class="ba-pc-head">';
        html += '<span class="ba-pc-author">' + (p.author || '?') + '</span>';
        html += '<span class="ba-pc-time">' + timeAgo(p.created_at) + '</span>';
        html += '</div>';
        html += '<div class="ba-pc-text">' + (p.preview || '(leer)') + '</div>';
        html += '<div class="ba-pc-meta">';
        html += '<span>&#10084; ' + (p.likes||0) + '</span>';
        html += '<span>&#128172; ' + (p.comments||0) + '</span>';
        if(p.pinned) html += '<span>&#128204;</span>';
        html += '</div>';
        html += '<button class="ba-pc-btn" style="background:' + actionColor + '">' + actionIcon + ' ' + actionLabel + '</button>';
        html += '</div>';
    });

    html += '</div>';
    var msgEl = showMsg(html);

    if(msgEl){
        msgEl.querySelectorAll('.ba-pc-btn').forEach(function(btn){
            btn.addEventListener('click', function(e){
                e.stopPropagation();
                var card = btn.closest('.ba-post-card');
                executeAction(card.dataset.action, card.dataset.postId, card, btn);
            });
        });
    }
}

async function executeAction(action, postId, cardEl, btn){
    btn.disabled = true;
    btn.innerHTML = '&#9203;...';

    var result = null;
    if(action === 'deletePost'){
        result = await API.del('/admin/bubble/actions/posts/' + postId);
    } else if(action === 'pinPost' || action === 'unpinPost'){
        result = await API.patch('/admin/bubble/actions/posts/' + postId + '/pin');
    }

    if(result){
        if(action === 'deletePost'){
            cardEl.style.transition = 'all .3s';
            cardEl.style.opacity = '0';
            cardEl.style.maxHeight = '0';
            setTimeout(function(){ cardEl.remove(); }, 300);
            showMsg('&#9989; Beitrag gel&ouml;scht!');
        } else {
            btn.innerHTML = result.pinned ? '&#128204; Gepinnt' : '&#9989; Entpinnt';
            showMsg(result.pinned ? '&#128204; Gepinnt!' : '&#9989; Entpinnt!');
        }
        BubbleAgent.setState('success');
        setTimeout(function(){ BubbleAgent.setState('idle'); }, 1500);
    } else {
        btn.disabled = false;
        btn.innerHTML = '&#9888; Nochmal';
    }
}

// ══════════════════════════════════════════
// Hook detectIntent
// ══════════════════════════════════════════
var _origDetect = BubbleAgent.detectIntent;
BubbleAgent.detectIntent = function(text){
    if(!text || !isAdmin()) return _origDetect.call(this, text);
    var action = detectAction(text);
    if(action) return { type:'admin_action', fn: action };
    return _origDetect.call(this, text);
};

// ══════════════════════════════════════════
// Hook send
// ══════════════════════════════════════════
var _origSend = BubbleAgent.send;
BubbleAgent.send = async function(text){
    if(!text?.trim() || this._sending) return;

    var intent = this.detectIntent(text);
    if(intent && intent.type === 'admin_action'){
        var msgs = this._getMsgs();
        var top = document.querySelector('.ba-home-top');
        if(top && this.mode === 'home') top.classList.add('ba-top-compact');
        if(msgs) msgs.innerHTML += '<div class="ba-msg ba-msg-user">' + H.esc(text) + '</div>';
        this._scrollToBottom(msgs);
        this.setState('thinking');

        var userId = 0;
        if(/\b(meinen?|mein)\b/i.test(text)){
            userId = State.user?.id || State.user?.sub || 0;
        }

        var url = '/admin/bubble/actions/posts?limit=6';
        if(userId) url += '&user_id=' + userId;

        var res = await API.get(url);
        this.setState('idle');

        var targetAction = intent.fn;
        if(targetAction === 'listPosts') targetAction = 'deletePost';
        renderPostCards(res?.posts || [], targetAction);
        return;
    }

    return _origSend.call(this, text);
};

// ══════════════════════════════════════════
// CSS
// ══════════════════════════════════════════
var css = document.createElement('style');
css.id = 'ba-admin-actions-css';
css.textContent = [
'.ba-post-cards{display:flex;flex-direction:column;gap:8px;max-height:300px;overflow-y:auto}',
'.ba-post-card{border-radius:12px;padding:10px 12px;transition:all .2s}',
'.dark .ba-post-card{background:rgba(255,255,255,0.07);border:1px solid rgba(255,255,255,0.13)}',
'body:not(.dark) .ba-post-card{background:#fff;border:1px solid #e2e8f0}',
'.ba-pc-head{display:flex;justify-content:space-between;margin-bottom:4px}',
'.ba-pc-author{font-weight:600;font-size:12px}',
'.dark .ba-pc-author{color:#e2e8f0}',
'.ba-pc-time{font-size:11px;color:rgba(255,255,255,0.4)}',
'body:not(.dark) .ba-pc-time{color:#94a3b8}',
'.ba-pc-text{font-size:12px;line-height:1.4;margin-bottom:6px;display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical;overflow:hidden}',
'.dark .ba-pc-text{color:rgba(255,255,255,0.65)}',
'body:not(.dark) .ba-pc-text{color:#475569}',
'.ba-pc-meta{display:flex;gap:10px;font-size:11px;margin-bottom:8px;color:rgba(255,255,255,0.35)}',
'body:not(.dark) .ba-pc-meta{color:#94a3b8}',
'.ba-pc-btn{width:100%;padding:7px;border:none;border-radius:8px;color:#fff;font-size:12px;font-weight:600;cursor:pointer;transition:all .15s}',
'.ba-pc-btn:hover{filter:brightness(1.15)}',
'.ba-pc-btn:disabled{opacity:0.5;cursor:not-allowed}',
'@media(max-width:640px){.ba-post-cards{max-height:240px}}'
].join('\n');
if(document.getElementById('ba-admin-actions-css')) document.getElementById('ba-admin-actions-css').remove();
document.head.appendChild(css);

console.log('[AdminActions] Bubble Admin Actions v1.1 geladen');
})();
