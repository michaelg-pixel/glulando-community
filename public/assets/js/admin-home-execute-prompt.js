/**
 * admin-home-execute-prompt.js v1.0
 * Fuegt ##EXECUTE## Instruktionen zum Smart-Actions Prompt hinzu.
 * Patcht buildPrompt NACH admin-home-smart-actions.js
 * Die KI weiss dann, dass sie aktiv Aenderungen vorschlagen kann.
 */
(function(){

var EXECUTE_BLOCK = [
'',
'AKTIVE AENDERUNGEN — Du kannst dem Admin konkrete Aenderungen vorschlagen.',
'Nutze ##EXECUTE## Bloecke wenn die Analyse ein Problem zeigt und du eine Loesung hast.',
'Der Admin sieht eine Vorschau und muss bestaetigen bevor es ausgefuehrt wird.',
'',
'FORMAT: ##EXECUTE##{"action":"ACTION_NAME","params":{...}}##EXECUTE##',
'',
'VERFUEGBARE AKTIONEN:',
'- update_course: Kurs aendern. params: {course_id, title?, description?}',
'- toggle_course_status: Kurs live/Entwurf. params: {course_id, status:"published"|"draft"}',
'- update_lesson: Lektion bearbeiten. params: {lesson_id, title?, description?, drip_days?}',
'- update_landing_page: LP aendern. params: {page_id, headline?, subheadline?, cta_text?, meta_title?}',
'- update_webinar: Webinar aendern. params: {webinar_id, title?, description?, cta_text?, cta_button_text?, offer_title?, offer_price?}',
'- update_quiz: Quiz aendern. params: {quiz_id, title?, description?, pass_percent?}',
'- add_quiz_question: Frage hinzufuegen. params: {quiz_id, question, options:["A","B","C","D"], correct_index:0}',
'- update_funnel_step: Funnel-Step aendern. params: {step_id, title?, push_title?, push_body?}',
'- create_post: Community-Post erstellen. params: {content, space_id?, pin?}',
'- send_push: Push senden. params: {title, body, url?}',
'- pin_post: Post pinnen. params: {post_id}',
'',
'BEISPIEL — Kurs-Titel optimieren:',
'Dein Kurs "Modul 1" hat einen generischen Titel. Vorschlag:',
'##EXECUTE##{"action":"update_course","params":{"course_id":5,"title":"Dein erster Schritt zum Erfolg","description":"In diesem Modul lernst du..."}}##EXECUTE##',
'',
'REGELN:',
'- NUR vorschlagen wenn die Daten ein konkretes Problem zeigen.',
'- IMMER zuerst erklaeren WARUM die Aenderung sinnvoll ist.',
'- NIEMALS ohne Kontext aendern. IDs muessen aus den Daten oben kommen.',
'- Max 2 Execute-Bloecke pro Antwort.',
'- Zusaetzlich kannst du ##ACTIONS## Followup-Buttons anbieten.'
].join('\n');

/* ── Patch: EXECUTE_BLOCK an den Prompt-Kontext anhaengen ── */
var _origPost = API.post;
API.post = function(url, data){
    if(url === '/bubble/message' && data?.context?.type === 'admin_full_analysis'){
        if(data.context.page_content){
            data.context.page_content += '\n\n' + EXECUTE_BLOCK;
        }
        if(data.message){
            data.message += '\n\n' + EXECUTE_BLOCK;
        }
    }
    return _origPost.apply(this, arguments);
};

/* ── Observer: ##EXECUTE## Bloecke im ah-msgs parsen ── */
function scanExecuteBlocks(){
    if(location.pathname !== '/admin/home') return;
    if(!window._agentExecutor) return;

    document.querySelectorAll('#ah-msgs .ah-msg-ai').forEach(function(msg){
        if(msg.classList.contains('ba-exec-scanned')) return;
        var bub = msg.querySelector('.ah-bub');
        if(!bub) return;
        var html = bub.innerHTML;
        if(html.indexOf('EXECUTE') === -1) return;

        msg.classList.add('ba-exec-scanned');
        var parsed = window._agentExecutor.parseAndInject(html);
        if(parsed.hasActions) bub.innerHTML = parsed.html;
    });
}

var _execObs = new MutationObserver(function(){ scanExecuteBlocks(); });
_execObs.observe(document.body, {childList:true, subtree:true});
setInterval(scanExecuteBlocks, 1000);

console.log('[ExecutePrompt] v1.0 \u2014 KI kann aktiv Aenderungen vorschlagen');
})();
