/**
 * admin-home-execute-prompt.js v3.1
 * v3.1: EXECUTE_BLOCK wird bei ALLEN Admin-Home Nachrichten injiziert,
 *        nicht nur bei admin_full_analysis. Admin kann einfach tippen
 *        "Erstelle mir ein Fitness-Business" und die KI weiss Bescheid.
 * Laedt NACH admin-home-smart-actions.js + bubble-agent-executor.js
 */
(function(){

var EXECUTE_BLOCK = [
'','AKTIVE AENDERUNGEN (nur fuer Admins):',
'FORMAT: ##EXECUTE##{"action":"...","params":{...}}##EXECUTE##',
'Der Admin sieht Vorschau + Bestaetigen/Ueberspringen Buttons.',
'',
'AKTIONEN:',
'- update_course: {course_id, title?, description?}',
'- toggle_course_status: {course_id, status:"published"|"draft"}',
'- update_lesson: {lesson_id, title?, description?, drip_days?}',
'- update_landing_page: {page_id, headline?, subheadline?, cta_text?}',
'- update_webinar: {webinar_id, title?, description?, cta_text?, offer_price?}',
'- update_quiz: {quiz_id, title?, description?}',
'- add_quiz_question: {quiz_id, question, options:["A","B","C","D"], correct_index:0}',
'- update_funnel_step: {step_id, title?, push_title?, push_body?}',
'- create_post: {content, pin?}',
'- send_push: {title, body}',
'',
'BUSINESS BUILDER — KOMPLETTES BUSINESS AUF EINEN BEFEHL:',
'Wenn der Admin sagt "erstelle mir ein Business/Funnel/Kurs komplett" oder',
'"baue mir alles auf" oder aehnliches, nutze den Business Builder:',
'##EXECUTE##{"action":"build_business","params":{"niche":"...","goal":"...","price":"297","chapters":5,"voice_provider":"google","description":"..."}}##EXECUTE##',
'Erstellt ALLES: Videokurs (KI-vertont!) + Webinar + Funnel (A/B Split) + Landing Pages (KI-Texte + Bilder) + Push + E-Mails.',
'Bevor du den Builder vorschlaegst, frage kurz:',
'1. Nische/Thema (z.B. Fitness, Coaching, Marketing)',
'2. Ziel (Kunden gewinnen, Produkt verkaufen, Leads sammeln)',
'3. Preispunkt (z.B. 297 EUR)',
'4. Anzahl Videolektionen (Standard: 5)',
'5. Stimme (google=kostenguenstig, cartesia=premium, elevenlabs=beste)',
'Dann schlage den Builder mit konkreten Parametern vor.',
'','REGELN: Max 2 Execute-Bloecke. Erst erklaeren, dann vorschlagen.'
].join('\n');

/* ── API.post patchen — ALLE Admin-Home Nachrichten ── */
var _origPost = API.post;
API.post = function(url, data){
    if(url === '/bubble/message' && location.pathname === '/admin/home'){
        var ctxType = data?.context?.type || '';
        /* Nur fuer Admin-Dashboard-Nachrichten (normaler Chat + Analyse) */
        if(ctxType === 'admin_dashboard' || ctxType === 'admin_full_analysis' ||
           ctxType === 'admin_explore' || ctxType === 'admin_analysis'){
            if(data.context && data.context.page_content){
                data.context.page_content += '\n\n' + EXECUTE_BLOCK;
            } else if(data.context){
                data.context.page_content = (data.context.page_content||'') + '\n\n' + EXECUTE_BLOCK;
            }
        }
    }
    return _origPost.apply(this, arguments);
};

/* ── Business Builder mit Live-Progress ── */
async function runBusinessBuilder(params){
    var msgs = document.getElementById('ah-msgs');
    if(!msgs) return;

    var STEPS = [
        {id:'plan',    text:'Blueprint (RAG + KI)...'},
        {id:'course',  text:'Videokurs: Skripte + Vertonung + Upload...'},
        {id:'webinar', text:'Webinar + CTA + Angebot...'},
        {id:'funnel',  text:'Funnel: Template + A/B Split + Seiten...'},
        {id:'content', text:'KI-Texte + Bilder f\u00fcr alle Seiten...'},
        {id:'push',    text:'Push-Nachrichten...'},
        {id:'emails',  text:'E-Mail-Sequenz...'}
    ];

    var prog = document.createElement('div');
    prog.className = 'ah-msg ah-msg-ai';
    prog.id = 'ah-bb-progress';
    var stepsHtml = STEPS.map(function(s){
        return '<div class="ah-bb-step" id="bb-'+s.id+'">' +
            '<span class="ah-bb-ico">&#9711;</span> '+s.text+'</div>';
    }).join('');
    prog.innerHTML = '<div class="ah-dot"></div><div class="ah-bub"><div class="ah-bb-prog">' +
        '<div class="ah-bb-title">&#128640; Business Builder</div>' +
        '<div class="ah-bb-sub">Dein komplettes Business wird erstellt...</div>' +
        '<div class="ah-bb-steps">'+stepsHtml+'</div></div></div>';
    msgs.appendChild(prog);
    msgs.scrollTop = msgs.scrollHeight;

    function markStep(id, ok, detail){
        var el = document.getElementById('bb-'+id);
        if(!el) return;
        var ico = el.querySelector('.ah-bb-ico');
        if(ok){
            ico.innerHTML = '&#9989;';
            ico.style.color = '#22c55e';
            if(detail) el.innerHTML = ico.outerHTML+' '+detail;
        } else {
            ico.innerHTML = '&#9888;';
            ico.style.color = '#ef4444';
        }
    }
    function activateStep(id){
        var el = document.getElementById('bb-'+id);
        if(!el) return;
        var ico = el.querySelector('.ah-bb-ico');
        ico.innerHTML = '&#9203;';
        ico.className = 'ah-bb-ico ah-bb-spin';
        msgs.scrollTop = msgs.scrollHeight;
    }

    try {
        activateStep('plan');
        var plan = await API.post('/admin/business-builder/plan', params);
        if(!plan?.job_id) throw new Error('Blueprint fehlgeschlagen');
        var bp = plan.blueprint || {};
        markStep('plan', true, 'Blueprint: <b>'+H.esc(bp.business_name||bp.niche||'Business')+'</b> (~'+(plan.credits?.estimated||50)+' Credits)');

        activateStep('course');
        var pollId = setInterval(async function(){
            try {
                var p = await API.get('/admin/business-builder/progress/'+plan.job_id);
                if(!p) return;
                var r = p.results || {};
                if(r.course_id) markStep('course', true, (r.videos_created||'?')+' Videos ('+H.esc(r.voice_provider||'google')+')');
                if(r.webinar_id){ markStep('webinar', true, 'Webinar erstellt'); activateStep('funnel'); }
                if(r.funnel_id){ markStep('funnel', true, (r.funnel_steps||'?')+' Steps ('+H.esc(r.funnel_type||'')+')'); activateStep('content'); }
                if(r.pages_enriched) markStep('content', true, r.pages_enriched+' Seiten + '+(r.images_generated||0)+' Bilder');
                if(r.push_created){ markStep('push', true, 'Push aktiv'); activateStep('emails'); }
                if(r.emails_created) markStep('emails', true, r.emails_created+' E-Mails');
                if(r.course_error) markStep('course', false);
                msgs.scrollTop = msgs.scrollHeight;
            } catch(_){}
        }, 3000);

        var result = await API.post('/admin/business-builder/execute', {job_id: plan.job_id});
        clearInterval(pollId);

        var r = result?.results || {};
        if(r.course_id) markStep('course', true, (r.videos_created||'?')+' Videos ('+H.esc(r.voice_provider||'google')+')');
        if(r.webinar_id) markStep('webinar', true, 'Webinar erstellt');
        if(r.funnel_id) markStep('funnel', true, (r.funnel_steps||'?')+' Steps');
        if(r.pages_enriched) markStep('content', true, r.pages_enriched+' Seiten + '+(r.images_generated||0)+' Bilder');
        if(r.push_created) markStep('push', true, 'Push aktiv');
        if(r.emails_created) markStep('emails', true, r.emails_created+' E-Mails');

        var links = '<div class="ah-bb-result">';
        links += '<div class="ah-bb-done">&#127881; Dein Business ist fertig!</div>';
        if(r.course_id) links += '<a href="#" onclick="Router.navigate(\'/admin/courses\');return false">&#128218; Kurs</a>';
        if(r.webinar_id) links += '<a href="#" onclick="Router.navigate(\'/admin/webinars\');return false">&#127909; Webinar</a>';
        if(r.funnel_id) links += '<a href="#" onclick="Router.navigate(\'/admin/funnels\');return false">&#128640; Funnel</a>';
        links += '<a href="#" onclick="Router.navigate(\'/admin/landing-pages\');return false">&#128196; Seiten</a>';
        links += '<div class="ah-bb-credits">Credits verbleibend: '+(result?.credits_remaining||'?')+'</div>';
        links += '<div class="ah-bb-next">&#9889; N\u00e4chster Schritt: Bezahlanbieter einrichten + Traffic senden</div>';
        links += '</div>';
        prog.querySelector('.ah-bub').innerHTML += links;

    } catch(e){
        if(typeof pollId !== 'undefined') clearInterval(pollId);
        prog.querySelector('.ah-bub').innerHTML +=
            '<div style="color:#ef4444;font-size:12px;margin-top:8px">&#9888; '+H.esc(e?.message||'Fehler')+'</div>';
    }
    msgs.scrollTop = msgs.scrollHeight;
}

/* ── Click Handler ── */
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
        '<span class="ba-exec-loading">&#128640; Startet...</span>';
    runBusinessBuilder(data.params || {});
}, true);

