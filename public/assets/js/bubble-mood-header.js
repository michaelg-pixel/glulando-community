/**
 * bubble-mood-header.js v1.0
 * Feature 9: Konversations-Stimmung im Header-Badge
 * Setzt Badge-Farbe basierend auf letztem Mood/Sentiment der KI-Antwort.
 */
(function(){
if(typeof BubbleAgent==='undefined') return;

var MOOD_CONFIG = {
    positive:    { color:'#22c55e', label:'Admin-Modus', glow:'rgba(34,197,94,.35)' },
    excited:     { color:'#f59e0b', label:'Admin-Modus', glow:'rgba(245,158,11,.35)' },
    neutral:     { color:'#6366f1', label:'Admin-Modus', glow:'rgba(99,102,241,.25)' },
    negative:    { color:'#f87171', label:'Admin-Modus', glow:'rgba(248,113,113,.35)' },
    frustration: { color:'#ef4444', label:'Admin-Modus', glow:'rgba(239,68,68,.4)' },
    churn:       { color:'#ef4444', label:'Admin-Modus', glow:'rgba(239,68,68,.5)' },
    default:     { color:'#6366f1', label:'Admin-Modus', glow:'rgba(99,102,241,.25)' },
};

var _currentMood = 'default';
var _transitionTimer = null;

function applyMood(mood){
    var cfg = MOOD_CONFIG[mood] || MOOD_CONFIG.default;
    if(_currentMood === mood) return;
    _currentMood = mood;

    var badge = document.querySelector('.ba-status-badge,.ba-mode-badge,[class*="admin-modus"],[class*="mode-badge"]');
    if(!badge){
        // Fallback: dot-Indikator in Topbar
        badge = document.querySelector('.ba-status-dot,.ba-online-dot');
    }
    if(!badge) return;

    badge.style.transition = 'color .5s, background .5s, box-shadow .5s';
    badge.style.color = cfg.color;
    badge.style.boxShadow = '0 0 8px '+cfg.glow;

    // Kurzer Pulse-Effekt
    badge.classList.add('bmh-pulse');
    clearTimeout(_transitionTimer);
    _transitionTimer = setTimeout(function(){ badge.classList.remove('bmh-pulse'); }, 600);
}

// Hook in API-Response — liest mood aus Response
var _origPost = typeof API !== 'undefined' ? API.post.bind(API) : null;
if(_origPost && typeof API !== 'undefined'){
    API.post = function(url, data){
        return _origPost(url, data).then(function(res){
            if(url && url.includes('/bubble/message') && res){
                var mood = res.mood || res.sentiment;
                if(mood) applyMood(mood);
            }
            return res;
        });
    };
}

// Auch auf globale Bubble-Events hoeren (bubble-streaming sendet kein mood)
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

console.log('[MoodHeader] v1.0 — Badge-Farbe = Konversations-Stimmung');
})();
