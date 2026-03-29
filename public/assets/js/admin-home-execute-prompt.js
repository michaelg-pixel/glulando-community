/**
 * admin-home-execute-prompt.js v4.0
 * v4.0: + Webinar-Video, 3D-Produktbild, Digistore24, KI-Call im Progress
 * Laedt NACH admin-home-smart-actions.js + bubble-agent-executor.js
 */
(function(){

var EXECUTE_BLOCK = [
'','AKTIVE AENDERUNGEN (nur fuer Admins):',
'FORMAT: ##EXECUTE##{"action":"...","params":{...}}##EXECUTE##',
'',
'AKTIONEN: update_course, toggle_course_status, update_lesson, update_landing_page,',
'update_webinar, update_quiz, add_quiz_question, update_funnel_step, create_post, send_push',
'',
'BUSINESS BUILDER — KOMPLETTES BUSINESS AUF EINEN BEFEHL:',
'##EXECUTE##{"action":"build_business","params":{',
'  "niche":"...","goal":"...","price":"297","description":"...",',
'  "chapters":5,"voice_provider":"google","webinar_minutes":60,',
'  "product_image":true,"ki_call":true',
'}}##EXECUTE##',
'',
'Erstellt ALLES automatisch:',
'- Videokurs (KI-Skripte + TTS-vertont + Bunny-Upload + Untertitel)',
'- Webinar-VIDEO (KI-Skript + Vertonung + Render + Untertitel)',
'- 3D-Produktbild (KI-generiert, als Kurs-Thumbnail)',
'- Funnel (12 Templates, A/B Split, Landing Pages mit KI-Texten + Bildern)',
'- Push-Nachrichten + E-Mail-Sequenz',
'- KI-Call Automation (ruft Nicht-Kaeufer automatisch an)',
'- Digistore24-Verknuepfung am Kurs',
'',
'Parameter erklaert:',
'- chapters: Anzahl Videolektionen (3-15, Standard 5)',
'- voice_provider: google|cartesia|elevenlabs|openai',
'- webinar_minutes: 10-120 (Standard 60)',
'- product_image: true/false (3D-Produktbild generieren)',
'- ki_call: true/false (automatischer KI-Anruf bei Nicht-Kauf)',
'',
'Frage den Admin nach: Nische, Ziel, Preis, Lektionen, Webinar-Laenge, Stimme.',
'','REGELN: Max 2 Execute-Bloecke. Erst erklaeren, dann vorschlagen.'
].join('\n');

var _origPost = API.post;
API.post = function(url, data){
    if(url === '/bubble/message' && location.pathname === '/admin/home'){
        var ct = data?.context?.type || '';
        if(ct === 'admin_dashboard' || ct === 'admin_full_analysis' || ct === 'admin_explore' || ct === 'admin_analysis'){
            if(data.context) data.context.page_content = (data.context.page_content||'') + '\n\n' + EXECUTE_BLOCK;
        }
    }
    return _origPost.apply(this, arguments);
};

async function runBusinessBuilder(params){
    var msgs = document.getElementById('ah-msgs');
    if(!msgs) return;

    var STEPS = [
        {id:'plan',     text:'Blueprint (RAG + KI)...'},
        {id:'course',   text:'Videokurs: Skripte + Vertonung + Upload...'},
        {id:'product',  text:'3D-Produktbild...'},
        {id:'digi',     text:'Bezahlanbieter verknuepfen...'},
        {id:'webinar',  text:'Webinar-Video: Skript + TTS + Untertitel...'},
        {id:'funnel',   text:'Funnel: Template + A/B Split + Seiten...'},
        {id:'call',     text:'KI-Call Automation (Nicht-K\u00e4ufer)...'},
        {id:'content',  text:'KI-Texte + Bilder f\u00fcr alle Seiten...'},
        {id:'push',     text:'Push-Nachrichten...'},
        {id:'emails',   text:'E-Mail-Sequenz...'}
    ];

    var prog = document.createElement('div');
    prog.className = 'ah-msg ah-msg-ai';
    prog.id = 'ah-bb-progress';
    var stepsHtml = STEPS.map(function(s){
        return '<div class="ah-bb-step" id="bb-'+s.id+'"><span class="ah-bb-ico">&#9711;</span> '+s.text+'</div>';
    }).join('');
    prog.innerHTML = '<div class="ah-dot"></div><div class="ah-bub"><div class="ah-bb-prog">' +
        '<div class="ah-bb-title">&#128640; Business Builder v3</div>' +
        '<div class="ah-bb-sub">Komplettes Business wird erstellt...</div>' +
        '<div class="ah-bb-steps">'+stepsHtml+'</div></div></div>';
    msgs.appendChild(prog);
    msgs.scrollTop = msgs.scrollHeight;

    function mark(id, ok, detail){
        var el = document.getElementById('bb-'+id); if(!el) return;
        var ico = el.querySelector('.ah-bb-ico');
        ico.innerHTML = ok ? '&#9989;' : '&#9888;';
        ico.style.color = ok ? '#22c55e' : '#ef4444';
        ico.className = 'ah-bb-ico';
        if(detail) el.innerHTML = ico.outerHTML+' '+detail;
    }
    function spin(id){
        var el = document.getElementById('bb-'+id); if(!el) return;
        var ico = el.querySelector('.ah-bb-ico');
        ico.innerHTML = '&#9203;'; ico.className = 'ah-bb-ico ah-bb-spin';
        msgs.scrollTop = msgs.scrollHeight;
    }

    try {
        spin('plan');
        var plan = await API.post('/admin/business-builder/plan', params);
        if(!plan?.job_id) throw new Error('Blueprint fehlgeschlagen');
        var bp = plan.blueprint || {};
        mark('plan', true, 'Blueprint: <b>'+H.esc(bp.business_name||bp.niche||'Business')+'</b> (~'+(plan.credits?.estimated||50)+' Cr)');

        spin('course');
        var pollId = setInterval(async function(){
            try {
                var p = await API.get('/admin/business-builder/progress/'+plan.job_id);
                if(!p) return; var r = p.results || {};
                if(r.course_id){ mark('course', true, (r.videos_created||'?')+' Videos ('+H.esc(r.voice_provider||'')+')'); spin('product'); }
                if(r.product_image){ mark('product', true, '3D-Bild erstellt'); spin('digi'); }
                if(r.digistore_linked){ mark('digi', true, 'Digistore24 verknuepft'); spin('webinar'); }
                if(r.webinar_id && !r.webinar_video){ spin('webinar'); }
                if(r.webinar_video){ mark('webinar', true, 'Video '+(r.webinar_duration ? Math.round(r.webinar_duration/60)+'min' : 'erstellt')); spin('funnel'); }
                if(r.webinar_video_error) mark('webinar', false, 'Video-Fehler');
                if(r.funnel_id){ mark('funnel', true, (r.funnel_steps||'?')+' Steps ('+H.esc(r.funnel_type||'')+')'); spin('call'); }
                if(r.ki_call_active){ mark('call', true, 'KI-Closer aktiv'); spin('content'); }
                if(r.pages_enriched){ mark('content', true, r.pages_enriched+' Seiten + '+(r.images_generated||0)+' Bilder'); spin('push'); }
                if(r.push_created){ mark('push', true, 'Push aktiv'); spin('emails'); }
                if(r.emails_created) mark('emails', true, r.emails_created+' E-Mails');
                if(r.course_error) mark('course', false);
                msgs.scrollTop = msgs.scrollHeight;
            } catch(_){}
        }, 3000);

        var result = await API.post('/admin/business-builder/execute', {job_id: plan.job_id});
        clearInterval(pollId);

        var r = result?.results || {};
        if(r.course_id) mark('course', true, (r.videos_created||'?')+' Videos');
        if(r.product_image) mark('product', true, '3D-Bild');
        if(r.digistore_linked) mark('digi', true, 'Verknuepft');
        if(r.webinar_video) mark('webinar', true, 'Video fertig');
        if(r.funnel_id) mark('funnel', true, (r.funnel_steps||'?')+' Steps');
        if(r.ki_call_active) mark('call', true, 'KI-Closer aktiv');
        else if(!r.call_step_id) mark('call', false, 'Telefonie nicht konfiguriert');
        if(r.pages_enriched) mark('content', true, r.pages_enriched+' Seiten');
        if(r.push_created) mark('push', true, 'Push aktiv');
        if(r.emails_created) mark('emails', true, r.emails_created+' E-Mails');

        var links = '<div class="ah-bb-result"><div class="ah-bb-done">&#127881; Dein Business ist fertig!</div>';
        if(r.course_id) links += '<a href="#" onclick="Router.navigate(\'/admin/courses\');return false">&#128218; Kurs</a>';
        if(r.webinar_id) links += '<a href="#" onclick="Router.navigate(\'/admin/webinars\');return false">&#127909; Webinar</a>';
        if(r.funnel_id) links += '<a href="#" onclick="Router.navigate(\'/admin/funnels\');return false">&#128640; Funnel</a>';
        links += '<a href="#" onclick="Router.navigate(\'/admin/landing-pages\');return false">&#128196; Seiten</a>';
        if(r.product_image) links += '<a href="'+H.esc(r.product_image)+'" target="_blank">&#128230; 3D-Bild</a>';
        links += '<div class="ah-bb-credits">Credits: '+(result?.credits_remaining||'?')+' verbleibend</div>';
        var next = [];
        if(!r.digistore_linked || !r.ki_call_active) next.push('Digistore24-Produkt-ID eintragen');
        next.push('Traffic senden');
        links += '<div class="ah-bb-next">&#9889; N\u00e4chste Schritte: '+next.join(' + ')+'</div></div>';
        prog.querySelector('.ah-bub').innerHTML += links;

    } catch(e){
        if(typeof pollId !== 'undefined') clearInterval(pollId);
        prog.querySelector('.ah-bub').innerHTML += '<div style="color:#ef4444;font-size:12px;margin-top:8px">&#9888; '+H.esc(e?.message||'Fehler')+'</div>';
    }
    msgs.scrollTop = msgs.scrollHeight;
}

document.addEventListener('click', function(e){
    var goBtn = e.target.closest('.ba-exec-go');
    if(!goBtn) return;
    var card = goBtn.closest('.ba-exec-card');
    if(!card) return;
    var data;
    try { data = JSON.parse(card.dataset.exec); } catch(_){ return; }
    if(data.action !== 'build_business') return;
    e.stopImmediatePropagation(); e.preventDefault();
    card.querySelector('.ba-exec-btns').innerHTML = '<span class="ba-exec-loading">&#128640; Startet...</span>';
    runBusinessBuilder(data.params || {});
}, true);

function scanExecuteBlocks(){
    if(location.pathname !== '/admin/home' || !window._agentExecutor) return;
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

var css = document.createElement('style'); css.id = 'ah-bb-css';
css.textContent = [
'.ah-bb-prog{font-size:13px}',
'.ah-bb-title{font-weight:700;font-size:15px;margin-bottom:2px}',
'.ah-bb-sub{font-size:11px;color:#94a3b8;margin-bottom:10px}',
'.ah-bb-step{padding:4px 0;font-size:12px;line-height:1.5;display:flex;align-items:center;gap:6px}',
'.ah-bb-ico{font-size:13px;flex-shrink:0;width:18px;text-align:center}',
'@keyframes bbSpin{0%{opacity:.4}50%{opacity:1}100%{opacity:.4}}',
'.ah-bb-spin{animation:bbSpin 1.2s ease-in-out infinite}',
'.ah-bb-result{display:flex;flex-wrap:wrap;gap:6px;margin-top:12px;padding-top:10px;border-top:1px solid #e2e8f0}',
'.ah-bb-done{width:100%;font-weight:700;font-size:14px;color:#22c55e;margin-bottom:4px}',
'.ah-bb-result a{padding:5px 12px;border-radius:14px;font-size:11px;font-weight:600;',
'background:#eef2ff;color:#4f46e5;text-decoration:none;border:1px solid #c7d2fe;transition:all .15s}',
'.ah-bb-result a:hover{background:#e0e7ff;transform:translateY(-1px)}',
'.ah-bb-credits{width:100%;font-size:11px;color:#94a3b8;margin-top:4px}',
'.ah-bb-next{width:100%;font-size:11px;color:#f59e0b;font-weight:600;margin-top:6px;',
'padding:8px 10px;background:#fffbeb;border-radius:8px;border:1px solid #fde68a}',
'@media(max-width:640px){.ah-bb-result a{flex:1;text-align:center;font-size:10px;padding:5px 8px}}'
].join('\n');
if(document.getElementById('ah-bb-css')) document.getElementById('ah-bb-css').remove();
document.head.appendChild(css);

console.log('[ExecutePrompt] v4.0 \u2014 BB v3 + WebinarVideo + 3D + Digi + KI-Call');
})();
