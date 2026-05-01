/**
 * admin-home-touch-fix.js v2.1
 * v2.1: PERFORMANCE — MutationObserver auf document.body durch route-aware
 *       Lookup mit auto-disconnect ersetzt. Spart auf Mobile dauerhaft CPU.
 * v2.0: touch-action:manipulation CSS + direkter sendMsg-Aufruf
 * v1.0: Delegierter touchend Handler
 */
(function(){

// ── CSS: touch-action:manipulation verhindert 300ms Delay auf Android ──
var css = document.createElement('style'); css.id = 'ah-touch-css';
css.textContent =
    '#ah-msgs .ah-action-chip,#ah-msgs .ah-act,#ah-msgs .ah-chip{' +
    'touch-action:manipulation;-webkit-tap-highlight-color:rgba(249,115,22,0.15);' +
    'min-height:40px;cursor:pointer;user-select:none}';
document.head.appendChild(css);

// ── Nachricht direkt abschicken ──
function sendMsg(text){
    if(!text || !text.trim()) return;
    var inp = document.getElementById('ah-input');
    if(inp) inp.value = text;
    var btn = document.getElementById('ah-send');
    if(btn){
        btn.dispatchEvent(new MouseEvent('click', {bubbles:true, cancelable:true}));
    }
}

var BTN_SEL = '.ah-action-chip,.ah-act[data-msg],.ah-chip[data-msg]';

function handleBtn(target){
    var btn = target && target.closest ? target.closest(BTN_SEL) : null;
    if(!btn) return false;

    if(btn.classList.contains('ah-action-chip')){
        var action = btn.dataset.action;
        var t = btn.dataset.target;
        if(!t) return true;
        if(action === 'navigate' && typeof Router !== 'undefined'){
            Router.navigate(t);
        } else {
            sendMsg(t);
        }
        return true;
    }

    var msg = btn.dataset.msg;
    if(msg){ sendMsg(msg); return true; }

    return false;
}

function attachDelegation(msgs){
    if(!msgs || msgs._ahTouchBound) return;
    msgs._ahTouchBound = true;

    var _touchMoved = false;
    var _touchStartX = 0, _touchStartY = 0;

    msgs.addEventListener('touchstart', function(e){
        _touchMoved = false;
        _touchStartX = e.touches[0].clientX;
        _touchStartY = e.touches[0].clientY;
    }, {passive:true});

    msgs.addEventListener('touchmove', function(e){
        var dx = Math.abs(e.touches[0].clientX - _touchStartX);
        var dy = Math.abs(e.touches[0].clientY - _touchStartY);
        if(dx > 8 || dy > 8) _touchMoved = true;
    }, {passive:true});

    msgs.addEventListener('touchend', function(e){
        if(location.pathname !== '/admin/home') return;
        if(_touchMoved) return;
        var handled = handleBtn(e.target);
        if(handled){
            e._ahHandled = true;
        }
    }, {passive:true});

    msgs.addEventListener('click', function(e){
        if(location.pathname !== '/admin/home') return;
        if(e._ahHandled) return;
        handleBtn(e.target);
    });
}

/* v2.1: Route-aware Bootstrap mit auto-disconnect */
var _bodyObs = null;
function tryAttach(){
    var msgs = document.getElementById('ah-msgs');
    if(msgs){
        attachDelegation(msgs);
        if(_bodyObs){ _bodyObs.disconnect(); _bodyObs = null; }
        return true;
    }
    return false;
}

function bootstrap(){
    if(location.pathname !== '/admin/home') return;
    if(tryAttach()) return;
    /* MO nur als Fallback bis #ah-msgs erscheint, dann disconnect */
    if(_bodyObs) return;
    _bodyObs = new MutationObserver(function(){
        if(location.pathname !== '/admin/home'){
            _bodyObs.disconnect(); _bodyObs = null; return;
        }
        tryAttach();
    });
    _bodyObs.observe(document.body, {childList:true, subtree:true});
    /* Hard timeout: nach 10s aufgeben */
    setTimeout(function(){
        if(_bodyObs){ _bodyObs.disconnect(); _bodyObs = null; }
    }, 10000);
}

/* Re-bootstrap bei Route-Wechsel */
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

setTimeout(bootstrap, 300);

})();
