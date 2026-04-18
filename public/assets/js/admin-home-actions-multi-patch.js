/**
 * admin-home-actions-multi-patch.js v1.0
 * Fix: KI-Home Actions zeigen als Rohtext, wenn die KI mehrere einzelne
 *      [{...}]-Arrays liefert (statt ein kombiniertes [{...},{...}]).
 * Loest:
 *   1. Parser extrahiert ALLE [{...}]-Bloecke nach ##ACTIONS##
 *   2. Robust gegen <p>/<br>-Tags und HTML-Entities (&quot;, &amp;)
 *   3. Ueberschreibt window.parseAndRenderActions + .ah-bub-Cleaner
 */
(function(){

function decodeEntities(s){
    return (s||'')
        .replace(/&quot;/g,'"')
        .replace(/&#34;/g,'"')
        .replace(/&#039;/g,"'")
        .replace(/&apos;/g,"'")
        .replace(/&amp;/g,'&')
        .replace(/&lt;/g,'<')
        .replace(/&gt;/g,'>')
        .replace(/&nbsp;/g,' ');
}

function extractAllActions(text){
    if(!text || text.indexOf('ACTIONS') === -1) return null;
    var tail = text.split(/##ACTIONS##/i).slice(1).join('##ACTIONS##');
    if(!tail) return null;
    tail = decodeEntities(tail.replace(/<[^>]+>/g,' '));
    var actions = [];
    var i = 0, len = tail.length;
    while(i < len){
        while(i < len && tail[i] !== '[') i++;
        if(i >= len) break;
        var depth = 0, start = i, end = -1;
        for(; i < len; i++){
            if(tail[i] === '[') depth++;
            else if(tail[i] === ']'){
                depth--;
                if(depth === 0){ end = i; i++; break; }
            }
        }
        if(end === -1) break;
        var jsonStr = tail.substring(start, end + 1);
        try {
            var parsed = JSON.parse(jsonStr);
            if(Array.isArray(parsed)){
                parsed.forEach(function(a){
                    if(a && typeof a === 'object' && a.label) actions.push(a);
                });
            }
        } catch(e){}
    }
    return actions.length ? actions : null;
}

function buildChips(actions){
    return '<div class="ba-action-chips" style="margin-top:12px">' + actions.map(function(a){
        var label = String(a.label||'Weiter').replace(/</g,'&lt;');
        var target = String(a.target||'').replace(/"/g,'&quot;');
        var action = String(a.action||'followup').replace(/"/g,'&quot;');
        return '<button class="ba-action-chip" data-action="'+action+'" data-target="'+target+'">'+label+'</button>';
    }).join('') + '</div>';
}

function stripActionsBlock(html){
    var out = html;
    out = out.replace(/<h[1-6][^>]*>\s*ACTIONS\s*<\/h[1-6]>[\s\S]*$/i, '');
    out = out.replace(/<p[^>]*>\s*##ACTIONS##[\s\S]*$/i, '');
    out = out.replace(/##ACTIONS##[\s\S]*$/i, '');
    out = out.replace(/(<p[^>]*>\s*\[\s*\{[\s\S]*?\}\s*\]\s*<\/p>\s*)+$/i, '');
    return out.trim();
}

window.parseAndRenderActions = function(html){
    if(!html || html.indexOf('ACTIONS') === -1) return html;
    var actions = extractAllActions(html);
    if(!actions) return html;
    return stripActionsBlock(html) + buildChips(actions);
};

window.extractBubbleActions = function(rawText){
    if(!rawText || rawText.indexOf('ACTIONS') === -1) return {cleanText:rawText, chipsHtml:''};
    var actions = extractAllActions(rawText);
    if(!actions) return {cleanText:rawText, chipsHtml:''};
    var clean = rawText.replace(/##ACTIONS##[\s\S]*$/i, '').trim();
    return {cleanText:clean, chipsHtml:buildChips(actions)};
};

function cleanAhBub(){
    if(location.pathname !== '/admin/home') return;
    document.querySelectorAll('.ah-bub').forEach(function(bub){
        if(bub.querySelector('.ba-action-chips')) return;
        var text = bub.textContent || '';
        if(text.indexOf('ACTIONS') === -1) return;
        var actions = extractAllActions(bub.innerHTML);
        if(!actions) return;
        bub.innerHTML = stripActionsBlock(bub.innerHTML) + buildChips(actions);
    });
}

setInterval(cleanAhBub, 1000);
setTimeout(cleanAhBub, 200);

console.log('[admin-home-actions-multi-patch] v1.0 geladen');
})();
