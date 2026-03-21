/**
 * bubble-nav-fix.js v1.0
 * FIX 1: learnKeyword() benutzt jetzt silent fetch statt API.post (kein Toast bei Fehler)
 * FIX 2: Fragen/Gespraeche werden nicht als Navigation interpretiert
 *         "Welchen Tag haben wir heute" → KI antwortet statt Navigation
 */
(function(){
if(typeof BubbleAgent==='undefined')return;

// ── FIX 1: Silent Learn (kein Toast) ──
// Ueberschreibe die globale learnKeyword-Referenz im Closure
// Da wir keinen Zugriff auf die Closure-Variable haben,
// patchen wir API.post fuer den spezifischen Pfad
var _origApiPost = API.post.bind(API);
API.post = function(path, body) {
    if (path === '/bubble/keywords/learn') {
        // Silent — kein Toast bei Fehler
        var headers = { 'Content-Type': 'application/json', 'Accept': 'application/json' };
        if (State.token) headers['Authorization'] = 'Bearer ' + State.token;
        fetch(API.base + path, {
            method: 'POST', headers: headers, credentials: 'include',
            body: JSON.stringify(body)
        }).catch(function(){});
        return Promise.resolve(null);
    }
    return _origApiPost(path, body);
};

// ── FIX 2: Fragen-Erkennung ──
// Wenn der Input eine natuerliche Frage ist, NICHT navigieren
var QUESTION_PREFIXES = [
    'was ','wie ','wann ','warum ','wer ','wo ','welch','wieso ',
    'kannst du','koenntest du','sag mir','erklaer','erzaehl',
    'hilf mir','zeig mir wie','ich habe eine frage',
    'ich brauche hilfe bei','was ist','was sind','was bedeutet',
    'how ','what ','when ','why ','who ','where ','which ',
    'can you','could you','tell me','explain','show me how',
    'hast du','gibt es','ist es','meinst du','weisst du',
    'ich moechte wissen','ich frage mich','ich verstehe nicht',
];

var QUESTION_ENDS = ['?'];

function isNaturalQuestion(text) {
    var lower = (text || '').toLowerCase().trim();
    if (lower.length < 5) return false;
    // Endet mit Fragezeichen
    if (QUESTION_ENDS.some(function(e) { return lower.endsWith(e); })) return true;
    // Beginnt mit Frage-Wort
    if (QUESTION_PREFIXES.some(function(p) { return lower.indexOf(p) === 0; })) return true;
    return false;
}

// Patch detectIntent: Fragen an KI durchlassen
var _prevDetect = BubbleAgent.detectIntent.bind(BubbleAgent);
BubbleAgent.detectIntent = function(text) {
    var lower = (text || '').toLowerCase().trim();
    // Fragen sollen IMMER an die KI gehen, nicht navigieren
    if (isNaturalQuestion(lower)) {
        return null; // null = kein Intent = geht an KI-Chat
    }
    return _prevDetect(text);
};

})();
