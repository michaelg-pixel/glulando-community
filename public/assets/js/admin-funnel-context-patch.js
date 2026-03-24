/**
 * admin-funnel-context-patch.js v2.0
 * v2.0: BREAKING — Bubble auf Canvas-Seiten NICHT MEHR versteckt!
 *       KI bekommt vollen Funnel+Landing-Page-Kontext.
 *       Funnel-Analyse-Chips + Edit-Faehigkeit.
 * v1.2: Bubble war komplett hidden auf Canvas — das war falsch.
 */
(function(){
if(typeof BubbleAgent==='undefined') return;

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
        var sid = n.dataset.stepId || n.dataset.id || '';
        stepList.push({type: type, name: name, id: sid});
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
        funnel.steps.forEach(function(s, i){
            lines.push('  ' + (i+1) + '. [ID:' + s.id + '] ' + s.type + ': ' + s.name);
        });
        lines.push('');
        lines.push('WICHTIG: Du kannst Funnel-Steps und deren Landing Pages direkt analysieren und bearbeiten.');
        lines.push('Nutze ##EXECUTE## mit action "analyze_funnel" oder "update_funnel_step" oder "update_landing_section".');
        lines.push('Fuer Analyse: {action:"analyze_funnel", params:{funnel_id:' + funnel.id + '}}');
        lines.push('Fuer Step-Edit: {action:"update_funnel_step", params:{step_id:X, title:"...", push_title:"...", push_body:"..."}}');
        lines.push('Fuer Landing-Page-Edit: {action:"update_landing_section", params:{step_id:X, section_index:N, content:{heading:"...",text:"..."}}}');
        return lines.join('\n');
    }
    return origGetPageContent.call(this);
};

/* ── 2. Doppelten Mic-Button verhindern ────────────── */
setInterval(function(){
    var featMic = document.getElementById('ba-feat-mic');
    var panelMic = document.getElementById('ba-panel-mic');
    if(featMic && panelMic) panelMic.remove();
}, 1000);

/* ── 3. CSS: Bubble auf Canvas SICHTBAR, aber richtig positioniert ── */
var s = document.createElement('style');
s.id = 'fc2-bubble-pos';
s.textContent = [
    /* Bubble auf Canvas: NICHT verstecken, sondern positionieren */
    'body:has(#fc2) #ba-feature-wrap{',
    '  z-index:9999!important;',
    '  position:fixed!important;',
    '  bottom:16px!important;',
    '  right:16px!important;',
    '}',
    /* Panel: fixiert, nicht vom Canvas ueberlagert */
    'body:has(#fc2) .ba-panel{',
    '  z-index:10000!important;',
    '  position:fixed!important;',
    '  bottom:74px!important;',
    '  right:16px!important;',
    '  left:auto!important;',
    '  width:380px!important;',
    '  max-height:65vh!important;',
    '}',
    '@media(max-width:768px){',
    '  body:has(#fc2) .ba-panel{',
    '    left:6px!important;',
    '    right:6px!important;',
    '    width:auto!important;',
    '  }',
    '}',
].join('\n');
/* Altes Style-Element entfernen falls vorhanden */
var old = document.getElementById('fc2-bubble-hide');
if(old) old.remove();
document.head.appendChild(s);

/* ── 4. Funnel-spezifische Chips wenn Canvas offen ── */
function injectFunnelChips(){
    var panel = document.getElementById('ba-panel-msgs');
    if(!panel || panel.dataset.funnelChips || !document.getElementById('fc2')) return;
    var funnel = getFunnelFromCanvas();
    if(!funnel || !funnel.id) return;
    panel.dataset.funnelChips = '1';

    /* Alten Page-Context-Card entfernen */
    var oldCard = document.getElementById('bpc-card');
    if(oldCard) oldCard.remove();

    /* Funnel-Chips einfuegen */
    if(panel.querySelectorAll('.ba-msg:not(.ba-typing)').length > 0) return;
    var card = document.createElement('div');
    card.id = 'bpc-card';
    card.style.cssText = 'border-radius:12px;padding:12px 14px;margin-bottom:10px;background:rgba(99,102,241,.1);border:1px solid rgba(99,102,241,.2);';
    card.innerHTML =
        '<button id="bpc-dismiss" style="float:right;background:none;border:none;cursor:pointer;font-size:15px;color:#94a3b8;padding:0;">&#10005;</button>' +
        '<div style="font-size:12px;font-weight:600;margin-bottom:6px;color:#94a3b8;text-transform:uppercase;letter-spacing:.5px;">&#127914; Funnel: ' + H.esc(funnel.title) + '</div>' +
        '<div style="display:flex;flex-direction:column;gap:5px;">' +
            '<button class="bpc-chip" data-msg="Analysiere diesen Funnel komplett: Welche Steps fehlen, wo sind Schwachstellen, was kann verbessert werden? Gib konkrete Optimierungen mit Umsetzung.">&#128269; Funnel analysieren</button>' +
            '<button class="bpc-chip" data-msg="Optimiere die Headlines und Texte aller Landing Pages in diesem Funnel. Setze die Verbesserungen direkt um.">&#9997;&#65039; Landing Pages optimieren</button>' +
            '<button class="bpc-chip" data-msg="Welche Email-Sequenzen und Push-Nachrichten fehlen in diesem Funnel? Schlage konkrete Texte vor und setze sie ein.">&#128236; Emails + Push verbessern</button>' +
        '</div>';
    panel.appendChild(card);
    card.querySelector('#bpc-dismiss').onclick = function(){ card.remove(); };
    card.querySelectorAll('.bpc-chip').forEach(function(btn){
        btn.onclick = function(){
            card.remove();
            if(typeof BubbleAgent.send === 'function') BubbleAgent.send(btn.dataset.msg);
        };
    });
}
setInterval(injectFunnelChips, 2000);

/* ── 5. Chip-Styling fuer Funnel-Kontext ── */
var chipCss = document.createElement('style');
chipCss.id = 'fc2-chip-css';
chipCss.textContent = [
    'body:has(#fc2) .bpc-chip{',
    '  padding:8px 12px;border-radius:9px;font-size:12px;font-weight:500;',
    '  cursor:pointer;border:1px solid rgba(255,255,255,.1);text-align:left;',
    '  transition:all .15s;touch-action:manipulation;width:100%;',
    '  background:rgba(255,255,255,.07);color:#d1d5db;',
    '}',
    'body:has(#fc2) .bpc-chip:hover{border-color:#6366f1;color:#6366f1;}'
].join('\n');
document.head.appendChild(chipCss);

console.log('[FunnelContext] v2.0 — Bubble sichtbar + Funnel-Edit-Faehigkeit');
})();
