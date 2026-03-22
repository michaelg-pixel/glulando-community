/**
 * glulando — Bubble Chip Style v1.2
 * v1.2: FIX — In-Place-Styling statt replaceWith (alle Chips klickbar)
 *        FIX — Plus-Button z-index + visibility
 * 20260322-v003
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
        if(a.dataset.chip)return;
        makeChip(a,color,a.textContent.trim());
    });

    // 2) Inline <code>
    msgEl.querySelectorAll('code').forEach(function(c){
        if(c.parentElement.tagName==='PRE'||c.dataset.chip)return;
        makeChip(c,color,c.textContent.trim());
    });

    // 3) <li> — ALLE sammeln, dann in-place stylen (kein replaceWith!)
    var allLi=Array.from(msgEl.querySelectorAll('li'));
    allLi.forEach(function(li){
        if(li.dataset.chip)return;
        var text=li.textContent.trim();
        if(text.length<3||text.length>100)return;
        if(li.querySelector('ul,ol,pre,table,img'))return;
        makeChip(li,color,text);
        // UL/OL Bullets entfernen
        li.style.listStyle='none';
        var parent=li.parentElement;
        if(parent&&(parent.tagName==='UL'||parent.tagName==='OL')){
            parent.style.listStyle='none';
            parent.style.padding='0';
            parent.style.margin='0';
        }
    });

    // 4) <button> (nicht schon gechipt)
    msgEl.querySelectorAll('button:not([data-chip])').forEach(function(btn){
        makeChip(btn,color,btn.textContent.trim());
    });
}

/** In-Place: Element wird NICHT ersetzt, nur gestylt + klickbar */
function makeChip(el,color,text){
    el.dataset.chip='1';
    el.style.display='inline-block';
    el.style.padding='7px 16px';
    el.style.borderRadius='20px';
    el.style.border='1px solid '+color;
    el.style.background=hexToRgba(color,0.1);
    el.style.color=color;
    el.style.fontSize='13px';
    el.style.fontWeight='500';
    el.style.cursor='pointer';
    el.style.transition='all .2s';
    el.style.textDecoration='none';
    el.style.margin='4px 0';
    el.style.fontFamily='inherit';
    el.style.textAlign='left';
    el.style.width='fit-content';

    el.addEventListener('mouseenter',function(){
        el.style.background=hexToRgba(color,0.25);
        el.style.transform='translateY(-1px)';
    });
    el.addEventListener('mouseleave',function(){
        el.style.background=hexToRgba(color,0.1);
        el.style.transform='';
    });
    el.addEventListener('click',function(e){
        e.preventDefault();
        e.stopPropagation();
        if(text)BubbleAgent.send(text);
    });
}

function scanAll(){
    document.querySelectorAll('.ba-msg-ai:not([data-chips-enhanced]):not(.ba-typing)').forEach(enhanceChips);
}

// Observer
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
    if(shouldScan)setTimeout(scanAll,200);
});
obs.observe(document.body,{childList:true,subtree:true});

// Periodisch scannen fuer History-Messages
var _sc=0;
var _si=setInterval(function(){scanAll();if(++_sc>=10)clearInterval(_si)},1000);

// CSS: Plus-Button + Topbar fix
var css=document.createElement('style');
css.id='ba-chip-style-css';
css.textContent=[
    '.ba-topbar-home{z-index:20!important;pointer-events:auto!important}',
    '.ba-topbar-home>*{pointer-events:auto!important}',
    '#ba-quick-toggle{position:relative!important;z-index:21!important;display:flex!important}',
    'body:not(.dark) [data-chip]{color:var(--primary,#6366f1)!important}'
].join('\n');
if(document.getElementById('ba-chip-style-css'))document.getElementById('ba-chip-style-css').remove();
document.head.appendChild(css);

})();
