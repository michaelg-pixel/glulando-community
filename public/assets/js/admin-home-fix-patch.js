/**
 * glulando — Admin Home Fix Patch v8.2
 * v8.2: PERFORMANCE — body-MO subtree:true ersetzt durch lokalen MO auf
 *       #ah-msgs (subtree:true, scoped). rebind-Logik bleibt unveraendert.
 *       Spart auf Mobile DOM-Mutations-Spam aus dem Sidebar/Layout-Bereich.
 * v8.1: (zurueckgerollt — Doc-Delegation kollidierte mit admin-home Listenern)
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

/* ═══ 1. Unified Click-Handler fuer ah-action-chip (Document-Delegation, harmlos da admin-home keinen eigenen .ah-action-chip Listener hat) ═══ */
document.addEventListener('click', function(e){
    var chip = e.target.closest('.ah-action-chip');
    if(!chip) return;
    e.stopPropagation();
    var action = chip.dataset.action, target = chip.dataset.target;
    if(action === 'navigate' && target && typeof Router !== 'undefined') Router.navigate(target);
    else if(target){
        var inp = document.getElementById('ah-input');
        if(inp){ inp.value = target; document.getElementById('ah-send')?.click(); }
    }
});

/* ═══ 2. Rebind .ah-act/.ah-chip Buttons mit data-msg ═══ */
function rebind(){
    if(location.pathname !== '/admin/home') return;
    document.querySelectorAll('.ah-act[data-msg],.ah-chip[data-msg]').forEach(function(btn){
        if(btn._ahB) return; btn._ahB = true;
        btn.addEventListener('click', function(){
            var msg = btn.dataset.msg; if(!msg) return;
            var inp = document.getElementById('ah-input');
            if(inp){ inp.value = msg; document.getElementById('ah-send')?.click(); }
        });
    });
}

/* v8.2: Lokaler MO auf #ah-msgs statt document.body — zusaetzlich Bootstrap auf andere Container falls Buttons ausserhalb msgs sind */
var _msgsObs = null;
function attachMsgsObs(){
    var msgs = document.getElementById('ah-msgs');
    if(!msgs || _msgsObs) return false;
    _msgsObs = new MutationObserver(function(){
        if(location.pathname !== '/admin/home'){
            _msgsObs.disconnect(); _msgsObs = null; return;
        }
        rebind();
    });
    _msgsObs.observe(msgs, {childList:true, subtree:true});
    return true;
}

function bootstrap(){
    if(location.pathname !== '/admin/home'){
        if(_msgsObs){ _msgsObs.disconnect(); _msgsObs = null; }
        return;
    }
    rebind();
    if(attachMsgsObs()) return;
    /* Retry max 5x bis #ah-msgs existiert */
    var tries = 0;
    var iv = setInterval(function(){
        tries++;
        rebind();
        if(tries > 5 || attachMsgsObs()) clearInterval(iv);
    }, 400);
}

window.addEventListener('popstate', function(){ setTimeout(bootstrap, 100); });
if(typeof Router !== 'undefined' && Router.navigate){
    var _origNav = Router.navigate.bind(Router);
    Router.navigate = function(p, r){
        var res = _origNav(p, r);
        if(res && typeof res.then === 'function') res.then(function(){ setTimeout(bootstrap, 50); });
        else setTimeout(bootstrap, 100);
        return res;
    };
}

setTimeout(bootstrap, 400);

})();
