/**
 * glulando — Admin Home WOW Patch v1.0
 * Fixes:
 *   1. Coach-Avatar / Initialen in .ah-dot einbauen
 *   2. Wave-Farbe je nach State (thinking=amber, speaking=green)
 *   3. BubbleSound + Konfetti in lokale sendMsg-Pipeline einklinken
 *   4. Proaktive Begruessing mit Credits, Members, Tageszeit
 */
(function(){

// ── WAVE STATE CONFIG ────────────────────────────────────────────
var WS = {
    idle:     {sh:'0 0 14px 3px rgba(99,102,241,0.35)',  fi:'none',                      an:'none'},
    thinking: {sh:'0 0 22px 7px rgba(245,158,11,0.55)',  fi:'hue-rotate(28deg) brightness(1.18)', an:'ahw-pulse 0.65s ease-in-out infinite'},
    speaking: {sh:'0 0 22px 7px rgba(34,197,94,0.5)',    fi:'hue-rotate(105deg)',         an:'none'},
    error:    {sh:'0 0 18px 5px rgba(239,68,68,0.45)',   fi:'hue-rotate(195deg)',         an:'none'},
};

// ── CSS INJECT ───────────────────────────────────────────────────
function injectCSS(){
    if(document.getElementById('ahw-css')) return;
    var s = document.createElement('style'); s.id = 'ahw-css';
    s.textContent = [
        /* Wave pulse for thinking */
        '@keyframes ahw-pulse{0%,100%{transform:scale(1)}50%{transform:scale(1.09)}}',
        /* Context Pills */
        '.ahw-pills{display:flex;gap:6px;margin:8px 0 4px;flex-wrap:wrap}',
        '.ahw-pill{padding:3px 10px;border-radius:12px;font-size:10px;font-weight:600;letter-spacing:.01em}',
        '.dark .ahw-pill-cr{background:rgba(249,115,22,0.13);color:#fb923c;border:1px solid rgba(249,115,22,0.28)}',
        'body:not(.dark) .ahw-pill-cr{background:rgba(30,64,175,0.07);color:#1d4ed8;border:1px solid rgba(30,64,175,0.18)}',
        '.dark .ahw-pill-mb{background:rgba(34,197,94,0.11);color:#4ade80;border:1px solid rgba(34,197,94,0.23)}',
        'body:not(.dark) .ahw-pill-mb{background:rgba(22,163,74,0.07);color:#15803d;border:1px solid rgba(22,163,74,0.18)}',
        /* Dot avatar state glow */
        '.ah-dot{transition:box-shadow 0.4s ease}',
        '.ah-dot.ahw-thinking{box-shadow:0 0 10px rgba(245,158,11,0.6)!important}',
        '.ah-dot.ahw-speaking{box-shadow:0 0 10px rgba(34,197,94,0.55)!important}',
        /* Transition on wave */
        '#ah-wave{transition:box-shadow 0.5s ease,filter 0.5s ease}',
    ].join('\n');
    document.head.appendChild(s);
}

// ── 1. AVATAR / INITIALEN IN .ah-dot ────────────────────────────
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
            dot.style.backgroundImage = 'url('+coach.avatar+')';
            dot.style.backgroundSize = 'cover';
            dot.style.backgroundPosition = 'center';
            dot.style.backgroundRepeat = 'no-repeat';
            // Kein Gradient mehr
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

// ── 2. WAVE STATE MACHINE ────────────────────────────────────────
function setWaveState(state){
    var cv = document.getElementById('ah-wave'); if(!cv) return;
    var cfg = WS[state] || WS.idle;
    cv.style.boxShadow = cfg.sh;
    cv.style.filter = cfg.fi;
    cv.style.animation = cfg.an;
    // Dot glow
    document.querySelectorAll('.ah-dot').forEach(function(d){
        d.classList.remove('ahw-thinking','ahw-speaking');
        if(state === 'thinking') d.classList.add('ahw-thinking');
        else if(state === 'speaking') d.classList.add('ahw-speaking');
    });
}

// ── 3. SOUND HOOK + MESSAGE OBSERVER ────────────────────────────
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
                // User-Nachricht -> thinking starten + send-sound
                if(node.classList.contains('ah-msg-u')){
                    setWaveState('thinking');
                    playSound('send');
                }
                // Typing-Indicator -> weiter thinking
                if(node.id === 'ah-typ'){
                    setWaveState('thinking');
                }
                // Echte KI-Antwort -> speaking + receive-sound + nach Pause idle
                if(node.classList.contains('ah-msg-ai') && node.id !== 'ah-typ'){
                    setWaveState('speaking');
                    playSound('receive');
                    patchDots(); // neue Dots patchen
                    // Konfetti bei Milestone-Nachrichten
                    var txt = (node.textContent || '').toLowerCase();
                    var milestones = ['gratulation','herzlichen','gl\u00fcckwunsch','super gemacht',
                        'abgeschlossen','meilenstein','du hast es geschafft','ausgezeichnet'];
                    if(milestones.some(function(t){ return txt.indexOf(t) !== -1; })){
                        if(typeof BubbleKonfetti !== 'undefined') BubbleKonfetti.fire(2500);
                    }
                    setTimeout(function(){ setWaveState('idle'); }, 1800);
                }
            });
            // Typing-Indicator entfernt -> wechsel zu speaking
            m.removedNodes.forEach(function(node){
                if(node.id === 'ah-typ') setWaveState('speaking');
            });
        });
    });
    _msgObs.observe(msgs, {childList:true});
}

