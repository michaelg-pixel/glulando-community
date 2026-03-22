/**
 * glulando — Actions Renderer Global v1.0
 * Zentrale ##ACTIONS## Verarbeitung fuer ALLE Pfade:
 * - Streaming (nach Stream-Ende)
 * - History (beim Laden alter Nachrichten)
 * - POST-Fallback (core-send-pipeline)
 *
 * Nutzt Admin-Branding-Farbe statt hardcoded Lila.
 */
(function(){

var accentColor = 'var(--ba-accent, #6366f1)';

/**
 * Extrahiert ##ACTIONS## aus Rohtext VOR Markdown-Rendering.
 * Gibt {cleanText, chipsHtml} zurueck.
 */
window.extractBubbleActions = function(rawText){
    var chipsHtml = '';
    if(!rawText || rawText.indexOf('ACTIONS') === -1) return {cleanText: rawText, chipsHtml: ''};

    var patterns = [
        /##ACTIONS##\s*(\[[\s\S]*?\])\s*##ACTIONS##/g,
        /##ACTIONS##\s*(\[[\s\S]*?\])\s*$/gm,
        /##ACTIONS##\s*\n?\s*(\[[\s\S]*?\])\s*\n?\s*/g,
    ];

    var clean = rawText;
    for(var i=0; i<patterns.length; i++){
        clean = clean.replace(patterns[i], function(match, json){
            try {
                var actions = JSON.parse(json);
                if(!Array.isArray(actions) || !actions.length) return '';
                chipsHtml = '<div class="ba-action-chips">' + actions.map(function(a){
                    var label = (a.label || 'Weiter').replace(/</g, '&lt;');
                    var target = (a.target || '').replace(/"/g, '&quot;');
                    var action = a.action || 'followup';
                    return '<button class="ba-action-chip" data-action="'+action+'" data-target="'+target+'">'+label+'</button>';
                }).join('') + '</div>';
                return '';
            } catch(e){ return ''; }
        });
    }
    return {cleanText: clean.trim(), chipsHtml: chipsHtml};
};

/**
 * Rendert Text sicher: extractActions → Markdown → Sanitize → Chips anhaengen.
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
// MutationObserver: Alte Nachrichten mit ##ACTIONS## fixen
// ══════════════════════════════════════════
var _fixObs = new MutationObserver(function(muts){
    for(var i=0; i<muts.length; i++){
        for(var j=0; j<muts[i].addedNodes.length; j++){
            var n = muts[i].addedNodes[j];
            if(n.nodeType !== 1) continue;
            // KI-Nachrichten mit ##ACTIONS## im Text finden
            var aiMsgs = [];
            if(n.classList?.contains('ba-msg-ai')) aiMsgs.push(n);
            else if(n.querySelectorAll) aiMsgs = n.querySelectorAll('.ba-msg-ai');

            for(var k=0; k<aiMsgs.length; k++){
                var msg = aiMsgs[k];
                if(msg.classList.contains('ba-typing') || msg.classList.contains('ba-msg-streaming')) continue;
                if(msg.querySelector('.ba-action-chips')) continue; // Schon gerendert
                var text = msg.textContent || msg.innerText || '';
                if(text.indexOf('##ACTIONS##') !== -1 || text.indexOf('ACTIONS') !== -1){
                    // innerHTML hat evtl. schon HTML von renderMarkdown
                    var rawHtml = msg.innerHTML;
                    // Versuche aus dem HTML die Actions zu extrahieren
                    var actionsMatch = rawHtml.match(/##ACTIONS##\s*(\[[\s\S]*?\])(?:\s*##ACTIONS##)?/);
                    if(!actionsMatch){
                        // Markdown hat ## zu <h2> gemacht — suche <h2>ACTIONS</h2>
                        actionsMatch = rawHtml.match(/<h2>ACTIONS<\/h2>\s*(\[[\s\S]*?\])(?:\s*<h2>ACTIONS<\/h2>)?/i);
                    }
                    if(!actionsMatch){
                        // Noch ein Pattern: ##ACTIONS## wurde teilweise escaped
                        actionsMatch = rawHtml.match(/ACTIONS[#<\/h2>]*\s*(\[\{[\s\S]*?\}\])/);
                    }
                    if(actionsMatch && actionsMatch[1]){
                        try {
                            var actions = JSON.parse(actionsMatch[1]);
                            if(Array.isArray(actions) && actions.length){
                                // Alles ab ##ACTIONS## entfernen
                                var cleanHtml = rawHtml.replace(/<h2>ACTIONS<\/h2>[\s\S]*/i, '');
                                cleanHtml = cleanHtml.replace(/##ACTIONS##[\s\S]*/g, '');
                                cleanHtml = cleanHtml.replace(/ACTIONS[#]*\s*\[[\s\S]*$/g, '');
                                // Chips anhaengen
                                var chips = '<div class="ba-action-chips">' + actions.map(function(a){
                                    var label = (a.label||'Weiter').replace(/</g,'&lt;');
                                    var target = (a.target||'').replace(/"/g,'&quot;');
                                    return '<button class="ba-action-chip" data-action="'+(a.action||'followup')+'" data-target="'+target+'">'+label+'</button>';
                                }).join('') + '</div>';
                                msg.innerHTML = cleanHtml + chips;
                            }
                        } catch(e){}
                    }
                }
            }
        }
    }
});
_fixObs.observe(document.body, {childList:true, subtree:true});

// ══════════════════════════════════════════
// Action-Chip Click-Handler (zentral)
// ══════════════════════════════════════════
document.addEventListener('click', function(e){
    var chip = e.target.closest('.ba-action-chip');
    if(!chip) return;
    e.stopPropagation();
    var action = chip.dataset.action;
    var target = chip.dataset.target;
    if(action === 'navigate' && target && typeof Router !== 'undefined'){
        Router.navigate(target);
    } else if(target && typeof BubbleAgent !== 'undefined'){
        BubbleAgent.send(target);
    }
});

// ══════════════════════════════════════════
// CSS: Chips nutzen Admin-Branding statt hardcoded Lila
// ══════════════════════════════════════════
var css = document.createElement('style');
css.id = 'ba-actions-global-css';
css.textContent = [
'.ba-action-chips{display:flex;flex-wrap:wrap;gap:6px;margin-top:10px}',
'.ba-action-chip{padding:6px 14px;border-radius:16px;font-size:12px;font-weight:600;cursor:pointer;border:1px solid;transition:all .15s}',
/* Branding-Farbe nutzen */
'.dark .ba-action-chip{background:rgba(255,255,255,0.06);border-color:var(--ba-accent, #6366f1);color:var(--ba-accent, #a78bfa)}',
'.dark .ba-action-chip:hover{background:rgba(255,255,255,0.12)}',
'body:not(.dark) .ba-action-chip{background:rgba(0,0,0,0.03);border-color:var(--ba-accent, #6366f1);color:var(--ba-accent, #6366f1)}',
'body:not(.dark) .ba-action-chip:hover{background:rgba(0,0,0,0.06)}',
'@media(max-width:640px){.ba-action-chip{padding:5px 10px;font-size:11px}}'
].join('\n');
if(document.getElementById('ba-actions-global-css')) document.getElementById('ba-actions-global-css').remove();
document.head.appendChild(css);

console.log('[ActionsGlobal] Zentraler ##ACTIONS## Renderer geladen');
})();
