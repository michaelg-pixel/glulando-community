/**
 * glulando — Chat Delete Intent v2.0
 * v2.0: Nutzt IU (IntentUtils) — Wortgruppen statt starre Regex
 *
 * "lösche mir bitte den gesamten Chat"     → V_DELETE + O_CHAT → clear_all
 * "kannst du alles löschen"                → V_DELETE + O_ALL  → clear_all
 * "chat leeren"                            → V_CLEAR  + O_CHAT → clear_all
 * "lösch die letzte Nachricht"             → V_DELETE + O_LAST → delete_last
 * "undo" / "rückgängig"                    → Sonderwort        → delete_last
 * "neuer chat" / "nochmal von vorn"        → Sondermuster      → clear_all
 *
 * PRIO 85 — über commands:80, unter admin_actions:100
 */
(function(){
if(typeof IntentRouter === 'undefined' || typeof IU === 'undefined') return;

/* ── Detect ──────────────────────────────── */
function detect(text){
    var toks = IU.tok(text), n = IU.norm(text);
    if(!toks.length) return null;

    /* Letzte Nachricht löschen */
    if(IU.hasAny(toks, IU.V_DELETE) && IU.hasAny(toks, IU.O_LAST))
        return { type:'chat_delete', action:'delete_last' };
    if(/^undo$/.test(n) || /^rueckgaengig$/.test(n))
        return { type:'chat_delete', action:'delete_last' };

    /* Alles löschen — verschiedene Kombinationen */
    // Lösch-Verb + Chat-Wort
    if(IU.hasAny(toks, IU.V_DELETE) && IU.hasAny(toks, IU.O_CHAT))
        return { type:'chat_delete', action:'clear_all' };
    // Lösch-Verb + Alles-Wort
    if(IU.hasAny(toks, IU.V_DELETE) && IU.hasAny(toks, IU.O_ALL))
        return { type:'chat_delete', action:'clear_all' };
    // Clear-Verb + Chat-Wort
    if(IU.hasAny(toks, IU.V_CLEAR) && IU.hasAny(toks, IU.O_CHAT))
        return { type:'chat_delete', action:'clear_all' };
    // Sondermuster
    if(/neuer?\s*chat/.test(n) || /nochmal.*vorn/.test(n))
        return { type:'chat_delete', action:'clear_all' };

    return null;
}

/* ── Execute ─────────────────────────────── */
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
                msgs.querySelectorAll('.ahh-entry').forEach(function(el){ el.remove(); });
                div.querySelector('.ah-bub').innerHTML = '&#9989; Verlauf gel\u00f6scht.';
                setTimeout(function(){ fade(div); }, 1500);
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

/* ── Animationen ─────────────────────────── */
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
