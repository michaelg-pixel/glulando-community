/**
 * admin-home-touch-fix.js v1.0
 * Delegierter Touch/Click-Handler fuer alle Buttons in #ah-msgs.
 * Behebt: Buttons nach Scroll-up auf Mobile (Android) reagieren nicht.
 *
 * Problem: Direct-Listener + stopPropagation + Android scroll-tap = kein Event.
 * Loesung: Ein einziger delegierter touchend+click Handler auf #ah-msgs Container.
 * Laedt NACH admin-home-fix-patch.js
 */
(function(){

// Alle Button-Selektoren die in #ah-msgs vorkommen koennen
var BTN_SEL = '.ah-action-chip,.ah-act[data-msg],.ah-chip[data-msg],.ah-act[data-a]';

function handleBtn(target){
    var btn = target.closest ? target.closest(BTN_SEL) : null;
    if(!btn) return false;

    // .ah-action-chip (##ACTIONS## chips)
    if(btn.classList.contains('ah-action-chip')){
        var action = btn.dataset.action;
        var t = btn.dataset.target;
        if(action === 'navigate' && t && typeof Router !== 'undefined'){
            Router.navigate(t);
        } else if(t){
            var inp = document.getElementById('ah-input');
            if(inp){ inp.value = t; document.getElementById('ah-send')?.click(); }
        }
        return true;
    }

    // .ah-act[data-msg] und .ah-chip[data-msg]
    var msg = btn.dataset.msg;
    if(msg){
        var inp = document.getElementById('ah-input');
        if(inp){ inp.value = msg; document.getElementById('ah-send')?.click(); }
        return true;
    }

    // .ah-act[data-a] (KI/Manuell Choice)
    var a = btn.dataset.a;
    if(a && typeof BubbleAgent !== 'undefined'){
        // Wird von admin-home.js selbst behandelt — nicht doppelt feuern
        return false;
    }

    return false;
}

// Delegierter Handler auf dem msgs-Container
function attachDelegation(msgs){
    if(!msgs || msgs._ahTouchBound) return;
    msgs._ahTouchBound = true;

    // touchend: verhindert das "first-tap-does-nothing" Problem auf Android
    msgs.addEventListener('touchend', function(e){
        if(location.pathname !== '/admin/home') return;
        var handled = handleBtn(e.target);
        if(handled){
            e.preventDefault();
            e.stopPropagation();
        }
    }, {passive: false});

    // click als Fallback fuer Desktop / iOS
    msgs.addEventListener('click', function(e){
        if(location.pathname !== '/admin/home') return;
        // Nur feuern wenn kein touchend bereits gefeuert hat
        if(e._ahHandled) return;
        handleBtn(e.target);
    });
}

// Observer: sobald #ah-msgs im DOM erscheint, Delegation anhaengen
var _obs = new MutationObserver(function(){
    if(location.pathname !== '/admin/home') return;
    var msgs = document.getElementById('ah-msgs');
    if(msgs) attachDelegation(msgs);
});
_obs.observe(document.body, {childList:true, subtree:true});

// Fallback
setTimeout(function(){
    var msgs = document.getElementById('ah-msgs');
    if(msgs) attachDelegation(msgs);
}, 500);

console.log('[HomeTouchFix] v1.0 — delegierter Touch/Click Handler aktiv');
})();
