/**
 * glulando — Admin Home WOW Patch v1.1
 * v1.1: patchGreeting entfernt — Intelligence-Endpoint hat Vorrang
 * Fixes:
 *   1. Coach-Avatar / Initialen in .ah-dot einbauen
 *   2. Wave-Farbe je nach State (thinking=amber, speaking=green)
 *   3. BubbleSound + Konfetti in lokale sendMsg-Pipeline einklinken
 */
(function(){

var WS = {
    idle:     {sh:'0 0 14px 3px rgba(99,102,241,0.35)',  fi:'none',                      an:'none'},
    thinking: {sh:'0 0 22px 7px rgba(245,158,11,0.55)',  fi:'hue-rotate(28deg) brightness(1.18)', an:'ahw-pulse 0.65s ease-in-out infinite'},
    speaking: {sh:'0 0 22px 7px rgba(34,197,94,0.5)',    fi:'hue-rotate(105deg)',         an:'none'},
    error:    {sh:'0 0 18px 5px rgba(239,68,68,0.45)',   fi:'hue-rotate(195deg)',         an:'none'},
};

function injectCSS(){
    if(document.getElementById('ahw-css')) return;
    var s = document.createElement('style'); s.id = 'ahw-css';
    s.textContent = [
        '@keyframes ahw-pulse{0%,100%{transform:scale(1)}50%{transform:scale(1.09)}}',
        '.ahw-pills{display:flex;gap:6px;margin:8px 0 4px;flex-wrap:wrap}',
        '.ahw-pill{padding:3px 10px;border-radius:12px;font-size:10px;font-weight:600;letter-spacing:.01em}',
        '.dark .ahw-pill-cr{background:rgba(249,115,22,0.13);color:#fb923c;border:1px solid rgba(249,115,22,0.28)}',
        'body:not(.dark) .ahw-pill-cr{background:rgba(30,64,175,0.07);color:#1d4ed8;border:1px solid rgba(30,64,175,0.18)}',
        '.dark .ahw-pill-mb{background:rgba(34,197,94,0.11);color:#4ade80;border:1px solid rgba(34,197,94,0.23)}',
        'body:not(.dark) .ahw-pill-mb{background:rgba(22,163,74,0.07);color:#15803d;border:1px solid rgba(22,163,74,0.18)}',
        '.ah-dot{transition:box-shadow 0.4s ease}',
        '.ah-dot.ahw-thinking{box-shadow:0 0 10px rgba(245,158,11,0.6)!important}',
        '.ah-dot.ahw-speaking{box-shadow:0 0 10px rgba(34,197,94,0.55)!important}',
        '#ah-wave{transition:box-shadow 0.5s ease,filter 0.5s ease}',
    ].join('\n');
    document.head.appendChild(s);
}

function patchDots(){
    if(location.pathname !== '/admin/home') return;
    var coach = (typeof BubbleAgent !== 'undefined') ? BubbleAgent.coach : null;
    document.querySelectorAll('.ah-dot:not([data-av])').forEach(function(dot){
        dot.setAttribute('data-av','1');
        dot.style.overflow = 'hidden';
        dot.style.display = 'flex';
        dot.style.alignItems = 'center';
        dot.style.justifyContent = 'center';
        dot.style.fontSize = '11px';
        dot.style.fontWeight = '700';
        dot.style.letterSpacing = '-0.5px';
        dot.style.color = '#fff';
        if(coach && coach.avatar){
            dot.style.background = 'url('+coach.avatar+') center/cover no-repeat';
            dot.innerHTML = '';
        } else {
            var ini = (coach && coach.initials) ? coach.initials
                : (coach && coach.name) ? coach.name.substring(0,2).toUpperCase()
                : 'KI';
            dot.innerHTML = ini;
        }
    });
}

function setWaveState(state){
    var cv = document.getElementById('ah-wave'); if(!cv) return;
    var cfg = WS[state] || WS.idle;
    cv.style.boxShadow = cfg.sh;
    cv.style.filter = cfg.fi;
    cv.style.animation = cfg.an;
    document.querySelectorAll('.ah-dot').forEach(function(d){
        d.classList.remove('ahw-thinking','ahw-speaking');
        if(state === 'thinking') d.classList.add('ahw-thinking');
        else if(state === 'speaking') d.classList.add('ahw-speaking');
    });
}

var _msgObs = null;

function playSound(type){
    if(typeof BubbleSound !== 'undefined' && BubbleSound.play) BubbleSound.play(type);
}

function watchMessages(){
    var msgs = document.getElementById('ah-msgs');
    if(!msgs || msgs._wowBound) return;
    msgs._wowBound = true;

    _msgObs = new MutationObserver(function(mutations){
        mutations.forEach(function(m){
            m.addedNodes.forEach(function(node){
                if(!node.classList) return;
                if(node.classList.contains('ah-msg-u')){
                    setWaveState('thinking');
                    playSound('send');
                }
                if(node.id === 'ah-typ'){
                    setWaveState('thinking');
                }
                if(node.classList.contains('ah-msg-ai') && node.id !== 'ah-typ'){
                    setWaveState('speaking');
                    playSound('receive');
                    patchDots();
                    var txt = (node.textContent || '').toLowerCase();
                    var milestones = ['gratulation','herzlichen','gl\u00fcckwunsch','super gemacht',
                        'abgeschlossen','meilenstein','du hast es geschafft','ausgezeichnet'];
                    if(milestones.some(function(t){ return txt.indexOf(t) !== -1; })){
                        if(typeof BubbleKonfetti !== 'undefined') BubbleKonfetti.fire(2500);
                    }
                    setTimeout(function(){ setWaveState('idle'); }, 1800);
                }
            });
            m.removedNodes.forEach(function(node){
                if(node.id === 'ah-typ') setWaveState('speaking');
            });
        });
    });
    _msgObs.observe(msgs, {childList:true});
}

/* v1.1: patchGreeting entfernt — greeting-patch + intelligence-endpoint uebernehmen */

function init(){
    if(location.pathname !== '/admin/home') return;
    injectCSS();
    setTimeout(function(){
        patchDots();
        watchMessages();
        setWaveState('idle');
    }, 380);
}

function teardown(){
    if(_msgObs){ _msgObs.disconnect(); _msgObs = null; }
}

new MutationObserver(function(muts){
    if(location.pathname !== '/admin/home') return;
    muts.forEach(function(m){
        if(m.addedNodes.length) patchDots();
    });
}).observe(document.body, {childList:true, subtree:true});

var _lp = '';
setInterval(function(){
    var p = location.pathname;
    if(p === _lp) return; _lp = p;
    if(p === '/admin/home') init();
    else teardown();
}, 300);

init();
console.log('[HomeWOW] v1.1 — Avatar + States + Sound (no greeting override)');
})();
