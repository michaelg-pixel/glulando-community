/**
 * glulando — Bubble Chip Style Patch v1.0
 * Macht Vorschlags-Chips in KI-Antworten klickbar + Branding-Farbe.
 * Erkennt: Links, Buttons, Code-Blocks und Listenelemente als Chips.
 * 20260322-v001
 */
(function(){
if(typeof BubbleAgent==='undefined')return;

function getColor(){
    return BubbleAgent.coach?.chatColor || BubbleAgent.coach?.color || '#6366f1';
}

function hexToRgba(hex,a){
    if(!hex||hex.length<7)return 'rgba(99,102,241,'+a+')';
    var n=parseInt(hex.replace('#',''),16);
    return 'rgba('+((n>>16)&255)+','+((n>>8)&255)+','+(n&255)+','+a+')';
}

/**
 * Scannt eine AI-Nachricht nach klickbaren Chip-Elementen
 * und macht sie interaktiv + farbig.
 */
function enhanceChips(msgEl){
    if(!msgEl||msgEl.dataset.chipsEnhanced)return;
    msgEl.dataset.chipsEnhanced='1';
    var color=getColor();

    // 1) Alle <a> Links in AI-Messages -> klickbare Chips
    msgEl.querySelectorAll('a').forEach(function(a){
        styleAsChip(a,color);
        // Interne Links: nicht navigieren sondern als Nachricht senden
        if(!a.href||a.href.indexOf('http')!==0){
            a.addEventListener('click',function(e){
                e.preventDefault();
                BubbleAgent.send(a.textContent.trim());
            });
        }
    });

    // 2) Alle <code> inline Bloecke -> klickbare Chips
    msgEl.querySelectorAll('code').forEach(function(c){
        if(c.parentElement.tagName==='PRE')return; // Skip code blocks
        styleAsChip(c,color);
        c.style.cursor='pointer';
        c.addEventListener('click',function(){
            BubbleAgent.send(c.textContent.trim());
        });
    });

    // 3) Alle <li> mit kurzem Text -> klickbare Chips
    msgEl.querySelectorAll('li').forEach(function(li){
        var text=li.textContent.trim();
        if(text.length<3||text.length>80)return;
        // Nur wenn das li keine verschachtelten Elemente hat
        if(li.querySelector('ul,ol,pre,table'))return;
        convertToChip(li,color);
    });

    // 4) Alle <button> Elemente
    msgEl.querySelectorAll('button').forEach(function(btn){
        styleAsChip(btn,color);
        if(!btn.onclick){
            btn.addEventListener('click',function(e){
                e.preventDefault();
                BubbleAgent.send(btn.textContent.trim());
            });
        }
    });

    // 5) Paragraphen die wie Vorschlaege aussehen (kurz, am Ende der Nachricht)
    var ps=msgEl.querySelectorAll('p');
    var lastPs=Array.from(ps).slice(-4);
    lastPs.forEach(function(p){
        var text=p.textContent.trim();
        // Kurze Paragraphen die mit Emoji/Symbol starten oder Action-Text sind
        if(text.length>=5&&text.length<=80&&!p.querySelector('img,table,pre')){
            // Pruefen ob es ein Vorschlag ist (beginnt mit Emoji oder Bullet)
            var isAction=/^[\u{1F300}-\u{1FAD6}\u{2600}-\u{27BF}\u{FE00}-\u{FEFF}\u{1F900}-\u{1F9FF}•\-\*\u2022\u25CF\u25CB\u2713\u2714\u2611\u27A4\u25B6\uD83D]/u.test(text);
            if(!isAction)return;
            convertToChip(p,color);
        }
    });
}

function styleAsChip(el,color){
    el.style.cssText='display:inline-block;padding:6px 14px;border-radius:20px;border:1px solid '+color+';background:'+hexToRgba(color,0.1)+';color:'+color+';font-size:13px;font-weight:500;cursor:pointer;transition:all .2s;text-decoration:none;margin:2px 0;';
    el.addEventListener('mouseenter',function(){el.style.background=hexToRgba(color,0.22);});
    el.addEventListener('mouseleave',function(){el.style.background=hexToRgba(color,0.1);});
}

function convertToChip(el,color){
    var text=el.textContent.trim();
    // Ersetze das Element durch einen klickbaren Chip-Button
    var chip=document.createElement('button');
    chip.textContent=text;
    chip.style.cssText='display:block;width:fit-content;padding:7px 16px;border-radius:20px;border:1px solid '+color+';background:'+hexToRgba(color,0.1)+';color:'+color+';font-size:13px;font-weight:500;cursor:pointer;transition:all .2s;margin:4px 0;text-align:left;font-family:inherit;';
    chip.addEventListener('mouseenter',function(){chip.style.background=hexToRgba(color,0.22);});
    chip.addEventListener('mouseleave',function(){chip.style.background=hexToRgba(color,0.1);});
    chip.addEventListener('click',function(){
        BubbleAgent.send(text);
    });
    el.replaceWith(chip);
}

// Observer: Jede neue AI-Nachricht enhancen
var obs=new MutationObserver(function(muts){
    for(var i=0;i<muts.length;i++){
        for(var j=0;j<muts[i].addedNodes.length;j++){
            var n=muts[i].addedNodes[j];
            if(n.nodeType!==1)continue;
            // Direkt eingefuegte AI-Message
            if(n.classList?.contains('ba-msg-ai')&&!n.classList.contains('ba-typing')){
                setTimeout(function(){enhanceChips(n)},50);
            }
            // Container mit AI-Messages (z.B. History Load)
            n.querySelectorAll?.('.ba-msg-ai:not(.ba-typing)').forEach(function(m){
                setTimeout(function(){enhanceChips(m)},100);
            });
        }
    }
});
obs.observe(document.body,{childList:true,subtree:true});

// Bestehende Messages enhancen
setTimeout(function(){
    document.querySelectorAll('.ba-msg-ai:not(.ba-typing)').forEach(enhanceChips);
},500);

// CSS fuer Light-Mode
var css=document.createElement('style');
css.id='ba-chip-style-css';
css.textContent='body:not(.dark) .ba-msg-ai button[style*="border-radius:20px"]{color:var(--primary,#6366f1)!important}';
document.head.appendChild(css);

})();
