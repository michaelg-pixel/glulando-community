/**
 * glulando — Chat Delete Intent v1.1
 * v1.1: Flexiblere Patterns — beliebige Füllwörter zwischen Verb und Objekt
 * v1.0: Initial
 *
 * Registriert sich mit PRIO 85 im IntentRouter.
 */
(function(){
if(typeof IntentRouter === 'undefined') return;

/* ── Detect ──────────────────────────────────────── */
function detect(text){
    var lower = (text || '').toLowerCase()
        .replace(/[?!.,;:]+/g, '')
        .replace(/\u00fc/g,'ue').replace(/\u00f6/g,'oe').replace(/\u00e4/g,'ae')
        .replace(/\u00df/g,'ss')
        .trim();
    if(!lower) return null;

    /* ── Letzte Nachricht löschen ── */
    if(hasDeleteVerb(lower) && hasLastWord(lower)){
        return { type: 'chat_delete', action: 'delete_last' };
    }
    if(/^undo$/i.test(lower) || /^rueckgaengig$/i.test(lower)){
        return { type: 'chat_delete', action: 'delete_last' };
    }

    /* ── Alles löschen ── */
    if(hasDeleteVerb(lower) && hasChatWord(lower)){
        return { type: 'chat_delete', action: 'clear_all' };
    }
    if(hasDeleteVerb(lower) && hasAllWord(lower)){
        return { type: 'chat_delete', action: 'clear_all' };
    }
    if(hasChatWord(lower) && hasClearVerb(lower)){
        return { type: 'chat_delete', action: 'clear_all' };
    }
    if(/neuer?\s*chat/i.test(lower)){
        return { type: 'chat_delete', action: 'clear_all' };
    }
    if(/nochmal\s*(von\s*)?vorn/i.test(lower)){
        return { type: 'chat_delete', action: 'clear_all' };
    }
    if(/^clear\s*chat$/i.test(lower) || /^reset\s*chat$/i.test(lower)){
        return { type: 'chat_delete', action: 'clear_all' };
    }

    return null;
}

/* ── Wort-Gruppen ────────────────────────────────── */
function hasDeleteVerb(t){
    return /\b(loesch|losch|entfern|delete|remove|weg\s*mach|beseitig|tilg|aufraeumen|bereinig|sauber\s*mach|raeum|raeume|putz|wisch|kill|vernicht|wegmach|loeschen|losche)\b/.test(t);
}
function hasClearVerb(t){
    return /\b(leeren?|clear|reset|zuruecksetzen|resetten|neustarten?|bereinig|zurueck\s*setz)\b/.test(t);
}
function hasChatWord(t){
    return /\b(chat|chatverlauf|verlauf|konversation|unterhaltung|gespraech|nachrichten|history|chat\s*history|messages|dialog|kommunikation|gesamten\s*chat)\b/.test(t);
}
function hasAllWord(t){
    return /\b(alles|alle|gesamt|gesamten|komplett|saemtlich|vollstaendig|everything|all)\b/.test(t);
}
function hasLastWord(t){
    return /\b(letzte[ns]?|vorige[ns]?|letzten|vorherige[ns]?|last|previous|eben|gerade)\b/.test(t);
}

/* ── Execute ─────────────────────────────────────── */
async function execute(intent){
    if(intent.type !== 'chat_delete') return false;
    var msgs = document.getElementById('ah-msgs');
    if(!msgs) return false;

    if(intent.action === 'clear_all'){
        var existing = msgs.querySelector('.ahh-confirm-row');
        if(existing) existing.closest('.ah-msg')?.remove();

        var div = document.createElement('div');
        div.className = 'ah-msg ah-msg-ai';
        div.innerHTML = '<div class="ah-dot" data-av="1"></div>'
            + '<div class="ah-bub">M\u00f6chtest du wirklich den gesamten Chat-Verlauf l\u00f6schen?'
            + '<div class="ahh-confirm-row" style="display:flex;gap:8px;margin-top:10px">'
            + '<button class="ah-act ah-act-p ahh-cfm-yes" style="flex:1">Ja, l\u00f6schen</button>'
            + '<button class="ah-act ahh-cfm-no" style="flex:1">Abbrechen</button>'
            + '</div></div>';
        msgs.appendChild(div);
        msgs.scrollTop = msgs.scrollHeight;

        div.querySelector('.ahh-cfm-no')?.addEventListener('click', function(){
            div.style.transition = 'opacity .25s';
            div.style.opacity = '0';
            setTimeout(function(){ div.remove(); }, 260);
        });
        div.querySelector('.ahh-cfm-yes')?.addEventListener('click', async function(){
            div.querySelector('.ahh-confirm-row').innerHTML = '<span style="opacity:.5;font-size:12px">L\u00f6sche...</span>';
            try {
                await API.del('/bubble/chat');
                msgs.querySelectorAll('.ahh-entry').forEach(function(el){ el.remove(); });
                div.querySelector('.ah-bub').innerHTML = '&#9989; Verlauf gel\u00f6scht.';
                setTimeout(function(){
                    div.style.transition = 'opacity .3s';
                    div.style.opacity = '0';
                    setTimeout(function(){ div.remove(); }, 300);
                }, 1500);
                if(typeof Toast !== 'undefined') Toast.success('Verlauf gel\u00f6scht.');
            } catch(e){
                div.querySelector('.ah-bub').innerHTML = '&#10060; Fehler beim L\u00f6schen.';
                if(typeof Toast !== 'undefined') Toast.error('Fehler.');
            }
        });
        return true;
    }

    if(intent.action === 'delete_last'){
        var entries = msgs.querySelectorAll('.ahh-entry[data-msg-id]');
        if(!entries.length){
            var nd = document.createElement('div');
            nd.className = 'ah-msg ah-msg-ai';
            nd.innerHTML = '<div class="ah-dot" data-av="1"></div><div class="ah-bub" style="opacity:.6">Kein Eintrag zum L\u00f6schen vorhanden.</div>';
            msgs.appendChild(nd);
            msgs.scrollTop = msgs.scrollHeight;
            setTimeout(function(){ nd.style.transition='opacity .3s'; nd.style.opacity='0'; setTimeout(function(){nd.remove()},300); }, 2000);
            return true;
        }
        var last = entries[entries.length - 1];
        var id = parseInt(last.dataset.msgId, 10);
        if(id > 0){
            try {
                await API.del('/bubble/chat/message/' + id);
                last.style.transition = 'opacity .25s, transform .25s';
                last.style.opacity = '0';
                last.style.transform = 'translateX(40px)';
                setTimeout(function(){ last.remove(); }, 260);
            } catch(e){
                if(typeof Toast !== 'undefined') Toast.error('Fehler.');
            }
        }
        return true;
    }

    return false;
}

IntentRouter.register('chat_delete', 85, detect, execute);
})();
