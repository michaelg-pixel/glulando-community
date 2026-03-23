/**
 * glulando — Chat Delete Intent v2.1
 * v2.1: Nach clear_all → Welcome-Bubble + ahDynamicGreeting() neu triggern
 * v2.0: IU-basiert
 *
 * PRIO 85 im IntentRouter
 */
(function(){
if(typeof IntentRouter === 'undefined' || typeof IU === 'undefined') return;

function detect(text){
    var toks = IU.tok(text), n = IU.norm(text);
    if(!toks.length) return null;

    if(IU.hasAny(toks, IU.V_DELETE) && IU.hasAny(toks, IU.O_LAST))
        return { type:'chat_delete', action:'delete_last' };
    if(/^undo$/.test(n) || /^rueckgaengig$/.test(n))
        return { type:'chat_delete', action:'delete_last' };

    if(IU.hasAny(toks, IU.V_DELETE) && IU.hasAny(toks, IU.O_CHAT))
        return { type:'chat_delete', action:'clear_all' };
    if(IU.hasAny(toks, IU.V_DELETE) && IU.hasAny(toks, IU.O_ALL))
        return { type:'chat_delete', action:'clear_all' };
    if(IU.hasAny(toks, IU.V_CLEAR) && IU.hasAny(toks, IU.O_CHAT))
        return { type:'chat_delete', action:'clear_all' };
    if(/neuer?\s*chat/.test(n) || /nochmal.*vorn/.test(n))
        return { type:'chat_delete', action:'clear_all' };

    return null;
}

/** Frische Welcome-Bubble einfügen + KI-Greeting triggern */
function reinjectGreeting(msgs){
    var welcomeDiv = document.createElement('div');
    welcomeDiv.className = 'ah-msg ah-msg-ai';
    welcomeDiv.innerHTML = '<div class="ah-dot" data-av="1"></div>'
        + '<div class="ah-bub">'
        + '<span class="ah-skel ah-skel-l"></span>'
        + '<span class="ah-skel ah-skel-m"></span>'
        + '<span class="ah-skel ah-skel-s"></span>'
        + '</div>';
    msgs.appendChild(welcomeDiv);

    /* Avatar-Dot patchen */
    var dot = welcomeDiv.querySelector('.ah-dot');
    if(dot && typeof BubbleAgent !== 'undefined'){
        var coach = BubbleAgent.coach || {};
        dot.style.cssText += ';overflow:hidden;display:flex;align-items:center;justify-content:center;font-size:11px;font-weight:700;color:#fff;';
        if(coach.avatar) dot.style.background = 'url('+coach.avatar+') center/cover no-repeat';
        else dot.textContent = coach.initials || 'KI';
    }

    /* Greeting triggern mit der neuen Bubble als Target */
    var bub = welcomeDiv.querySelector('.ah-bub');
    if(typeof window.ahDynamicGreeting === 'function'){
        window.ahDynamicGreeting(bub);
    } else {
        bub.innerHTML = 'Hallo! Was m\u00f6chtest du heute angehen?';
    }
}

async function execute(intent){
    if(intent.type !== 'chat_delete') return false;
    var msgs = document.getElementById('ah-msgs');
    if(!msgs) return false;

    if(intent.action === 'clear_all'){
        var old = msgs.querySelector('.ahh-confirm-row');
        if(old) old.closest('.ah-msg')?.remove();

        var div = document.createElement('div');
        div.className = 'ah-msg ah-msg-ai';
        div.innerHTML = '<div class="ah-dot" data-av="1"></div>'
            + '<div class="ah-bub">M\u00f6chtest du den gesamten Chat-Verlauf l\u00f6schen?'
            + '<div class="ahh-confirm-row" style="display:flex;gap:8px;margin-top:10px">'
            + '<button class="ah-act ah-act-p ahh-cfm-yes" style="flex:1">Ja, l\u00f6schen</button>'
            + '<button class="ah-act ahh-cfm-no" style="flex:1">Abbrechen</button>'
            + '</div></div>';
        msgs.appendChild(div);
        msgs.scrollTop = msgs.scrollHeight;

        div.querySelector('.ahh-cfm-no')?.addEventListener('click', function(){
            fade(div);
        });
        div.querySelector('.ahh-cfm-yes')?.addEventListener('click', async function(){
            div.querySelector('.ahh-confirm-row').innerHTML
                = '<span style="opacity:.5;font-size:12px">L\u00f6sche...</span>';
            try {
                await API.del('/bubble/chat');
                /* Alles entfernen */
                msgs.querySelectorAll('.ahh-entry').forEach(function(el){ el.remove(); });
                div.remove();
                /* v2.1: Proaktive Begrüßung neu einfügen */
                reinjectGreeting(msgs);
                if(typeof Toast !== 'undefined') Toast.success('Verlauf gel\u00f6scht.');
            } catch(e){
                div.querySelector('.ah-bub').innerHTML = '&#10060; Fehler beim L\u00f6schen.';
            }
        });
        return true;
    }

    if(intent.action === 'delete_last'){
        var entries = msgs.querySelectorAll('.ahh-entry[data-msg-id]');
        if(!entries.length){
            var nd = document.createElement('div');
            nd.className = 'ah-msg ah-msg-ai';
            nd.innerHTML = '<div class="ah-dot" data-av="1"></div>'
                + '<div class="ah-bub" style="opacity:.6">Kein Eintrag zum L\u00f6schen.</div>';
            msgs.appendChild(nd);
            msgs.scrollTop = msgs.scrollHeight;
            setTimeout(function(){ fade(nd); }, 2000);
            return true;
        }
        var last = entries[entries.length - 1];
        var id = parseInt(last.dataset.msgId, 10);
        if(id > 0){
            try {
                await API.del('/bubble/chat/message/' + id);
                slideOut(last);
            } catch(e){
                if(typeof Toast !== 'undefined') Toast.error('Fehler.');
            }
        }
        return true;
    }
    return false;
}

function fade(el){
    el.style.transition = 'opacity .3s';
    el.style.opacity = '0';
    setTimeout(function(){ el.remove(); }, 300);
}
function slideOut(el){
    el.style.transition = 'opacity .25s, transform .25s';
    el.style.opacity = '0';
    el.style.transform = 'translateX(40px)';
    setTimeout(function(){ el.remove(); }, 260);
}

IntentRouter.register('chat_delete', 85, detect, execute);
})();
