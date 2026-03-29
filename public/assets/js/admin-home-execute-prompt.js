/**
 * admin-home-execute-prompt.js v2.0
 * v2.0: + Business Builder — KI kann komplettes Business erstellen
 * Fuegt ##EXECUTE## Instruktionen zum Smart-Actions Prompt hinzu.
 * Laedt NACH admin-home-smart-actions.js + bubble-agent-executor.js
 */
(function(){

var EXECUTE_BLOCK = [
'',
'AKTIVE AENDERUNGEN — Du kannst dem Admin konkrete Aenderungen vorschlagen.',
'Der Admin sieht eine Vorschau und muss bestaetigen bevor es ausgefuehrt wird.',
'',
'FORMAT: ##EXECUTE##{"action":"ACTION_NAME","params":{...}}##EXECUTE##',
'',
'VERFUEGBARE AKTIONEN:',
'- update_course: params: {course_id, title?, description?}',
'- toggle_course_status: params: {course_id, status:"published"|"draft"}',
'- update_lesson: params: {lesson_id, title?, description?, drip_days?}',
'- update_landing_page: params: {page_id, headline?, subheadline?, cta_text?}',
'- update_webinar: params: {webinar_id, title?, description?, cta_text?, offer_title?, offer_price?}',
'- update_quiz: params: {quiz_id, title?, description?, pass_percent?}',
'- add_quiz_question: params: {quiz_id, question, options:["A","B","C","D"], correct_index:0}',
'- update_funnel_step: params: {step_id, title?, push_title?, push_body?}',
'- create_post: params: {content, space_id?, pin?}',
'- send_push: params: {title, body, url?}',
'',
'SPEZIAL — KOMPLETTES BUSINESS ERSTELLEN:',
'Wenn der Admin ein komplett neues Business/Funnel/Produkt aufbauen will,',
'biete den Business Builder an. Er erstellt ALLES automatisch:',
'Videokurs + Webinar + Landing Pages + Funnel + Push + E-Mails.',
'Nutze dafuer diese Action:',
'##EXECUTE##{"action":"build_business","params":{"niche":"...","goal":"...","price":"297","description":"..."}}##EXECUTE##',
'Die params muessen aus dem Gespraech extrahiert werden.',
'Frage vorher: Nische, Ziel, Preispunkt. Dann schlage den Builder vor.',
'',
'REGELN:',
'- IDs muessen aus den Plattform-Daten kommen.',
'- Max 2 Execute-Bloecke pro Antwort.',
'- IMMER zuerst erklaeren WARUM.',
].join('\n');

/* ── API.post patchen ── */
var _origPost = API.post;
API.post = function(url, data){
    if(url === '/bubble/message' && data?.context?.type === 'admin_full_analysis'){
        if(data.context.page_content)
            data.context.page_content += '\n\n' + EXECUTE_BLOCK;
        if(data.message)
            data.message += '\n\n' + EXECUTE_BLOCK;
    }
    return _origPost.apply(this, arguments);
};

/* ── Business Builder Handler ── */
async function runBusinessBuilder(params){
    var msgs = document.getElementById('ah-msgs');
    if(!msgs) return;

    /* Progress-Anzeige */
    var prog = document.createElement('div');
    prog.className = 'ah-msg ah-msg-ai';
    prog.id = 'ah-bb-progress';
    prog.innerHTML = '<div class="ah-dot"></div><div class="ah-bub">' +
        '<div class="ah-bb-prog">' +
        '<div class="ah-bb-title">&#128640; Business Builder</div>' +
        '<div class="ah-bb-steps">' +
        '<div class="ah-bb-step" id="bb-s1">&#9203; Blueprint erstellen...</div>' +
        '</div></div></div>';
    msgs.appendChild(prog);
    msgs.scrollTop = msgs.scrollHeight;

    try {
        /* Step 1: Plan */
        var plan = await API.post('/admin/business-builder/plan', params);
        if(!plan?.job_id){ throw new Error('Plan fehlgeschlagen'); }

        var bp = plan.blueprint || {};
        document.getElementById('bb-s1').innerHTML =
            '&#9989; Blueprint: ' + H.esc(bp.business_name || 'Business') +
            ' (~' + (plan.credits?.estimated || 20) + ' Credits)';

        /* Vorschau zeigen */
        var preview = '<div class="ah-bb-step" id="bb-s2">&#9889; Erstelle: ';
        var items = [];
        if(bp.course) items.push('Kurs');
        if(bp.webinar) items.push('Webinar');
        if(bp.pages) items.push('3 Landing Pages');
        items.push('Funnel', 'Push', 'E-Mails');
        preview += items.join(' + ') + '...</div>';
        document.querySelector('.ah-bb-steps').innerHTML += preview;
        msgs.scrollTop = msgs.scrollHeight;

        /* Step 2: Execute */
        var result = await API.post('/admin/business-builder/execute', {job_id: plan.job_id});
        document.getElementById('bb-s2').innerHTML = '&#9989; Alles erstellt!';

        /* Ergebnis-Links */
        var r = result?.results || {};
        var links = '<div class="ah-bb-result">';
        if(r.course_id)  links += '<a href="#" onclick="Router.navigate(\'/admin/courses\');return false">&#128218; Kurs \u00f6ffnen</a>';
        if(r.webinar_id) links += '<a href="#" onclick="Router.navigate(\'/admin/webinars\');return false">&#127909; Webinar \u00f6ffnen</a>';
        if(r.funnel_id)  links += '<a href="#" onclick="Router.navigate(\'/admin/funnels\');return false">&#128640; Funnel \u00f6ffnen</a>';
        links += '<div class="ah-bb-credits">Credits verbleibend: ' +
            (result?.credits_remaining || '?') + '</div>';
        links += '</div>';
        prog.querySelector('.ah-bub').innerHTML += links;

    } catch(e){
        var s2 = document.getElementById('bb-s2');
        if(s2) s2.innerHTML = '&#9888; Fehler: ' + (e?.message || 'Unbekannt');
        else prog.querySelector('.ah-bub').innerHTML +=
            '<div style="color:#ef4444;font-size:12px;margin-top:8px">&#9888; ' +
            H.esc(e?.message || 'Fehler') + '</div>';
    }
    msgs.scrollTop = msgs.scrollHeight;
}

/* ── Click Handler: build_business Execute-Karten ── */
document.addEventListener('click', function(e){
    var goBtn = e.target.closest('.ba-exec-go');
    if(!goBtn) return;
    var card = goBtn.closest('.ba-exec-card');
    if(!card) return;
    var data;
    try { data = JSON.parse(card.dataset.exec); } catch(_){ return; }
    if(data.action !== 'build_business') return;

    e.stopImmediatePropagation();
    e.preventDefault();
    card.querySelector('.ba-exec-btns').innerHTML =
        '<span class="ba-exec-loading">&#128640; Business Builder startet...</span>';
    runBusinessBuilder(data.params || {});
}, true);

/* ── ##EXECUTE## Scanner ── */
function scanExecuteBlocks(){
    if(location.pathname !== '/admin/home') return;
    if(!window._agentExecutor) return;
    document.querySelectorAll('#ah-msgs .ah-msg-ai').forEach(function(msg){
        if(msg.classList.contains('ba-exec-scanned')) return;
        var bub = msg.querySelector('.ah-bub');
        if(!bub) return;
        if(bub.innerHTML.indexOf('EXECUTE') === -1) return;
        msg.classList.add('ba-exec-scanned');
        var parsed = window._agentExecutor.parseAndInject(bub.innerHTML);
        if(parsed.hasActions) bub.innerHTML = parsed.html;
    });
}
var _eo = new MutationObserver(function(){ scanExecuteBlocks(); });
_eo.observe(document.body, {childList:true, subtree:true});
setInterval(scanExecuteBlocks, 1000);

/* ── CSS ── */
var css = document.createElement('style');
css.id = 'ah-bb-css';
css.textContent = [
    '.ah-bb-prog{font-size:13px}',
    '.ah-bb-title{font-weight:700;font-size:14px;margin-bottom:8px}',
    '.ah-bb-step{padding:4px 0;font-size:12px;line-height:1.5}',
    '.ah-bb-result{display:flex;flex-wrap:wrap;gap:6px;margin-top:10px}',
    '.ah-bb-result a{padding:6px 14px;border-radius:16px;font-size:12px;',
    'font-weight:600;background:#eef2ff;color:#4f46e5;text-decoration:none;',
    'border:1px solid #c7d2fe;transition:all .15s}',
    '.ah-bb-result a:hover{background:#e0e7ff}',
    '.ah-bb-credits{width:100%;font-size:11px;color:#94a3b8;margin-top:6px}'
].join('\n');
if(document.getElementById('ah-bb-css')) document.getElementById('ah-bb-css').remove();
document.head.appendChild(css);

/* build_business in ACTION_META registrieren */
if(window._agentExecutor){
    var origParse = window._agentExecutor.parseAndInject;
    /* Sicherstellen dass build_business als Karte gerendert wird */
}

console.log('[ExecutePrompt] v2.0 \u2014 + Business Builder');
})();
