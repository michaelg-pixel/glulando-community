/**
 * bubble-chat-persist.js v2.0
 * Speichert Bubble-Home Chat-Verlauf beim Wegnavigieren,
 * stellt ihn wieder her beim Zurueckkehren.
 *
 * v2.0: Router.navigate patchen statt checkRoute (Timing-Fix)
 *       Content wird gesichert BEVOR innerHTML zerstoert wird
 *
 * Ladereihenfolge: NACH bubble-nav-fix.js, VOR member-agent-bubble-widgets
 */
(function(){
if(typeof BubbleAgent==='undefined'||typeof Router==='undefined')return;

var _savedHTML = '';
var _wasCompact = false;

// ── Save: Chat-Inhalt zwischenspeichern ──
function saveHomeChat(){
    var el = document.getElementById('ba-home-messages');
    if(!el) return;
    var msgs = el.querySelectorAll('.ba-msg');
    if(!msgs.length) return;
    // Typing-Indicator nicht mitspeichern
    var typing = el.querySelector('.ba-typing');
    if(typing) typing.remove();
    _savedHTML = el.innerHTML;
    var top = document.querySelector('.ba-home-top');
    _wasCompact = !!(top && top.classList.contains('ba-top-compact'));
}

// ── Restore: Chat-Inhalt wiederherstellen ──
function restoreHomeChat(){
    if(!_savedHTML) return;
    var el = document.getElementById('ba-home-messages');
    if(!el) return;
    el.innerHTML = _savedHTML;
    if(_wasCompact){
        var top = document.querySelector('.ba-home-top');
        if(top) top.classList.add('ba-top-compact');
    }
    setTimeout(function(){
        BubbleAgent._scrollToBottom(el);
    }, 80);
    rebindChoices(el);
}

// ── Choice-Buttons reaktivieren ──
function rebindChoices(container){
    container.querySelectorAll('.ba-choice-btn').forEach(function(btn){
        var cl = btn.cloneNode(true);
        btn.parentNode.replaceChild(cl, btn);
        cl.addEventListener('click', function(){
            var a = cl.dataset.action;
            var w = cl.closest('.ba-msg')?.querySelector('.ba-choice-btns');
            if(w) w.innerHTML = '<span style="opacity:.5;font-size:12px">'
                + (a==='ki'?'&#9889; KI':'&#9998; Manuell') + '</span>';
            var txt = (cl.closest('.ba-msg')?.textContent||'').toLowerCase();
            for(var k in BubbleAgent.CHOICES){
                var ch = BubbleAgent.CHOICES[k];
                if(txt.indexOf(ch.label.toLowerCase()) !== -1){
                    var intent = a==='ki' ? ch.ki : ch.manual;
                    if(intent.type==='wizard'){
                        BubbleAgent.setState('acting');
                        setTimeout(function(){
                            if(window[intent.fn]) window[intent.fn].open();
                            BubbleAgent.setState('idle');
                        },300);
                    } else {
                        BubbleAgent.setState('acting');
                        setTimeout(function(){ Router.navigate(intent.to); },400);
                    }
                    return;
                }
            }
        });
    });
}

// ══════════════════════════════════════════
// KERN-PATCH: Router.navigate — Chat sichern VOR Navigation
// ══════════════════════════════════════════
var _origNavigate = Router.navigate.bind(Router);
Router.navigate = async function(path, replace){
    // Wenn wir auf Bubble-Home sind → Chat sichern
    if(BubbleAgent.mode === 'home' && BubbleAgent.isHomePage()){
        saveHomeChat();
    }
    return _origNavigate(path, replace);
};

// ══════════════════════════════════════════
// KERN-PATCH: renderHome — Chat wiederherstellen NACH Render
// ══════════════════════════════════════════
var _origRenderHome = BubbleAgent.renderHome.bind(BubbleAgent);
BubbleAgent.renderHome = function(){
    _origRenderHome();
    // Nach komplettem Render (inkl. aller Patches): wiederherstellen
    setTimeout(restoreHomeChat, 20);
};

// ══════════════════════════════════════════
// Bei Logout: Cache leeren
// ══════════════════════════════════════════
var _origDestroy = BubbleAgent.destroy.bind(BubbleAgent);
BubbleAgent.destroy = function(){
    _savedHTML = '';
    _wasCompact = false;
    _origDestroy();
};

})();