// ── 4. PROAKTIVE BEGRUESSING ─────────────────────────────────────
function patchGreeting(){
    if(location.pathname !== '/admin/home') return;
    var firstBub = document.querySelector('.ah-msg-ai:first-child .ah-bub');
    if(!firstBub || firstBub.dataset.proPatch) return;
    firstBub.dataset.proPatch = '1';

    var u = State.user || {};
    var w = State.webapp || {};
    var name = u.first_name || u.name || '';
    var credits = parseInt(w.credits || u.credits || 0, 10);
    var members = parseInt(w.member_count || 0, 10);
    var hour = new Date().getHours();
    var greet = hour < 12 ? 'Guten Morgen' : hour < 17 ? 'Hallo' : 'Guten Abend';

    // Context Pills aufbauen
    var pills = [];
    if(!isNaN(credits) && credits >= 0) pills.push('<span class="ahw-pill ahw-pill-cr">'+credits+' Credits</span>');
    if(!isNaN(members)) pills.push('<span class="ahw-pill ahw-pill-mb">'+members+' Members</span>');

    // Kontext-Message
    var msg = greet + (name ? ', <strong>'+H.esc(name)+'</strong>' : '') + '! ';
    if(credits < 10 && credits >= 0 && credits !== null){
        msg += 'Deine Credits sind fast aufgebraucht &#128295; &mdash; soll ich Pakete anzeigen?';
    } else if(members === 0){
        msg += 'Noch keine Members dabei. Lass uns das \u00e4ndern! &#128640;';
    } else {
        msg += 'Was m\u00f6chtest du heute in deiner Community bewegen?';
    }

    // Actions-Block sichern und wiederverwenden
    var actionsEl = firstBub.querySelector('.ah-actions');
    var actionsHTML = actionsEl ? actionsEl.outerHTML : '';

    firstBub.innerHTML = msg +
        (pills.length ? '<div class="ahw-pills">'+pills.join('')+'</div>' : '') +
        actionsHTML;
}

// ── INIT + ROUTE WATCH ───────────────────────────────────────────
function init(){
    if(location.pathname !== '/admin/home') return;
    injectCSS();
    setTimeout(function(){
        patchDots();
        patchGreeting();
        watchMessages();
        setWaveState('idle');
    }, 380);
}

function teardown(){
    if(_msgObs){ _msgObs.disconnect(); _msgObs = null; }
}

// Dot-Observer (auch bei dynamisch hinzugefügten Bubbles)
new MutationObserver(function(muts){
    if(location.pathname !== '/admin/home') return;
    muts.forEach(function(m){
        if(m.addedNodes.length) patchDots();
    });
}).observe(document.body, {childList:true, subtree:true});

// Route-Watch
var _lp = '';
setInterval(function(){
    var p = location.pathname;
    if(p === _lp) return; _lp = p;
    if(p === '/admin/home') init();
    else teardown();
}, 300);

init();
console.log('[HomeWOW] v1.0 — Avatar + States + Sound + Proactive');
})();
