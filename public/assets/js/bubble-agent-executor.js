/**
 * glulando — Agent Executor v1.1
 * v1.1: Funnel-Actions hinzugefuegt (analyze, step-edit, landing-page-edit)
 *       buildPreview erweitert fuer Funnel-Daten
 * Parst ##EXECUTE## Bloecke aus KI-Antworten,
 * zeigt Bestaetigungsdialog und fuehrt Aktionen aus.
 */
(function(){
if(typeof BubbleAgent==='undefined'||typeof API==='undefined') return;

var EXEC_RE = /##EXECUTE##([\s\S]*?)##EXECUTE##/g;

var ACTION_META = {
    send_push:          {icon:'&#128276;',label:'Push senden',color:'#3b82f6',confirm:'Push an alle Members senden?'},
    send_push_course:   {icon:'&#128276;',label:'Push an Kurs-Teilnehmer',color:'#6366f1',confirm:'Push an Kurs-Teilnehmer senden?'},
    create_post:        {icon:'&#128172;',label:'Community-Post erstellen',color:'#10b981',confirm:'Beitrag veroeffentlichen?'},
    update_course:      {icon:'&#128218;',label:'Kurs aktualisieren',color:'#f59e0b',confirm:'Kurs-Daten aktualisieren?'},
    create_quiz_post:   {icon:'&#128203;',label:'Feedback einholen',color:'#8b5cf6',confirm:'Feedback-Post erstellen und pinnen?'},
    pin_post:           {icon:'&#128204;',label:'Post pinnen',color:'#ef4444',confirm:'Post anpinnen?'},
    analyze_funnel:     {icon:'&#128269;',label:'Funnel analysieren',color:'#06b6d4',confirm:'Funnel-Analyse starten?'},
    update_funnel_step: {icon:'&#9997;',label:'Funnel-Step bearbeiten',color:'#f59e0b',confirm:'Step-Daten aktualisieren?'},
    update_landing_page:{icon:'&#128196;',label:'Landing Page bearbeiten',color:'#8b5cf6',confirm:'Landing Page aktualisieren?'},
};

/** Haupt-Parser: Sucht ##EXECUTE## Bloecke im Response-HTML */
function parseAndInject(html){
    var found = false;
    var result = html.replace(EXEC_RE, function(match, json){
        found = true;
        try {
            var data = JSON.parse(json.trim());
            var actions = Array.isArray(data) ? data : [data];
            return actions.map(renderCard).join('');
        } catch(e){
            console.warn('[Executor] JSON parse error:', e);
            return '';
        }
    });
    return {html: result, hasActions: found};
}

/** Rendert eine Aktions-Karte mit Vorschau + Buttons */
function renderCard(action){
    var meta = ACTION_META[action.action] || {icon:'&#9889;',label:action.action,color:'#6366f1',confirm:'Ausfuehren?'};
    var preview = buildPreview(action);
    var id = 'exec-' + Math.random().toString(36).substr(2, 8);

    return '<div class="ba-exec-card" id="'+id+'" data-exec=\''+H.esc(JSON.stringify(action))+'\'>' +
        '<div class="ba-exec-head" style="border-left:3px solid '+meta.color+'">' +
            '<span class="ba-exec-icon">'+meta.icon+'</span>' +
            '<span class="ba-exec-label">'+meta.label+'</span>' +
        '</div>' +
        (preview ? '<div class="ba-exec-preview">'+preview+'</div>' : '') +
        '<div class="ba-exec-btns">' +
            '<button class="ba-exec-go" style="background:'+meta.color+'">&#9889; Ausfuehren</button>' +
            '<button class="ba-exec-skip">Ueberspringen</button>' +
        '</div>' +
    '</div>';
}

function buildPreview(a){
    var p = a.params || {};
    var lines = [];
    if(p.title) lines.push('<strong>Titel:</strong> ' + H.esc(p.title));
    if(p.headline) lines.push('<strong>Headline:</strong> ' + H.esc(p.headline).substring(0,100));
    if(p.subheadline) lines.push('<strong>Subheadline:</strong> ' + H.esc(p.subheadline).substring(0,100));
    if(p.cta_text) lines.push('<strong>CTA:</strong> ' + H.esc(p.cta_text));
    if(p.push_title) lines.push('<strong>Push:</strong> ' + H.esc(p.push_title));
    if(p.push_body) lines.push('<strong>Push-Text:</strong> ' + H.esc(p.push_body).substring(0,120));
    if(p.body)  lines.push('<strong>Text:</strong> ' + H.esc(p.body).substring(0,120));
    if(p.content) lines.push(H.esc(p.content).substring(0,150));
    if(p.question) lines.push('<strong>Frage:</strong> ' + H.esc(p.question));
    if(p.description) lines.push('<strong>Beschreibung:</strong> ' + H.esc(p.description).substring(0,120) + '...');
    if(p.optin_headline) lines.push('<strong>Opt-in:</strong> ' + H.esc(p.optin_headline));
    if(p.meta_title) lines.push('<strong>SEO:</strong> ' + H.esc(p.meta_title));
    return lines.join('<br>');
}

/** Fuehrt die Aktion aus + Canvas-Refresh bei Funnel-Edits */
async function executeAction(cardEl){
    var data;
    try { data = JSON.parse(cardEl.dataset.exec); } catch(e){ return; }
    var btns = cardEl.querySelector('.ba-exec-btns');
    btns.innerHTML = '<span class="ba-exec-loading">&#9203; Wird ausgefuehrt...</span>';
    BubbleAgent.setState('acting');

    try {
        var res = await API.post('/admin/agent/execute', {action: data.action, params: data.params || {}});
        btns.innerHTML = '<span class="ba-exec-done">&#9989; ' + H.esc(res?.message || 'Erledigt!') + '</span>';
        BubbleAgent.setState('success');
        // Bei Funnel-Edits: Canvas refreshen damit Aenderungen sichtbar sind
        if(['update_funnel_step','update_landing_page','analyze_funnel'].indexOf(data.action) !== -1){
            setTimeout(function(){
                if(typeof window.FC2 !== 'undefined' && window.FC2.loadSteps) window.FC2.loadSteps();
            }, 500);
        }
        setTimeout(function(){ BubbleAgent.setState('idle'); }, 2000);
    } catch(e) {
        btns.innerHTML = '<span class="ba-exec-err">&#9888; Fehler</span>' +
            '<button class="ba-exec-go ba-exec-retry">Nochmal</button>';
        BubbleAgent.setState('idle');
    }
}

/** Delegated Click Handler */
document.addEventListener('click', function(e){
    var goBtn = e.target.closest('.ba-exec-go');
    if(goBtn){
        e.stopPropagation();
        var card = goBtn.closest('.ba-exec-card');
        if(card) executeAction(card);
        return;
    }
    var skipBtn = e.target.closest('.ba-exec-skip');
    if(skipBtn){
        e.stopPropagation();
        var card = skipBtn.closest('.ba-exec-card');
        if(card){
            card.style.transition = 'opacity .3s';
            card.style.opacity = '0.3';
            card.querySelector('.ba-exec-btns').innerHTML = '<span class="ba-exec-done" style="opacity:.5">Uebersprungen</span>';
        }
    }
}, true);

/** Patch: KI-Antworten durch Executor-Parser laufen lassen */
var _origSend = BubbleAgent.send;
BubbleAgent.send = async function(text){
    await _origSend.call(this, text);
    setTimeout(scanLastMessage, 300);
};

function scanLastMessage(){
    var msgs = BubbleAgent._getMsgs(); if(!msgs) return;
    var aiMsgs = msgs.querySelectorAll('.ba-msg-ai:not(.ba-exec-scanned)');
    aiMsgs.forEach(function(msg){
        msg.classList.add('ba-exec-scanned');
        var parsed = parseAndInject(msg.innerHTML);
        if(parsed.hasActions) msg.innerHTML = parsed.html;
    });
}

var _scanObs = new MutationObserver(function(muts){
    for(var i=0;i<muts.length;i++){
        for(var j=0;j<muts[i].addedNodes.length;j++){
            var n = muts[i].addedNodes[j];
            if(!n.classList) continue;
            if(n.classList.contains('ah-msg-ai') || n.classList.contains('ba-msg-ai')){
                setTimeout(function(){
                    if(n.classList.contains('ba-exec-scanned')) return;
                    n.classList.add('ba-exec-scanned');
                    var parsed = parseAndInject(n.innerHTML);
                    if(parsed.hasActions) n.innerHTML = parsed.html;
                }, 200);
            }
        }
    }
});
_scanObs.observe(document.body, {childList:true, subtree:true});

/** CSS */
var css = document.createElement('style'); css.id = 'ba-exec-css';
css.textContent = [
'.ba-exec-card{border-radius:12px;overflow:hidden;margin:8px 0}',
'.dark .ba-exec-card{background:rgba(255,255,255,0.05);border:1px solid rgba(255,255,255,0.1)}',
'body:not(.dark) .ba-exec-card{background:#f8fafc;border:1px solid #e2e8f0}',
'.ba-exec-head{display:flex;align-items:center;gap:8px;padding:10px 12px;font-size:13px;font-weight:600}',
'.ba-exec-icon{font-size:16px}',
'.dark .ba-exec-label{color:#e2e8f0}body:not(.dark) .ba-exec-label{color:#1e293b}',
'.ba-exec-preview{padding:8px 12px;font-size:12px;line-height:1.5}',
'.dark .ba-exec-preview{color:rgba(255,255,255,0.6);border-top:1px solid rgba(255,255,255,0.06)}',
'body:not(.dark) .ba-exec-preview{color:#475569;border-top:1px solid #e2e8f0}',
'.ba-exec-btns{display:flex;gap:8px;padding:8px 12px}',
'.ba-exec-go{padding:8px 16px;border:none;border-radius:8px;color:#fff;font-size:12px;font-weight:600;cursor:pointer;transition:all .15s}',
'.ba-exec-go:hover{filter:brightness(1.15);transform:scale(1.02)}',
'.ba-exec-skip{padding:8px 12px;border:none;border-radius:8px;font-size:12px;cursor:pointer;transition:all .15s}',
'.dark .ba-exec-skip{background:rgba(255,255,255,0.06);color:rgba(255,255,255,0.4)}',
'body:not(.dark) .ba-exec-skip{background:#e2e8f0;color:#64748b}',
'.ba-exec-loading{font-size:12px;padding:6px 0}',
'.dark .ba-exec-loading{color:#a78bfa}body:not(.dark) .ba-exec-loading{color:#6366f1}',
'.ba-exec-done{font-size:12px;font-weight:600;padding:6px 0}',
'.dark .ba-exec-done{color:#4ade80}body:not(.dark) .ba-exec-done{color:#16a34a}',
'.ba-exec-err{font-size:12px;color:#ef4444;padding:6px 0;margin-right:8px}',
'@media(max-width:640px){.ba-exec-btns{flex-wrap:wrap}.ba-exec-go,.ba-exec-skip{flex:1;text-align:center}}'
].join('\n');
if(document.getElementById('ba-exec-css')) document.getElementById('ba-exec-css').remove();
document.head.appendChild(css);

window._agentExecutor = {parseAndInject:parseAndInject};
console.log('[AgentExecutor] v1.1 — Funnel-Actions');
})();
