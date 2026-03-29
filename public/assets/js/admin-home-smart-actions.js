/**
 * admin-home-smart-actions.js v1.0
 * Macht KI-Chat Action-Buttons intelligent:
 * 1. Followup-Buttons mit Keywords → direkte Navigation
 * 2. Analyse-Buttons → enriched API-Call mit echten Daten
 * Laedt NACH admin-home-actions-fix.js + action-chip-route-guard.js
 */
(function(){

/* ── Keyword → Route Map ── */
var KW_ROUTES = [
    {kw:['kurs erstellen','neuer kurs','kurs anlegen'], to:'/admin/courses', wizard:'courseWizard'},
    {kw:['kurs','kurse','videokurs'], to:'/admin/courses'},
    {kw:['webinar'], to:'/admin/webinars'},
    {kw:['funnel','trichter','sales funnel'], to:'/admin/funnels'},
    {kw:['landing','landingpage','seite erstellen'], to:'/admin/landing-pages'},
    {kw:['member','mitglied','nutzer einladen'], to:'/admin/members'},
    {kw:['analytics','statistik','kennzahl','kpi','auswert'], to:'/admin/analytics'},
    {kw:['credit','guthaben','aufladen'], to:'/admin/credits'},
    {kw:['branding','design','logo','farben'], to:'/admin/branding'},
    {kw:['autopost','auto-post','automatisch posten'], to:'/admin/community-autopost'},
    {kw:['contentflow','content plan','redaktion'], to:'/admin/contentflow'},
    {kw:['community','feed','beitr\u00e4ge'], to:'/feed'},
    {kw:['push','benachrichtigung'], to:'/admin/push'},
    {kw:['rag','wissen','knowledge'], to:'/admin/rag'},
    {kw:['integration','api','schnittstelle'], to:'/admin/integrations'},
    {kw:['coaching','coach'], to:'/admin/coaching'},
    {kw:['quiz'], to:'/admin/quizzes'},
    {kw:['booking','termin','buchung'], to:'/admin/booking'},
    {kw:['email','mail'], to:'/admin/email-settings'},
    {kw:['space','gruppen','channel'], to:'/admin/spaces'},
    {kw:['gamif','badge','belohnung'], to:'/admin/gamification'},
    {kw:['einstellung','settings'], to:'/admin/settings'},
    {kw:['support','hilfe','ticket'], to:'/admin/support'},
    {kw:['telefon','anruf'], to:'/admin/telephony'},
    {kw:['produkt','katalog','shop'], to:'/admin/products'},
    {kw:['referral','affiliate','partner'], to:'/admin/referral'}
];

/* ── Analyse-Keywords → Daten laden + KI-Prompt ── */
var ANALYSIS_MAP = [
    {kw:['member.*analys','mitglieder.*analys','member.*detail','engagement.*analys'],
     endpoint:'/admin/dashboard',
     buildPrompt: function(d){
         var m=d.members||{},c=d.credits||{};
         return 'ECHTE DATEN - Antworte basierend auf diesen Zahlen:\n'+
             'Members gesamt: '+(m.total||0)+', heute neu: '+(m.new_today||0)+
             ', aktiv (7d): '+(m.active_7d||0)+', heute aktiv: '+(m.active_today||0)+
             ', Credits: '+(c.balance||0)+', verbraucht (30d): '+(c.usage_30d||0)+
             '.\nGib konkrete Empfehlungen mit Zahlen. Keine generischen Tipps.';
     }},
    {kw:['content.*analys','post.*analys','beitr.*analys','community.*analys'],
     endpoint:'/admin/bubble/actions/posts?limit=5',
     buildPrompt: function(d){
         var posts=d.posts||[];
         if(!posts.length) return 'Es gibt noch keine Community-Posts. Empfiehl dem Admin, den ersten Post zu erstellen.';
         var info=posts.map(function(p,i){
             return (i+1)+'. "'+((p.preview||'').substring(0,40))+'..." - '+
                 (p.likes||0)+' Likes, '+(p.comments||0)+' Kommentare';
         }).join('\n');
         return 'ECHTE DATEN - Letzte 5 Posts:\n'+info+
             '\nAnalysiere die Engagement-Rate und gib konkrete Verbesserungsvorschl\u00e4ge.';
     }},
    {kw:['credit.*analys','verbrauch.*analys','kosten.*analys'],
     endpoint:'/credits/balance',
     buildPrompt: function(d){
         return 'ECHTE DATEN - Credit-Status:\n'+
             'Guthaben: '+(d.balance||0)+' Credits'+
             (d.usage_30d ? ', 30-Tage-Verbrauch: '+d.usage_30d : '')+
             (d.usage_today ? ', Heute: '+d.usage_today : '')+
             '.\nGib eine konkrete Einsch\u00e4tzung: Reicht das Guthaben? Wann nachkaufen?';
     }}
];

function matchKeywords(text, kwList){
    var low = text.toLowerCase()
        .replace(/\u00e4/g,'ae').replace(/\u00f6/g,'oe')
        .replace(/\u00fc/g,'ue').replace(/\u00df/g,'ss');
    for(var i=0; i<kwList.length; i++){
        var re = new RegExp(kwList[i], 'i');
        if(re.test(low) || re.test(text.toLowerCase())) return true;
    }
    return false;
}

function findRoute(text){
    var low = text.toLowerCase();
    /* Laengere Phrasen zuerst pruefen */
    for(var i=0; i<KW_ROUTES.length; i++){
        var r = KW_ROUTES[i];
        for(var j=0; j<r.kw.length; j++){
            if(low.indexOf(r.kw[j]) !== -1) return r;
        }
    }
    return null;
}

function findAnalysis(text){
    for(var i=0; i<ANALYSIS_MAP.length; i++){
        if(matchKeywords(text, ANALYSIS_MAP[i].kw)) return ANALYSIS_MAP[i];
    }
    return null;
}

/* ── Enriched Message senden ── */
async function sendEnriched(label, analysis){
    if(location.pathname !== '/admin/home') return;
    var msgs = document.getElementById('ah-msgs');
    if(!msgs) return;

    /* User-Bubble */
    msgs.innerHTML += '<div class="ah-msg ah-msg-u"><div class="ah-bub">' +
        H.esc(label) + '</div></div>';

    /* Typing */
    msgs.innerHTML += '<div class="ah-msg ah-msg-ai" id="ah-smart-typ">' +
        '<div class="ah-dot"></div><div class="ah-bub">' +
        '<span class="ah-typing"><span></span><span></span><span></span></span>' +
        '</div></div>';
    msgs.scrollTop = msgs.scrollHeight;

    var prompt = label;
    try {
        var data = await API.get(analysis.endpoint);
        if(data) prompt = analysis.buildPrompt(data);
    } catch(_){}

    try {
        var ctx = {
            type: 'admin_analysis',
            page: '/admin/home',
            page_title: 'KI-Analyse: ' + label,
            page_content: prompt
        };
        var res = await API.post('/bubble/message', {
            message: prompt,
            context: ctx
        });
        document.getElementById('ah-smart-typ')?.remove();
        if(res?.message){
            var html = typeof renderMarkdown === 'function'
                ? renderMarkdown(res.message) : H.esc(res.message);
            if(typeof window.parseAndRenderActions === 'function'){
                html = window.parseAndRenderActions(html);
            }
            var d = document.createElement('div');
            d.className = 'ah-msg ah-msg-ai';
            d.innerHTML = '<div class="ah-dot"></div><div class="ah-bub">' +
                html + '</div>';
            msgs.appendChild(d);
        }
    } catch(e){
        document.getElementById('ah-smart-typ')?.remove();
        msgs.innerHTML += '<div class="ah-msg ah-msg-ai"><div class="ah-dot"></div>' +
            '<div class="ah-bub" style="opacity:.5">Fehler bei der Analyse.</div></div>';
    }
    msgs.scrollTop = msgs.scrollHeight;
}

/* ── Capture-Phase Click Handler — vor allen anderen ── */
document.addEventListener('click', function(e){
    if(location.pathname !== '/admin/home') return;
    var chip = e.target.closest('.ah-bub .ba-action-chip');
    if(!chip) return;

    var action = chip.dataset.action;
    var target = chip.dataset.target || '';
    var label = chip.textContent?.trim() || target;

    /* Navigate-Actions → Route Guard handelt das bereits */
    if(action === 'navigate') return;

    /* Followup → pruefen ob es eigentlich eine Navigation ist */
    var route = findRoute(label) || findRoute(target);
    if(route){
        e.stopImmediatePropagation();
        e.preventDefault();
        if(route.wizard && typeof window[route.wizard] !== 'undefined' &&
           window[route.wizard].open){
            window[route.wizard].open();
        } else {
            Router.navigate(route.to);
        }
        return;
    }

    /* Followup → pruefen ob es eine Analyse ist */
    var analysis = findAnalysis(label) || findAnalysis(target);
    if(analysis){
        e.stopImmediatePropagation();
        e.preventDefault();
        sendEnriched(label, analysis);
        return;
    }

    /* Sonst: normaler Followup (bestehendes Verhalten) */
}, true);

console.log('[SmartActions] v1.0 — intelligente KI-Chat Buttons aktiv');
})();
