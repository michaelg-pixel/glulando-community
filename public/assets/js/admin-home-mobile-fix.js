/**
 * glulando — Admin Home Mobile Fix v1.0
 * Problem 1: Canvas-Wave wird per DOM-Move zerstoert -> ersetze durch CSS-Div
 * Problem 2: canvas click != touch auf iOS -> dedizierter Mic-Button mit touchend
 */
(function(){
if(window.innerWidth > 768) return;

var CSS = [
    '@media(max-width:768px){',
    /* Canvas verstecken — CSS-Wave uebernimmt */
    '#ah-wave{display:none!important}',

    /* CSS-Wave Bubble */
    '.ahm-wave{width:40px;height:40px;border-radius:50%;flex-shrink:0;position:relative;',
    'overflow:hidden;cursor:default}',
    '.dark .ahm-wave{background:radial-gradient(circle at 38% 38%,#c084fc,#7c3aed)}',
    'body:not(.dark) .ahm-wave{background:radial-gradient(circle at 38% 38%,#818cf8,#4f46e5)}',

    /* Wellen-Overlay */
    '.ahm-wave::after{content:"";position:absolute;top:50%;left:-10%;width:120%;height:120%;',
    'background:rgba(255,255,255,0.14);border-radius:40%;',
    'animation:ahm-wv 2.2s ease-in-out infinite;transform-origin:center center}',
    '@keyframes ahm-wv{0%{transform:translateY(10%) rotate(0deg)}',
    '50%{transform:translateY(-6%) rotate(180deg)}',
    '100%{transform:translateY(10%) rotate(360deg)}}',

    /* Puls-Ring */
    '.ahm-wave::before{content:"";position:absolute;inset:-5px;border-radius:50%;',
    'border:2px solid rgba(168,85,247,0.5);',
    'animation:ahm-ring 2.4s ease-in-out infinite}',
    '@keyframes ahm-ring{0%,100%{transform:scale(1);opacity:0.55}50%{transform:scale(1.18);opacity:1}}',

    /* States */
    '.ahm-wave.ahm-think{background:radial-gradient(circle at 38% 38%,#fcd34d,#d97706)!important;',
    'animation:ahm-pulse-th 0.6s ease-in-out infinite}',
    '@keyframes ahm-pulse-th{0%,100%{transform:scale(1)}50%{transform:scale(1.1)}}',
    '.ahm-wave.ahm-speak{background:radial-gradient(circle at 38% 38%,#4ade80,#15803d)!important}',
    '.ahm-wave.ahm-rec{background:radial-gradient(circle at 38% 38%,#f87171,#dc2626)!important}',

    /* Mic Button */
    '.ahm-mic{width:36px;height:36px;border-radius:50%;border:none;font-size:16px;',
    'cursor:pointer;flex-shrink:0;display:flex;align-items:center;justify-content:center;',
    'transition:all .18s;-webkit-tap-highlight-color:transparent;user-select:none}',
    '.dark .ahm-mic{background:rgba(168,85,247,0.12);color:#c084fc;border:1px solid rgba(168,85,247,0.25)}',
    'body:not(.dark) .ahm-mic{background:rgba(99,102,241,0.09);color:#4f46e5;border:1px solid rgba(99,102,241,0.2)}',
    '.ahm-mic.ahm-rec{background:rgba(239,68,68,0.18)!important;color:#ef4444!important;',
    'border-color:rgba(239,68,68,0.4)!important;animation:ahm-ring 0.8s ease-in-out infinite}',
    '.ahm-mic:active{transform:scale(0.92)}',
    '}',
].join('');

function injectCSS(){
    if(document.getElementById('ahm-fix2-css')) return;
    var s = document.createElement('style'); s.id = 'ahm-fix2-css';
    s.textContent = CSS;
    document.head.appendChild(s);
}

/* ── CSS-WAVE DIV EINSETZEN ─────────────────────────────── */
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
    var inp = document.getElementById('ah-input');
    if(inp) inp.placeholder = rec ? 'Sprich jetzt...' : 'Was soll ich tun?';
}

function startVoice(){
    // Toggle stop
    if(_mRec){ try{ _mRec.abort(); }catch(_){} _mRec = null; syncMicUI(false); return; }

    var SR = window.SpeechRecognition || window.webkitSpeechRecognition;
    if(!SR){
        if(typeof Toast !== 'undefined') Toast.error('Spracherkennung nicht verf\u00fcgbar');
        return;
    }
    var input = document.getElementById('ah-input'); if(!input) return;

    _mRec = new SR();
    _mRec.lang = 'de-DE';
    _mRec.continuous = false;
    _mRec.interimResults = true;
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

    /* touchend ist auf iOS zuverlaessiger als click auf custom-Elementen */
    btn.addEventListener('touchend', function(e){
        e.preventDefault(); e.stopPropagation();
        startVoice();
    }, {passive: false});
    /* Desktop-Fallback */
    btn.addEventListener('click', function(e){
        e.preventDefault(); startVoice();
    });

    var send = document.getElementById('ah-send');
    if(send) irow.insertBefore(btn, send);
    else irow.appendChild(btn);
}

/* ── WAVE STATE SYNC (animiert CSS-Wave-Div) ────────────── */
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
                }
            });
            m.removedNodes.forEach(function(n){
                if(n.id === 'ah-typ') setWaveState('speaking');
            });
        });
    }).observe(msgs, {childList: true});
}

/* ── INIT ───────────────────────────────────────────────── */
function init(){
    if(location.pathname !== '/admin/home') return;
    injectCSS();
    /* Nach mobile-patch (t=200) + ahm-irow aufgebaut (t~250) */
    setTimeout(function(){
        injectWaveDiv();
        injectMicBtn();
        watchMsgs();
    }, 380);
}

function cleanup(){
    if(_mRec){ try{ _mRec.abort(); }catch(_){} _mRec = null; }
}

var _lp = '';
setInterval(function(){
    var p = location.pathname;
    if(p === _lp) return; _lp = p;
    if(p === '/admin/home') init();
    else cleanup();
}, 300);

init();
console.log('[HomeMobileFix] v1.0 — CSS-Wave + Mic touchend');
})();
