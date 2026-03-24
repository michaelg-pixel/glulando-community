/**
 * admin-home-scroll-fix.js v4.0
 * v4.0: DOM-Patch statt CSS — setzt min-height:0 direkt per JS
 *       weil inline !important styles CSS-Selektoren überschreiben
 */
(function(){

/* ── CSS: nur Content-Overflow ── */
var s = document.createElement('style'); s.id = 'ah-scroll-fix-css';
s.textContent = [
'.ah-bub{overflow-wrap:break-word;word-break:break-word;overflow-x:hidden;min-width:0}',
'.ah-bub *{max-width:100%;box-sizing:border-box}',
'.ah-bub table{display:block;overflow-x:auto;-webkit-overflow-scrolling:touch;max-width:100%;font-size:12px}',
'.ah-bub pre,.ah-bub code{white-space:pre-wrap;word-break:break-all;max-width:100%}',
'.ah-bub pre{overflow-x:auto;padding:8px 10px;border-radius:8px;font-size:12px;line-height:1.5}',
'.dark .ah-bub pre{background:rgba(0,0,0,0.3)}',
'body:not(.dark) .ah-bub pre{background:#f1f5f9}',
'.ah-bub img{max-width:100%;height:auto;border-radius:6px}',
'.ah-bub a{word-break:break-all}',
'.dark #ahh-del-btn{color:#f87171;filter:none}',
'body:not(.dark) #ahh-del-btn{color:#64748b}',
'#ahh-del-btn:hover{opacity:1!important}',
'.dark #ahh-del-btn:hover{color:#ef4444}',
'body:not(.dark) #ahh-del-btn:hover{color:#dc2626}'
].join('\n');
if(document.getElementById('ah-scroll-fix-css')) document.getElementById('ah-scroll-fix-css').remove();
document.head.appendChild(s);

/* ── Kern-Fix: min-height:0 per JS auf Flex-Chain ── */
function fixLayout(){
    if(location.pathname !== '/admin/home') return;
    var wrap = document.getElementById('ah-wrap');
    var msgs = document.getElementById('ah-msgs');
    if(!wrap || !msgs) return;

    /* wrap muss min-height:0 haben damit flex:1 + overflow korrekt funktioniert */
    wrap.style.minHeight = '0';

    /* msgs muss min-height:0, overflow-y:auto */
    msgs.style.minHeight = '0';
    msgs.style.overflowY = 'auto';
    msgs.style.overflowX = 'hidden';
    msgs.style.webkitOverflowScrolling = 'touch';
}

/* ── Wheel-Event: nur blockieren wenn Overflow existiert ── */
function bindWheelFix(msgs){
    if(msgs._wheelFix) return;
    msgs._wheelFix = true;
    msgs.addEventListener('wheel', function(e){
        if(msgs.scrollHeight <= msgs.clientHeight + 2) return;
        var atTop = msgs.scrollTop <= 0;
        var atBot = msgs.scrollTop + msgs.clientHeight >= msgs.scrollHeight - 2;
        if((atTop && e.deltaY < 0) || (atBot && e.deltaY > 0)){
            e.preventDefault();
        }
    }, {passive: false});
}

/* ── Auto-Scroll bei neuen Nachrichten ── */
function patchMsgsContainer(){
    var msgs = document.getElementById('ah-msgs');
    if(!msgs || msgs._scrollPatched) return;
    msgs._scrollPatched = true;
    var obs = new MutationObserver(function(){
        requestAnimationFrame(function(){ msgs.scrollTop = msgs.scrollHeight; });
    });
    obs.observe(msgs, {childList:true, subtree:true});
    bindWheelFix(msgs);
}

function init(){
    if(location.pathname !== '/admin/home') return;
    fixLayout();
    setTimeout(function(){ fixLayout(); patchMsgsContainer(); }, 400);
    setTimeout(fixLayout, 800);
}

var _lp = '';
setInterval(function(){
    var p = location.pathname;
    if(p === _lp) return; _lp = p;
    if(p === '/admin/home') init();
}, 300);

init();
})();