/* ── ##EXECUTE## Scanner ── */
function scanExecuteBlocks(){
    if(location.pathname !== '/admin/home') return;
    if(!window._agentExecutor) return;
    document.querySelectorAll('#ah-msgs .ah-msg-ai').forEach(function(msg){
        if(msg.classList.contains('ba-exec-scanned')) return;
        var bub = msg.querySelector('.ah-bub');
        if(!bub || bub.innerHTML.indexOf('EXECUTE') === -1) return;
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
'.ah-bb-title{font-weight:700;font-size:15px;margin-bottom:2px}',
'.ah-bb-sub{font-size:11px;color:#94a3b8;margin-bottom:10px}',
'.ah-bb-step{padding:5px 0;font-size:12px;line-height:1.5;display:flex;align-items:center;gap:6px}',
'.ah-bb-ico{font-size:14px;flex-shrink:0;width:18px;text-align:center}',
'@keyframes bbSpin{0%{opacity:.4}50%{opacity:1}100%{opacity:.4}}',
'.ah-bb-spin{animation:bbSpin 1.2s ease-in-out infinite}',
'.ah-bb-result{display:flex;flex-wrap:wrap;gap:6px;margin-top:12px;padding-top:10px;border-top:1px solid #e2e8f0}',
'.ah-bb-done{width:100%;font-weight:700;font-size:14px;color:#22c55e;margin-bottom:4px}',
'.ah-bb-result a{padding:6px 14px;border-radius:16px;font-size:12px;font-weight:600;',
'background:#eef2ff;color:#4f46e5;text-decoration:none;border:1px solid #c7d2fe;transition:all .15s}',
'.ah-bb-result a:hover{background:#e0e7ff;transform:translateY(-1px)}',
'.ah-bb-credits{width:100%;font-size:11px;color:#94a3b8;margin-top:4px}',
'.ah-bb-next{width:100%;font-size:12px;color:#f59e0b;font-weight:600;margin-top:6px;',
'padding:8px 12px;background:#fffbeb;border-radius:8px;border:1px solid #fde68a}',
'@media(max-width:640px){.ah-bb-result a{flex:1;text-align:center}}'
].join('\n');
if(document.getElementById('ah-bb-css')) document.getElementById('ah-bb-css').remove();
document.head.appendChild(css);

console.log('[ExecutePrompt] v3.1 \u2014 Business Builder immer verf\u00fcgbar');
})();
