/**
 * bubble-va-actions.js v1.0
 * Action Engine — KI Bubble kann Aenderungen auf Seiten AUSFUEHREN.
 * Erkennt Aktions-Intents, zeigt Bestaetigungs-UI, fuehrt aus.
 * Arbeitet mit BubbleVA.canDo() fuer seitenspezifische Faehigkeiten.
 */
(function(){
'use strict';
if(typeof H==='undefined') return;

/* ── Aktions-Registry ──────────────────────────────── */
var ACTIONS = {
  create_post: {
    label:'Post erstellen', icon:'&#9997;&#65039;', cost:1,
    hint:'Ich erstelle einen Community-Post fuer dich.',
    execute: execCreatePost
  },
  create_comment: {
    label:'Kommentar schreiben', icon:'&#128172;', cost:0,
    hint:'Ich schreibe einen Kommentar.',
    execute: execCreateComment
  },
  improve_text: {
    label:'Text verbessern', icon:'&#10024;', cost:1,
    hint:'Ich verbessere den markierten Text.',
    execute: execImproveText
  },
  send_push: {
    label:'Push senden', icon:'&#128276;', cost:1,
    hint:'Ich erstelle und sende eine Push-Nachricht.',
    execute: execSendPush
  },
  create_page: {
    label:'Seite erstellen', icon:'&#128196;', cost:5,
    hint:'Ich erstelle eine neue Landing Page.',
    execute: execCreatePage
  },
  insert_section: {
    label:'Sektion einfuegen', icon:'&#10133;', cost:2,
    hint:'Ich fuege eine neue Sektion in die Seite ein.',
    execute: execInsertSection
  },
  analyze: {
    label:'Analysieren', icon:'&#128270;', cost:2,
    hint:'Ich analysiere die aktuelle Seite.',
    execute: execAnalyze
  },
  navigate: {
    label:'Oeffnen', icon:'&#128279;', cost:0,
    hint:'Ich navigiere zur Seite.',
    execute: execNavigate
  },
};

/* ── Intent-Erkennung aus KI-Antworten ─────────────── */
var ACTION_PATTERNS = [
  {rx:/##VA_ACTION##(.+?)##VA_ACTION##/s, parse:parseActionBlock},
  {rx:/\[VA:(\w+)(?:\|(.+?))?\]/g, parse:parseInlineAction},
];

function parseActionBlock(match){
  try{ return JSON.parse(match[1]); }catch(e){ return null; }
}
function parseInlineAction(match){
  return {action:match[1], data:match[2]?JSON.parse(match[2]):{}};
}

/* ── Action Confirmation UI ────────────────────────── */
function showConfirmation(msgs, action, data, onConfirm){
  var act = ACTIONS[action.action||action];
  if(!act) return;

  var wrap = document.createElement('div');
  wrap.className = 'va-confirm';
  var costTag = act.cost>0 ? '<span class="va-cost">'+act.cost+' Credits</span>' : '<span class="va-free">Kostenlos</span>';

  wrap.innerHTML =
    '<div class="va-confirm-inner">' +
      '<div class="va-confirm-head">'+act.icon+' '+act.label+' '+costTag+'</div>' +
      '<div class="va-confirm-hint">'+H.esc(data.hint||act.hint)+'</div>' +
      (data.preview?'<div class="va-preview">'+H.esc(data.preview.substring(0,200))+'</div>':'') +
      '<div class="va-confirm-btns">' +
        '<button class="va-btn-go">&#10003; Ausfuehren</button>' +
        '<button class="va-btn-skip">Abbrechen</button>' +
      '</div>' +
    '</div>';
  msgs.appendChild(wrap);
  scrollBottom(msgs);

  wrap.querySelector('.va-btn-go').onclick=function(){
    wrap.querySelector('.va-confirm-btns').innerHTML='<span class="va-executing">&#9881; Wird ausgefuehrt...</span>';
    onConfirm();
  };
  wrap.querySelector('.va-btn-skip').onclick=function(){
    wrap.innerHTML='<div style="opacity:.4;font-size:11px;padding:6px">Abgebrochen.</div>';
  };
  return wrap;
}

function showResult(msgs, success, text){
  var cls = success?'va-result-ok':'va-result-err';
  var icon = success?'&#10003;':'&#10007;';
  var div = document.createElement('div');
  div.className = 'ba-msg ba-msg-ai '+cls;
  div.innerHTML = '<span class="va-result-icon">'+icon+'</span> '+H.esc(text);
  msgs.appendChild(div);
  scrollBottom(msgs);
}

/* ── Executors ─────────────────────────────────────── */
async function execCreatePost(data, msgs){
  if(!data.content){ showResult(msgs, false, 'Kein Inhalt angegeben.'); return; }
  try{
    var res = await API.post('/community/posts',{content:data.content, space_id:data.space_id||null});
    if(res?.post||res?.id){ showResult(msgs, true, 'Post erfolgreich erstellt!'); refreshPage(); }
    else showResult(msgs, false, 'Post konnte nicht erstellt werden.');
  }catch(e){ showResult(msgs, false, 'Fehler: '+(e.message||'Unbekannt')); }
}

async function execCreateComment(data, msgs){
  if(!data.content||!data.post_id){ showResult(msgs, false, 'Post-ID oder Inhalt fehlt.'); return; }
  try{
    var res = await API.post('/community/posts/'+data.post_id+'/comments',{content:data.content});
    if(res){ showResult(msgs, true, 'Kommentar gepostet!'); refreshPage(); }
    else showResult(msgs, false, 'Kommentar fehlgeschlagen.');
  }catch(e){ showResult(msgs, false, 'Fehler: '+(e.message||'Unbekannt')); }
}

async function execImproveText(data, msgs){
  if(!data.text){ showResult(msgs, false, 'Kein Text zum Verbessern.'); return; }
  try{
    var res = await API.post('/bubble/editor',{type:'improve_post', text:data.text.substring(0,2000)});
    if(res?.result){
      var div = document.createElement('div');
      div.className = 'ba-msg ba-msg-ai';
      div.innerHTML =
        '<div class="va-improved">' +
          '<div class="va-improved-label">&#10024; Verbesserter Text:</div>' +
          '<div class="va-improved-text">'+H.esc(res.result)+'</div>' +
          '<div class="va-improved-btns">' +
            '<button class="va-btn-copy">Kopieren</button>' +
            '<button class="va-btn-apply">Uebernehmen</button>' +
          '</div>' +
        '</div>';
      msgs.appendChild(div);
      scrollBottom(msgs);
      div.querySelector('.va-btn-copy').onclick=function(){ copyText(res.result); Toast?.success?.('Kopiert!'); };
      div.querySelector('.va-btn-apply').onclick=function(){ applyTextToPage(res.result, data.target); Toast?.success?.('Uebernommen!'); this.textContent='&#10003;'; };
    } else showResult(msgs, false, 'Verbesserung fehlgeschlagen.');
  }catch(e){ showResult(msgs, false, 'Fehler.'); }
}

async function execSendPush(data, msgs){
  if(!data.title||!data.message){ showResult(msgs, false, 'Titel und Nachricht noetig.'); return; }
  try{
    var res = await API.post('/admin/push/send',{title:data.title, message:data.message, target:data.target||'all'});
    if(res){ showResult(msgs, true, 'Push-Nachricht gesendet! &#128276;'); }
    else showResult(msgs, false, 'Push konnte nicht gesendet werden.');
  }catch(e){ showResult(msgs, false, 'Fehler: '+(e.message||'Unbekannt')); }
}

async function execCreatePage(data, msgs){
  showResult(msgs, true, 'Leite dich zum Landing-Page-Wizard weiter...');
  setTimeout(function(){ if(typeof Router!=='undefined') Router.navigate('/admin/landing-pages?wizard=1'); }, 500);
}

async function execInsertSection(data, msgs){
  if(typeof LPBuilder==='undefined'||!LPBuilder.insertSection){
    showResult(msgs, false, 'Page Builder nicht aktiv.'); return;
  }
  try{
    var pid = location.pathname.match(/\/admin\/page-builder\/(\d+)/)?.[1];
    if(!pid){ showResult(msgs, false, 'Keine Seiten-ID gefunden.'); return; }
    var res = await API.post('/admin/pages/'+pid+'/ki-edit',{scope:'section', instruction:data.instruction||'Fuege eine passende Sektion ein'});
    if(res?.variants?.length){
      showResult(msgs, true, res.variants.length+' Varianten generiert. Waehle im Editor.');
    } else showResult(msgs, false, 'Keine Varianten generiert.');
  }catch(e){ showResult(msgs, false, 'Fehler: '+(e.message||'Unbekannt')); }
}

async function execAnalyze(data, msgs){
  /* Analyse laeuft ueber den normalen Chat mit erweitertem Kontext */
  var content = window.BubbleVA?window.BubbleVA.getPageContent():'';
  var analysisMsg = 'Analysiere diese Seite detailliert und gib konkrete Verbesserungsvorschlaege mit Prioritaeten.';
  if(typeof BubbleAgent!=='undefined'&&BubbleAgent.send) BubbleAgent.send(analysisMsg);
  else if(typeof AgentBubble!=='undefined') AgentBubble.sendMessage(analysisMsg);
}

function execNavigate(data){
  if(data.url&&typeof Router!=='undefined') Router.navigate(data.url);
}

/* ── Text auf Seite anwenden ───────────────────────── */
function applyTextToPage(newText, targetSelector){
  if(!targetSelector) return;
  var el = document.querySelector(targetSelector);
  if(el){
    if(el.tagName==='INPUT'||el.tagName==='TEXTAREA') el.value = newText;
    else el.textContent = newText;
  }
}

/* ── KI-Antwort parsen: Aktionen extrahieren ───────── */
function processResponse(responseHtml, msgs){
  if(!responseHtml||!msgs) return responseHtml;

  /* VA_ACTION Bloecke */
  var cleaned = responseHtml.replace(/##VA_ACTION##(.+?)##VA_ACTION##/gs, function(match, json){
    try{
      var action = JSON.parse(json);
      if(action&&action.action&&ACTIONS[action.action]){
        setTimeout(function(){
          showConfirmation(msgs, action, action.data||{}, function(){
            ACTIONS[action.action].execute(action.data||{}, msgs);
          });
        }, 300);
      }
    }catch(e){}
    return '';
  });

  /* Inline [VA:action|data] */
  cleaned = cleaned.replace(/\[VA:(\w+)(?:\|(.+?))?\]/g, function(match, act, dataStr){
    if(!ACTIONS[act]) return match;
    var d = {}; try{ if(dataStr) d=JSON.parse(dataStr); }catch(e){}
    setTimeout(function(){
      showConfirmation(msgs, {action:act}, d, function(){
        ACTIONS[act].execute(d, msgs);
      });
    }, 300);
    return '';
  });

  return cleaned.trim();
}

/* ── Helpers ───────────────────────────────────────── */
function scrollBottom(el){ if(el) el.scrollTop=el.scrollHeight; }
function refreshPage(){ setTimeout(function(){ if(typeof Router!=='undefined') Router.resolve(); },500); }
function copyText(t){ try{navigator.clipboard.writeText(t);}catch(e){var a=document.createElement('textarea');a.value=t;document.body.appendChild(a);a.select();document.execCommand('copy');a.remove();} }

/* ── CSS ───────────────────────────────────────────── */
if(!document.getElementById('va-actions-css')){
  var s=document.createElement('style'); s.id='va-actions-css';
  s.textContent=
    '.va-confirm{margin:6px 0}'+
    '.va-confirm-inner{background:rgba(99,102,241,.08);border:1px solid rgba(99,102,241,.2);border-radius:12px;padding:12px;max-width:95%}'+
    '.va-confirm-head{font-size:13px;font-weight:700;color:#a78bfa;margin-bottom:4px;display:flex;align-items:center;gap:6px;flex-wrap:wrap}'+
    '.va-confirm-hint{font-size:12px;color:var(--text-muted,#94a3b8);margin-bottom:8px}'+
    '.va-cost{font-size:10px;background:rgba(251,191,36,.15);color:#fbbf24;padding:2px 8px;border-radius:20px;font-weight:600}'+
    '.va-free{font-size:10px;background:rgba(16,185,129,.15);color:#10b981;padding:2px 8px;border-radius:20px;font-weight:600}'+
    '.va-preview{font-size:11px;background:rgba(255,255,255,.04);padding:8px;border-radius:8px;margin-bottom:8px;border-left:3px solid rgba(99,102,241,.3);max-height:80px;overflow:hidden}'+
    '.va-confirm-btns{display:flex;gap:8px}'+
    '.va-btn-go{padding:8px 16px;border:none;border-radius:8px;background:linear-gradient(135deg,#6366f1,#8b5cf6);color:#fff;font-size:12px;font-weight:600;cursor:pointer;transition:all .15s;flex:1}'+
    '.va-btn-go:hover{transform:scale(1.02);box-shadow:0 2px 12px rgba(99,102,241,.3)}'+
    '.va-btn-skip{padding:8px 16px;border:1px solid rgba(255,255,255,.1);border-radius:8px;background:transparent;color:#94a3b8;font-size:12px;cursor:pointer;transition:all .15s}'+
    '.va-btn-skip:hover{border-color:rgba(255,255,255,.2)}'+
    '.va-executing{color:#a78bfa;font-size:12px;font-weight:500}'+
    '.va-result-ok{border-left:3px solid #10b981!important}'+
    '.va-result-err{border-left:3px solid #ef4444!important}'+
    '.va-result-icon{font-weight:700}'+
    '.va-improved{background:rgba(99,102,241,.05);border-radius:10px;padding:10px}'+
    '.va-improved-label{font-size:11px;font-weight:700;color:#a78bfa;margin-bottom:6px}'+
    '.va-improved-text{font-size:13px;white-space:pre-wrap;line-height:1.5;margin-bottom:8px;max-height:150px;overflow-y:auto}'+
    '.va-improved-btns{display:flex;gap:6px}'+
    '.va-btn-copy,.va-btn-apply{padding:6px 14px;border:none;border-radius:8px;font-size:11px;font-weight:600;cursor:pointer;transition:all .15s}'+
    '.va-btn-copy{background:rgba(255,255,255,.08);color:#e2e8f0;border:1px solid rgba(255,255,255,.12)}'+
    '.va-btn-apply{background:linear-gradient(135deg,#6366f1,#8b5cf6);color:#fff}'+
    'body:not(.dark) .va-confirm-inner{background:rgba(99,102,241,.04);border-color:rgba(99,102,241,.12)}'+
    'body:not(.dark) .va-btn-skip{border-color:#e2e8f0;color:#64748b}'+
    'body:not(.dark) .va-btn-copy{background:#f8fafc;color:#374151;border-color:#e2e8f0}'+
    '@media(max-width:640px){.va-confirm-inner{padding:10px}.va-btn-go,.va-btn-skip{padding:8px 12px;font-size:11px}.va-preview{max-height:60px}}';
  document.head.appendChild(s);
}

/* ── Expose ────────────────────────────────────────── */
window.BubbleVAActions = {
  ACTIONS: ACTIONS,
  showConfirmation: showConfirmation,
  showResult: showResult,
  processResponse: processResponse,
  execute: function(action, data, msgs){
    if(ACTIONS[action]) ACTIONS[action].execute(data||{}, msgs);
  }
};

console.log('[VA] BubbleVA Actions v1.0 geladen');
})();
