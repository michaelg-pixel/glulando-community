/**
 * glulando — Bubble Admin Actions v1.0
 * Admin kann via Bubble Community-Posts loeschen, pinnen, Kommentare loeschen.
 * Erkennt Befehle wie: "loesch meinen letzten Beitrag", "pin den Post", etc.
 * Zeigt Auswahl-Karten, Admin klickt → Aktion wird ausgefuehrt.
 */
(function(){
if(typeof BubbleAgent==='undefined'||typeof API==='undefined')return;

var ACTION_PATTERNS = {
    deletePost: [
        /(?:loesch|l[oö]sch|entfern|delete|remove)\s*(?:den|meinen?|diesen?)?\s*(?:letzten?)?\s*(?:beitrag|post|community.?post|community.?beitrag)/i,
        /(?:beitrag|post)\s*(?:loesch|l[oö]sch|entfern|delete)/i,
    ],
    pinPost: [
        /(?:pin|pinne|anpinn|anhefte|fixier)\s*(?:den|meinen?)?\s*(?:beitrag|post)/i,
        /(?:beitrag|post)\s*(?:pin|pinne|anpinn|fixier)/i,
    ],
    unpinPost: [
        /(?:unpin|entpin|loesp|abhefte|abpinn)\s*(?:den|meinen?)?\s*(?:beitrag|post)/i,
    ],
    deleteComment: [
        /(?:loesch|l[oö]sch|entfern|delete)\s*(?:den|meinen?)?\s*(?:letzten?)?\s*(?:kommentar|comment)/i,
    ],
    listPosts: [
        /(?:zeig|zeige|show|list)\s*(?:mir\s+)?(?:meine?\s+)?(?:letzten?)?\s*(?:beitraege|posts|community)/i,
        /(?:welche|was)\s+(?:beitraege|posts)\s+(?:habe|gibt)/i,
    ],
};

function detectAction(text){
    var lower = text.toLowerCase().replace(/[?!.,]/g,'').trim();
    for(var action in ACTION_PATTERNS){
        for(var i=0; i<ACTION_PATTERNS[action].length; i++){
            if(ACTION_PATTERNS[action][i].test(lower)) return action;
        }
    }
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

/**
 * Post-Auswahl-Karten rendern.
 */
function renderPostCards(posts, action){
    if(!posts || !posts.length){
        showMsg('Keine Beitr&auml;ge gefunden.');
        return;
    }

    var actionLabel = action === 'deletePost' ? 'L&ouml;schen' : action === 'pinPost' ? 'Pinnen' : 'Aktion';
    var actionColor = action === 'deletePost' ? '#ef4444' : '#3b82f6';
    var actionIcon = action === 'deletePost' ? '&#128465;' : action === 'pinPost' ? '&#128204;' : '&#9989;';

    var html = '<div style="margin-bottom:8px;font-size:13px">W&auml;hle den Beitrag:</div>';
    html += '<div class="ba-post-cards">';

    posts.forEach(function(p){
        html += '<div class="ba-post-card" data-post-id="' + p.id + '" data-action="' + action + '">';
        html += '<div class="ba-post-card-head">';
        html += '<span class="ba-post-card-author">' + (p.author || 'Unbekannt') + '</span>';
        html += '<span class="ba-post-card-time">' + timeAgo(p.created_at) + '</span>';
        html += '</div>';
        html += '<div class="ba-post-card-text">' + (p.preview || '(kein Text)') + '</div>';
        html += '<div class="ba-post-card-meta">';
        html += '<span>&#10084; ' + (p.likes||0) + '</span>';
        html += '<span>&#128172; ' + (p.comments||0) + '</span>';
        if(p.pinned) html += '<span>&#128204; gepinnt</span>';
        html += '</div>';
        html += '<button class="ba-post-card-btn" style="background:' + actionColor + '">' + actionIcon + ' ' + actionLabel + '</button>';
        html += '</div>';
    });

    html += '</div>';

    var msgEl = showMsg(html);

    // Bind buttons
    if(msgEl){
        msgEl.querySelectorAll('.ba-post-card-btn').forEach(function(btn){
            btn.addEventListener('click', function(e){
                e.stopPropagation();
                var card = btn.closest('.ba-post-card');
                var postId = card.dataset.postId;
                var act = card.dataset.action;
                executeAction(act, postId, card);
            });
        });
    }
}

async function executeAction(action, postId, cardEl){
    var btn = cardEl.querySelector('.ba-post-card-btn');
    if(btn){
        btn.disabled = true;
        btn.innerHTML = '&#9203; Wird ausgef&uuml;hrt...';
    }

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
            cardEl.style.padding = '0';
            cardEl.style.margin = '0';
            setTimeout(function(){ cardEl.remove(); }, 300);
            showMsg('&#9989; Beitrag gel&ouml;scht' + (result.preview ? ': <em>' + result.preview.substring(0,50) + '...</em>' : ''));
        } else {
            var pinned = result.pinned;
            if(btn) btn.innerHTML = pinned ? '&#128204; Gepinnt' : '&#9989; Entpinnt';
            showMsg(pinned ? '&#128204; Beitrag gepinnt!' : '&#9989; Beitrag entpinnt!');
        }
        BubbleAgent.setState('success');
        setTimeout(function(){ BubbleAgent.setState('idle'); }, 1500);
    } else {
        if(btn){ btn.disabled = false; btn.innerHTML = '&#9888; Fehler — nochmal'; }
    }
}

// ══════════════════════════════════════════
// Hook: detectIntent erweitern
// ══════════════════════════════════════════
var _origDetect = BubbleAgent.detectIntent;
BubbleAgent.detectIntent = function(text){
    if(!text || !isAdmin()) return _origDetect.call(this, text);

    var action = detectAction(text);
    if(action){
        return { type:'admin_action', fn: action, data:{} };
    }

    return _origDetect.call(this, text);
};

// ══════════════════════════════════════════
// Hook: send — Admin Actions ausfuehren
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

        if(intent.fn === 'listPosts' || intent.fn === 'deletePost' || intent.fn === 'pinPost' || intent.fn === 'unpinPost'){
            // Posts laden und Auswahl anzeigen
            var userId = 0;
            // "meinen" = nur eigene Posts
            if(/\b(meinen?|mein)\b/i.test(text)){
                userId = State.user?.id || State.user?.sub || 0;
            }
            var url = '/admin/bubble/actions/posts?limit=6';
            if(userId) url += '&user_id=' + userId;

            var res = await API.get(url);
            this.setState('idle');

            if(intent.fn === 'listPosts'){
                renderPostCards(res?.posts || [], 'deletePost');
            } else {
                renderPostCards(res?.posts || [], intent.fn);
            }
            return;
        }

        if(intent.fn === 'deleteComment'){
            showMsg('Kommentar-L&ouml;schung kommt bald. Geh in den Beitrag und l&ouml;sche den Kommentar direkt.');
            this.setState('idle');
            return;
        }

        this.setState('idle');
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
'.ba-post-cards{display:flex;flex-direction:column;gap:8px;max-height:340px;overflow-y:auto}',

'.ba-post-card{border-radius:12px;padding:10px 12px;transition:all .2s;position:relative}',
'.dark .ba-post-card{background:rgba(255,255,255,0.06);border:1px solid rgba(255,255,255,0.12)}',
'body:not(.dark) .ba-post-card{background:#fff;border:1px solid #e2e8f0}',
'.ba-post-card:hover{transform:translateY(-1px)}',
'.dark .ba-post-card:hover{border-color:rgba(255,255,255,0.25);background:rgba(255,255,255,0.09)}',

'.ba-post-card-head{display:flex;justify-content:space-between;align-items:center;margin-bottom:4px}',
'.ba-post-card-author{font-weight:600;font-size:12px}',
'.dark .ba-post-card-author{color:#e2e8f0}',
'body:not(.dark) .ba-post-card-author{color:#1e293b}',
'.ba-post-card-time{font-size:11px}',
'.dark .ba-post-card-time{color:rgba(255,255,255,0.4)}',
'body:not(.dark) .ba-post-card-time{color:#94a3b8}',

'.ba-post-card-text{font-size:12px;line-height:1.4;margin-bottom:6px;display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical;overflow:hidden}',
'.dark .ba-post-card-text{color:rgba(255,255,255,0.7)}',
'body:not(.dark) .ba-post-card-text{color:#475569}',

'.ba-post-card-meta{display:flex;gap:10px;font-size:11px;margin-bottom:8px}',
'.dark .ba-post-card-meta{color:rgba(255,255,255,0.35)}',
'body:not(.dark) .ba-post-card-meta{color:#94a3b8}',

'.ba-post-card-btn{width:100%;padding:6px;border:none;border-radius:8px;color:#fff;font-size:12px;font-weight:600;cursor:pointer;transition:all .15s}',
'.ba-post-card-btn:hover{filter:brightness(1.1);transform:scale(1.01)}',
'.ba-post-card-btn:disabled{opacity:0.6;cursor:not-allowed;transform:none}',

'@media(max-width:640px){.ba-post-cards{max-height:260px}.ba-post-card{padding:8px 10px}}'
].join('\n');
if(!document.getElementById('ba-admin-actions-css')) document.head.appendChild(css);

})();
