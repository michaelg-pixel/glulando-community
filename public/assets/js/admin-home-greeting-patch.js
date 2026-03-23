/**
 * admin-home-greeting-patch.js v3.0
 * v3.0: ECHTE KI-Begrüssung — kein hartcodiertes Denken mehr.
 *       Sammelt Kontext (Credits, Members, Kurse, Tageszeit, letzte Aktivität)
 *       und fragt die KI nach einer personalisierten Eröffnung inkl. ##ACTIONS##.
 *       Fallback: Skeleton → wird durch echte Antwort ersetzt.
 * v2.0: Sync Text+Buttons (hardcoded)
 * v1.0: Nur Buttons
 */
(function(){

var SESSION_KEY = 'ah_greeting_' + new Date().toDateString(); // 1x pro Tag neu
var _done = false;

// ── Skeleton während KI lädt ──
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

// ── Kontext für die KI aufbauen ──
async function buildContext(){
    var ctx = {
        type: 'admin_home_greeting',
        page: '/admin/home',
        page_title: 'KI-Home',
        page_content: ''
    };
    var parts = [];

    try {
        var cr = await API.get('/credits/balance');
        if(cr && typeof cr.balance === 'number') parts.push('Credits: ' + cr.balance);
    } catch(_){}

    try {
        var wa = State.webapp || {};
        if(wa.member_count !== undefined) parts.push('Members: ' + wa.member_count);
    } catch(_){}

    try {
        var courses = await API.get('/admin/courses?limit=5');
        var list = Array.isArray(courses?.data) ? courses.data : (Array.isArray(courses) ? courses : []);
        parts.push('Kurse: ' + list.length + (list.length ? ' (' + list.slice(0,3).map(function(c){return c.title||'?';}).join(', ') + ')' : ''));
    } catch(_){}

    var hour = new Date().getHours();
    parts.push('Uhrzeit: ' + hour + ' Uhr');

    ctx.page_content = parts.join(' | ');
    return ctx;
}

// ── KI-Antwort in erste Nachricht einsetzen ──
function applyAIResponse(bub, text){
    if(!bub) return;
    // renderMarkdown falls verfügbar, sonst einfaches HTML
    var html = typeof renderMarkdown === 'function' ? renderMarkdown(text) : text;
    bub.innerHTML = html;
    // ##ACTIONS## werden von admin-home-fix-patch.js cleanActions() automatisch geparst
}

// ── Hauptfunktion ──
async function dynamicGreeting(){
    if(location.pathname !== '/admin/home') return;
    if(_done) return;
    _done = true;

    var firstBub = document.querySelector('#ah-msgs .ah-msg-ai:first-child .ah-bub');
    if(!firstBub) return;

    // Skeleton sofort zeigen
    showSkeleton(firstBub);

    var ctx;
    try { ctx = await buildContext(); } catch(_){ ctx = {type:'admin_home_greeting',page:'/admin/home',page_title:'KI-Home',page_content:''}; }

    // Prompt der die KI zu einer kurzen, relevanten Begrüssung + Actions auffordert
    var prompt = 'Begrüsse mich kurz und persönlich (2-3 Sätze max). Schau dir meine aktuellen Daten an und nenne das Wichtigste was heute relevant ist. Dann gib mir 2-3 konkrete Vorschläge als ##ACTIONS##[{"label":"...","action":"navigate|followup","target":"..."}]##ACTIONS##. Sei präzise, nicht generisch.';

    try {
        var res = await API.post('/bubble/message', { message: prompt, context: ctx });
        var bub = document.querySelector('#ah-msgs .ah-msg-ai:first-child .ah-bub');
        if(bub && res?.message){
            applyAIResponse(bub, res.message);
            // Touch-Events neu binden (für Mobile)
            setTimeout(function(){
                bub.querySelectorAll('[data-msg]').forEach(function(btn){
                    if(btn._grB) return; btn._grB = true;
                    btn.addEventListener('click', function(){
                        var inp = document.getElementById('ah-input');
                        if(inp){ inp.value = btn.dataset.msg; document.getElementById('ah-send')?.click(); }
                    });
                });
            }, 100);
        } else {
            // Fallback bei leerer Antwort
            if(bub) bub.innerHTML = 'Hallo! Was m&ouml;chtest du heute angehen?';
        }
    } catch(_){
        var bub = document.querySelector('#ah-msgs .ah-msg-ai:first-child .ah-bub');
        if(bub) bub.innerHTML = 'Hallo! Was m&ouml;chtest du heute angehen?';
    }
}

// ── DOM-Observer: reagiert sobald #ah-wrap gerendert ist ──
var _obs = new MutationObserver(function(muts){
    for(var i=0; i<muts.length; i++){
        for(var j=0; j<muts[i].addedNodes.length; j++){
            var n = muts[i].addedNodes[j];
            if(!n || n.nodeType !== 1) continue;
            if(n.id === 'ah-wrap' || n.querySelector?.('#ah-wrap')){
                _obs.disconnect();
                setTimeout(dynamicGreeting, 200);
                return;
            }
        }
    }
});
_obs.observe(document.body, {childList:true, subtree:true});

// Fallback
setTimeout(function(){
    if(location.pathname === '/admin/home' && document.getElementById('ah-msgs')) dynamicGreeting();
}, 700);

// Route-Wechsel: _done zurücksetzen damit Greeting bei Navigation neu lädt
var _lastPath = '';
setInterval(function(){
    var p = location.pathname;
    if(p !== _lastPath){
        if(p === '/admin/home') { _done = false; setTimeout(dynamicGreeting, 300); }
        _lastPath = p;
    }
}, 300);

console.log('[HomeGreetingPatch] v3.0 — echte KI-Begruessung aktiv');
})();
