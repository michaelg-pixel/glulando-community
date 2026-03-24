/**
 * admin-funnel-context-patch.js v1.1
 * 1. Funnel-Kontext fuer Bubble: KI weiss welcher Funnel offen ist
 * 2. Doppelten Mic-Button verhindern
 * 3. Bubble verstecken wenn Canvas offen (z-index Konflikt)
 */
(function(){

  /* ── 1. Funnel-Kontext in Bubble injizieren ────────── */
  var origGetPageContent = BubbleAgent._getPageContent;
  var origGetPageType = BubbleAgent._getPageType;

  function getFunnelFromCanvas(){
    var fc = document.getElementById('fc2');
    if(!fc) return null;
    var titleEl = document.getElementById('fc2-title');
    var title = titleEl ? titleEl.textContent.replace(/^\u270F\uFE0F\s*/, '').trim() : '';
    var sel = document.getElementById('fc2-status');
    var status = sel ? sel.value : 'draft';
    var m = location.pathname.match(/\/admin\/funnels\/(\d+)/);
    var funnelId = m ? m[1] : null;
    var nodes = fc.querySelectorAll('.fc2-node');
    var stepList = [];
    nodes.forEach(function(n){
      var type = n.dataset.stype || '';
      var nn = n.querySelector('.fc2-nn');
      var name = nn ? nn.textContent.trim() : '';
      stepList.push(type + ': ' + name);
    });
    return { id: funnelId, title: title, status: status, steps: stepList, stepCount: stepList.length };
  }

  BubbleAgent._getPageType = function(){
    if(document.getElementById('fc2') && location.pathname.match(/\/admin\/funnels\/\d+/)){
      return 'admin_funnel_editor';
    }
    return origGetPageType.call(this);
  };

  BubbleAgent._getPageContent = function(){
    var funnel = getFunnelFromCanvas();
    if(funnel){
      var lines = [
        '=== AKTUELLER FUNNEL ===',
        'Funnel-ID: ' + (funnel.id || '?'),
        'Name: ' + (funnel.title || '?'),
        'Status: ' + funnel.status,
        'Anzahl Steps: ' + funnel.stepCount,
        'Steps:'
      ];
      funnel.steps.forEach(function(s, i){ lines.push('  ' + (i+1) + '. ' + s); });
      lines.push('','Der Admin hat diesen Funnel gerade im Canvas-Editor geoeffnet.');
      return lines.join('\n');
    }
    return origGetPageContent.call(this);
  };

  /* ── 2. Doppelten Mic-Button verhindern ────────────── */
  var _micCleanup = setInterval(function(){
    var featMic = document.getElementById('ba-feat-mic');
    var panelMic = document.getElementById('ba-panel-mic');
    if(featMic && panelMic) panelMic.remove();
  }, 1000);

  /* ── 3. Bubble hide/show wenn Canvas oeffnet/schliesst ── */
  var _bubbleHidden = false;

  setInterval(function(){
    var fc = document.getElementById('fc2');
    var bubble = document.getElementById('ba-feature-wrap');
    var backBtn = document.getElementById('ba-back-btn');

    if(fc){
      // Canvas offen -> Bubble + Back-Button verstecken
      if(bubble && !_bubbleHidden){
        bubble.style.display = 'none';
        _bubbleHidden = true;
      }
      if(backBtn) backBtn.style.display = 'none';
    } else {
      // Canvas zu -> Bubble wieder zeigen
      if(_bubbleHidden && bubble){
        bubble.style.display = '';
        _bubbleHidden = false;
      }
      if(backBtn) backBtn.style.display = '';
    }
  }, 300);

  /* ── 4. Funnel-spezifische Chips ───────────────────── */
  function patchPageContextForFunnel(){
    var panel = document.getElementById('ba-panel-msgs');
    if(!panel || panel.dataset.funnelChips || !document.getElementById('fc2')) return;
    var funnel = getFunnelFromCanvas();
    if(!funnel || !funnel.id) return;
    panel.dataset.funnelChips = '1';
    var old = document.getElementById('bpc-card');
    if(old) old.remove();
  }
  setInterval(patchPageContextForFunnel, 2000);

})();
