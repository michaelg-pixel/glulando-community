/**
 * admin-home-greeting-patch.js v3.1
 * v3.1: FIX — Doppel-Fire verhindert (Observer + Route-Watcher feuerten beide)
 *       _lastPath wird mit aktuellem Pfad initialisiert, _done als Semaphore
 * v3.0: Echte KI-Begrüssung mit API-Call
 */
(function(){

var _running = false; // Semaphore — verhindert parallele Calls

function showSkeleton(bub){
    bub.innerHTML =
        '<span class="ah-skel ah-skel-l"></span>' +
        '<span class="ah-skel ah-skel-m"></span>' +
        '<span class="ah-skel ah-skel-s"></span>';
    injectSkeletonCSS();
}

function injectSkeletonCSS(){
    if(document.getElementById('ah-skel-css')) return;
    var s = document.createElement('style'); s.id = 'ah-skel-css';
    s.textContent =
        '.ah-skel{display:block;border-radius:6px;margin:5px 0;animation:ahSk 1.4s ease-in-out infinite}' +
        '.dark .ah-skel{background:rgba(255,255,255,0.07)}' +
        'body:not(.dark) .ah-skel{background:rgba(0,0,0,0.07)}' +
        '.ah-skel-l{height:14px;width:92%}.ah-skel-m{height:14px;width:75%}.ah-skel-s{height:14px;width:55%}' +
        '@keyframes ahSk{0%,100%{opacity:.5}50%{opacity:1}}';
    document.head.appendChild(s);
}

async function buildContext(){
    var parts = [];
    try { var cr = await API.get('/credits/balance'); if(cr && typeof cr.balance === 'number') parts.push('Credits: ' + cr.balance); } catch(_){}
    try { var wa = (typeof State !== 'undefined' && State.webapp) || {}; if(wa.member_count !== undefined) parts.push('Members: ' + wa.member_count); } catch(_){}
    try {
        var courses = await API.get('/admin/courses?limit=5');
        var list = Array.isArray(courses?.data) ? courses.data : (Array.isArray(courses) ? courses : []);
        parts.push('Kurse: ' + list.length + (list.length ? ' (' + list.slice(0,3).map(function(c){return c.title||'?';}).join(', ') + ')' : ''));
    } catch(_){}
    parts.push('Uhrzeit: ' + new Date().getHours() + ' Uhr');
    return { type:'admin_home_greeting', page:'/admin/home', page_title:'KI-Home', page_content: parts.join(' | ') };
}

async function dynamicGreeting(){
    if(location.pathname !== '/admin/home') return;
    if(_running) return; // Bereits ein Call läuft
    _running = true;

    var firstBub = document.querySelector('#ah-msgs .ah-msg-ai:first-child .ah-bub');
    if(!firstBub){ _running = false; return; }

    showSkeleton(firstBub);

    var ctx;
    try { ctx = await buildContext(); } catch(_){ ctx = {type:'admin_home_greeting', page:'/admin/home', page_title:'KI-Home', page_content:''}; }

    var prompt = 'Begrüsse mich kurz und persönlich (2-3 Sätze max). Schau dir meine aktuellen Daten an und nenne das Wichtigste was heute relevant ist. Dann gib mir 2-3 konkrete Vorschläge als ##ACTIONS##[{"label":"...","action":"navigate|followup","target":"..."}]##ACTIONS##. Sei präzise, nicht generisch.';

    try {
        var res = await API.post('/bubble/message', { message: prompt, context: ctx });
        var bub = document.querySelector('#ah-msgs .ah-msg-ai:first-child .ah-bub');
        if(bub && res?.message){
            var html = typeof renderMarkdown === 'function' ? renderMarkdown(res.message) : res.message;
            bub.innerHTML = html;
        } else if(bub){
            bub.innerHTML = 'Hallo! Was m&ouml;chtest du heute angehen?';
        }
    } catch(_){
        var bub = document.querySelector('#ah-msgs .ah-msg-ai:first-child .ah-bub');
        if(bub) bub.innerHTML = 'Hallo! Was m&ouml;chtest du heute angehen?';
    }

    _running = false;
}

// ── DOM-Observer: nur einmal feuern sobald #ah-wrap erscheint ──
var _obsTriggered = false;
var _obs = new MutationObserver(function(muts){
    if(_obsTriggered || location.pathname !== '/admin/home') return;
    for(var i=0; i<muts.length; i++){
        for(var j=0; j<muts[i].addedNodes.length; j++){
            var n = muts[i].addedNodes[j];
            if(!n || n.nodeType !== 1) continue;
            if(n.id === 'ah-wrap' || n.querySelector?.('#ah-wrap')){
                _obsTriggered = true;
                _obs.disconnect();
                setTimeout(dynamicGreeting, 200);
                return;
            }
        }
    }
});
_obs.observe(document.body, {childList:true, subtree:true});

// ── Route-Wechsel: _lastPath MIT aktuellem Pfad initialisieren ──
// Verhindert sofortiges Feuern beim ersten Load
var _lastPath = location.pathname;
setInterval(function(){
    var p = location.pathname;
    if(p !== _lastPath){
        if(p === '/admin/home'){
            _obsTriggered = false;
            _running = false;
            setTimeout(dynamicGreeting, 300);
        }
        _lastPath = p;
    }
}, 400);

console.log('[HomeGreetingPatch] v3.1 — kein Doppel-Fire');
})();
