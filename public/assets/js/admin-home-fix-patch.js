/**
 * glulando — Admin Home Fix Patch v8.1
 * v8.1: PERFORMANCE — body-MO subtree:true ersetzt durch Event-Delegation
 *       (Click bubbles bis document, ein einziger Listener) + lokaler MO
 *       auf #ah-msgs nur fuer Rebind nicht-delegierbarer .ah-act/.ah-chip.
 *       Spart auf Mobile dauerhaft CPU.
 * v8.0: Legacy ##ACTIONS## Parsing entfernt
 * v7.0: Voice + setInterval(100ms) entfernt
 */
(function(){

/* ═══ 0. CSS ═══ */
var css = document.createElement('style'); css.id = 'ah-fix-css';
css.textContent = [
'body.ah-active #ba-back-btn{display:none!important;visibility:hidden!important;pointer-events:none!important;width:0!important;height:0!important;overflow:hidden!important;position:absolute!important;left:-9999px!important}',
'body.ah-active #ah-back-btn{display:none!important;visibility:hidden!important;pointer-events:none!important;width:0!important;height:0!important;overflow:hidden!important;position:absolute!important;left:-9999px!important}',
'@keyframes ahPulse{0%,100%{box-shadow:0 0 0 0 rgba(168,85,247,0.4)}50%{box-shadow:0 0 10px 4px rgba(168,85,247,0.18)}}',
'@keyframes ahDotWave{0%{transform:scale(1)}50%{transform:scale(1.1)}100%{transform:scale(1)}}',
'.ah-dot{animation:ahPulse 2.5s ease-in-out infinite,ahDotWave 3s ease-in-out infinite}',
'.ah-action-chips,.ba-action-chips{display:flex;flex-wrap:wrap;gap:6px;margin-top:10px}',
'.ah-action-chip,.ba-action-chip{padding:7px 16px;border-radius:20px;font-size:12px;font-weight:600;cursor:pointer;border:1px solid;transition:all .15s;line-height:1.3;touch-action:manipulation}',
'.dark .ah-action-chip,.dark .ba-action-chip{background:rgba(255,255,255,0.06);border-color:#6366f1;color:#a5b4fc}',
'.dark .ah-action-chip:hover,.dark .ba-action-chip:hover{background:rgba(255,255,255,0.12);transform:translateY(-1px)}',
'body:not(.dark) .ah-action-chip,body:not(.dark) .ba-action-chip{background:rgba(0,0,0,0.02);border-color:#6366f1;color:#4f46e5}',
'body:not(.dark) .ah-action-chip:hover,body:not(.dark) .ba-action-chip:hover{background:rgba(0,0,0,0.06)}',
'@media(max-width:640px){.ah-action-chip,.ba-action-chip{padding:6px 12px;font-size:11px}}'
].join('\n');
if(document.getElementById('ah-fix-css')) document.getElementById('ah-fix-css').remove();
document.head.appendChild(css);

/* ═══ 1. Unified Click-Handler fuer ah-action-chip (Event-Delegation) ═══ */
document.addEventListener('click', function(e){
    if(location.pathname !== '/admin/home') return;
    var chip = e.target.closest('.ah-action-chip');
    if(!chip) return;
    /* Wenn touch-fix bereits behandelt hat, skippen */
    if(e._ahHandled) return;
    e.stopPropagation();
    var action = chip.dataset.action, target = chip.dataset.target;
    if(action === 'navigate' && target && typeof Router !== 'undefined') Router.navigate(target);
    else if(target){
        var inp = document.getElementById('ah-input');
        if(inp){ inp.value = target; document.getElementById('ah-send')?.click(); }
    }
});

/* ═══ 2. Click-Delegation fuer .ah-act/.ah-chip mit data-msg ═══
   Statt rebind() fuer jeden Button: ein Document-Listener, der bei Click
   prueft. Spart das gesamte body-MO + per-Button-Listener Setup.
*/
document.addEventListener('click', function(e){
    if(location.pathname !== '/admin/home') return;
    if(e._ahHandled) return;
    var btn = e.target.closest('.ah-act[data-msg],.ah-chip[data-msg]');
    if(!btn) return;
    /* Skip wenn admin-home selbst schon einen Listener hat (durch _ahB Marker) */
    if(btn._ahB) return;
    var msg = btn.dataset.msg; if(!msg) return;
    var inp = document.getElementById('ah-input');
    if(inp){ inp.value = msg; document.getElementById('ah-send')?.click(); }
}, true); /* capture phase: vor admin-home eigenen Listenern */

})();
