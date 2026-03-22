/**
 * glulando — Bubble Chip Style Patch v1.1
 * v1.1: FIX — History-Chips enhancen + Plus-Button z-index fix
 * Macht Vorschlags-Chips in KI-Antworten klickbar + Branding-Farbe.
 * 20260322-v002
 */
(function(){
if(typeof BubbleAgent==='undefined')return;

function getColor(){
    return BubbleAgent.coach?.chatColor||BubbleAgent.coach?.color||'#6366f1';
}

function hexToRgba(hex,a){
    if(!hex||hex.length<7)return 'rgba(99,102,241,'+a+')';
    var n=parseInt(hex.replace('#',''),16);
    return 'rgba('+((n>>16)&255)+','+((n>>8)&255)+','+(n&255)+','+a+')';
}

function enhanceChips(msgEl){
    if(!msgEl||msgEl.dataset.chipsEnhanced)return;
    if(msgEl.classList.contains('ba-typing'))return;
    msgEl.dataset.chipsEnhanced='1';
    var color=getColor();

    // 1) <a> Links
    msgEl.querySelectorAll('a').forEach(function(a){
        styleAsChip(a,color);
        if(!a.href||a.href.indexOf('http')!==0){
            a.addEventListener('click',function(e){ e.preventDefault(); BubbleAgent.send(a.textContent.trim()); });
        }
    });

    // 2) Inline <code>
    msgEl.querySelectorAll('code').forEach(function(c){
        if(c.parentElement.tagName==='PRE')return;
        styleAsChip(c,color);c.style.cursor='pointer';
        c.addEventListener('click',function(){ BubbleAgent.send(c.textContent.trim()); });
    });

    // 3) <li> mit kurzem Text
    msgEl.querySelectorAll('li').forEach(function(li){
        var text=li.textContent.trim();
        if(text.length<3||text.length>80)return;
        if(li.querySelector('ul,ol,pre,table'))return;
        convertToChip(li,color);
    });

    // 4) <button> Elemente (die nicht schon Chip-Buttons sind)
    msgEl.querySelectorAll('button:not([data-chip])').forEach(function(btn){
        styleAsChip(btn,color); btn.dataset.chip='1';
        if(!btn.onclick){
            btn.addEventListener('click',function(e){ e.preventDefault(); BubbleAgent.send(btn.textContent.trim()); });
        }
    });

    // 5) Kurze Paragraphen mit Emoji-Prefix (Vorschlaege)
    var ps=msgEl.querySelectorAll('p');
    Array.from(ps).slice(-4).forEach(function(p){
        var text=p.textContent.trim();
        if(text.length>=5&&text.length<=80&&!p.querySelector('img,table,pre')){
            var isAction=/^[\u{1F300}-\u{1FAD6}\u{2600}-\u{27BF}\u{FE00}-\u{FEFF}\u{1F900}-\u{1F9FF}\u2022\u25CF\u25CB\u2713\u2714\u2611\u27A4\u25B6\uD83D]/u.test(text);
            if(isAction) convertToChip(p,color);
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
    var chip=document.createElement('button');
    chip.textContent=text; chip.dataset.chip='1';
    chip.style.cssText='display:block;width:fit-content;padding:7px 16px;border-radius:20px;border:1px solid '+color+';background:'+hexToRgba(color,0.1)+';color:'+color+';font-size:13px;font-weight:500;cursor:pointer;transition:all .2s;margin:4px 0;text-align:left;font-family:inherit;';
    chip.addEventListener('mouseenter',function(){chip.style.background=hexToRgba(color,0.22);});
    chip.addEventListener('mouseleave',function(){chip.style.background=hexToRgba(color,0.1);});
    chip.addEventListener('click',function(){ BubbleAgent.send(text); });
    el.replaceWith(chip);
}

/** Scannt alle noch nicht enhanceten AI-Messages */
function scanAll(){
    document.querySelectorAll('.ba-msg-ai:not([data-chips-enhanced]):not(.ba-typing)').forEach(enhanceChips);
}

// Observer: Neue Nodes + innerHTML-Updates
var obs=new MutationObserver(function(muts){
    var shouldScan=false;
    for(var i=0;i<muts.length;i++){
        for(var j=0;j<muts[i].addedNodes.length;j++){
            var n=muts[i].addedNodes[j];
            if(n.nodeType!==1)continue;
            if(n.classList?.contains('ba-msg-ai')&&!n.classList.contains('ba-typing')){
                setTimeout(function(){enhanceChips(n)},80);
            }
            if(n.id==='ba-home-messages'||n.id==='ba-panel-msgs'||n.querySelector?.('.ba-msg-ai')){
                shouldScan=true;
            }
        }
    }
    if(shouldScan) setTimeout(scanAll,200);
});
obs.observe(document.body,{childList:true,subtree:true});

// Wiederholtes Scannen: History-Messages kommen oft verzoegert
var _scanCount=0;
var _scanInterval=setInterval(function(){
    scanAll();
    _scanCount++;
    if(_scanCount>=10) clearInterval(_scanInterval);
},1000);

// CSS: Plus-Button z-index fix + Light-Mode
var css=document.createElement('style');
css.id='ba-chip-style-css';
css.textContent=[
    '.ba-topbar-home{z-index:20!important;pointer-events:auto!important;position:absolute!important}',
    '.ba-topbar-home>*{pointer-events:auto!important}',
    '#ba-quick-toggle{position:relative;z-index:21!important}',
    'body:not(.dark) .ba-msg-ai button[data-chip]{color:var(--primary,#6366f1)!important}'
].join('\n');
if(document.getElementById('ba-chip-style-css'))document.getElementById('ba-chip-style-css').remove();
document.head.appendChild(css);

})();
