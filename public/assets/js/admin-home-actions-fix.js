/**
 * admin-home-actions-fix.js v1.0
 * Fixes:
 *   1. parseAndRenderActions war nicht definiert — Actions zeigten als Rohtext
 *   2. DOM-Cleaner scannt jetzt auch .ah-bub (KI-Home Bubble)
 *   3. Bubble-Avatar: Fallback auf logo_url wenn kein brandingImage
 */
(function(){

/* ── 1. parseAndRenderActions definieren ─────────────────────── */
if(typeof window.parseAndRenderActions !== 'function'){
    window.parseAndRenderActions = function(html){
        if(!html || html.indexOf('ACTIONS') === -1) return html;
        if(typeof window.extractBubbleActions === 'function'){
            var ext = window.extractBubbleActions(html);
            return ext.cleanText + ext.chipsHtml;
        }
        /* Manueller Fallback */
        var match = html.match(/##ACTIONS##\s*([\s\S]*?)(?:##ACTIONS##|$)/);
        if(!match || !match[1]) return html;
        var jsonStr = match[1].trim();
        if(jsonStr[0] !== '[') return html;
        /* Ende des JSON-Arrays finden */
        var depth=0, endIdx=-1;
        for(var i=0;i<jsonStr.length;i++){
            if(jsonStr[i]==='[')depth++;if(jsonStr[i]===']')depth--;
            if(depth===0){endIdx=i;break;}
        }
        if(endIdx===-1) return html;
        try {
            var actions = JSON.parse(jsonStr.substring(0, endIdx+1));
            if(!Array.isArray(actions) || !actions.length) return html;
            var clean = html.replace(/##ACTIONS##[\s\S]*$/, '').trim();
            var chips = '<div class="ba-action-chips">' + actions.map(function(a){
                var label = (a.label||'Weiter').replace(/</g,'&lt;');
                var target = (a.target||'').replace(/"/g,'&quot;');
                return '<button class="ba-action-chip" data-action="'+(a.action||'followup')+'" data-target="'+target+'">'+label+'</button>';
            }).join('') + '</div>';
            return clean + chips;
        } catch(e){ return html; }
    };
}

/* ── 2. DOM-Cleaner fuer .ah-bub (KI-Home) ──────────────────── */
function cleanAhBubActions(){
    if(location.pathname !== '/admin/home') return;
    document.querySelectorAll('.ah-bub').forEach(function(bub){
        if(bub.querySelector('.ba-action-chips')) return;
        var text = bub.textContent || '';
        if(text.indexOf('##ACTIONS##') === -1 && text.indexOf('ACTIONS##') === -1) return;
        var rawHtml = bub.innerHTML;
        var rawText = rawHtml.replace(/<[^>]+>/g,' ').replace(/&quot;/g,'"').replace(/&amp;/g,'&').replace(/&#34;/g,'"');
        var match = rawText.match(/##ACTIONS##\s*([\s\S]*?)(?:##ACTIONS##|$)/);
        if(!match || !match[1]) return;
        var jsonStr = match[1].trim();
        if(jsonStr[0] !== '[') return;
        var depth=0, endIdx=-1;
        for(var i=0;i<jsonStr.length;i++){
            if(jsonStr[i]==='[')depth++;if(jsonStr[i]===']')depth--;
            if(depth===0){endIdx=i;break;}
        }
        if(endIdx===-1) return;
        try {
            var actions = JSON.parse(jsonStr.substring(0, endIdx+1));
            if(!Array.isArray(actions)) return;
            /* Rohtext entfernen */
            var cleanHtml = rawHtml;
            cleanHtml = cleanHtml.replace(/##ACTIONS##[\s\S]*$/i, '');
            cleanHtml = cleanHtml.replace(/<h[1-6]>ACTIONS<\/h[1-6]>[\s\S]*/i, '');
            cleanHtml = cleanHtml.replace(/<p>[^<]*ACTIONS[^<]*<\/p>[\s\S]*/i, '');
            cleanHtml = cleanHtml.replace(/\[\{&quot;label[\s\S]*$/i, '');
            cleanHtml = cleanHtml.replace(/\[\{"label[\s\S]*$/i, '');
            var chips = '<div class="ba-action-chips" style="margin-top:12px">' + actions.map(function(a){
                var label = (a.label||'Weiter').replace(/</g,'&lt;');
                var target = (a.target||'').replace(/"/g,'&quot;');
                return '<button class="ba-action-chip" data-action="'+(a.action||'followup')+'" data-target="'+target+'">'+label+'</button>';
            }).join('') + '</div>';
            bub.innerHTML = cleanHtml.trim() + chips;
        } catch(e){}
    });
}

setInterval(cleanAhBubActions, 800);

/* ── 3. Bubble-Avatar Fallback ───────────────────────────────── */
if(typeof BubbleAgent !== 'undefined' && BubbleAgent.coach){
    if(!BubbleAgent.coach.brandingImage && !BubbleAgent.coach.avatar){
        /* Logo aus State holen als Fallback */
        var logo = State.webapp?.logo_url;
        if(logo) BubbleAgent.coach.brandingImage = logo;
    }
}

/* Click-Handler fuer KI-Home Actions (navigate + followup) */
document.addEventListener('click', function(e){
    var chip = e.target.closest('.ah-bub .ba-action-chip');
    if(!chip) return;
    e.stopPropagation();
    var action = chip.dataset.action, target = chip.dataset.target;
    if(action === 'navigate' && target && typeof Router !== 'undefined'){
        Router.navigate(target);
    } else if(target){
        /* Followup: In den Chat eingeben */
        var input = document.getElementById('ah-input');
        if(input){
            input.value = target;
            document.getElementById('ah-send')?.click();
        }
    }
});

})();
