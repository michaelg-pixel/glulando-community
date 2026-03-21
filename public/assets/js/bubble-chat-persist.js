/**
 * bubble-chat-persist.js v3.0
 * Speichert Bubble-Home Chat beim Wegnavigieren,
 * stellt ihn zuverlaessig wieder her via MutationObserver.
 *
 * v3: MutationObserver statt renderHome-Patch (zuverlaessig trotz Patch-Kette)
 */
(function(){
if(typeof BubbleAgent==='undefined'||typeof Router==='undefined')return;

var _cache = { html:'', compact:false };
var _observer = null;

// ── Save ──
function save(){
    var el = document.getElementById('ba-home-messages');
    if(!el||!el.querySelector('.ba-msg')) return;
    el.querySelector('.ba-typing')?.remove();
    _cache.html = el.innerHTML;
    var top = document.querySelector('.ba-home-top');
    _cache.compact = !!(top && top.classList.contains('ba-top-compact'));
}

// ── Restore ──
function restore(){
    if(!_cache.html) return;
    var el = document.getElementById('ba-home-messages');
    if(!el) return;
    // Nur wiederherstellen wenn Container leer ist (frisch gerendert)
    if(el.querySelector('.ba-msg')) return;
    el.innerHTML = _cache.html;
    if(_cache.compact){
        var top = document.querySelector('.ba-home-top');
        if(top) top.classList.add('ba-top-compact');
    }
    BubbleAgent._scrollToBottom(el);
    // Choice-Buttons reaktivieren
    el.querySelectorAll('.ba-choice-btn').forEach(function(btn){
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
                if(txt.indexOf(ch.label.toLowerCase())===-1) continue;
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
        });
    });
}

// ── MutationObserver: reagiert wenn #ba-home-messages erscheint ──
function startObserver(){
    if(_observer) return;
    _observer = new MutationObserver(function(mutations){
        if(!_cache.html) return;
        for(var i=0;i<mutations.length;i++){
            var added = mutations[i].addedNodes;
            for(var j=0;j<added.length;j++){
                var node = added[j];
                if(node.nodeType !== 1) continue;
                // Entweder das Element selbst oder ein Kind davon
                var target = node.id === 'ba-home-messages'
                    ? node
                    : (node.querySelector ? node.querySelector('#ba-home-messages') : null);
                if(target){
                    // Kurz warten bis alle renderHome-Patches fertig sind
                    setTimeout(restore, 60);
                    return;
                }
            }
        }
    });
    _observer.observe(document.body, { childList:true, subtree:true });
}
startObserver();

// ── Router.navigate patchen: Chat sichern VOR Navigation ──
var _origNav = Router.navigate;
Router.navigate = function(path, replace){
    // Wenn auf Bubble-Home: Chat sichern
    if(BubbleAgent.mode === 'home'){
        save();
    }
    return _origNav.call(Router, path, replace);
};

// ── Auch bei popstate (Browser-Back) sichern ──
window.addEventListener('popstate', function(){
    if(BubbleAgent.mode === 'home') save();
}, true); // capture phase = VOR Router-Handler

// ── send() patchen: bei route-Intent Chat sichern ──
var _origSend = BubbleAgent.send;
BubbleAgent.send = async function(text){
    // Vor dem Send: wenn Intent eine Navigation ausloest, Chat sichern
    if(text?.trim() && BubbleAgent.mode === 'home'){
        var intent = BubbleAgent.detectIntent(text);
        if(intent && (intent.type==='route' || intent.type==='wizard')){
            save();
        }
    }
    return _origSend.call(this, text);
};

// ── Logout: Cache leeren ──
var _origDestroy = BubbleAgent.destroy.bind(BubbleAgent);
BubbleAgent.destroy = function(){
    _cache = { html:'', compact:false };
    _origDestroy();
};

})();
