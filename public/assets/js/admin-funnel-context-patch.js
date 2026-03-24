/**
 * admin-funnel-context-patch.js v2.1
 * v2.1: FIX — Action-Name korrigiert (update_landing_page statt update_landing_section)
 *       IMPROVE — Vollstaendige ##EXECUTE## Format-Beispiele im KI-Kontext
 * v2.0: Bubble auf Canvas-Seiten sichtbar + Funnel-Edit-Faehigkeit
 */
(function(){
if(typeof BubbleAgent==='undefined') return;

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
    if(!funnel) return origGetPageContent.call(this);

    var lines = [
        '=== AKTUELLER FUNNEL ===',
        'Funnel-ID: ' + (funnel.id || '?'),
        'Name: ' + (funnel.title || '?'),
        'Status: ' + funnel.status,
        'Anzahl Steps: ' + funnel.stepCount,
        'Steps:'
    ];
    funnel.steps.forEach(function(s, i){
        lines.push('  ' + (i+1) + '. [Step-ID:' + s.id + '] ' + s.type + ': ' + s.name);
    });

    lines.push('');
    lines.push('=== FUNNEL-EDIT FAEHIGKEITEN ===');
    lines.push('Du kannst diesen Funnel direkt analysieren und bearbeiten.');
    lines.push('Nutze ##EXECUTE## Bloecke um Aenderungen vorzunehmen.');
    lines.push('Der Admin sieht eine Vorschau und muss bestaetigen bevor die Aktion ausgefuehrt wird.');
    lines.push('');
    lines.push('VERFUEGBARE AKTIONEN:');
    lines.push('');
    lines.push('1) Funnel analysieren (laedt alle Steps + Landing Pages + Metriken):');
    lines.push('##EXECUTE##{"action":"analyze_funnel","params":{"funnel_id":' + funnel.id + '}}##EXECUTE##');
    lines.push('');
    lines.push('2) Funnel-Step bearbeiten (Titel, Push-Texte, Email-Tags):');
    lines.push('##EXECUTE##{"action":"update_funnel_step","params":{"step_id":STEP_ID,"title":"Neuer Titel","push_title":"Push-Titel","push_body":"Push-Text"}}##EXECUTE##');
    lines.push('');
    lines.push('3) Landing Page bearbeiten (Headline, Subheadline, CTA, Body, SEO):');
    lines.push('##EXECUTE##{"action":"update_landing_page","params":{"step_id":STEP_ID,"headline":"Neue Headline","subheadline":"Neue Subheadline","cta_text":"Jetzt kaufen","meta_title":"SEO Titel","meta_description":"SEO Beschreibung"}}##EXECUTE##');
    lines.push('');
    lines.push('WORKFLOW:');
    lines.push('- Bei "analysiere" oder "optimiere": Zuerst analyze_funnel ausfuehren, dann basierend auf den Ergebnissen konkrete ##EXECUTE## Bloecke fuer Verbesserungen vorschlagen.');
    lines.push('- Mehrere ##EXECUTE## Bloecke pro Nachricht sind erlaubt (z.B. mehrere Steps gleichzeitig optimieren).');
    lines.push('- Immer erst erklaeren WAS du aendern willst und WARUM, dann den ##EXECUTE## Block.');
    lines.push('- Nutze die echten Step-IDs aus der Liste oben, nicht Platzhalter.');

    return lines.join('\n');
};

/* ── Doppelten Mic-Button verhindern ────────────── */
setInterval(function(){
    var featMic = document.getElementById('ba-feat-mic');
    var panelMic = document.getElementById('ba-panel-mic');
    if(featMic && panelMic) panelMic.remove();
}, 1000);

/* ── CSS: Bubble auf Canvas sichtbar + positioniert ── */
var s = document.createElement('style');
s.id = 'fc2-bubble-pos';
s.textContent = [
    'body:has(#fc2) #ba-feature-wrap{',
    '  z-index:9999!important;',
    '  position:fixed!important;',
    '  bottom:16px!important;',
    '  right:16px!important;',
    '}',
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
var old = document.getElementById('fc2-bubble-hide');
if(old) old.remove();
document.head.appendChild(s);

/* ── Funnel-spezifische Chips ── */
function injectFunnelChips(){
    var panel = document.getElementById('ba-panel-msgs');
    if(!panel || panel.dataset.funnelChips || !document.getElementById('fc2')) return;
    var funnel = getFunnelFromCanvas();
    if(!funnel || !funnel.id) return;
    panel.dataset.funnelChips = '1';

    var oldCard = document.getElementById('bpc-card');
    if(oldCard) oldCard.remove();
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

/* ── Chip-Styling ── */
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

console.log('[FunnelContext] v2.1 — Action-Name fix + vollstaendige ##EXECUTE## Beispiele');
})();
