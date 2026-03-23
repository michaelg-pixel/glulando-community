/**
 * glulando — Admin Home Mobile Fix v1.2
 * v1.2: Mic-Button entfernt (Bubble hat eigene Voice)
 * v1.1: touchend fuer action-chips, primary-btn Farbe erzwingen
 */
(function(){
if(window.innerWidth > 768) return;

var CSS = [
    '@media(max-width:768px){',

    /* Canvas komplett weg */
    '#ah-wave{display:none!important;width:0!important;height:0!important;',
    'overflow:hidden!important;position:absolute!important;left:-9999px!important}',

    /* Primary Action-Button Farbe erzwingen */
    '#ah-msgs .ah-act.ah-act-p{background:#f97316!important;color:#fff!important}',
    'body:not(.dark) #ah-msgs .ah-act.ah-act-p{background:#1E40AF!important;color:#fff!important}',

    /* CSS-Wave Bubble */
    '.ahm-wave{width:42px;height:42px;border-radius:50%;flex-shrink:0;',
    'position:relative;overflow:hidden;cursor:default;display:flex;',
    'align-items:center;justify-content:center}',
    '.dark .ahm-wave{background:radial-gradient(circle at 38% 38%,#c084fc,#7c3aed)}',
    'body:not(.dark) .ahm-wave{background:radial-gradient(circle at 38% 38%,#818cf8,#4f46e5)}',
    '.ahm-wave::after{content:"";position:absolute;top:55%;left:-10%;width:120%;height:120%;',
    'background:rgba(255,255,255,0.15);border-radius:40%;',
    'animation:ahm-wv 2.2s ease-in-out infinite}',
    '@keyframes ahm-wv{0%{transform:translateY(0%) rotate(0deg)}',
    '50%{transform:translateY(-14%) rotate(180deg)}',
    '100%{transform:translateY(0%) rotate(360deg)}}',
    '.ahm-wave::before{content:"";position:absolute;inset:-5px;border-radius:50%;',
    'border:2px solid rgba(168,85,247,0.5);',
    'animation:ahm-ring 2.4s ease-in-out infinite}',
    '@keyframes ahm-ring{0%,100%{transform:scale(1);opacity:0.5}50%{transform:scale(1.18);opacity:1}}',
    '.ahm-wave.ahm-think{background:radial-gradient(circle at 38% 38%,#fcd34d,#d97706)!important;',
    'animation:ahm-pulse-th 0.65s ease-in-out infinite}',
    '@keyframes ahm-pulse-th{0%,100%{transform:scale(1)}50%{transform:scale(1.1)}}',
    '.ahm-wave.ahm-speak{background:radial-gradient(circle at 38% 38%,#4ade80,#15803d)!important}',

    /* Mic/Panel-Mic global auf Mobile verstecken */
    '#ahm-mic,#ba-panel-mic{display:none!important}',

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

function injectWaveDiv(){
    if(document.querySelector('.ahm-wave')) return;
    var irow = document.querySelector('.ahm-irow'); if(!irow) return;
    var div = document.createElement('div'); div.className = 'ahm-wave';
    irow.insertBefore(div, irow.firstChild);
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
    w.classList.remove('ahm-think','ahm-speak');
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
        watchMsgs();
        bindChipTouch();
    }, 420);
}

new MutationObserver(function(){
    if(location.pathname !== '/admin/home') return;
    bindChipTouch();
}).observe(document.body, {childList:true, subtree:true});

var _lp = '';
setInterval(function(){
    var p = location.pathname;
    if(p === _lp) return; _lp = p;
    if(p === '/admin/home') init();
}, 300);

init();
console.log('[HomeMobileFix] v1.2 — mic removed, bubble handles voice');
})();
