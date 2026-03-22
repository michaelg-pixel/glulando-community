/**
 * glulando — Actions Renderer Global v2.0
 * v2.0: AGGRESSIVER — Periodischer DOM-Scan + robuste Regex.
 *        Fängt JEDES Format ab das die KI produziert.
 * v1.0: Zentraler Parser
 */
(function(){

// ══════════════════════════════════════════
// PARSER: Robust gegen alle KI-Varianten
// ══════════════════════════════════════════
function tryParseActions(text){
    if(!text || text.indexOf('ACTIONS') === -1) return null;
    // Alles ab ##ACTIONS## bis Ende oder bis ##ACTIONS## extrahieren
    var match = text.match(/##ACTIONS##\s*([\s\S]*?)(?:##ACTIONS##|$)/);
    if(!match || !match[1]) return null;
    var jsonStr = match[1].trim();
    // Muss mit [ anfangen
    if(jsonStr[0] !== '[') return null;
    // Finde das Ende des JSON-Arrays (letztes ])
    var depth = 0, endIdx = -1;
    for(var i = 0; i < jsonStr.length; i++){
        if(jsonStr[i] === '[') depth++;
        if(jsonStr[i] === ']') depth--;
        if(depth === 0){ endIdx = i; break; }
    }
    if(endIdx === -1) return null;
    jsonStr = jsonStr.substring(0, endIdx + 1);
    try {
        var actions = JSON.parse(jsonStr);
        if(!Array.isArray(actions) || !actions.length) return null;
        return actions;
    } catch(e){ return null; }
}

function buildChipsHtml(actions){
    return '<div class="ba-action-chips">' + actions.map(function(a){
        var label = (a.label || 'Weiter').replace(/</g, '&lt;');
        var target = (a.target || '').replace(/"/g, '&quot;');
        return '<button class="ba-action-chip" data-action="' +
            (a.action || 'followup') + '" data-target="' + target + '">' + label + '</button>';
    }).join('') + '</div>';
}

/**
 * Global: Aus Rohtext extrahieren VOR Markdown.
 */
window.extractBubbleActions = function(rawText){
    if(!rawText || rawText.indexOf('ACTIONS') === -1) return {cleanText:rawText, chipsHtml:''};
    var actions = tryParseActions(rawText);
    if(!actions) return {cleanText:rawText, chipsHtml:''};
    // Alles ab ##ACTIONS## entfernen
    var clean = rawText.replace(/##ACTIONS##[\s\S]*$/, '').trim();
    return {cleanText:clean, chipsHtml:buildChipsHtml(actions)};
};

/**
 * Global: Text rendern mit Actions-Extraktion.
 */
window.renderBubbleMessage = function(rawText){
    if(!rawText) return '';
    var extracted = extractBubbleActions(rawText);
    var html = typeof renderMarkdown === 'function'
        ? renderMarkdown(extracted.cleanText)
        : extracted.cleanText;
    if(typeof sanitizeHtml === 'function') html = sanitizeHtml(html);
    return html + extracted.chipsHtml;
};

// ══════════════════════════════════════════
// DOM-CLEANER: Periodisch + Observer
// Fängt ALLES ab — History, Streaming, POST
// ══════════════════════════════════════════
function cleanActionsInDom(){
    document.querySelectorAll('.ba-msg-ai').forEach(function(msg){
        if(msg.classList.contains('ba-typing') || msg.classList.contains('ba-msg-streaming')) return;
        if(msg.querySelector('.ba-action-chips')) return; // Schon clean
        var text = msg.textContent || '';
        if(text.indexOf('##ACTIONS##') === -1 && text.indexOf('ACTIONS##') === -1) return;

        // Rohtext aus innerHTML extrahieren
        var rawHtml = msg.innerHTML;
        // HTML-Tags entfernen fuer sauberes Parsing
        var rawText = rawHtml.replace(/<[^>]+>/g, ' ').replace(/&quot;/g, '"').replace(/&amp;/g, '&').replace(/&#34;/g, '"');
        var actions = tryParseActions(rawText);
        if(!actions) return;

        // Alles ab ##ACTIONS## aus dem HTML entfernen
        // Verschiedene Varianten die Markdown produziert
        var cleanHtml = rawHtml;
        // Pattern 1: ##ACTIONS## als Text
        cleanHtml = cleanHtml.replace(/##ACTIONS##[\s\S]*$/i, '');
        // Pattern 2: <h2>ACTIONS</h2> (Markdown wandelt ## zu h2)
        cleanHtml = cleanHtml.replace(/<h[1-6]>ACTIONS<\/h[1-6]>[\s\S]*/i, '');
        // Pattern 3: Innerhalb von <p> Tags
        cleanHtml = cleanHtml.replace(/<p>[^<]*ACTIONS[^<]*<\/p>[\s\S]*/i, '');
        // Pattern 4: Reste von JSON
        cleanHtml = cleanHtml.replace(/\[\{&quot;label[\s\S]*$/i, '');
        cleanHtml = cleanHtml.replace(/\[\{"label[\s\S]*$/i, '');

        msg.innerHTML = cleanHtml.trim() + buildChipsHtml(actions);
    });
}

// Periodischer Check alle 800ms (faengt alles ab)
var _cleanInterval = setInterval(cleanActionsInDom, 800);

// Observer fuer sofortige Reaktion
var _obs = new MutationObserver(function(){
    setTimeout(cleanActionsInDom, 150);
});
_obs.observe(document.body, {childList:true, subtree:true});

// ══════════════════════════════════════════
// CLICK HANDLER
// ══════════════════════════════════════════
document.addEventListener('click', function(e){
    var chip = e.target.closest('.ba-action-chip');
    if(!chip) return;
    e.stopPropagation();
    var action = chip.dataset.action, target = chip.dataset.target;
    if(action === 'navigate' && target && typeof Router !== 'undefined'){
        Router.navigate(target);
    } else if(target && typeof BubbleAgent !== 'undefined'){
        BubbleAgent.send(target);
    }
});

// ══════════════════════════════════════════
// CSS: Branding-Farbe (--ba-accent)
// ══════════════════════════════════════════
var css = document.createElement('style');
css.id = 'ba-actions-global-css';
css.textContent = [
'.ba-action-chips{display:flex;flex-wrap:wrap;gap:6px;margin-top:10px}',
'.ba-action-chip{padding:7px 16px;border-radius:20px;font-size:12px;font-weight:600;cursor:pointer;border:1px solid;transition:all .15s;line-height:1.3}',
'.dark .ba-action-chip{background:rgba(255,255,255,0.06);border-color:var(--ba-accent,#6366f1);color:var(--ba-accent,#a5b4fc)}',
'.dark .ba-action-chip:hover{background:rgba(255,255,255,0.12);transform:translateY(-1px)}',
'body:not(.dark) .ba-action-chip{background:rgba(0,0,0,0.02);border-color:var(--ba-accent,#6366f1);color:var(--ba-accent,#4f46e5)}',
'body:not(.dark) .ba-action-chip:hover{background:rgba(0,0,0,0.06)}',
'@media(max-width:640px){.ba-action-chip{padding:6px 12px;font-size:11px}}'
].join('\n');
if(document.getElementById('ba-actions-global-css')) document.getElementById('ba-actions-global-css').remove();
document.head.appendChild(css);

console.log('[ActionsGlobal] v2.0 — Aggressiver DOM-Cleaner');
})();
