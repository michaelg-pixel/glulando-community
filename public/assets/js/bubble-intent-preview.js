/**
 * bubble-intent-preview.js v1.0
 * Feature 1: Intent-Preview — Live-Chips waehrend User tippt
 * Zeigt passende Aktionen noch BEVOR Enter gedrueckt wird.
 */
(function(){
if(typeof BubbleAgent==='undefined') return;

var _debounceTimer = null;
var _previewEl = null;
var _lastQuery = '';

// Keyword → Chip-Vorschlaege
var PREVIEW_MAP = [
    { match: /kurs|modul|lektion|video/i,     chips: [{l:'🎓 Kurs erstellen', t:'Erstelle mir einen neuen Kurs'}, {l:'📋 Kursstruktur', t:'Gib mir eine Kursstruktur fuer meine Nische'}] },
    { match: /email|mail|newsletter|sequenz/i, chips: [{l:'📧 Email schreiben', t:'Schreibe mir eine Marketing-Email'}, {l:'✉️ Sequenz', t:'Erstelle eine 5-teilige Email-Sequenz'}] },
    { match: /funnel|landingpage|opt.?in/i,    chips: [{l:'🔧 Funnel erstellen', t:'Hilf mir einen Funnel aufzubauen'}, {l:'📄 Landing Page', t:'Analysiere meine Landing Page'}] },
    { match: /post|instagram|facebook|tiktok|content|social/i, chips: [{l:'📸 Post erstellen', t:'Erstelle mir einen Social-Media-Post'}, {l:'📅 Content-Plan', t:'Erstelle einen Content-Plan fuer diese Woche'}] },
    { match: /analyse|analysier|check|verbessern|optimier/i,   chips: [{l:'🔍 Seite analysieren', t:'Analysiere diese Seite und gib mir Feedback'}, {l:'⚡ Quick-Wins', t:'Was sind die 3 wichtigsten Quick-Wins fuer mein Business?'}] },
    { match: /mitglied|member|kunde|churn|inaktiv/i,           chips: [{l:'👥 Member-Uebersicht', t:'Wie sind meine Members aktuell aktiv?'}, {l:'💬 Nachricht senden', t:'Schreibe eine Re-Engagement-Nachricht fuer inaktive Members'}] },
    { match: /umsatz|revenue|geld|preis|angebot/i,             chips: [{l:'💰 Umsatz steigern', t:'Wie kann ich meinen Umsatz diese Woche steigern?'}, {l:'🎯 Angebot', t:'Hilf mir mein Angebot besser zu positionieren'}] },
    { match: /webinar|live|event/i,                            chips: [{l:'🎥 Webinar planen', t:'Hilf mir ein Webinar zu planen'}, {l:'📢 Anmeldungen', t:'Wie bekomme ich mehr Anmeldungen fuer mein Webinar?'}] },
];

function getPreviewChips(query){
    if(!query || query.length < 3) return [];
    for(var i=0; i<PREVIEW_MAP.length; i++){
        if(PREVIEW_MAP[i].match.test(query)) return PREVIEW_MAP[i].chips;
    }
    return [];
}

function removePreview(){
    if(_previewEl){ _previewEl.remove(); _previewEl = null; }
}

function showPreview(chips, inputEl){
    removePreview();
    if(!chips.length) return;
    var wrap = document.createElement('div');
    wrap.className = 'bip-preview-wrap';
    wrap.innerHTML = chips.map(function(c){
        return '<button class="bip-chip" data-text="'+c.t.replace(/"/g,'&quot;')+'">'+c.l+'</button>';
    }).join('');
    // Einfuegen UEBER dem Input
    inputEl.parentNode.insertBefore(wrap, inputEl.closest('.ba-home-input-wrap, .ba-feat-input-wrap') || inputEl);
    _previewEl = wrap;
    requestAnimationFrame(function(){ wrap.classList.add('bip-visible'); });
}

function onInput(e){
    var query = e.target.value.trim();
    if(query === _lastQuery) return;
    _lastQuery = query;
    clearTimeout(_debounceTimer);
    if(!query || query.length < 3){ removePreview(); return; }
    _debounceTimer = setTimeout(function(){
        var chips = getPreviewChips(query);
        var inputEl = e.target;
        if(chips.length) showPreview(chips, inputEl);
        else removePreview();
    }, 220);
}

function onChipClick(e){
    var chip = e.target.closest('.bip-chip');
    if(!chip) return;
    e.stopPropagation();
    var text = chip.dataset.text;
    removePreview();
    _lastQuery = '';
    if(text && typeof BubbleAgent !== 'undefined') BubbleAgent.send(text);
}

// Input-Events binden (Home + Panel)
document.addEventListener('input', function(e){
    var id = e.target?.id;
    if(id === 'ba-home-input' || id === 'ba-feat-input') onInput(e);
});
document.addEventListener('click', onChipClick);
// Bei Submit Preview wegmachen
document.addEventListener('keydown', function(e){
    if(e.key === 'Enter') removePreview();
});

// CSS
var s = document.createElement('style');
s.id = 'bip-css';
s.textContent = [
'.bip-preview-wrap{display:flex;flex-wrap:wrap;gap:6px;padding:6px 12px 2px;opacity:0;transform:translateY(4px);transition:all .18s;pointer-events:none}',
'.bip-preview-wrap.bip-visible{opacity:1;transform:translateY(0);pointer-events:auto}',
'.bip-chip{padding:5px 12px;border-radius:14px;font-size:11px;font-weight:600;cursor:pointer;border:1px dashed rgba(139,92,246,.5);background:rgba(139,92,246,.1);color:#c4b5fd;transition:all .15s;white-space:nowrap}',
'.bip-chip:hover,.bip-chip:active{background:rgba(139,92,246,.25);border-style:solid;color:#ddd6fe}',
'body.light .bip-chip{background:rgba(139,92,246,.08);color:#7c3aed;border-color:rgba(139,92,246,.35)}',
'@media(max-width:640px){.bip-chip{font-size:11px;padding:5px 10px}}'
].join('\n');
if(!document.getElementById('bip-css')) document.head.appendChild(s);

console.log('[IntentPreview] v1.0 — Live-Chips beim Tippen');
})();
