/**
 * bubble-action-handoff.js v1.0
 * Wenn Admin auf KI-Home Action-Chip klickt (z.B. "Mitglieder pruefen"):
 * → sessionStorage speichert kontextuellen Prompt fuer Zielseite
 * → Bubble oeffnet sich automatisch auf der Zielseite
 * → Sendet sofort den Kontext-Prompt (Credit-gebunden wie normaler Chat)
 */
(function(){

/* ── Seitenspezifische Kontext-Prompts ─────────────────────
   Je nach Zielroute wird ein anderer, reichhaltiger Prompt gesendet.
   Die KI kennt bereits alle Daten ueber den Bubble-Controller. */
var ROUTE_PROMPTS = {
    '/admin/members': 'Ich habe gerade die Members-Seite geoeffnet. Analysiere meine Mitgliederliste: Wer ist aktiv, wer inaktiv? Welche konkreten naechsten Schritte soll ich fuer die einzelnen Members unternehmen? Nenne mir 2-3 priorisierte Aktionen.',
    '/admin/funnels': 'Ich bin auf der Funnels-Seite. Schau dir meine Funnels an: Welcher Funnel performt gut, welcher braucht Optimierung? Was ist der wichtigste naechste Schritt um mehr Leads zu generieren? Sei konkret.',
    '/admin/courses': 'Ich schaue mir meine Kurse an. Analysiere: Welche Kurse haben hohe Enrollment-Rate, welche haengen nach? Wo soll ich zuerst ansetzen um den Lernfortschritt meiner Members zu verbessern?',
    '/admin/analytics': 'Ich habe Analytics geoeffnet. Erklaere mir die wichtigsten Kennzahlen und sag mir direkt: Was laeuft gut, was muss ich sofort angehen? Gib mir 3 konkrete Handlungsempfehlungen.',
    '/admin/webinars': 'Ich bin auf der Webinare-Seite. Wie kann ich Webinare nutzen um mehr Members zu aktivieren und Umsatz zu steigern? Was sind die naechsten Schritte fuer meine Webinar-Strategie?',
    '/admin/credits': 'Ich schaue mir meine Credits an. Erklaere mir wie ich mein Credit-Budget optimal einsetze — welche Features bringen den meisten Wert und wo spare ich besser?',
    '/admin/support': 'Ich bin im Support-Bereich. Erklaere mir den Status meiner offenen Tickets und was ich priorisieren soll. Wie kann ich den Support effizienter gestalten?',
    '/admin/rag': 'Ich bin auf der Wissensdatenbank-Seite. Wie baue ich eine gute RAG-Wissensbasis auf? Was soll ich als erstes hochladen damit meine KI besser antwortet?',
    '/admin/push': 'Ich bin bei Push-Benachrichtigungen. Wie setze ich Push effektiv ein um Members zurueckzubringen ohne sie zu nerven? Gib mir eine konkrete Push-Strategie.',
    '/admin/behavioral': 'Ich schaue mir Behavioral Automation an. Erklaere mir wie ich automatische Nachrichten optimal konfiguriere um inaktive Members zu reaktivieren.',
    '/admin/contentflow': 'Ich bin im ContentFlow. Wie nutze ich Content-Automatisierung effektiv fuer meine Community? Was sind die wichtigsten Content-Hebel?',
    '/admin/integrations': 'Ich bin auf der Integrationen-Seite. Welche Integrationen sind fuer mein Business am wertvollsten? Was soll ich als erstes einrichten?',
};

/* Fallback-Prompt fuer Routen ohne spezifischen Eintrag */
var FALLBACK_PROMPT = 'Ich habe gerade diese Seite geoeffnet. Erklaere mir kurz was ich hier tun kann und was der naechste sinnvolle Schritt ist.';

/* ── SessionStorage Key ────────────────────────────────── */
var HANDOFF_KEY = 'gl_bubble_handoff';

function storeHandoff(targetRoute, overridePrompt){
    var prompt = overridePrompt || ROUTE_PROMPTS[targetRoute] || FALLBACK_PROMPT;
    try {
        sessionStorage.setItem(HANDOFF_KEY, JSON.stringify({
            prompt: prompt,
            target: targetRoute,
            ts: Date.now()
        }));
    } catch(_) {}
}

function loadHandoff(){
    try {
        var raw = sessionStorage.getItem(HANDOFF_KEY);
        if(!raw) return null;
        var h = JSON.parse(raw);
        if(!h || Date.now() - h.ts > 10000) { sessionStorage.removeItem(HANDOFF_KEY); return null; }
        sessionStorage.removeItem(HANDOFF_KEY);
        return h;
    } catch(_) { return null; }
}

/* ── parseAndRenderActions hooken ──────────────────────────
   Wenn ein Chip mit action=navigate geklickt wird, Handoff speichern
   BEVOR Router.navigate() aufgerufen wird. */
var _origPARA = window.parseAndRenderActions;
window.parseAndRenderActions = function(html){
    var result = _origPARA ? _origPARA(html) : html;
    /* Delegate-Handler fuer dynamisch eingefuegte Chips */
    setTimeout(function(){
        document.querySelectorAll('.ba-action-chip[data-action="navigate"]:not([data-handoff-bound])').forEach(function(btn){
            btn.dataset.handoffBound = '1';
            btn.addEventListener('click', function(){
                var target = btn.dataset.target || '';
                if(target && target.startsWith('/')) storeHandoff(target);
            }, true); /* capture=true — vor dem normalen Click-Handler */
        });
    }, 80);
    return result;
};

/* ── Admin Home: auch "parseAndRenderActions"-Chips in ah-msgs hooken ── */
document.addEventListener('click', function(e){
    var btn = e.target.closest('.ba-action-chip[data-action="navigate"], .ah-act[data-action="navigate"]');
    if(!btn) return;
    var target = btn.dataset.target || '';
    if(target && target.startsWith('/')) storeHandoff(target);
}, true); /* capture — vor Router-Navigate */

/* ── BubbleAgent.renderFeature hooken ─────────────────────
   Nach dem Rendern auf der Zielseite: Handoff ausfuehren. */
var _renderFeatOrig = null;

function hookRenderFeature(){
    if(_renderFeatOrig || typeof BubbleAgent === 'undefined') return;
    _renderFeatOrig = BubbleAgent.renderFeature.bind(BubbleAgent);

    BubbleAgent.renderFeature = function(){
        _renderFeatOrig();
        /* Kurz warten bis Panel im DOM ist */
        setTimeout(function(){
            var h = loadHandoff();
            if(!h || !h.prompt) return;

            /* 1. Panel automatisch oeffnen */
            if(!BubbleAgent.panelOpen) BubbleAgent.togglePanel();

            /* 2. Kurze Einleitung zeigen */
            var msgs = BubbleAgent._getMsgs();
            if(msgs){
                var intro = document.createElement('div');
                intro.className = 'ba-msg ba-msg-ai';
                intro.innerHTML = '&#128202; Ich analysiere diese Seite fuer dich&hellip;';
                msgs.appendChild(intro);
                BubbleAgent._scrollToBottom(msgs);
            }

            /* 3. Nach kurzer Pause den Kontext-Prompt senden (Credit-gebunden) */
            setTimeout(function(){
                if(msgs) {
                    var introEl = msgs.querySelector('.ba-msg-ai:last-child');
                    if(introEl) introEl.remove();
                }
                BubbleAgent.send(h.prompt);
            }, 600);

        }, 350);
    };
}

/* Warten bis BubbleAgent existiert */
var _hookAttempts = 0;
var _hookInterval = setInterval(function(){
    _hookAttempts++;
    if(typeof BubbleAgent !== 'undefined' && typeof BubbleAgent.renderFeature === 'function'){
        clearInterval(_hookInterval);
        hookRenderFeature();
    }
    if(_hookAttempts > 40) clearInterval(_hookInterval);
}, 100);

/* Router.resolve Override: Handoff nach Navigate prufen */
var _origResolve = null;
var _resolveObs = setInterval(function(){
    if(typeof Router === 'undefined') return;
    clearInterval(_resolveObs);
    _origResolve = Router.resolve.bind(Router);
    Router.resolve = async function(){
        await _origResolve();
        /* Nachdem die Seite gerendert hat, BubbleAgent.checkRoute laeuft
           bereits und ruft renderFeature auf — hookRenderFeature hat das abgefangen */
    };
}, 100);

console.log('[BubbleHandoff] v1.0 — Auto-open + Kontext-Prompt aktiv');
})();
