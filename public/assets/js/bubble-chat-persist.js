/**
 * bubble-chat-persist.js v1.0
 * Speichert den Bubble-Home Chat-Verlauf wenn der User
 * zur Kategorie-Seite navigiert und stellt ihn wieder her
 * wenn er zurueck zur Bubble kommt.
 *
 * Ladereihenfolge: NACH member-agent-bubble-v2.js + allen Bubble-Patches
 * Max 120 Zeilen, mobil optimiert
 */
(function(){
if(typeof BubbleAgent==='undefined')return;

var _savedMessages = '';
var _wasCompact = false;
var MAX_PERSIST_MSGS = 50;

// ── Nachrichten speichern ──
function saveMessages(){
    var el = document.getElementById('ba-home-messages');
    if(!el) return;
    // Nur speichern wenn es tatsaechlich Nachrichten gibt
    var msgs = el.querySelectorAll('.ba-msg');
    if(msgs.length === 0) return;
    // Max begrenzen: nur die letzten N behalten
    if(msgs.length > MAX_PERSIST_MSGS){
        var arr = Array.from(msgs);
        arr.slice(0, arr.length - MAX_PERSIST_MSGS).forEach(function(m){ m.remove(); });
    }
    // Typing-Indicator entfernen vor Speicherung
    el.querySelector('.ba-typing')?.remove();
    _savedMessages = el.innerHTML;
    // Top-Compact State merken
    var top = document.querySelector('.ba-home-top');
    _wasCompact = top ? top.classList.contains('ba-top-compact') : false;
}

// ── Nachrichten wiederherstellen ──
function restoreMessages(){
    if(!_savedMessages) return false;
    var el = document.getElementById('ba-home-messages');
    if(!el) return false;
    el.innerHTML = _savedMessages;
    // Compact-State wiederherstellen
    if(_wasCompact){
        var top = document.querySelector('.ba-home-top');
        if(top) top.classList.add('ba-top-compact');
    }
    // Ans Ende scrollen
    BubbleAgent._scrollToBottom(el);
    // Choice-Buttons reaktivieren (falls vorhanden)
    rebindChoiceButtons(el);
    return true;
}

// ── Choice-Buttons erneut binden ──
function rebindChoiceButtons(container){
    container.querySelectorAll('.ba-choice-btn').forEach(function(btn){
        // Clone + Replace um alte Listener zu entfernen
        var clone = btn.cloneNode(true);
        btn.parentNode.replaceChild(clone, btn);
        clone.addEventListener('click', function(){
            var action = clone.dataset.action;
            var wrap = clone.closest('.ba-msg')?.querySelector('.ba-choice-btns');
            if(wrap) wrap.innerHTML = '<span style="opacity:.5;font-size:12px">'
                + (action==='ki' ? '&#9889; KI' : '&#9998; Manuell') + '</span>';
            // Intent aus dem Label rekonstruieren
            var label = clone.closest('.ba-msg')?.textContent?.toLowerCase() || '';
            for(var k in BubbleAgent.CHOICES){
                if(label.indexOf(BubbleAgent.CHOICES[k].label.toLowerCase()) !== -1){
                    var intent = action==='ki' ? BubbleAgent.CHOICES[k].ki : BubbleAgent.CHOICES[k].manual;
                    if(intent.type==='wizard'){
                        BubbleAgent.setState('acting');
                        setTimeout(function(){
                            if(typeof window[intent.fn]!=='undefined') window[intent.fn].open();
                            BubbleAgent.setState('idle');
                        }, 300);
                    } else {
                        BubbleAgent.setState('acting');
                        setTimeout(function(){ Router.navigate(intent.to); }, 400);
                    }
                    return;
                }
            }
        });
    });
}

// ── Patch renderHome: Nachrichten wiederherstellen ──
var _origRenderHome = BubbleAgent.renderHome.bind(BubbleAgent);
BubbleAgent.renderHome = function(){
    _origRenderHome();
    // Nach dem Rendern: gespeicherte Nachrichten einfuegen
    restoreMessages();
};

// ── Patch renderFeature: Nachrichten vorher sichern ──
var _origRenderFeature = BubbleAgent.renderFeature.bind(BubbleAgent);
BubbleAgent.renderFeature = function(){
    // Vor dem Wechsel: Home-Messages speichern
    saveMessages();
    _origRenderFeature();
};

// ── Patch checkRoute: auch bei Navigation speichern ──
var _origCheckRoute = BubbleAgent.checkRoute.bind(BubbleAgent);
BubbleAgent.checkRoute = async function(){
    // Wenn wir gerade auf Home sind und gleich wechseln: speichern
    if(BubbleAgent.mode === 'home' && !BubbleAgent.isHomePage()){
        saveMessages();
    }
    await _origCheckRoute();
};

// ── Clear bei Logout ──
var _origDestroy = BubbleAgent.destroy.bind(BubbleAgent);
BubbleAgent.destroy = function(){
    _savedMessages = '';
    _wasCompact = false;
    _origDestroy();
};

})();
