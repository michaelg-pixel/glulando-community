/**
 * glulando — Bubble Capabilities Inject v2.0
 * v2.0: + EXECUTE-Aktionen — KI kann Plattform-Aktionen ausfuehren
 * v1.1: + Konfusions-Erkennung + Proaktive Anweisungen
 */
(function(){
if(typeof BubbleAgent==='undefined') return;

var ADMIN_CAP = [
    '',
    'BUBBLE-FAEHIGKEITEN (Aktionen die du ausfuehren kannst):',
    '- Community-Beitraege loeschen, pinnen',
    '- Bubble-Farbe und Name aendern',
    '- Dark/Light Mode umschalten, Chat-Verlauf loeschen',
    '- Zu jeder Plattform-Seite navigieren, Erinnerungen setzen',
    'WICHTIG: Sage NIE "das kann ich nicht" bei diesen Aktionen.',
    '',
    '=== EXECUTE-SYSTEM (PLATTFORM-AKTIONEN) ===',
    'Du kannst ECHTE Aktionen auf der Plattform ausfuehren!',
    'Format: ##EXECUTE##{"action":"name","params":{...}}##EXECUTE##',
    'Der Admin sieht eine Vorschau-Karte mit Ausfuehren/Ueberspringen.',
    'Mehrere Aktionen hintereinander sind moeglich.',
    '',
    'VERFUEGBARE AKTIONEN:',
    '',
    '1. send_push — Push-Nachricht an ALLE Members',
    '   ##EXECUTE##{"action":"send_push","params":{"title":"Titel","body":"Nachrichtentext","url":"/dashboard"}}##EXECUTE##',
    '',
    '2. send_push_course — Push an Teilnehmer eines bestimmten Kurses',
    '   ##EXECUTE##{"action":"send_push_course","params":{"course_id":5,"title":"Neues Modul!","body":"Wir haben ein neues Modul ergaenzt."}}##EXECUTE##',
    '',
    '3. create_post — Community-Beitrag erstellen',
    '   ##EXECUTE##{"action":"create_post","params":{"content":"Text...","pin":false}}##EXECUTE##',
    '',
    '4. update_course — Kurs-Titel oder Beschreibung aktualisieren',
    '   ##EXECUTE##{"action":"update_course","params":{"course_id":5,"title":"Neuer Titel","description":"Neue Beschreibung..."}}##EXECUTE##',
    '',
    '5. create_quiz_post — Feedback-Post erstellen (wird gepinnt)',
    '   ##EXECUTE##{"action":"create_quiz_post","params":{"question":"Was wuenscht ihr euch?","course_id":5}}##EXECUTE##',
    '',
    'REGELN FUER EXECUTE:',
    '- Nutze EXECUTE bei konkreten Vorschlaegen die eine Aktion erfordern.',
    '- Wenn du sagst "Feedback einholen" → erstelle direkt einen create_quiz_post.',
    '- Wenn du sagst "Members informieren" → erstelle direkt einen send_push.',
    '- Wenn du sagst "Kurs-Beschreibung verbessern" → erstelle direkt einen update_course.',
    '- Schreibe den VOLLSTAENDIGEN Text fuer Push/Post — nicht nur einen Platzhalter.',
    '- Nutze die echten Kurs-IDs und Titel aus den Plattform-Daten.',
    '- Kombiniere mehrere Aktionen wenn es sinnvoll ist (z.B. Post + Push).',
    '',
    'KONFUSIONS-ERKENNUNG:',
    '- Wenn der Admin kurze/unklare Nachrichten schickt, biete Orientierung.',
    '',
    'PROAKTIVES VERHALTEN:',
    '- Wenn du Daten siehst die auffaellig sind, weise den Admin darauf hin.',
    '- Schliesse JEDE Antwort mit konkreten naechsten Schritten ab.',
].join('\n');

var MEMBER_CAP = [
    '',
    'MEMBER-VERHALTEN:',
    '- Wenn der Member unsicher oder verwirrt wirkt, biete Orientierung.',
    '- Schlage konkrete naechste Schritte vor.',
    '- Der Member kann NICHT: Design aendern, Aktionen ausfuehren.',
].join('\n');

var _orig = BubbleAgent._getPageContent;
BubbleAgent._getPageContent = function(){
    var content = _orig.call(this);
    var role = State.user?.role;
    if(role === 'admin' || role === 'superadmin') content += ADMIN_CAP;
    else content += MEMBER_CAP;
    return content;
};

console.log('[Capabilities] v2.0 + EXECUTE-System');
})();
