/**
 * admin-home-scroll-fix.js v1.0
 * Fix 1: Scroll bricht bei eingefügtem KI-Content (Tabellen, Code, lange URLs)
 * Fix 2: Mülleimer-Button (#ahh-del-btn) im Dark Mode unsichtbar
 */
(function(){

var s = document.createElement('style'); s.id = 'ah-scroll-fix-css';
s.textContent = [

/* ── Fix 1: Bubble-Content darf Container nicht horizontal sprengen ── */
'.ah-bub{overflow-wrap:break-word;word-break:break-word;overflow-x:hidden;min-width:0}',
'.ah-bub *{max-width:100%;box-sizing:border-box}',

/* Tabellen innerhalb von Bubbles horizontal scrollbar */
'.ah-bub table{display:block;overflow-x:auto;-webkit-overflow-scrolling:touch;max-width:100%;font-size:12px}',
'.ah-bub pre,.ah-bub code{white-space:pre-wrap;word-break:break-all;max-width:100%}',

/* Pre-Blöcke (Code) begrenzen */
'.ah-bub pre{overflow-x:auto;padding:8px 10px;border-radius:8px;font-size:12px;line-height:1.5}',
'.dark .ah-bub pre{background:rgba(0,0,0,0.3)}',
'body:not(.dark) .ah-bub pre{background:#f1f5f9}',

/* Bilder in Bubbles */
'.ah-bub img{max-width:100%;height:auto;border-radius:6px}',

/* Links umbrechen */
'.ah-bub a{word-break:break-all}',

/* ── Fix 2: Mülleimer-Button Dark Mode ── */
'.dark #ahh-del-btn{color:#f87171;filter:none}',
'body:not(.dark) #ahh-del-btn{color:#64748b}',
'#ahh-del-btn:hover{opacity:1!important}',
'.dark #ahh-del-btn:hover{color:#ef4444}',
'body:not(.dark) #ahh-del-btn:hover{color:#dc2626}',

/* ── Scroll-Container fix: kein horizontaler Overflow ── */
'#ah-msgs{overflow-x:hidden}'

].join('\n');

if(document.getElementById('ah-scroll-fix-css')) document.getElementById('ah-scroll-fix-css').remove();
document.head.appendChild(s);

/* ── JS Fix: innerHTML += zerstört Scroll-Position → appendChild stattdessen ── */
var _origScroll = null;

function patchMsgsContainer(){
    var msgs = document.getElementById('ah-msgs');
    if(!msgs || msgs._scrollPatched) return;
    msgs._scrollPatched = true;

    /* Sicherstellen, dass nach jeder DOM-Änderung nach unten gescrollt wird */
    var obs = new MutationObserver(function(){
        requestAnimationFrame(function(){
            msgs.scrollTop = msgs.scrollHeight;
        });
    });
    obs.observe(msgs, {childList:true, subtree:true});
}

/* ── Init ── */
function init(){
    if(location.pathname !== '/admin/home') return;
    setTimeout(patchMsgsContainer, 400);
}

var _lp = '';
setInterval(function(){
    var p = location.pathname;
    if(p === _lp) return; _lp = p;
    if(p === '/admin/home') init();
}, 300);

init();
})();
