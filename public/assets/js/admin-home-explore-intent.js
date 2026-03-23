/**
 * admin-home-explore-intent.js v1.0
 * Fängt "Plattform erkunden" / "Was kann ich hier tun?" ab und
 * ersetzt den generischen KI-Call durch einen kontextualisierten Prompt:
 * Was hat der Admin noch NICHT genutzt? Was wäre der nächste sinnvolle Schritt?
 * Laedt NACH core-intent-handlers.js
 */
(function(){

var EXPLORE_PATTERNS = /\b(plattform\s*erkunden|was\s+kann\s+ich\s+(hier|alles)\s*(tun|machen)|erkunden|rund(um)?\s*f[uü]hrung|zeig\s*mir\s*(alles|die\s*plattform)|features?\s*zeigen|was\s+gibt\s+es\s+hier)\b/i;

// Kontext aufbauen: Was fehlt noch, was ist vorhanden?
async function buildExploreContext(){
    var used = [], missing = [];

    try {
        var courses = await API.get('/admin/courses?limit=1');
        var hasCourse = (Array.isArray(courses?.data) ? courses.data.length : (Array.isArray(courses) ? courses.length : 0)) > 0;
        if(hasCourse) used.push('Kurse'); else missing.push('Kurse');
    } catch(_){}

    try {
        var webinars = await API.get('/admin/webinars?limit=1');
        var hasWebinar = (Array.isArray(webinars?.data) ? webinars.data.length : (Array.isArray(webinars) ? webinars.length : 0)) > 0;
        if(hasWebinar) used.push('Webinare'); else missing.push('Webinare');
    } catch(_){}

    try {
        var funnels = await API.get('/admin/funnels?limit=1');
        var hasFunnel = (Array.isArray(funnels?.data) ? funnels.data.length : (Array.isArray(funnels) ? funnels.length : 0)) > 0;
        if(hasFunnel) used.push('Funnels'); else missing.push('Funnels');
    } catch(_){}

    try {
        var lps = await API.get('/admin/landing-pages?limit=1');
        var hasLP = (Array.isArray(lps?.data) ? lps.data.length : (Array.isArray(lps) ? lps.length : 0)) > 0;
        if(hasLP) used.push('Landing Pages'); else missing.push('Landing Pages');
    } catch(_){}

    try {
        var cr = await API.get('/credits/balance');
        if(cr && typeof cr.balance === 'number'){
            if(cr.balance <= 0) missing.push('Credits (aufgebraucht)');
            else used.push('Credits (' + cr.balance + ')');
        }
    } catch(_){}

    var wa = (typeof State !== 'undefined' && State.webapp) || {};
    var members = wa.member_count || 0;
    if(members > 0) used.push(members + ' Members'); else missing.push('Members (noch keine)');

    return {
        used: used,
        missing: missing,
        prompt: 'Der Admin fragt nach einer Plattform-Übersicht. ' +
            'Bereits genutzt: ' + (used.length ? used.join(', ') : 'nichts') + '. ' +
            'Noch nicht genutzt: ' + (missing.length ? missing.join(', ') : 'alles vorhanden') + '. ' +
            'Erkläre in 2-3 Sätzen was Glulando ist und empfiehl dann konkret 2-3 Features die für diesen Admin ' +
            'jetzt am sinnvollsten wären — basierend auf dem was noch fehlt. Keine generische Liste aller Features. ' +
            'Schliesse mit ##ACTIONS##[{"label":"...","action":"navigate|followup","target":"..."}]##ACTIONS## ab.'
    };
}

// ── Admin-Home sendMsg abfangen ──
function patchHomeInput(){
    var msgs = document.getElementById('ah-msgs');
    var inp  = document.getElementById('ah-input');
    var btn  = document.getElementById('ah-send');
    if(!msgs || !inp || !btn || btn._explorePatched) return;
    btn._explorePatched = true;

    var _origClick = btn.onclick;

    async function maybeIntercept(){
        var text = inp.value.trim();
        if(!text || !EXPLORE_PATTERNS.test(text)) return false;

        inp.value = '';
        // User-Nachricht anzeigen
        msgs.innerHTML += '<div class="ah-msg ah-msg-u"><div class="ah-bub">' + H.esc(text) + '</div></div>';
        // Typing-Indicator
        var typId = 'ah-exp-typ';
        msgs.innerHTML += '<div class="ah-msg ah-msg-ai" id="'+typId+'"><div class="ah-dot"></div><div class="ah-bub"><span class="ah-typing"><span></span><span></span><span></span></span></div></div>';
        msgs.scrollTop = msgs.scrollHeight;

        var ctx;
        try { ctx = await buildExploreContext(); } catch(_){ return false; }

        try {
            var res = await API.post('/bubble/message', {
                message: ctx.prompt,
                context: { type:'admin_explore', page:'/admin/home', page_title:'Plattform erkunden', page_content:'' }
            });
            document.getElementById(typId)?.remove();
            if(res?.message){
                var html = typeof renderMarkdown === 'function' ? renderMarkdown(res.message) : H.esc(res.message);
                msgs.innerHTML += '<div class="ah-msg ah-msg-ai"><div class="ah-dot"></div><div class="ah-bub">' + html + '</div></div>';
            }
        } catch(_){
            document.getElementById(typId)?.remove();
            msgs.innerHTML += '<div class="ah-msg ah-msg-ai"><div class="ah-dot"></div><div class="ah-bub" style="opacity:.5">Fehler.</div></div>';
        }
        msgs.scrollTop = msgs.scrollHeight;
        return true;
    }

    // Click-Event auf Send-Button abfangen
    btn.addEventListener('click', function(e){
        if(!EXPLORE_PATTERNS.test(inp.value.trim())) return;
        e.stopImmediatePropagation();
        maybeIntercept();
    }, true); // capture: true → läuft vor dem Original-Handler

    // Enter-Key abfangen
    inp.addEventListener('keydown', function(e){
        if(e.key !== 'Enter') return;
        if(!EXPLORE_PATTERNS.test(inp.value.trim())) return;
        e.stopImmediatePropagation();
        maybeIntercept();
    }, true);
}

// Chips binden (Greeting-Patch setzt "Plattform erkunden" als data-msg)
var _obs = new MutationObserver(function(){
    if(location.pathname === '/admin/home') patchHomeInput();
});
_obs.observe(document.body, {childList:true, subtree:true});
setTimeout(patchHomeInput, 600);

console.log('[ExploreIntent] v1.0 — kontextualisierte Plattform-Erkundung aktiv');
})();
