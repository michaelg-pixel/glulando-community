/**
 * glulando — Admin Home Fix Patch v1.0
 * 1. Fix: Action-Buttons (Kurs erstellen, Plattform erkunden) — el war out of scope
 * 2. Fix: Wave-Bubble Klick startet Spracheingabe
 * 3. Fix: BubbleVoice erkennt #ah-input
 */
(function(){

// --- 1. Rebind action buttons + chips (el war nicht im bindEvents-Scope) ---
function rebindHomeButtons(){
    if(location.pathname!=='/admin/home') return;
    document.querySelectorAll('.ah-act[data-msg],.ah-chip[data-msg]').forEach(function(btn){
        if(btn._ahBound) return;
        btn._ahBound = true;
        btn.addEventListener('click', function(){
            var msg = btn.dataset.msg;
            if(!msg) return;
            var input = document.getElementById('ah-input');
            if(input) input.value = msg;
            // Trigger send
            document.getElementById('ah-send')?.click();
        });
    });
}

// Warten bis DOM gerendert, dann binden
var _reObs = new MutationObserver(function(){
    if(location.pathname==='/admin/home') rebindHomeButtons();
});
_reObs.observe(document.body, {childList:true, subtree:true});
// Auch initial nach kurzer Wartezeit
setTimeout(rebindHomeButtons, 300);

// --- 2. Wave-Bubble Klick = Spracheingabe ---
function attachWaveVoice(){
    var cv = document.getElementById('ah-wave');
    if(!cv || cv._voiceBound) return;
    cv._voiceBound = true;
    cv.style.cursor = 'pointer';
    cv.title = 'Spracheingabe starten';

    cv.addEventListener('click', function(){
        if(typeof BubbleVoice !== 'undefined'){
            BubbleVoice.toggle();
        } else {
            // Fallback: native SpeechRecognition
            startFallbackVoice();
        }
    });
}

// Fallback wenn BubbleVoice nicht geladen
var _fbRec = null;
function startFallbackVoice(){
    var SR = window.SpeechRecognition || window.webkitSpeechRecognition;
    if(!SR){ Toast?.error?.('Spracherkennung nicht verfuegbar'); return; }

    var input = document.getElementById('ah-input');
    if(!input) return;

    if(_fbRec){ try{_fbRec.abort()}catch(_){} _fbRec=null; input.placeholder='Was soll ich tun?'; return; }

    _fbRec = new SR();
    _fbRec.lang = 'de-DE';
    _fbRec.continuous = false;
    _fbRec.interimResults = true;
    var final = '';

    _fbRec.onstart = function(){ input.placeholder = 'Sprich jetzt...'; };
    _fbRec.onresult = function(e){
        var last = e.results[e.results.length-1];
        if(last.isFinal) final += last[0].transcript + ' ';
        else input.value = (final + last[0].transcript).trim();
    };
    _fbRec.onend = function(){
        _fbRec = null;
        input.placeholder = 'Was soll ich tun?';
        var text = (final || input.value).trim();
        if(text){ input.value = text; document.getElementById('ah-send')?.click(); }
    };
    _fbRec.onerror = function(){ _fbRec = null; input.placeholder = 'Was soll ich tun?'; };
    try{ _fbRec.start(); }catch(_){ Toast?.error?.('Mikrofon nicht verfuegbar'); }
}

// Observer fuer Wave-Canvas (wird dynamisch gerendert)
var _wObs = new MutationObserver(function(){
    if(document.getElementById('ah-wave')) attachWaveVoice();
});
_wObs.observe(document.body, {childList:true, subtree:true});
setTimeout(attachWaveVoice, 500);

// --- 3. BubbleVoice Patch: auch #ah-input erkennen ---
var _bvPoll = setInterval(function(){
    if(typeof BubbleVoice === 'undefined') return;
    clearInterval(_bvPoll);

    var origGetInput = BubbleVoice._getInput.bind(BubbleVoice);
    BubbleVoice._getInput = function(){
        // Zuerst Admin-Home Input pruefen
        var ahInput = document.getElementById('ah-input');
        if(ahInput && location.pathname === '/admin/home') return ahInput;
        return origGetInput();
    };
}, 100);

})();
