/**
 * glulando — Member Bubble Actions v1.0
 * Members koennen: eigene Posts loeschen, eigene Kommentare loeschen.
 * NICHT: Farbe/Name/Aussehen aendern (Admin-only).
 * Registriert sich im Central Intent Router.
 */
(function(){
if(typeof IntentRouter==='undefined'||typeof API==='undefined') return;

function isMember(){
    var r = State.user?.role;
    return r === 'member' || r === 'free';
}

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
// Member Post-Karten rendern
// ══════════════════════════════════════════
function renderMemberPosts(posts){
    if(!posts||!posts.length){ showMsg('Du hast noch keine Beitr&auml;ge.'); return; }
    var html = '<div style="margin-bottom:8px;font-size:13px">Deine Beitr&auml;ge — tippe zum L&ouml;schen:</div>';
    html += '<div class="ba-post-cards">';
    posts.forEach(function(p){
        html+='<div class="ba-post-card ba-member-post" data-post-id="'+p.id+'">';
        html+='<div class="ba-pc-head"><span class="ba-pc-time">'+timeAgo(p.created_at)+'</span></div>';
        html+='<div class="ba-pc-text">'+((p.preview||p.content||'').substring(0,100))+'</div>';
        html+='<div class="ba-pc-meta"><span>&#10084; '+(p.likes_count||0)+'</span><span>&#128172; '+(p.comments_count||0)+'</span></div>';
        html+='<button class="ba-pc-btn ba-member-del-btn" style="background:#ef4444" data-id="'+p.id+'">&#128465; L&ouml;schen</button>';
        html+='</div>';
    });
    html+='</div>';
    var el = showMsg(html);
    if(el){
        el.querySelectorAll('.ba-member-del-btn').forEach(function(btn){
            btn.addEventListener('click', async function(e){
                e.stopPropagation();
                var id = btn.dataset.id;
                btn.disabled = true; btn.innerHTML = '&#9203;...';
                var res = await API.del('/member/posts/'+id);
                if(res){
                    var card = btn.closest('.ba-post-card');
                    card.style.transition='all .3s'; card.style.opacity='0';
                    setTimeout(function(){card.remove();},300);
                    showMsg('&#9989; Beitrag gel&ouml;scht!');
                    // Undo
                    if(window.BubbleUndo){
                        BubbleUndo.show('Beitrag gel&ouml;scht', function(){
                            // Undo nicht moeglich bei echtem Delete — nur Hinweis
                            showMsg('Undo ist leider nicht moeglich — der Beitrag wurde endgueltig entfernt.');
                        });
                    }
                } else {
                    btn.disabled=false; btn.innerHTML='&#9888; Fehler';
                }
            });
        });
    }
}

// ══════════════════════════════════════════
// Intent-Handler: Member Actions ausfuehren
// ══════════════════════════════════════════
IntentRouter.register('member_post_exec', 91,
    function(text, role){
        if(role === 'admin' || role === 'superadmin') return null;
        var lower = text.toLowerCase().replace(/[?!.,]/g,'').trim();
        var hasDelete = /\b(loesch|l[oö]sch|entfern|delete)\b/.test(lower);
        var hasPost = /\b(beitrag|post)\b/.test(lower);
        var hasMein = /\b(meinen?|mein)\b/.test(lower);
        if(hasDelete && hasPost && hasMein) return {type:'member_action', fn:'deleteOwnPost'};
        return null;
    },
    async function(intent, text){
        BubbleAgent.setState('thinking');
        var uid = State.user?.id || State.user?.sub;
        var res = await API.get('/member/posts?user_id='+uid+'&limit=6');
        BubbleAgent.setState('idle');
        renderMemberPosts(res?.posts || []);
        return true;
    }
);

// ══════════════════════════════════════════
// Member Capabilities fuer KI-Prompt
// ══════════════════════════════════════════
if(typeof BubbleAgent._getPageContent === 'function'){
    var _origPC = BubbleAgent._getPageContent;
    BubbleAgent._getPageContent = function(){
        var content = _origPC.call(this);
        if(isMember()){
            content += '\n\nMEMBER-FAEHIGKEITEN:\n';
            content += '- Eigene Community-Beitraege loeschen (sage "ich zeige dir deine Beitraege")\n';
            content += '- Community besuchen, Chat- und Gruppenraeume nutzen\n';
            content += '- Kurs-Fortschritt einsehen\n';
            content += '- NICHT moeglich: Bubble-Design aendern (das macht der Admin)\n';
            content += 'Wenn Member nach Design/Farbe/Name fragt: erklaere dass der Admin das einstellt.\n';
        }
        return content;
    };
}

console.log('[MemberActions] Member Bubble Actions geladen');
})();
