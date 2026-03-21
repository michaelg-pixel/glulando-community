/**
 * bubble-nav-fix.js v2.0
 * Intelligente Intent-Detection: Natuerliche Fragen und Gespraeche
 * gehen an die KI, nicht an die Navigation.
 *
 * FIX 1: learnKeyword silent (kein Toast bei Fehler)
 * FIX 2: Fragen/Gespraeche → KI statt Navigation
 * FIX 3: Kurze Saetze ohne klaren Befehl → KI
 *
 * Ladereihenfolge: NACH bubble-nav-patch.js
 */
(function(){
if(typeof BubbleAgent==='undefined')return;

// ══════════════════════════════════════════
// FIX 1: Silent Keyword-Learn
// API.request patchen statt API.post — nur Toast unterdruecken
// ══════════════════════════════════════════
var _origRequest = API.request.bind(API);
API.request = function(method, path, body) {
    if (method === 'POST' && path === '/bubble/keywords/learn') {
        var headers = { 'Content-Type':'application/json','Accept':'application/json' };
        if (State.token) headers['Authorization'] = 'Bearer ' + State.token;
        fetch(API.base + path, {
            method:'POST', headers:headers, credentials:'include',
            body: JSON.stringify(body)
        }).catch(function(){});
        return Promise.resolve(null);
    }
    return _origRequest(method, path, body);
};

// ══════════════════════════════════════════
// FIX 2+3: Intelligente Fragen-Erkennung
// ══════════════════════════════════════════

// Frage-Woerter (DE + EN) — am Satzanfang
var Q_START = [
    'was ','wie ','wann ','warum ','wer ','wo ','welch','wieso ',
    'wieviel','wie viel','wie geht','wie funktioniert','wie kann',
    'what ','how ','when ','why ','who ','where ','which ',
];

// Gespraechtliche Phrasen die KEIN Navigations-Intent sind
var CHAT_PHRASES = [
    'kannst du','koenntest du','sag mir','erklaer','erzaehl',
    'hilf mir bei','ich habe eine frage','ich brauche hilfe',
    'was ist','was sind','was bedeutet','was heisst','was meinst',
    'hast du','gibt es','ist es','meinst du','weisst du',
    'ich moechte wissen','ich frage mich','ich verstehe nicht',
    'ich bin unsicher','was empfiehlst','was wuerdest',
    'tell me','can you','could you','explain','help me',
    'guten morgen','guten tag','guten abend','hallo','hey',
    'danke','vielen dank','super','cool','ok ',
    'heute','morgen','gestern','gerade','jetzt',
    'welchen tag','welcher tag','wochentag','uhrzeit','datum',
];

// Explizite Navigations-Befehle die IMMER navigieren duerfen
var NAV_COMMANDS = [
    'oeffne ','offne ','open ','gehe zu','geh zu','geh auf',
    'zeig mir ','zeige ','show ','navigiere','wechsle zu',
    'starte ','start ','erstellen','anlegen','create ',
    'neues ','neue ','neuen ','neu ','machen',
];

function isConversational(text) {
    var lower = (text || '').toLowerCase().trim();
    if (lower.length < 4) return false;

    // Fragezeichen am Ende → immer KI
    if (lower.endsWith('?')) return true;

    // Beginnt mit Frage-Wort → KI
    for (var i = 0; i < Q_START.length; i++) {
        if (lower.indexOf(Q_START[i]) === 0) return true;
    }

    // Enthaelt Chat-Phrase → KI
    for (var i = 0; i < CHAT_PHRASES.length; i++) {
        if (lower.indexOf(CHAT_PHRASES[i]) !== -1) return true;
    }

    // Laengere Saetze (>6 Woerter) ohne Navigations-Befehl → KI
    var words = lower.split(/\s+/);
    if (words.length > 6) {
        var hasNavCmd = NAV_COMMANDS.some(function(c) {
            return lower.indexOf(c) !== -1;
        });
        if (!hasNavCmd) return true;
    }

    return false;
}

function hasExplicitNavCommand(text) {
    var lower = (text || '').toLowerCase().trim();
    return NAV_COMMANDS.some(function(c) {
        return lower.indexOf(c) !== -1;
    });
}

// ══════════════════════════════════════════
// detectIntent ueberschreiben (nach allen Patches)
// ══════════════════════════════════════════
var _prevDetect = BubbleAgent.detectIntent.bind(BubbleAgent);

BubbleAgent.detectIntent = function(text) {
    var lower = (text || '').toLowerCase().trim();
    if (lower.length < 2) return null;

    // Expliziter Nav-Befehl → normal Intent-Chain durchlaufen
    if (hasExplicitNavCommand(lower)) {
        return _prevDetect(text);
    }

    // Natuerliche Frage/Gespraech → direkt an KI
    if (isConversational(lower)) {
        return null;
    }

    // Alles andere → normale Intent-Chain
    return _prevDetect(text);
};

})();
