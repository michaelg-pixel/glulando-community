/**
 * glulando — Bubble Capabilities Inject v2.1
 * v2.1: + Funnel-Actions (analyze, step-edit, landing-page-edit)
 * v2.0: + EXECUTE-Aktionen — KI kann Plattform-Aktionen ausfuehren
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
    '- Funnels analysieren und deren Steps/Landing Pages direkt bearbeiten',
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
    '1. send_push — Push an ALLE Members',
    '   ##EXECUTE##{"action":"send_push","params":{"title":"Titel","body":"Text","url":"/dashboard"}}##EXECUTE##',
    '',
    '2. send_push_course — Push an Kurs-Teilnehmer',
    '   ##EXECUTE##{"action":"send_push_course","params":{"course_id":5,"title":"Neu!","body":"Text"}}##EXECUTE##',
    '',
    '3. create_post — Community-Beitrag erstellen',
    '   ##EXECUTE##{"action":"create_post","params":{"content":"Text...","pin":false}}##EXECUTE##',
    '',
    '4. update_course — Kurs aktualisieren',
    '   ##EXECUTE##{"action":"update_course","params":{"course_id":5,"title":"Neuer Titel"}}##EXECUTE##',
    '',
    '5. create_quiz_post — Feedback-Post (gepinnt)',
    '   ##EXECUTE##{"action":"create_quiz_post","params":{"question":"Was wuenscht ihr?","course_id":5}}##EXECUTE##',
    '',
    '6. analyze_funnel — Funnel-Daten laden (Steps, Landing Pages, Metriken)',
    '   ##EXECUTE##{"action":"analyze_funnel","params":{"funnel_id":ID}}##EXECUTE##',
    '   Liefert: alle Steps mit IDs, verknuepfte Landing Pages mit Headlines/CTAs/Views/Conversions',
    '',
    '7. update_funnel_step — Step-Daten aendern (Titel, Push-Texte, Email-Tags)',
    '   ##EXECUTE##{"action":"update_funnel_step","params":{"step_id":ID,"title":"Neuer Titel","push_title":"Push","push_body":"Text"}}##EXECUTE##',
    '',
    '8. update_landing_page — Landing Page bearbeiten (Headline, CTA, Body, SEO)',
    '   ##EXECUTE##{"action":"update_landing_page","params":{"step_id":ID,"headline":"Neue Headline","subheadline":"Sub","cta_text":"Jetzt kaufen"}}##EXECUTE##',
    '   Auch moeglich: body_html, meta_title, meta_description, optin_headline, optin_button_text',
    '',
    'EXECUTE-REGELN:',
    '- Bei konkreten Vorschlaegen → direkt ##EXECUTE## Block einfuegen.',
    '- Schreibe VOLLSTAENDIGE Texte — keine Platzhalter.',
    '- Nutze echte IDs aus den Plattform-Daten.',
    '- Kombiniere mehrere Aktionen wenn sinnvoll.',
    '- Fuer Funnel-Optimierung: Erst analyze_funnel, dann update_funnel_step/update_landing_page.',
    '',
    'PROAKTIVES VERHALTEN:',
    '- Auffaellige Daten → Admin darauf hinweisen.',
    '- Jede Antwort mit konkreten naechsten Schritten abschliessen.',
].join('\n');

var MEMBER_CAP = [
    '',
    'MEMBER-VERHALTEN:',
    '- Wenn der Member unsicher wirkt, biete Orientierung.',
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

console.log('[Capabilities] v2.1 + Funnel-Actions');
})();
