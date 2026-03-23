/**
 * glulando — Member Bubble Actions v1.1
 * v1.1: + createPost (Member postet in Community)
 *        + createSupportTicket (Support-Ticket direkt aus Bubble)
 *        + showProgress (Kurs-Fortschritt anzeigen)
 *        + showPoints (Gamification-Punkte)
 *        Erweiterte Trigger-Woerter fuer alle Aktionen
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
// MEMBER: Eigene Posts anzeigen & loeschen
// ══════════════════════════════════════════
function renderMemberPosts(posts){
    if(!posts||!posts.length){ showMsg('Du hast noch keine Beitr&auml;ge.'); return; }
    var html = '<div style="margin-bottom:8px;font-size:13px;font-weight:600">&#128172; Deine Beitr&auml;ge</div>';
    html += '<div class="ba-post-cards">';
    posts.forEach(function(p){
        html+='<div class="ba-post-card ba-member-post">';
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
                var id = btn.dataset.id; btn.disabled=true; btn.innerHTML='&#9203;...';
                var res = await API.del('/member/posts/'+id);
                if(res){
                    var card=btn.closest('.ba-post-card');
                    card.style.transition='all .3s';card.style.opacity='0';
                    setTimeout(function(){card.remove();},300);
                    showMsg('&#9989; Beitrag gel&ouml;scht!');
                } else { btn.disabled=false; btn.innerHTML='&#9888; Fehler'; }
            });
        });
    }
}

// ══════════════════════════════════════════
// MEMBER: Beitrag in Community erstellen
// ══════════════════════════════════════════
function showMemberCreatePost(prefill){
    var el = showMsg(
        '<div class="ba-post-compose">'+
            '<div class="ba-pc-label">&#128172; Beitrag schreiben</div>'+
            '<textarea id="ba-mpost-text" class="ba-post-ta" placeholder="Was m\u00f6chtest du teilen?" rows="4">'+H.esc(prefill||'')+'</textarea>'+
            '<div class="ba-post-actions">'+
                '<span id="ba-mpost-chars" class="ba-post-cc">0 / 2000</span>'+
                '<button id="ba-mpost-submit" class="ba-post-btn">&#9658; Posten</button>'+
            '</div>'+
        '</div>'
    );
    if(!el) return;
    var ta=el.querySelector('#ba-mpost-text'), cc=el.querySelector('#ba-mpost-chars'), btn=el.querySelector('#ba-mpost-submit');
    if(ta){
        ta.addEventListener('input',function(){ var l=ta.value.length; cc.textContent=l+' / 2000'; cc.style.color=l>1900?'#ef4444':''; btn.disabled=l===0||l>2000; });
        ta.dispatchEvent(new Event('input'));
        setTimeout(function(){ta.focus();ta.setSelectionRange(ta.value.length,ta.value.length);},100);
    }
    if(btn){
        btn.addEventListener('click', async function(){
            var content=ta?ta.value.trim():''; if(!content) return;
            btn.disabled=true; btn.innerHTML='&#9203; Posten...';
            var res = await API.post('/posts', {content:content});
            if(res){
                el.innerHTML='<div style="text-align:center;padding:12px">&#9989;<div style="font-size:13px;margin-top:6px">Beitrag ver\u00f6ffentlicht!</div>'+
                    '<a href="#" onclick="Router.navigate(\'/feed\');return false;" style="display:inline-block;margin-top:8px;font-size:12px;color:var(--primary)">Community ansehen &#8594;</a></div>';
                BubbleAgent.setState('success');
                setTimeout(function(){BubbleAgent.setState('idle');},1500);
            } else { btn.disabled=false; btn.innerHTML='&#9658; Posten'; }
        });
    }
}

// ══════════════════════════════════════════
// MEMBER: Support-Ticket erstellen
// ══════════════════════════════════════════
function showMemberSupportTicket(prefill){
    var el = showMsg(
        '<div class="ba-post-compose">'+
            '<div class="ba-pc-label">&#127381; Support-Ticket erstellen</div>'+
            '<input id="ba-ticket-subject" class="ba-post-ta" style="margin-bottom:8px;height:auto;padding:8px 12px" placeholder="Betreff (kurze Zusammenfassung)" value="'+H.esc(prefill||'')+'">'+
            '<textarea id="ba-ticket-msg" class="ba-post-ta" placeholder="Beschreibe dein Problem oder deine Frage..." rows="4"></textarea>'+
            '<div class="ba-post-actions">'+
                '<span style="font-size:11px;opacity:.5">Wir melden uns schnellstm\u00f6glich</span>'+
                '<button id="ba-ticket-submit" class="ba-post-btn">&#128231; Absenden</button>'+
            '</div>'+
        '</div>'
    );
    if(!el) return;
    var subj=el.querySelector('#ba-ticket-subject'), msg=el.querySelector('#ba-ticket-msg'), btn=el.querySelector('#ba-ticket-submit');
    if(btn){
        btn.addEventListener('click', async function(){
            var s=subj?subj.value.trim():'', m=msg?msg.value.trim():'';
            if(!s||!m){ showMsg('Bitte Betreff und Nachricht ausf\u00fcllen.'); return; }
            btn.disabled=true; btn.innerHTML='&#9203; Sende...';
            var res = await API.post('/support/tickets', {subject:s, message:m, priority:'medium'});
            if(res){
                el.innerHTML='<div style="text-align:center;padding:12px">&#9989;<div style="font-size:13px;margin-top:6px">Ticket erstellt! Wir melden uns bald.</div>'+
                    '<a href="#" onclick="Router.navigate(\'/support\');return false;" style="display:inline-block;margin-top:8px;font-size:12px;color:var(--primary)">Meine Tickets &#8594;</a></div>';
            } else { btn.disabled=false; btn.innerHTML='&#128231; Absenden'; }
        });
    }
}

// ══════════════════════════════════════════
// MEMBER: Fortschritt & Punkte anzeigen
// ══════════════════════════════════════════
async function showMemberProgress(){
    BubbleAgent.setState('thinking');
    var res = await API.get('/courses/my/progress');
    BubbleAgent.setState('idle');
    var courses = res?.courses || res?.progress || [];
    if(!courses.length){ showMsg('Du hast noch keinen Kurs-Fortschritt gespeichert. <a href="#" onclick="Router.navigate(\'/courses\');return false;">Kurse ansehen &#8594;</a>'); return; }
    var html='<div style="font-size:13px;font-weight:600;margin-bottom:8px">&#128218; Dein Fortschritt</div>';
    courses.slice(0,5).forEach(function(c){
        var pct=c.progress_percent||c.progress||0;
        html+='<div style="margin-bottom:10px">'+
            '<div style="display:flex;justify-content:space-between;font-size:12px;margin-bottom:3px">'+
                '<span style="font-weight:600">'+H.esc(c.title||c.course_title||'Kurs')+'</span>'+
                '<span style="opacity:.6">'+Math.round(pct)+'%</span>'+
            '</div>'+
            '<div style="height:5px;border-radius:3px;overflow:hidden;background:rgba(255,255,255,0.1)">'+
                '<div style="height:100%;width:'+Math.min(100,pct)+'%;background:var(--primary,#3b82f6);border-radius:3px;transition:width .4s"></div>'+
            '</div>'+
        '</div>';
    });
    html+='<a href="#" onclick="Router.navigate(\'/courses\');return false;" style="font-size:12px;color:var(--primary)">Alle Kurse &#8594;</a>';
    showMsg(html);
}

async function showMemberPoints(){
    BubbleAgent.setState('thinking');
    var res = await API.get('/gamification/balance');
    BubbleAgent.setState('idle');
    var pts = res?.points||res?.balance||0, lvl=res?.level||1, next=res?.next_level_points||0;
    showMsg(
        '<div style="text-align:center;padding:4px">'+
            '<div style="font-size:28px;font-weight:700">'+pts+' &#127942;</div>'+
            '<div style="font-size:13px;opacity:.7;margin-top:2px">Level '+lvl+(next?'  &bull;  noch '+next+' bis Level '+(lvl+1):'')+'</div>'+
            '<a href="#" onclick="Router.navigate(\'/gamification\');return false;" style="display:inline-block;margin-top:10px;font-size:12px;color:var(--primary)">Belohnungen ansehen &#8594;</a>'+
        '</div>'
    );
}

// ══════════════════════════════════════════
// IntentRouter — Member Execute-Handler (Prio 91)
// ══════════════════════════════════════════
IntentRouter.register('member_post_exec', 91,
    function(text, role){
        if(role === 'admin' || role === 'superadmin') return null;
        var lower = text.toLowerCase().replace(/[?!.,]/g,'').trim();

        // Post erstellen
        var hasCreate = /\b(erstell|poste?|schreib|ver\u00f6ffentlich|teile?|share|mach)\b/.test(lower);
        var hasPost   = /\b(beitrag|post|nachricht|update|community.?beitrag|in die community)\b/.test(lower);
        if(hasCreate && hasPost) return {type:'member_action', fn:'createPost'};

        // Post loeschen
        var hasDelete = /\b(loesch|l[o\u00f6]sch|entfern|delete|weg)\b/.test(lower);
        var hasMein   = /\b(meinen?|mein|meine|von mir)\b/.test(lower);
        if(hasDelete && hasPost && hasMein) return {type:'member_action', fn:'deleteOwnPost'};

        // Support
        var hasSupport = /\b(support|ticket|hilfe|problem|meld|anfrage|frage stellen|beschwerde|bug|fehler melden)\b/.test(lower);
        var hasCreate2 = /\b(erstell|schreib|meld|oeffne?|neu|stell)\b/.test(lower);
        if(hasSupport && hasCreate2) return {type:'member_action', fn:'createTicket'};
        // Auch allein: "Support anfragen", "Hilfe brauchen", "Ticket aufmachen"
        if(/\b(ticket aufmachen|ticket erstellen|support anfragen|hilfe brauche|problem melden|fehler melden|bug melden)\b/.test(lower)) return {type:'member_action', fn:'createTicket'};

        // Fortschritt
        if(/\b(fortschritt|mein fortschritt|wie weit bin ich|was hab ich schon|kurs fortschritt|lernfortschritt|was habe ich gemacht|was hab ich schon gemacht|wo stehe ich)\b/.test(lower)) return {type:'member_action', fn:'showProgress'};

        // Punkte
        if(/\b(punkte|meine punkte|xp|wie viele punkte|punktestand|gamification punkte|wieviel xp|mein level|level check)\b/.test(lower)) return {type:'member_action', fn:'showPoints'};

        return null;
    },
    async function(intent, text){
        if(intent.fn === 'createPost'){
            var content = text.replace(/\b(erstell|poste?|schreib|ver\u00f6ffentlich|teile?|share|mach)\s*(einen?\s*)?(beitrag|post|nachricht|update)?:?\s*/i,'').trim();
            if(content.toLowerCase() === text.trim().toLowerCase()) content = '';
            showMemberCreatePost(content);
            return true;
        }
        if(intent.fn === 'deleteOwnPost'){
            BubbleAgent.setState('thinking');
            var uid = State.user?.id||State.user?.sub;
            var res = await API.get('/member/posts?user_id='+uid+'&limit=6');
            BubbleAgent.setState('idle');
            renderMemberPosts(res?.posts||[]);
            return true;
        }
        if(intent.fn === 'createTicket'){
            var subject = text.replace(/\b(erstell|schreib|meld|oeffne?|neu|stell|support|ticket|hilfe|problem|anfrage|frage)\b/gi,'').trim();
            if(subject.length < 5) subject = '';
            showMemberSupportTicket(subject);
            return true;
        }
        if(intent.fn === 'showProgress'){
            await showMemberProgress();
            return true;
        }
        if(intent.fn === 'showPoints'){
            await showMemberPoints();
            return true;
        }
        return false;
    }
);

// KI-Prompt: Member-Faehigkeiten
if(typeof BubbleAgent !== 'undefined'){
    var _origInit = BubbleAgent.init;
    if(typeof _origInit === 'function'){
        BubbleAgent._memberCapsInjected = true;
    }
}

console.log('[MemberActions] v1.1 — createPost, Support, Fortschritt, Punkte aktiv');
})();
