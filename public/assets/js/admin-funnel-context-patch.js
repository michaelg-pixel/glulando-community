/**
 * admin-funnel-context-patch.js v1.0
 * 1. Funnel-Kontext fuer Bubble: KI weiss welcher Funnel offen ist
 * 2. Doppelten Mic-Button verhindern
 */
(function(){

  /* ── 1. Funnel-Kontext in Bubble injizieren ────────── */
  // Originals merken
  var origGetPageContent = BubbleAgent._getPageContent;
  var origGetPageType = BubbleAgent._getPageType;

  function getFunnelFromCanvas(){
    var fc = document.getElementById('fc2');
    if(!fc) return null;
    // Titel aus Header
    var titleEl = document.getElementById('fc2-title');
    var title = titleEl ? titleEl.textContent.replace(/^\u270F\uFE0F\s*/, '').trim() : '';
    // Status
    var sel = document.getElementById('fc2-status');
    var status = sel ? sel.value : 'draft';
    // Funnel-ID aus URL
    var m = location.pathname.match(/\/admin\/funnels\/(\d+)/);
    var funnelId = m ? m[1] : null;
    // Steps aus DOM sammeln
    var nodes = fc.querySelectorAll('.fc2-node');
    var stepList = [];
    nodes.forEach(function(n){
      var nh = n.querySelector('.fc2-nh');
      var nn = n.querySelector('.fc2-nn');
      var type = n.dataset.stype || '';
      var name = nn ? nn.textContent.trim() : '';
      var cat = nh ? nh.textContent.trim() : '';
      stepList.push(type + ': ' + name);
    });
    return {
      id: funnelId,
      title: title,
      status: status,
      steps: stepList,
      stepCount: stepList.length
    };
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
      funnel.steps.forEach(function(s, i){
        lines.push('  ' + (i+1) + '. ' + s);
      });
      lines.push('');
      lines.push('Der Admin hat diesen Funnel gerade im Canvas-Editor geoeffnet.');
      lines.push('Du kannst den Funnel analysieren, Optimierungen vorschlagen, oder Fragen zu den Steps beantworten.');
      return lines.join('\n');
    }
    return origGetPageContent.call(this);
  };

  /* ── 2. Doppelten Mic-Button verhindern ────────────── */
  // admin-home-vision-voice.js injiziert #ba-panel-mic,
  // aber #ba-feat-mic existiert bereits aus renderFeature()
  // -> Entferne doppelten Mic via Interval-Check
  var _micCleanup = setInterval(function(){
    var featMic = document.getElementById('ba-feat-mic');
    var panelMic = document.getElementById('ba-panel-mic');
    // Wenn beide existieren, entferne den spaeter injizierten
    if(featMic && panelMic){
      panelMic.remove();
    }
  }, 1000);

  /* ── 3. Funnel-spezifische Chips ───────────────────── */
  // Ueberschreibe den /admin/funnels Context wenn ID vorhanden
  var origGetCtx = null;

  function patchPageContextForFunnel(){
    // bubble-page-context.js noch nicht geladen? Warten
    if(!window._bpcGetCtx && !document.getElementById('bpc-css')) return;

    // Wir injizieren Chips direkt wenn Bubble geoeffnet wird auf Funnel-Canvas
    var panel = document.getElementById('ba-panel-msgs');
    if(!panel) return;
    if(panel.dataset.funnelChips) return;
    if(!document.getElementById('fc2')) return;

    var funnel = getFunnelFromCanvas();
    if(!funnel || !funnel.id) return;

    panel.dataset.funnelChips = '1';

    // Bestehende bpc-card entfernen (generische Funnel-Chips)
    var old = document.getElementById('bpc-card');
    if(old) old.remove();
  }

  setInterval(patchPageContextForFunnel, 2000);

})();
