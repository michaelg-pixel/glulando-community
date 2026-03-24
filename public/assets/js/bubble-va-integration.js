/**
 * bubble-va-integration.js v1.0
 * Verbindet BubbleVA Context + Actions mit den bestehenden Bubbles.
 * Hooks: Antwort-Rendering, Prompt-Enhancement, proaktive VA-Hinweise.
 */
(function(){
'use strict';
if(!window.BubbleVA||!window.BubbleVAActions) return;

/* 1. Member-Bubble: Antworten durch VA-Actions parsen */
if(typeof AgentBubble!=='undefined'){
  var _origAddMsg = AgentBubble.addMessage;
  AgentBubble.addMessage = function(html, type){
    if(type==='ai' && window.BubbleVAActions.processResponse){
      var msgs = document.getElementById('gl-bubble-msgs');
      html = window.BubbleVAActions.processResponse(html, msgs);
    }
    return _origAddMsg.call(this, html, type);
  };

  /* sendMessage: canDo-Info als Kontext mitgeben */
  var _origSendMsg = AgentBubble.sendMessage;
  AgentBubble.sendMessage = async function(text){
    if(!text?.trim()||this.isLoading) return;
    var input = document.getElementById('gl-bubble-input');
    if(input) input.value = '';
    this.addMessage(H.esc(text), 'user');
    this.showTyping();
    this.isLoading = true;

    var ctx = this.getPageContext();
    var vaCtx = window.BubbleVA.getContext();
    var body = {
      message: text, agent: 'coach',
      context: {
        type: ctx.type, page: location.pathname,
        page_title: document.title||'',
        page_content: this.getPageContent()||'',
        can_do: vaCtx ? vaCtx.canDo.join(',') : '',
      }
    };
    if(ctx.page_slug) body.context.page_slug = ctx.page_slug;

    var res = await API.post('/chat/message', body);
    document.getElementById('gl-btyping')?.remove();
    this.isLoading = false;

    if(res?.message){
      var html = typeof renderMarkdown==='function' ? renderMarkdown(res.message) : H.esc(res.message);
      this.addMessage(html, 'ai');
    } else {
      this.addMessage('<span style="opacity:.5">Keine Antwort erhalten.</span>', 'ai');
    }
  };
}

/* 2. Admin-Bubble: VA-Context in Antworten parsen */
if(typeof BubbleAgent!=='undefined'){
  var origRender = window.parseAndRenderActions;
  window.parseAndRenderActions = function(html){
    var msgs = document.getElementById('ba-panel-msgs');
    if(msgs && window.BubbleVAActions){
      html = window.BubbleVAActions.processResponse(html, msgs);
    }
    return origRender ? origRender(html) : html;
  };
}

/* 3. Proaktive VA-Hinweise auf Seitenwechsel */
var _vaLastPath = '', _vaHintShown = {};
setInterval(function(){
  var path = location.pathname;
  if(path===_vaLastPath) return;
  _vaLastPath = path;
  var ctx = window.BubbleVA.getContext();
  if(!ctx||!ctx.canDo.length) return;
  if(_vaHintShown[path]) return;

  var actionable = ctx.canDo.filter(function(a){ return a!=='navigate'; }).length;
  if(actionable < 1) return;
  _vaHintShown[path] = true;

  /* Dezentes Glow auf die Bubble */
  setTimeout(function(){
    var bubble = document.getElementById('gl-bubble-toggle')
      || document.getElementById('ba-feat-circle');
    if(!bubble) return;
    bubble.style.transition = 'box-shadow .3s';
    bubble.style.boxShadow = '0 0 0 4px rgba(99,102,241,.3), 0 0 20px rgba(99,102,241,.15)';
    setTimeout(function(){ bubble.style.boxShadow = ''; }, 3000);
  }, 2000);
}, 600);

/* 4. VA-Faehigkeiten im page_content mitliefern */
if(typeof AgentBubble!=='undefined'){
  var _baseGetContent = AgentBubble.getPageContent;
  AgentBubble.getPageContent = function(){
    var base = window.BubbleVA.getPageContent();
    var ctx = window.BubbleVA.getContext();
    if(!ctx) return base || (_baseGetContent ? _baseGetContent.call(this) : '');

    var suffix = '\n\n=== VA-FAEHIGKEITEN ===\n';
    suffix += 'Du kannst folgende Aktionen AUSFUEHREN:\n';
    ctx.canDo.forEach(function(a){
      var act = window.BubbleVAActions.ACTIONS[a];
      if(act) suffix += '- '+a+': '+act.label+' ('+act.cost+' Cr)\n';
    });
    suffix += '\nAktion ausfuehren: ##VA_ACTION##{"action":"name","data":{}}##VA_ACTION##\n';
    suffix += 'Biete Aktionen proaktiv an wenn sinnvoll.';
    return (base||'') + suffix;
  };
}

console.log('[VA] Integration v1.0 aktiv');
})();
