/**
 * glulando — Admin Home Mobile v2.8
 * v2.8: FIX — Swipe-Drawer komplett entfernt.
 *       Problem: Beim vertikalen Scrollen im Chat-Fenster genuegte eine kleine
 *       horizontale Abweichung (Threshold nur 80px) um den Drawer zu oeffnen.
 *       Inhalt war ohnehin veraltet (Stats alle "0", "Noch keine Shortcuts").
 *       => addSwipe() und buildDrawer() sind no-ops, alte Drawer werden bei
 *       jedem init() entfernt.
 * v2.7: Aggressiver Hamburger-Cleanup
 * v2.6: Hamburger-Button entfernt aus Header
 * v2.5: Chat-Schrift groesser
 */
(function(){
if(window.innerWidth > 768) return;

var CSS = [
'@media(max-width:768px){',

/* Header */
'#ah-bar{display:flex;align-items:center;gap:10px;padding:12px 14px}',
'#ah-title{display:none}#ah-status{display:none}',
'.ahm-av{width:36px;height:36px;border-radius:50%;border:2px solid #f97316;background:rgba(255,255,255,0.08);color:#fff;display:flex;align-items:center;justify-content:center;font-size:14px;font-weight:600;flex-shrink:0}',
'.ahm-name{flex:1;font-size:16px;font-weight:600;color:#fff;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}',
'body:not(.dark) .ahm-name{color:#1e293b}',
'.ahm-badge{padding:4px 8px;border-radius:10px;font-size:12px;font-weight:600;flex-shrink:0}',
'.ahm-cr{background:rgba(249,115,22,0.12);color:#f97316;border:1px solid rgba(249,115,22,0.25)}',
'.ahm-me{background:rgba(168,85,247,0.12);color:#a78bfa;border:1px solid rgba(168,85,247,0.25)}',
'body:not(.dark) .ahm-cr{background:rgba(30,64,175,0.08);color:#1E40AF;border-color:rgba(30,64,175,0.2)}',
'body:not(.dark) .ahm-me{background:rgba(99,102,241,0.08);color:#4f46e5;border-color:rgba(99,102,241,0.2)}',
/* v2.7: Alle moeglichen Hamburger-Klassen versteckt */
'.ahm-hb{display:none!important}',
'#ah-bar #ba-quick-toggle{display:none!important}',
'#ah-bar .ba-topbar-btn{display:none!important}',
'#ah-bar .menu-toggle{display:none!important}',
'#ah-bar #menu-toggle{display:none!important}',

/* v2.8: Drawer + Overlay komplett deaktiviert */
'.ahm-ov{display:none!important}',
'.ahm-dr{display:none!important}',
'.ahm-hint{display:none!important}',

/* Chat */
'#ah-msgs{padding:14px 14px}',
'.ah-bub{max-width:88%;font-size:17px;line-height:1.6;padding:14px 18px;border-radius:16px}',
'.ah-dot{width:34px;height:34px;font-size:18px}',
'.ah-msg{gap:10px;margin-bottom:14px}',
'.ah-actions{gap:8px}',
'.ah-act{padding:11px 18px;font-size:16px;border-radius:10px;min-height:44px;display:flex;align-items:center;justify-content:center}',

/* Bottom */
'#ah-bottom{flex-wrap:wrap;padding:0 0 8px;gap:0}',
'#ah-chips{order:1;width:100%;max-width:100%;overflow-x:auto;gap:6px;padding:8px 12px;-webkit-overflow-scrolling:touch}',
'.ah-chip{padding:8px 14px;font-size:14px;border-radius:18px;min-height:38px;display:flex;align-items:center}',
'.ahm-irow{order:2;display:flex;align-items:center;gap:10px;padding:6px 12px;width:100%}',
'#ah-wave{width:42px;height:42px}',
'#ah-input{flex:1;min-width:0;padding:12px 16px;font-size:16px;border-radius:22px}',
'#ah-send{width:40px;height:40px;font-size:17px;border-radius:50%}',

'}',

/* Small phones */
'@media(max-width:400px){',
'.ah-bub{max-width:92%;font-size:15px;padding:12px 14px}',
'.ah-act{font-size:14px;padding:10px 14px}',
'.ah-actions{flex-direction:column}.ah-act{width:100%;text-align:center}',
'#ah-wave{width:38px;height:38px}',
'#ah-input{font-size:16px}',
'.ah-chip{font-size:13px;padding:6px 12px}',
'}'
].join('\n');

function inject(){
    if(document.getElementById('ahm-css')) return;
    var s=document.createElement('style');s.id='ahm-css';s.textContent=CSS;document.head.appendChild(s);
}

/**
 * v2.7: Aggressiver Cleanup — entfernt ALLE Elemente aus #ah-bar
 * die nicht zu den bekannten gehoeren (Avatar, Name, Badges, Analyse-Toggle, Delete-Btn)
 */
var ALLOWED_SELECTORS = [
    '.ahm-av', '.ahm-name', '.ahm-badge',
    '#ah-analyse-toggle', '.ah-at-btn',
    '#ahh-del-btn',
    '.ask-cdot',
    '#ah-title', '#ah-status'
];

function cleanBarElements(){
    var bar = document.getElementById('ah-bar');
    if(!bar) return;
    var children = Array.from(bar.children);
    children.forEach(function(child){
        var dominated = ALLOWED_SELECTORS.some(function(sel){
            return child.matches && child.matches(sel);
        });
        if(!dominated){
            /* Debug: welches Element wird entfernt */
            console.log('[ahm-clean] removing from #ah-bar:', child.tagName, child.className, child.id, child.textContent?.substring(0,20));
            child.remove();
        }
    });
}

function buildHeader(){
    var bar=document.getElementById('ah-bar');
    if(!bar||bar.dataset.mPatched) return;
    bar.dataset.mPatched='1';
    var u=State.user||{};
    var init=(u.first_name||'?')[0].toUpperCase();
    var name='Hallo, '+(u.first_name||u.name||'')+'!';
    var cr=u.credits||State.webapp?.credits||'0';
    if(cr>=1000) cr=Math.round(cr/100)/10+'K';
    var me=State.webapp?.member_count||'0';

    bar.innerHTML='<div class="ahm-av">'+H.esc(init)+'</div>'+
        '<div class="ahm-name">'+H.esc(name)+'</div>'+
        '<div class="ahm-badge ahm-cr">'+H.esc(String(cr))+'</div>'+
        '<div class="ahm-badge ahm-me">'+H.esc(String(me))+'</div>';
}

/* v2.8: Alte Drawer-Reste entfernen (von frueheren Builds im DOM) */
function removeStaleDrawer(){
    document.querySelector('.ahm-dr')?.remove();
    document.querySelector('.ahm-ov')?.remove();
    document.querySelector('.ahm-hint')?.remove();
}

function wrapBottomInputs(){
    var bottom=document.getElementById('ah-bottom');
    if(!bottom||bottom.dataset.mPatched) return;
    bottom.dataset.mPatched='1';
    var wave=document.getElementById('ah-wave');
    var inp=document.getElementById('ah-input');
    var send=document.getElementById('ah-send');
    if(!wave||!inp||!send) return;
    var row=document.createElement('div');row.className='ahm-irow';
    row.appendChild(wave);row.appendChild(inp);row.appendChild(send);
    bottom.appendChild(row);
}

function init(){
    if(location.pathname!=='/admin/home') return;
    inject();
    setTimeout(function(){
        buildHeader();
        removeStaleDrawer();   /* v2.8 */
        wrapBottomInputs();
        cleanBarElements();
    },200);
}

/* v2.7: Kontinuierlicher Cleanup alle 600ms */
setInterval(function(){
    if(location.pathname!=='/admin/home') return;
    cleanBarElements();
},600);

var _lastP='';
setInterval(function(){
    var p=location.pathname;
    if(p===_lastP) return;
    _lastP=p;
    if(p==='/admin/home') init();
    else{ removeStaleDrawer(); }
},300);
init();

})();
