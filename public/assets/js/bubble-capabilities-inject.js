/**
 * glulando — Bubble Capabilities Inject v1.0
 * Injiziert Admin-Capabilities in _getPageContent().
 * Die KI liest den Seiteninhalt und sieht darin auch ihre Faehigkeiten.
 * Kein send()-Override noetig → keine Konflikte mit anderen Patches.
 */
(function(){
if(typeof BubbleAgent==='undefined') return;

var ADMIN_CAP = [
    '',
    'BUBBLE-FAEHIGKEITEN (Aktionen die du ausfuehren kannst):',
    '- Community-Beitraege loeschen, pinnen (User sagt "loesch meinen Beitrag" und bekommt eine Auswahl)',
    '- Bubble-Farbe und Name aendern',
    '- Dark/Light Mode umschalten',
    '- Chat-Verlauf loeschen',
    '- Zu jeder Plattform-Seite navigieren',
    '- Erinnerungen setzen',
    'WICHTIG: Sage NIE "das kann ich nicht" wenn der Admin eine dieser Aktionen anfragt.',
    'Sage stattdessen: "Klar! Ich zeige dir deine Beitraege — waehle welchen du loeschen moechtest."',
    'Die Aktion wird automatisch vom System ausgefuehrt.',
].join('\n');

var _orig = BubbleAgent._getPageContent;
BubbleAgent._getPageContent = function(){
    var content = _orig.call(this);
    var isAdmin = State.user?.role === 'admin' || State.user?.role === 'superadmin';
    if(isAdmin) content += ADMIN_CAP;
    return content;
};

console.log('[Capabilities] Inject geladen');
})();
