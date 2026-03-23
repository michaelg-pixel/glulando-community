/**
 * bubble-affirmative-intent.js v1.0
 * Erkennt affirmative Antworten ("ja", "yes", "ok", "gerne") im Kontext
 * der letzten KI-Nachricht und fuehrt die passende Aktion aus.
 *
 * Kontext-Erkennung:
 *   - Credits-Frage → navigiere zu /admin/credits oder /credits
 *   - Pakete-Frage  → navigiere zu Credits-Seite
 *   - Kurs-Frage    → navigiere zu Kursen
 *
 * Laedt NACH core-intent-handlers.js
 */
(function(){

// ── AFFIRMATIVE PATTERNS ──
var AFFIRM = /^(ja|yes|ok|okay|gerne|klar|natuerlich|sicher|bitte|yep|sure|jo|jep)\s*[.!]*$/i;
var DENY   = /^(nein|no|nope|nee|nicht|danke nein|lieber nicht)\s*[.!]*$/i;

// ── KONTEXT-KEYWORDS im letzten KI-Msg ──
var CONTEXTS = [
    {
        patterns: [/credit|guthaben|aufladen|pakete|paket|nachkaufen|kaufen/i],
        affirm: function(role){
            var isAdmin = role==='admin'||role==='superadmin';
            return { type:'route', to: isAdmin ? '/admin/credits' : '/credits' };
        },
        denyMsg: 'Kein Problem, meld dich wenn du Credits brauchst!'
    },
    {
        patterns: [/kurs|course|erstell|anlegen/i],
        affirm: function(role){
            var isAdmin = role==='admin'||role==='superadmin';
            return isAdmin ? { type:'wizard', fn:'CourseWizard' } : { type:'route', to:'/courses' };
        },
        denyMsg: 'Alles klar, kein Kurs gerade.'
    },
    {
        patterns: [/mitglieder|member|einlad/i],
        affirm: function(){
            return { type:'route', to:'/admin/members' };
        },
        denyMsg: 'Okay, kein Problem.'
    },
    {
        patterns: [/analytics|statistik|auswertung/i],
        affirm: function(){
            return { type:'route', to:'/admin/analytics' };
        },
        denyMsg: 'Okay, meld dich wenn du Zahlen brauchst.'
    },
];

// ── Letzte KI-Nachricht holen ──
function getLastAiText(){
    // Admin-Home Chat (#ah-msgs)
    var ahMsgs = document.querySelectorAll('#ah-msgs .ah-msg-ai .ah-bub');
    if(ahMsgs.length){
        var last = ahMsgs[ahMsgs.length-1];
        return last ? (last.textContent||'') : '';
    }
    // Bubble Chat
    if(typeof BubbleAgent !== 'undefined'){
        var msgs = BubbleAgent._getMsgs();
        if(msgs){
            var aiMsgs = msgs.querySelectorAll('.ba-msg-ai:not(.ba-typing)');
            if(aiMsgs.length){
                return aiMsgs[aiMsgs.length-1].textContent || '';
            }
        }
    }
    return '';
}

// ── Kontext aus letzter KI-Nachricht ableiten ──
function detectContext(lastText){
    if(!lastText) return null;
    var role = (typeof State !== 'undefined' && State.user?.role) || 'member';
    for(var i=0; i<CONTEXTS.length; i++){
        var ctx = CONTEXTS[i];
        for(var j=0; j<ctx.patterns.length; j++){
            if(ctx.patterns[j].test(lastText)){
                return { ctx: ctx, role: role };
            }
        }
    }
    return null;
}

// ── Admin-Home sendMsg patchen ──
function patchAdminHome(){
    var origSend = window._ahSendMsg;
    if(typeof origSend === 'function' || !document.getElementById('ah-msgs')) return;

    // Intercept ueber den Send-Button + Enter-Key
    var btn = document.getElementById('ah-send');
    var inp = document.getElementById('ah-input');
    if(!btn || !inp || btn._affirmPatched) return;
    btn._affirmPatched = true;

    function interceptText(text){
        if(!text || !text.trim()) return false;
        var t = text.trim();
        if(!AFFIRM.test(t) && !DENY.test(t)) return false;

        var lastAi = getLastAiText();
        var match = detectContext(lastAi);
        if(!match) return false; // Kein passender Kontext — normal weiterleiten

        if(DENY.test(t)){
            // User lehnt ab → freundliche Bestaetigung
            var msgs = document.getElementById('ah-msgs');
            if(msgs){
                msgs.innerHTML += '<div class="ah-msg ah-msg-u"><div class="ah-bub">'+H.esc(t)+'</div></div>';
                msgs.innerHTML += '<div class="ah-msg ah-msg-ai"><div class="ah-dot"></div><div class="ah-bub">'+match.ctx.denyMsg+'</div></div>';
                msgs.scrollTop = msgs.scrollHeight;
            }
            inp.value = '';
            return true;
        }

        // Affirmativ → Aktion ausfuehren
        var intent = match.ctx.affirm(match.role);
        var msgs = document.getElementById('ah-msgs');
        if(msgs){
            msgs.innerHTML += '<div class="ah-msg ah-msg-u"><div class="ah-bub">'+H.esc(t)+'</div></div>';
        }
        inp.value = '';

        if(intent.type === 'route'){
            if(msgs) msgs.innerHTML += '<div class="ah-msg ah-msg-ai"><div class="ah-dot"></div><div class="ah-bub">Oeffne Seite... &#128640;</div></div>';
            if(msgs) msgs.scrollTop = msgs.scrollHeight;
            setTimeout(function(){ if(typeof Router!=='undefined') Router.navigate(intent.to); }, 350);
        } else if(intent.type === 'wizard'){
            if(msgs) msgs.innerHTML += '<div class="ah-msg ah-msg-ai"><div class="ah-dot"></div><div class="ah-bub">Wizard wird geoeffnet... &#9889;</div></div>';
            if(msgs) msgs.scrollTop = msgs.scrollHeight;
            setTimeout(function(){ if(window[intent.fn]) window[intent.fn].open(); }, 350);
        }
        return true;
    }

    // Override click
    var origClick = btn.onclick;
    btn.addEventListener('click', function(e){
        var val = inp.value;
        if(interceptText(val)) e.stopImmediatePropagation();
    }, true);

    // Override Enter
    inp.addEventListener('keydown', function(e){
        if(e.key === 'Enter'){
            if(interceptText(e.target.value)) e.stopImmediatePropagation();
        }
    }, true);
}

// ── IntentRouter-Integration (fuer Bubble-Chat) ──
if(typeof IntentRouter !== 'undefined'){
    IntentRouter.register('affirmative_context', 95,
        function(text, role){
            if(!AFFIRM.test(text.trim()) && !DENY.test(text.trim())) return null;
            var lastAi = getLastAiText();
            var match = detectContext(lastAi);
            if(!match) return null;
            if(DENY.test(text.trim())) return { type:'affirmative_deny', msg: match.ctx.denyMsg };
            var intent = match.ctx.affirm(role);
            return { type:'affirmative_action', intent: intent };
        },
        async function(intent){
            if(intent.type === 'affirmative_deny'){
                var msgs = typeof BubbleAgent !== 'undefined' ? BubbleAgent._getMsgs() : null;
                if(msgs){
                    msgs.innerHTML += '<div class="ba-msg ba-msg-ai">'+intent.msg+'</div>';
                    BubbleAgent._scrollToBottom(msgs);
                }
                return true;
            }
            if(intent.type === 'affirmative_action'){
                var a = intent.intent;
                if(a.type === 'route' && typeof Router !== 'undefined'){
                    setTimeout(function(){ Router.navigate(a.to); }, 300);
                    return true;
                }
                if(a.type === 'wizard' && window[a.fn]){
                    setTimeout(function(){ window[a.fn].open(); }, 300);
                    return true;
                }
            }
            return false;
        }
    );
}

// ── MutationObserver: Admin-Home patchen sobald DOM bereit ──
var _obs = new MutationObserver(function(){
    if(location.pathname === '/admin/home') patchAdminHome();
});
_obs.observe(document.body, {childList:true, subtree:true});
setTimeout(patchAdminHome, 500);

console.log('[AffirmativeIntent] v1.0 — Kontext-Ja/Nein Handler aktiv');
})();
