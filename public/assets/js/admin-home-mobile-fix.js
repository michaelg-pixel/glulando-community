/**
 * glulando — Admin Home Mobile Fix v1.1
 * v1.1: touchend fuer action-chips, primary-btn Farbe erzwingen,
 *       Canvas vollstaendig verstecken, irow-Reihenfolge korrekt
 */
(function(){
if(window.innerWidth > 768) return;

var CSS = [
    '@media(max-width:768px){',

    /* Canvas komplett weg */
    '#ah-wave{display:none!important;width:0!important;height:0!important;',
    'overflow:hidden!important;position:absolute!important;left:-9999px!important}',

    /* Primary Action-Button Farbe erzwingen (Branding darf das nicht ueberschreiben) */
    '#ah-msgs .ah-act.ah-act-p{background:#f97316!important;color:#fff!important}',
    'body:not(.dark) #ah-msgs .ah-act.ah-act-p{background:#1E40AF!important;color:#fff!important}',

    /* CSS-Wave Bubble */
    '.ahm-wave{width:42px;height:42px;border-radius:50%;flex-shrink:0;',
    'position:relative;overflow:hidden;cursor:default;display:flex;',
    'align-items:center;justify-content:center}',
    '.dark .ahm-wave{background:radial-gradient(circle at 38% 38%,#c084fc,#7c3aed)}',
    'body:not(.dark) .ahm-wave{background:radial-gradient(circle at 38% 38%,#818cf8,#4f46e5)}',

    /* Welle */
    '.ahm-wave::after{content:"";position:absolute;top:55%;left:-10%;width:120%;height:120%;',
    'background:rgba(255,255,255,0.15);border-radius:40%;',
    'animation:ahm-wv 2.2s ease-in-out infinite}',
    '@keyframes ahm-wv{0%{transform:translateY(0%) rotate(0deg)}',
    '50%{transform:translateY(-14%) rotate(180deg)}',
    '100%{transform:translateY(0%) rotate(360deg)}}',

    /* Puls-Ring */
    '.ahm-wave::before{content:"";position:absolute;inset:-5px;border-radius:50%;',
    'border:2px solid rgba(168,85,247,0.5);',
    'animation:ahm-ring 2.4s ease-in-out infinite}',
    '@keyframes ahm-ring{0%,100%{transform:scale(1);opacity:0.5}50%{transform:scale(1.18);opacity:1}}',

    /* States */
    '.ahm-wave.ahm-think{background:radial-gradient(circle at 38% 38%,#fcd34d,#d97706)!important;',
    'animation:ahm-pulse-th 0.65s ease-in-out infinite}',
    '@keyframes ahm-pulse-th{0%,100%{transform:scale(1)}50%{transform:scale(1.1)}}',
    '.ahm-wave.ahm-speak{background:radial-gradient(circle at 38% 38%,#4ade80,#15803d)!important}',
    '.ahm-wave.ahm-rec{background:radial-gradient(circle at 38% 38%,#f87171,#dc2626)!important}',

    /* Mic Button */
    '.ahm-mic{width:38px;height:38px;border-radius:50%;border:none;font-size:17px;',
    'cursor:pointer;flex-shrink:0;display:flex;align-items:center;justify-content:center;',
    'transition:transform .18s;-webkit-tap-highlight-color:transparent;',
    'touch-action:manipulation;user-select:none}',
    '.dark .ahm-mic{background:rgba(168,85,247,0.14);color:#c084fc;border:1px solid rgba(168,85,247,0.28)}',
    'body:not(.dark) .ahm-mic{background:rgba(99,102,241,0.1);color:#4f46e5;border:1px solid rgba(99,102,241,0.22)}',
    '.ahm-mic.ahm-rec{background:rgba(239,68,68,0.18)!important;color:#ef4444!important;',
    'border-color:rgba(239,68,68,0.4)!important}',
    '.ahm-mic:active{transform:scale(0.9)}',

    /* irow Layout */
    '.ahm-irow{display:flex;align-items:center;gap:8px;padding:4px 10px;width:100%;box-sizing:border-box}',
    '#ah-input{flex:1;min-width:0;padding:9px 14px;font-size:13px;border-radius:20px}',
    '#ah-send{width:34px;height:34px;border-radius:50%;flex-shrink:0;font-size:14px}',

    /* Action Chips touch-freundlich */
    '.ah-action-chip{min-height:38px;display:inline-flex;align-items:center;',
    'touch-action:manipulation;-webkit-tap-highlight-color:transparent;cursor:pointer}',
    '.ah-act{min-height:34px;touch-action:manipulation;-webkit-tap-highlight-color:transparent}',
    '}',
].join('');

function injectCSS(){
    if(document.getElementById('ahm-fix2-css')) return;
    var s = document.createElement('style'); s.id = 'ahm-fix2-css';
    s.textContent = CSS;
    document.head.appendChild(s);
}

/* ── CSS-WAVE DIV ───────────────────────────────────────── */
function injectWaveDiv(){
    if(document.querySelector('.ahm-wave')) return;
    var irow = document.querySelector('.ahm-irow'); if(!irow) return;
    var div = document.createElement('div'); div.className = 'ahm-wave';
    irow.insertBefore(div, irow.firstChild);
}

/* ── MIC BUTTON ─────────────────────────────────────────── */
var _mRec = null;

function syncMicUI(rec){
    var btn = document.getElementById('ahm-mic'); if(!btn) return;
    btn.classList.toggle('ahm-rec', !!rec);
    btn.innerHTML = rec ? '&#9209;' : '&#127908;';
    var wave = document.querySelector('.ahm-wave'); if(wave) wave.classList.toggle('ahm-rec', !!rec);
    var inp = document.getElementById('ah-input');
    if(inp) inp.placeholder = rec ? 'Sprich jetzt...' : 'Was soll ich tun?';
}

function startVoice(){
    if(_mRec){ try{ _mRec.abort(); }catch(_){} _mRec = null; syncMicUI(false); return; }
    var SR = window.SpeechRecognition || window.webkitSpeechRecognition;
    if(!SR){
        if(typeof Toast !== 'undefined') Toast.error('Spracherkennung nicht verf\u00fcgbar');
        return;
    }
    var input = document.getElementById('ah-input'); if(!input) return;
    _mRec = new SR();
    _mRec.lang = 'de-DE'; _mRec.continuous = false; _mRec.interimResults = true;
    var finalText = '';
    _mRec.onstart  = function(){ syncMicUI(true); };
    _mRec.onresult = function(e){
        var last = e.results[e.results.length - 1];
        if(last.isFinal) finalText += last[0].transcript + ' ';
        input.value = (finalText + (last.isFinal ? '' : last[0].transcript)).trim();
    };
    _mRec.onend = function(){
        _mRec = null; syncMicUI(false);
        var text = (finalText || input.value).trim();
        if(text){ input.value = text; document.getElementById('ah-send')?.click(); }
    };
    _mRec.onerror = function(){ _mRec = null; syncMicUI(false); };
    try{ _mRec.start(); }catch(e){ _mRec = null; syncMicUI(false); }
}

function injectMicBtn(){
    if(document.getElementById('ahm-mic')) return;
    var irow = document.querySelector('.ahm-irow'); if(!irow) return;
    var btn = document.createElement('button');
    btn.id = 'ahm-mic'; btn.className = 'ahm-mic';
    btn.innerHTML = '&#127908;';
    btn.setAttribute('aria-label', 'Spracheingabe');
    btn.setAttribute('type', 'button');
    btn.addEventListener('touchend', function(e){ e.preventDefault(); e.stopPropagation(); startVoice(); }, {passive:false});
    btn.addEventListener('click', function(e){ e.preventDefault(); startVoice(); });
    var send = document.getElementById('ah-send');
    if(send) irow.insertBefore(btn, send);
    else irow.appendChild(btn);
}

/* ── ACTION CHIPS TOUCHEND ──────────────────────────────── */
function bindChipTouch(){
    if(location.pathname !== '/admin/home') return;
    document.querySelectorAll('.ah-action-chip:not([data-tb])').forEach(function(chip){
        chip.setAttribute('data-tb','1');
        chip.addEventListener('touchend', function(e){
            e.preventDefault(); e.stopPropagation();
            var action = chip.dataset.action, target = chip.dataset.target;
            if(action === 'navigate' && target){ Router.navigate(target); }
            else if(target){
                var inp = document.getElementById('ah-input');
                if(inp){ inp.value = target; document.getElementById('ah-send')?.click(); }
            }
        }, {passive:false});
    });
    /* .ah-act und .ah-chip ebenfalls */
    document.querySelectorAll('.ah-act[data-msg]:not([data-tb]),.ah-chip[data-msg]:not([data-tb])').forEach(function(btn){
        btn.setAttribute('data-tb','1');
        btn.addEventListener('touchend', function(e){
            e.preventDefault();
            var msg = btn.dataset.msg; if(!msg) return;
            var inp = document.getElementById('ah-input');
            if(inp){ inp.value = msg; document.getElementById('ah-send')?.click(); }
        }, {passive:false});
    });
}

/* ── WAVE STATE ─────────────────────────────────────────── */
function setWaveState(s){
    var w = document.querySelector('.ahm-wave'); if(!w) return;
    w.classList.remove('ahm-think','ahm-speak','ahm-rec');
    if(s === 'thinking') w.classList.add('ahm-think');
    else if(s === 'speaking') w.classList.add('ahm-speak');
}

function watchMsgs(){
    var msgs = document.getElementById('ah-msgs');
    if(!msgs || msgs._mFix2) return; msgs._mFix2 = true;
    new MutationObserver(function(muts){
        muts.forEach(function(m){
            m.addedNodes.forEach(function(n){
                if(!n.classList) return;
                if(n.classList.contains('ah-msg-u') || n.id === 'ah-typ') setWaveState('thinking');
                if(n.classList.contains('ah-msg-ai') && n.id !== 'ah-typ'){
                    setWaveState('speaking');
                    setTimeout(function(){ setWaveState('idle'); }, 1800);
                    setTimeout(bindChipTouch, 100);
                }
            });
            m.removedNodes.forEach(function(n){
                if(n.id === 'ah-typ') setWaveState('speaking');
            });
        });
        bindChipTouch();
    }).observe(msgs, {childList: true});
}

/* ── INIT ───────────────────────────────────────────────── */
function init(){
    if(location.pathname !== '/admin/home') return;
    injectCSS();
    setTimeout(function(){
        injectWaveDiv();
        injectMicBtn();
        watchMsgs();
        bindChipTouch();
    }, 420);
}

function cleanup(){
    if(_mRec){ try{ _mRec.abort(); }catch(_){} _mRec = null; }
}

// MutationObserver fuer spaet gerenderte Chips
new MutationObserver(function(){
    if(location.pathname !== '/admin/home') return;
    bindChipTouch();
}).observe(document.body, {childList:true, subtree:true});

var _lp = '';
setInterval(function(){
    var p = location.pathname;
    if(p === _lp) return; _lp = p;
    if(p === '/admin/home') init();
    else cleanup();
}, 300);

init();
console.log('[HomeMobileFix] v1.1 — touchend chips, primary-color fix, wave + mic');
})();
