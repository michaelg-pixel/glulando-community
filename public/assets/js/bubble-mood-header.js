/**
 * bubble-mood-header.js v1.1
 * v1.1: FIX — API.post Patch ENTFERNT (crasht bei non-Promise returns).
 *       Mood wird jetzt sicher aus dem IntentRouter after-Middleware gelesen.
 * Feature 9: Konversations-Stimmung im Header-Badge
 */
(function(){
if(typeof BubbleAgent==='undefined') return;

var MOOD_CONFIG = {
    positive:    { color:'#22c55e', glow:'rgba(34,197,94,.35)' },
    excited:     { color:'#f59e0b', glow:'rgba(245,158,11,.35)' },
    neutral:     { color:'#6366f1', glow:'rgba(99,102,241,.25)' },
    negative:    { color:'#f87171', glow:'rgba(248,113,113,.35)' },
    frustration: { color:'#ef4444', glow:'rgba(239,68,68,.4)' },
    churn:       { color:'#ef4444', glow:'rgba(239,68,68,.5)' },
};

var _currentMood = 'neutral';
var _transitionTimer = null;

function applyMood(mood){
    if(!mood || _currentMood === mood) return;
    var cfg = MOOD_CONFIG[mood];
    if(!cfg) return;
    _currentMood = mood;

    var badge = document.querySelector('.ba-status-badge,.ba-mode-badge,.ba-status-dot,.ba-online-dot');
    if(!badge) return;

    badge.style.transition = 'color .5s, background .5s, box-shadow .5s';
    badge.style.color = cfg.color;
    badge.style.boxShadow = '0 0 8px ' + cfg.glow;

    badge.classList.add('bmh-pulse');
    clearTimeout(_transitionTimer);
    _transitionTimer = setTimeout(function(){ badge.classList.remove('bmh-pulse'); }, 600);
}

// ── Mood aus BubbleAgent Response sicher extrahieren ──────
// Kein globaler API.post Patch — stattdessen IntentRouter after-hook
if(typeof IntentRouter !== 'undefined' && typeof IntentRouter.onSend === 'function'){
    IntentRouter.onSend('after', function(text, ctx){
        var res = ctx?.response;
        if(res && (res.mood || res.sentiment)){
            applyMood(res.mood || res.sentiment);
        }
    });
}

// Fallback: auf bubble:mood Custom-Event hoeren
document.addEventListener('bubble:mood', function(e){
    if(e.detail?.mood) applyMood(e.detail.mood);
});

// CSS
var s = document.createElement('style');
s.id = 'bmh-css';
s.textContent = [
'@keyframes bmh-pulse-anim{0%{transform:scale(1)}40%{transform:scale(1.15)}100%{transform:scale(1)}}',
'.bmh-pulse{animation:bmh-pulse-anim .5s ease}'
].join('\n');
if(!document.getElementById('bmh-css')) document.head.appendChild(s);

console.log('[MoodHeader] v1.1 — sicherer Mood-Hook ohne API.post-Patch');
})();
