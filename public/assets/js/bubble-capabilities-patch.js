/**
 * glulando — Bubble Prompt Capabilities Patch v1.0
 * Injiziert Admin-Capabilities in den System-Prompt der KI.
 * Damit die KI weiss was sie direkt ausfuehren kann (Posts loeschen, Farbe aendern etc.)
 * und nicht "das kann ich nicht" antwortet.
 *
 * Patcht BubbleChatController.message indirekt:
 * Fuegt einen context-Block zum POST /bubble/message hinzu.
 */
(function(){
if(typeof BubbleAgent==='undefined') return;

var ADMIN_CAPABILITIES = [
    'DEINE FAEHIGKEITEN (was du DIREKT ausfuehren kannst):',
    '- Community-Beitraege loeschen, pinnen/entpinnen (sage: "Ich zeige dir deine Beitraege, waehle welchen du loeschen moechtest")',
    '- Kommentare loeschen',
    '- Bubble-Farbe aendern (sage: "Sicher! Welche Farbe moechtest du?")',
    '- Bubble-Name aendern (sage: "Wie soll ich heissen?")',
    '- Dark/Light Mode umschalten',
    '- Chat-Verlauf loeschen',
    '- Zu jeder Plattform-Seite navigieren',
    '- Erinnerungen setzen ("Erinner mich morgen um 9")',
    '',
    'WICHTIG: Wenn der Admin dich bittet etwas zu loeschen, zu pinnen, oder zu aendern — sage NICHT "das kann ich nicht".',
    'Sage stattdessen etwas wie: "Ich zeige dir die letzten Beitraege, waehle welchen du loeschen moechtest."',
    'Die Aktion wird automatisch vom System ausgefuehrt wenn der Admin es bestaetigt.',
    '',
    'Wenn der Admin fragt "loesch meinen Beitrag" — antworte mit einer Bestaetigung und biete ##ACTIONS## an:',
    '##ACTIONS##[{"label":"Meine Beitraege zeigen","action":"followup","target":"Zeig meine Beitraege"},{"label":"Zur Community","action":"navigate","target":"/feed"}]##ACTIONS##',
].join('\n');

var MEMBER_CAPABILITIES = [
    'DEINE FAEHIGKEITEN:',
    '- Erinnerungen setzen ("Erinner mich morgen um 9")',
    '- Zu Seiten navigieren (Kurse, Community, Dashboard)',
    '- Habits vorschlagen und tracken',
    '- Buddy-Verbindungen vorschlagen',
].join('\n');

// Patch: send() — capabilities als context.capabilities mitsenden
var _origSend = BubbleAgent.send;
BubbleAgent.send = async function(text){
    if(!text?.trim() || this._sending) return;

    // Intent-Check (Admin-Actions, Commands etc. greifen VOR dem KI-Call)
    var intent = this.detectIntent(text);
    if(intent) return _origSend.call(this, text);

    // Kein lokaler Intent → geht an KI → Capabilities injizieren
    var isAdmin = State.user?.role === 'admin' || State.user?.role === 'superadmin';
    var isHome = this.mode === 'home';
    var input = document.getElementById(isHome ? 'ba-home-input' : 'ba-feat-input');
    if(input) input.value = '';
    var top = document.querySelector('.ba-home-top');
    if(top && isHome) top.classList.add('ba-top-compact');

    if(!isHome && !this.panelOpen) this.togglePanel();

    var msgs = this._getMsgs();
    if(msgs) msgs.innerHTML += '<div class="ba-msg ba-msg-user">' + H.esc(text) + '</div>';
    if(msgs) msgs.innerHTML += '<div class="ba-msg ba-msg-ai ba-typing" id="ba-typ"><span></span><span></span><span></span></div>';
    this._scrollToBottom(msgs);
    this.setState('thinking');
    this._sending = true;

    try {
        var ctx = {
            type: this._getPageType(),
            page: location.pathname,
            page_title: document.title || '',
            page_content: this._getPageContent(),
            capabilities: isAdmin ? ADMIN_CAPABILITIES : MEMBER_CAPABILITIES,
        };
        var res = await API.post('/bubble/message', { message: text, context: ctx });
        document.getElementById('ba-typ')?.remove();
        if(res?.message){
            this.setState('speaking');
            var html = typeof renderMarkdown === 'function' ? renderMarkdown(res.message) : H.esc(res.message);
            if(msgs) msgs.innerHTML += '<div class="ba-msg ba-msg-ai">' + html + '</div>';
            this._scrollToBottom(msgs);
            setTimeout(function(){ BubbleAgent.setState('idle'); }, 2000);
        } else {
            if(msgs) msgs.innerHTML += '<div class="ba-msg ba-msg-ai" style="opacity:.5">Keine Antwort.</div>';
            this._scrollToBottom(msgs);
            this.setState('idle');
        }
    } catch(e) {
        document.getElementById('ba-typ')?.remove();
        this.setState('idle');
    }
    this._sending = false;
};

console.log('[Capabilities] Prompt Capabilities Patch geladen');
})();
