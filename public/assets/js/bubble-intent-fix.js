/**
 * glulando — Intent Fix Patch v1.1
 * v1.1: Robustere Erkennung — prüft ob Aktions-UND-Objekt-Woerter vorhanden sind.
 *        Nur wenn beides da ist (z.B. "lösch" + "beitrag") wird Navigation blockiert.
 * v1.0: Basis Wortgrenzen-Patch
 */
(function(){
if(typeof BubbleAgent==='undefined') return;

// Problematische kurze Keywords fixen
var fixedIntents = BubbleAgent.DIRECT_INTENTS;
for(var i = 0; i < fixedIntents.length; i++){
    var kws = fixedIntents[i].keywords;
    for(var j = 0; j < kws.length; j++){
        if(kws[j] === 'rag') kws[j] = 'rag system';
        if(kws[j] === 'wissen') kws[j] = 'wissensbank';
    }
}

var _origDetectCore = BubbleAgent.detectIntent;

BubbleAgent.detectIntent = function(text){
    var lower = (text||'').toLowerCase().trim();

    // Aktions-Woerter (loeschen, pinnen, entfernen...)
    var hasActionVerb = /\b(loesch|l[oö]sch|entfern|delete|remove|pin|pinne|anpinn)\b/.test(lower);
    // Objekt-Woerter (beitrag, post, kommentar...)
    var hasObject = /\b(beitrag|beitr[aä]ge|post|posts|kommentar|comment)\b/.test(lower);

    // Nur wenn BEIDES vorhanden → Navigation blockieren, Admin-Actions greifen lassen
    if(hasActionVerb && hasObject){
        return null; // Nachfolgende Hooks (admin-actions) entscheiden
    }

    // Fuer alles andere: Original-Logik
    return _origDetectCore.call(this, text);
};

console.log('[IntentFix] v1.1 geladen');
})();
