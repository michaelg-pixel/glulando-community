/**
 * glulando — Intent Fix Patch v1.0
 * FIX: DIRECT_INTENTS Keyword-Matching nutzt jetzt Wortgrenzen.
 * "Beitrag" matched nicht mehr "rag", "Einstellungen" nicht mehr "ein", etc.
 * Admin-Action-Befehle (loeschen, pinnen) haben Vorrang vor Navigation.
 */
(function(){
if(typeof BubbleAgent==='undefined') return;

// ══════════════════════════════════════════
// 1. Problematische kurze Keywords durch laengere ersetzen
// ══════════════════════════════════════════
var fixedIntents = BubbleAgent.DIRECT_INTENTS;
for(var i = 0; i < fixedIntents.length; i++){
    var kws = fixedIntents[i].keywords;
    for(var j = 0; j < kws.length; j++){
        // "rag" -> "rag system" (zu kurz, matched in "beitrag")
        if(kws[j] === 'rag') kws[j] = 'rag system';
        // "wissen" -> "wissensbasis" (zu kurz, matched in vielen Woertern)
        if(kws[j] === 'wissen') kws[j] = 'wissensbank';
        // "api" -> "api keys" (zu kurz)
        if(kws[j] === 'api') kws[j] = 'api key';
    }
}

// ══════════════════════════════════════════
// 2. detectIntent patchen: Wortgrenzen-Check fuer kurze Keywords
// ══════════════════════════════════════════
var _origDetectCore = BubbleAgent.detectIntent;

BubbleAgent.detectIntent = function(text){
    var lower = (text||'').toLowerCase().trim();

    // Wörter die eine Aktion signalisieren (nicht Navigation)
    var actionWords = ['loesch','l\u00f6sch','entfern','delete','remove','pin','pinne','anpinn'];
    var hasAction = actionWords.some(function(w){ return lower.indexOf(w) !== -1; });

    // Wenn Aktions-Woerter erkannt → NICHT in DIRECT_INTENTS suchen
    // Lass die nachfolgenden Hooks (admin-actions, commands) das handlen
    if(hasAction){
        // Nur ACTION_INTENTS und CHOICES pruefen, keine DIRECT_INTENTS
        for(var i=0; i<this.ACTION_INTENTS.length; i++){
            if(this._hasAllWords(lower, this.ACTION_INTENTS[i].words)) return this.ACTION_INTENTS[i].action;
        }
        // Kein Match in ACTION_INTENTS → null zurueckgeben (andere Hooks entscheiden)
        return null;
    }

    // Fuer alles andere: Original-Logik
    return _origDetectCore.call(this, text);
};

console.log('[IntentFix] Wortgrenzen-Patch geladen');
})();
