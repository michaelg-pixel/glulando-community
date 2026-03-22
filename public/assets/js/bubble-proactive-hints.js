/**
 * glulando — Proaktive Bubble Intelligence v1.0
 * Die KI meldet sich SELBSTAENDIG wenn:
 * 1. User 30s+ idle auf einer Seite (Konfusion?)
 * 2. User schnell zwischen Seiten springt (orientierungslos)
 * 3. Tageszeit-basierte Tipps (Morgens Planung, Abends Reflexion)
 * 4. Fortschritts-Meilensteine (Kurs fast fertig, Credits niedrig)
 * 5. User tippt konfuse/kurze Nachrichten ("hä", "was", "hilfe")
 *
 * Zeigt Hinweise als sanfte Bubble-Nachricht — nicht aufdringlich.
 */
(function(){
if(typeof BubbleAgent==='undefined') return;

var IDLE_THRESHOLD = 45000;  // 45s idle → Tipp anbieten
var NAV_THRESHOLD = 4;       // 4 Seiten in 20s → orientierungslos
var NAV_WINDOW = 20000;
var HINT_COOLDOWN = 180000;  // Max 1 Hinweis alle 3 Min
var _lastHint = 0;
var _idleTimer = null;
var _navHistory = [];
var _hintShown = {};

// ══════════════════════════════════════════
// IDLE-ERKENNUNG: User sitzt 45s+ ohne Aktion
// ══════════════════════════════════════════
function resetIdleTimer(){
    clearTimeout(_idleTimer);
    if(!BubbleAgent.initialized) return;
    _idleTimer = setTimeout(function(){
        if(!BubbleAgent.isHomePage()) return; // Nur auf Dashboard
        if(Date.now() - _lastHint < HINT_COOLDOWN) return;
        showProactiveHint('idle');
    }, IDLE_THRESHOLD);
}

document.addEventListener('click', resetIdleTimer, {passive:true});
document.addEventListener('keydown', resetIdleTimer, {passive:true});
document.addEventListener('scroll', resetIdleTimer, {passive:true});

// ══════════════════════════════════════════
// NAVIGATIONS-ERKENNUNG: Schnelles Hin-und-Her
// ══════════════════════════════════════════
var _origResolve = null;
if(typeof Router !== 'undefined'){
    _origResolve = Router.resolve;
    Router.resolve = async function(){
        var result = await _origResolve.call(this);
        _navHistory.push({path: location.pathname, ts: Date.now()});
        if(_navHistory.length > 10) _navHistory.shift();

        // Schnelles Navigieren pruefen
        var now = Date.now();
        var recent = _navHistory.filter(function(n){ return now - n.ts < NAV_WINDOW; });
        var uniquePaths = new Set(recent.map(function(n){ return n.path; }));
        if(recent.length >= NAV_THRESHOLD && uniquePaths.size >= 3){
            if(Date.now() - _lastHint > HINT_COOLDOWN){
                setTimeout(function(){ showProactiveHint('confused_nav'); }, 2000);
            }
        }
        resetIdleTimer();
        return result;
    };
}

// ══════════════════════════════════════════
// KONFUSE NACHRICHTEN ERKENNEN
// ══════════════════════════════════════════
var CONFUSED_PATTERNS = [
    /^(h[aä]|huh|what|was|hilfe|help|hmm|ok|ja|nein|keine ahnung|weiss nicht|weis nicht|ich versteh|versteh nicht)\s*[.?!]*$/i,
    /^.{1,5}$/,  // Sehr kurze Nachrichten (< 5 Zeichen)
];

if(typeof IntentRouter !== 'undefined'){
    IntentRouter.onSend('before', function(text){
        if(!text || text.length > 20) return text;
        var isConfused = CONFUSED_PATTERNS.some(function(p){ return p.test(text.trim()); });
        if(isConfused){
            // Konfusions-Flag an Context anhaengen
            window._bubbleConfusedFlag = true;
        }
        return text;
    });

    IntentRouter.onSend('after', function(text, ctx){
        if(window._bubbleConfusedFlag){
            window._bubbleConfusedFlag = false;
            // Nach der KI-Antwort: Extra-Hilfe anbieten
            setTimeout(function(){
                var msgs = BubbleAgent._getMsgs();
                if(!msgs) return;
                var helpChips = '<div class="ba-action-chips ba-proactive-chips">' +
                    '<button class="ba-action-chip ba-achip-fu" data-action="followup" data-target="Was kann ich auf dieser Plattform alles machen?">&#128161; Was kann ich hier tun?</button>' +
                    '<button class="ba-action-chip ba-achip-fu" data-action="followup" data-target="Zeig mir den naechsten Schritt">&#128640; N&auml;chster Schritt</button>' +
                    '</div>';
                var div = document.createElement('div');
                div.className = 'ba-proactive-hint';
                div.innerHTML = helpChips;
                msgs.appendChild(div);
                BubbleAgent._scrollToBottom(msgs);
            }, 1500);
        }
    });
}

// ══════════════════════════════════════════
// PROAKTIVE HINWEISE ANZEIGEN
// ══════════════════════════════════════════
function showProactiveHint(reason){
    if(Date.now() - _lastHint < HINT_COOLDOWN) return;
    if(_hintShown[reason]) return; // Jeder Grund nur 1x pro Session
    _lastHint = Date.now();
    _hintShown[reason] = true;

    var msgs = BubbleAgent._getMsgs();
    if(!msgs) return;

    var hint = getHintForReason(reason);
    if(!hint) return;

    // Sanfte Einblendung
    var div = document.createElement('div');
    div.className = 'ba-msg ba-msg-ai ba-proactive-msg';
    div.innerHTML = '<div class="ba-proactive-label">&#128161; Tipp</div>' + hint.text;
    if(hint.chips){
        div.innerHTML += '<div class="ba-action-chips ba-proactive-chips">' + hint.chips + '</div>';
    }
    msgs.appendChild(div);
    BubbleAgent._scrollToBottom(msgs);

    // Bubble kurz pulsieren
    BubbleAgent.setState('proactive');
    setTimeout(function(){ BubbleAgent.setState('idle'); }, 2000);
}

function getHintForReason(reason){
    var hour = new Date().getHours();
    var role = State.user?.role || 'member';
    var isAdmin = role === 'admin' || role === 'superadmin';

    if(reason === 'idle'){
        if(isAdmin){
            if(hour < 10) return {
                text: 'Guten Morgen! Soll ich dir eine &Uuml;bersicht geben was heute ansteht?',
                chips: chip('followup','Was steht heute an?','&#128197; Tagesplan') + chip('followup','Zeig mir die Analytics','&#128202; Analytics')
            };
            if(hour > 20) return {
                text: 'Sp&auml;t dran? Hier ist ein schneller Blick auf deine heutigen Zahlen.',
                chips: chip('followup','Zusammenfassung heute','&#128200; Zusammenfassung')
            };
            return {
                text: 'Du bist eine Weile hier — brauchst du Hilfe bei etwas?',
                chips: chip('followup','Was sind die naechsten Schritte fuer mein Business?','&#128640; N&auml;chste Schritte') + chip('followup','Zeig mir Mitglieder-Aktivitaet','&#128101; Aktivit&auml;t')
            };
        } else {
            return {
                text: 'Brauchst du Inspiration? Ich kann dir helfen.',
                chips: chip('followup','Gib mir einen Tipp fuer heute','&#128161; Tipp') + chip('navigate','/courses','&#128218; Kurse')
            };
        }
    }

    if(reason === 'confused_nav'){
        return {
            text: 'Du scheinst nach etwas zu suchen — kann ich dir helfen die richtige Seite zu finden?',
            chips: chip('followup','Was kann ich auf dieser Plattform machen?','&#128270; &Uuml;bersicht') + chip('followup','Ich suche etwas bestimmtes','&#127919; Suche')
        };
    }

    return null;
}

function chip(action, target, label){
    return '<button class="ba-action-chip ba-achip-fu" data-action="'+action+'" data-target="'+target+'">'+label+'</button>';
}

// ══════════════════════════════════════════
// TAGESZEIT-GREETING beim ersten Besuch
// ══════════════════════════════════════════
var _greetingShown = sessionStorage.getItem('ba_greeted');
if(!_greetingShown){
    var _greetObs = new MutationObserver(function(muts){
        for(var i=0;i<muts.length;i++){
            for(var j=0;j<muts[i].addedNodes.length;j++){
                var n = muts[i].addedNodes[j];
                if(n.nodeType!==1) continue;
                if(n.id==='ba-home-messages' || n.querySelector?.('#ba-home-messages')){
                    _greetObs.disconnect();
                    setTimeout(function(){
                        var msgs = document.getElementById('ba-home-messages');
                        if(!msgs || msgs.querySelector('.ba-msg')) return; // Schon Nachrichten da
                        sessionStorage.setItem('ba_greeted','1');
                        var hour = new Date().getHours();
                        var isAdmin = State.user?.role==='admin'||State.user?.role==='superadmin';
                        var hint = null;
                        if(hour < 10 && isAdmin) hint = {
                            text: '&#9749; Morgen-Briefing: Soll ich dir zeigen was gestern passiert ist?',
                            chips: chip('followup','Was ist gestern passiert?','&#128202; Briefing')
                        };
                        else if(hour >= 17 && isAdmin) hint = {
                            text: '&#127769; Feierabend? Hier ist deine Tages-Zusammenfassung.',
                            chips: chip('followup','Zusammenfassung heute','&#128200; Zusammenfassung')
                        };
                        if(!hint) return;
                        var div = document.createElement('div');
                        div.className = 'ba-msg ba-msg-ai ba-proactive-msg';
                        div.innerHTML = '<div class="ba-proactive-label">&#128161; Vorschlag</div>' + hint.text +
                            '<div class="ba-action-chips ba-proactive-chips">' + hint.chips + '</div>';
                        msgs.appendChild(div);
                    }, 3000); // 3s nach Laden
                }
            }
        }
    });
    _greetObs.observe(document.body, {childList:true, subtree:true});
}

// Start Idle Timer
setTimeout(resetIdleTimer, 5000);

// CSS
var css = document.createElement('style');
css.id = 'ba-proactive-css';
css.textContent = [
'.ba-proactive-msg{border-left:3px solid rgba(139,92,246,0.5)!important;animation:ba-hint-in .4s ease}',
'.ba-proactive-label{font-size:10px;font-weight:700;text-transform:uppercase;letter-spacing:0.5px;margin-bottom:4px}',
'.dark .ba-proactive-label{color:rgba(167,139,250,0.7)}',
'body:not(.dark) .ba-proactive-label{color:#7c3aed}',
'.ba-proactive-chips{margin-top:8px}',
'.ba-proactive-hint{padding:4px 0}',
'@keyframes ba-hint-in{from{opacity:0;transform:translateX(-10px)}to{opacity:1;transform:translateX(0)}}'
].join('\n');
if(document.getElementById('ba-proactive-css')) document.getElementById('ba-proactive-css').remove();
document.head.appendChild(css);

console.log('[Proactive] Idle + Konfusion + Tageszeit geladen');
})();
