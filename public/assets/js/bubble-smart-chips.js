/**
 * bubble-smart-chips.js v1.1
 * v1.1: Umlaute korrigiert
 * Feature 6: Smart-Chips aus KI-Antwort-Inhalt
 * Feature 8: Typing-Indicator mit Agent-Name + Modell-Hint
 */
(function(){
if(typeof BubbleAgent==='undefined') return;

// ── Feature 6: Smart-Chips aus Antwort-Inhalt ─────────────

var TOPIC_CHIPS = [
    { match: /email|newsletter|betreff|open.?rate/i, chips: [{l:'\u270F\uFE0F Betreff testen',t:'Gib mir 5 alternative Betreffzeilen'},{l:'\uD83D\uDCC5 Sequenz',t:'Erweitere das zu einer kompletten Email-Sequenz'}] },
    { match: /landing.?page|opt.?in|conversion|cta/i, chips: [{l:'\uD83D\uDD27 CTA verbessern',t:'Optimiere den CTA dieser Seite'},{l:'\uD83D\uDCCA A/B Test',t:'Welche A/B Tests sollte ich durchf\u00fchren?'}] },
    { match: /kurs|modul|video|lektion|curriculum/i,  chips: [{l:'\uD83D\uDCDA Kurs erstellen',t:'Erstelle eine Kursstruktur dazu'},{l:'\uD83C\uDFAF Quiz',t:'Erstelle ein Quiz zu diesem Thema'}] },
    { match: /funnel|verkauf|upsell|lead/i,           chips: [{l:'\u26A1 Funnel optimieren',t:'Wie verbessere ich diesen Funnel?'},{l:'\uD83D\uDCB0 Upsell',t:'Schlage mir Upsell-Optionen vor'}] },
    { match: /post|content|instagram|tiktok|social/i, chips: [{l:'\uD83D\uDD04 Varianten',t:'Erstelle 3 Varianten dieses Posts'},{l:'\uD83D\uDCC5 Planen',t:'Wann sollte ich diesen Content posten?'}] },
    { match: /webinar|live|event|anmeldung/i,         chips: [{l:'\uD83D\uDCE2 Promo-Text',t:'Schreibe einen Promo-Text f\u00fcr dieses Webinar'},{l:'\uD83D\uDCE7 Einladung',t:'Schreibe eine Einladungs-Email'}] },
    { match: /strategie|plan|schritt|aufgabe|todo/i,  chips: [{l:'\uD83D\uDCCB Aktionsplan',t:'Erstelle einen konkreten 7-Tage-Aktionsplan'},{l:'\u23F1\uFE0F Priorisieren',t:'Welche Aufgabe hat den h\u00f6chsten Impact?'}] },
    { match: /analyse|optimier|verbessern|problem/i,  chips: [{l:'\uD83D\uDD0D Tiefer analysieren',t:'Analysiere das noch genauer'},{l:'\u2705 Sofort umsetzen',t:'Was kann ich davon heute noch umsetzen?'}] },
];

function extractSmartChips(responseText){
    if(!responseText || responseText.length < 50) return [];
    for(var i=0; i<TOPIC_CHIPS.length; i++){
        if(TOPIC_CHIPS[i].match.test(responseText)){
            return TOPIC_CHIPS[i].chips;
        }
    }
    return [];
}

function injectSmartChips(msgEl, responseText){
    var chips = extractSmartChips(responseText);
    if(!chips.length) return;
    if(msgEl.querySelector('.ba-action-chips,.bsc-chips')) return;
    var wrap = document.createElement('div');
    wrap.className = 'bsc-chips';
    wrap.innerHTML = chips.map(function(c){
        return '<button class="bsc-chip" data-text="'+c.t.replace(/"/g,'&quot;')+'">'+c.l+'</button>';
    }).join('');
    msgEl.appendChild(wrap);
}

document.addEventListener('click', function(e){
    var chip = e.target.closest('.bsc-chip');
    if(!chip) return;
    e.stopPropagation();
    var text = chip.dataset.text;
    if(text) BubbleAgent.send(text);
});

// Hook in Send-Pipeline nach KI-Antwort
var _origSend = BubbleAgent.send;
BubbleAgent.send = async function(text){
    if(typeof _origSend !== 'function'){ return; }
    var msgs = this._getMsgs?.();
    var countBefore = msgs ? msgs.querySelectorAll('.ba-msg-ai').length : 0;
    await _origSend.call(this, text);
    setTimeout(function(){
        if(!msgs) return;
        var aiMsgs = msgs.querySelectorAll('.ba-msg-ai:not(.ba-typing)');
        if(!aiMsgs.length) return;
        var lastMsg = aiMsgs[aiMsgs.length - 1];
        if(!lastMsg || lastMsg.dataset.scDone) return;
        lastMsg.dataset.scDone = '1';
        var raw = lastMsg.textContent || '';
        injectSmartChips(lastMsg, raw);
    }, 800);
};

// ── Feature 8: Typing-Indicator mit Agent-Name ────────────

var _origSetState = BubbleAgent.setState;
BubbleAgent.setState = function(state){
    _origSetState?.call(this, state);
    var typing = document.getElementById('ba-typ');
    if(!typing) return;
    if(state === 'thinking'){
        var coachName = document.querySelector('.ba-coach-name,.ba-topbar-name')?.textContent || 'KI-Coach';
        var hint = document.createElement('span');
        hint.className = 'bsc-typing-hint';
        hint.textContent = coachName + ' schreibt\u2026';
        if(!typing.querySelector('.bsc-typing-hint')) typing.appendChild(hint);
    }
};

// CSS
var s = document.createElement('style');
s.id = 'bsc-css';
s.textContent = [
'.bsc-chips{display:flex;flex-wrap:wrap;gap:5px;margin-top:8px;padding-top:8px;border-top:1px solid rgba(255,255,255,.08)}',
'.bsc-chip{padding:5px 12px;border-radius:14px;font-size:11px;font-weight:600;cursor:pointer;border:1px solid rgba(99,102,241,.4);background:rgba(99,102,241,.12);color:#a5b4fc;transition:all .15s;white-space:nowrap}',
'.bsc-chip:hover,.bsc-chip:active{background:rgba(99,102,241,.25);color:#c7d2fe}',
'body.light .bsc-chip{background:rgba(99,102,241,.08);color:#4f46e5;border-color:rgba(99,102,241,.3)}',
'body.light .bsc-chips{border-top-color:rgba(0,0,0,.07)}',
'.bsc-typing-hint{display:block;font-size:11px;opacity:.55;margin-top:4px;font-style:italic;letter-spacing:.01em}',
'@media(max-width:640px){.bsc-chip{font-size:11px;padding:5px 9px}}'
].join('\n');
if(!document.getElementById('bsc-css')) document.head.appendChild(s);

console.log('[SmartChips] v1.1 — Umlaute fix');
})();
