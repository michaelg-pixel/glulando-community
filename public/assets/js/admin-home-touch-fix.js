/**
 * admin-home-touch-fix.js v2.0
 * v2.0: touch-action:manipulation CSS + direkter sendMsg-Aufruf statt ah-send.click()
 *       e.preventDefault() auf touchend blockierte den synthetischen Click auf #ah-send.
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

// ── Nachricht direkt abschicken (kein .click() auf #ah-send nötig) ──
function sendMsg(text){
    if(!text || !text.trim()) return;
    var inp = document.getElementById('ah-input');
    if(inp) inp.value = text;
    // Direkt das keydown-Enter simulieren ist unzuverlässig.
    // Stattdessen: ah-send nativ triggern mit MouseEvent (funktioniert auch ohne Touch)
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
        if(_touchMoved) return; // War ein Scroll — nicht als Tap behandeln
        var handled = handleBtn(e.target);
        if(handled){
            // Kein preventDefault — lässt den Browser-Click durch
            // aber verhindert Doppel-Auslösung via click-Handler unten
            e._ahHandled = true;
        }
    }, {passive:true});

    msgs.addEventListener('click', function(e){
        if(location.pathname !== '/admin/home') return;
        if(e._ahHandled) return;
        handleBtn(e.target);
    });
}

var _obs = new MutationObserver(function(){
    if(location.pathname !== '/admin/home') return;
    var msgs = document.getElementById('ah-msgs');
    if(msgs) attachDelegation(msgs);
});
_obs.observe(document.body, {childList:true, subtree:true});

setTimeout(function(){
    var msgs = document.getElementById('ah-msgs');
    if(msgs) attachDelegation(msgs);
}, 300);

console.log('[HomeTouchFix] v2.0');
})();
