/**
 * glulando — Chat Delete Intent v1.0
 * Sprach- und Texterkennung für Chat-Löschbefehle.
 * Registriert sich mit PRIO 85 (über commands:80, unter admin_actions:100).
 *
 * Trigger "alles löschen":
 *   lösch den chat, chat löschen, chat leeren, verlauf löschen,
 *   alles löschen, nachrichten löschen, konversation löschen,
 *   neuer chat, nochmal von vorn, chat zurücksetzen, chat resetten,
 *   clear chat, reset chat, lösch alles, alles weg, alles entfernen,
 *   unterhaltung löschen, gespräch löschen, chat aufräumen
 *
 * Trigger "letzte löschen":
 *   lösch die letzte nachricht, letzte nachricht löschen,
 *   letzten eintrag löschen, das letzte löschen, undo,
 *   rückgängig, letzte antwort löschen, letzte weg,
 *   letzte nachricht entfernen, letztes löschen
 */
(function(){
if(typeof IntentRouter === 'undefined') return;

/* ── Regex-Patterns ──────────────────────────────── */
var PAT_CLEAR_ALL = [
    /chat\s*(l[oö]sch|loesch|leeren?|clear|reset|neu|neustarten?|zur[uü]cksetzen|resetten|aufr[aä]umen)/i,
    /(l[oö]sch|loesch|leer|clear|reset)\s*(den\s+|die\s+|das\s+)?chat/i,
    /neuer?\s*chat/i,
    /nachrichten\s*(l[oö]sch|loesch|leeren?|entfern|weg)/i,
    /konversation\s*(l[oö]sch|loesch|leeren?|zur[uü]cksetzen|reset|entfern)/i,
    /verlauf\s*(l[oö]sch|loesch|leeren?|entfern|weg)/i,
    /unterhaltung\s*(l[oö]sch|loesch|leeren?|entfern)/i,
    /gespr[aä]ch\s*(l[oö]sch|loesch|leeren?|entfern)/i,
    /alles\s*(l[oö]sch|loesch|entfern|weg|leeren?)/i,
    /(l[oö]sch|loesch|entfern)\s*alles/i,
    /nochmal\s*(von\s*)?vorn/i,
    /^clear\s*chat$/i,
    /^reset\s*chat$/i,
    /alles\s*weg/i,
    /chat\s*history\s*(l[oö]sch|loesch|delete|clear|remove)/i,
];

var PAT_DELETE_LAST = [
    /(l[oö]sch|loesch|entfern)\s*(die\s+|den\s+|das\s+)?(letzte[ns]?|vorige[ns]?)\s*(nachricht|eintrag|antwort|msg|message|chat.?nachricht)?/i,
    /(letzte[ns]?|vorige[ns]?)\s*(nachricht|eintrag|antwort|msg|message)?\s*(l[oö]sch|loesch|entfern|weg)/i,
    /das\s+letzte\s+(l[oö]sch|loesch|entfern|weg)/i,
    /letztes?\s+(l[oö]sch|loesch|entfern|weg)/i,
    /letzte\s+weg/i,
    /^undo$/i,
    /^r[uü]ckg[aä]ngig$/i,
];

/* ── Detect ──────────────────────────────────────── */
function detect(text){
    var lower = (text || '').toLowerCase().replace(/[?!.,;:]+/g, '').trim();
    if(!lower) return null;

    if(PAT_DELETE_LAST.some(function(p){ return p.test(lower); })){
        return { type: 'chat_delete', action: 'delete_last' };
    }
    if(PAT_CLEAR_ALL.some(function(p){ return p.test(lower); })){
        return { type: 'chat_delete', action: 'clear_all' };
    }
    return null;
}

/* ── Execute ─────────────────────────────────────── */
async function execute(intent){
    if(intent.type !== 'chat_delete') return false;
    var msgs = document.getElementById('ah-msgs');
    if(!msgs) return false;

    if(intent.action === 'clear_all'){
        /* Bestätigung als KI-Nachricht statt confirm() */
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

/* ── Register mit PRIO 85 ────────────────────────── */
IntentRouter.register('chat_delete', 85, detect, execute);

})();
