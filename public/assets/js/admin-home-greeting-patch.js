/**
 * admin-home-greeting-patch.js v1.0
 * Ersetzt die hartcodierten Buttons der ersten KI-Nachricht in admin-home.js
 * durch kontextabhängige Buttons basierend auf:
 *   - Credit-Balance (0 oder niedrig → Credits kaufen)
 *   - Onboarding-Status (kein Kurs/Member → Erstellen-Buttons)
 *   - Normalbetrieb → Analytics / Community-Buttons
 *
 * Laedt NACH admin-home.js
 */
(function(){

var LOW_CREDITS = 5;

// Kontext-Definitionen: [primär (orange), sekundär (grau)]
var CONTEXTS = {
    no_credits: [
        { label:'&#128142; Credits kaufen',   msg:'Credits kaufen',         primary:true },
        { label:'Plattform erkunden',         msg:'Was kann ich hier tun?', primary:false }
    ],
    low_credits: [
        { label:'&#128142; Credits aufladen', msg:'Credits aufladen',       primary:true },
        { label:'Kurs erstellen',             msg:'Kurs erstellen',         primary:false }
    ],
    no_course: [
        { label:'&#127891; Ersten Kurs erstellen', msg:'Kurs erstellen',   primary:true },
        { label:'Plattform erkunden',              msg:'Was kann ich hier tun?', primary:false }
    ],
    normal: [
        { label:'&#128200; Analytics',        msg:'Analytics anzeigen',    primary:true },
        { label:'Member einladen',            msg:'Member einladen',        primary:false }
    ]
};

function buildButtons(defs){
    return defs.map(function(d){
        return '<button class="ah-act'+(d.primary?' ah-act-p':'')+'" data-msg="'+H.esc(d.msg)+'">'+d.label+'</button>';
    }).join('');
}

function replaceButtons(contextKey){
    var defs = CONTEXTS[contextKey] || CONTEXTS.normal;
    var firstMsg = document.querySelector('#ah-msgs .ah-msg-ai:first-child .ah-actions');
    if(!firstMsg) return;
    firstMsg.innerHTML = buildButtons(defs);
    // Re-bind click events
    firstMsg.querySelectorAll('.ah-act[data-msg]').forEach(function(btn){
        btn.addEventListener('click', function(){
            var inp = document.getElementById('ah-input');
            if(inp){ inp.value = btn.dataset.msg; document.getElementById('ah-send')?.click(); }
        });
    });
}

async function adaptGreeting(){
    if(location.pathname !== '/admin/home') return;

    try {
        var res = await API.get('/credits/balance');
        var balance = typeof res?.balance === 'number' ? res.balance : null;

        if(balance !== null && balance <= 0){
            replaceButtons('no_credits'); return;
        }
        if(balance !== null && balance < LOW_CREDITS){
            replaceButtons('low_credits'); return;
        }
    } catch(_) {}

    // Credits okay → prüfe ob schon Kurs vorhanden
    try {
        var courses = await API.get('/admin/courses?limit=1');
        var hasCourse = Array.isArray(courses?.data) ? courses.data.length > 0
                      : (Array.isArray(courses) ? courses.length > 0 : false);
        if(!hasCourse){
            replaceButtons('no_course'); return;
        }
    } catch(_) {}

    replaceButtons('normal');
}

// Warten bis das DOM von admin-home.js gerendert ist
var _obs = new MutationObserver(function(muts){
    for(var i=0; i<muts.length; i++){
        for(var j=0; j<muts[i].addedNodes.length; j++){
            var n = muts[i].addedNodes[j];
            if(!n || n.nodeType !== 1) continue;
            var isWrap = n.id === 'ah-wrap' || n.querySelector?.('#ah-wrap');
            if(isWrap){
                _obs.disconnect();
                setTimeout(adaptGreeting, 150);
                return;
            }
        }
    }
});
_obs.observe(document.body, {childList:true, subtree:true});

// Fallback bei direktem Seitenaufruf
setTimeout(function(){
    if(location.pathname === '/admin/home' && document.getElementById('ah-msgs')){
        adaptGreeting();
    }
}, 600);

// Route-Wechsel abfangen
var _lastPath = '';
setInterval(function(){
    var p = location.pathname;
    if(p !== _lastPath && p === '/admin/home'){
        _lastPath = p;
        setTimeout(adaptGreeting, 400);
    }
    _lastPath = p;
}, 300);

console.log('[HomeGreetingPatch] v1.0 — dynamische Buttons aktiv');
})();
