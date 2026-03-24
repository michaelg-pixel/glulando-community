/**
 * admin-home-scroll-fix.js v3.0
 * v3.0: FIX Scroll komplett — 3 Ursachen behoben:
 *   1. page-content Höhe: flex:1 + min-height:0 statt hardcoded 56px
 *   2. #ah-wrap + #ah-msgs: min-height:0 für korrektes Flex-Shrinking
 *   3. Wheel-Event: kein preventDefault wenn Content vollständig sichtbar
 * v2.0: Wheel-Event-Isolation, overscroll-behavior
 */
(function(){

var s = document.createElement('style'); s.id = 'ah-scroll-fix-css';
s.textContent = [

/* ── Fix 0: page-content Höhe korrekt berechnen ── */
'body.ah-active .page-content{height:auto!important;flex:1!important;min-height:0!important;overflow:hidden!important;display:flex!important;flex-direction:column!important;padding:0!important;margin:0!important}',

/* ── Fix 1: Flex-Items min-height:0 für Scroll ── */
'#ah-wrap{min-height:0!important}',
'#ah-msgs{min-height:0!important;overflow-x:hidden!important;overflow-y:auto!important;-webkit-overflow-scrolling:touch;overscroll-behavior-y:contain}',

/* ── Fix 2: Bubble-Content darf Container nicht sprengen ── */
'.ah-bub{overflow-wrap:break-word;word-break:break-word;overflow-x:hidden;min-width:0}',
'.ah-bub *{max-width:100%;box-sizing:border-box}',
'.ah-bub table{display:block;overflow-x:auto;-webkit-overflow-scrolling:touch;max-width:100%;font-size:12px}',
'.ah-bub pre,.ah-bub code{white-space:pre-wrap;word-break:break-all;max-width:100%}',
'.ah-bub pre{overflow-x:auto;padding:8px 10px;border-radius:8px;font-size:12px;line-height:1.5}',
'.dark .ah-bub pre{background:rgba(0,0,0,0.3)}',
'body:not(.dark) .ah-bub pre{background:#f1f5f9}',
'.ah-bub img{max-width:100%;height:auto;border-radius:6px}',
'.ah-bub a{word-break:break-all}',

/* ── Fix 3: Muell-Button Dark Mode ── */
'.dark #ahh-del-btn{color:#f87171;filter:none}',
'body:not(.dark) #ahh-del-btn{color:#64748b}',
'#ahh-del-btn:hover{opacity:1!important}',
'.dark #ahh-del-btn:hover{color:#ef4444}',
'body:not(.dark) #ahh-del-btn:hover{color:#dc2626}'

].join('\n');

if(document.getElementById('ah-scroll-fix-css')) document.getElementById('ah-scroll-fix-css').remove();
document.head.appendChild(s);

/* ── page-content inline-style Fix ── */
function fixPageContentHeight(){
    var pc = document.getElementById('page-content');
    if(!pc || location.pathname !== '/admin/home') return;
    /* Entferne die hardcoded height, CSS-Klasse übernimmt */
    pc.style.height = '';
}

/* ── Wheel-Event-Fix: Maus-Scroll in #ah-msgs isolieren ── */
function bindWheelFix(msgs){
    if(msgs._wheelFix) return;
    msgs._wheelFix = true;

    msgs.addEventListener('wheel', function(e){
        /* Wenn Content vollständig sichtbar: NICHT blockieren */
        var hasOverflow = msgs.scrollHeight > msgs.clientHeight + 2;
        if(!hasOverflow) return;

        var atTop = msgs.scrollTop <= 0;
        var atBot = msgs.scrollTop + msgs.clientHeight >= msgs.scrollHeight - 2;

        if((atTop && e.deltaY < 0) || (atBot && e.deltaY > 0)){
            e.preventDefault();
        }
    }, {passive: false});
}

/* ── Auto-Scroll nach DOM-Aenderungen ── */
function patchMsgsContainer(){
    var msgs = document.getElementById('ah-msgs');
    if(!msgs || msgs._scrollPatched) return;
    msgs._scrollPatched = true;

    var obs = new MutationObserver(function(){
        requestAnimationFrame(function(){
            msgs.scrollTop = msgs.scrollHeight;
        });
    });
    obs.observe(msgs, {childList:true, subtree:true});

    bindWheelFix(msgs);
}

/* ── Init ── */
function init(){
    if(location.pathname !== '/admin/home') return;
    fixPageContentHeight();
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
