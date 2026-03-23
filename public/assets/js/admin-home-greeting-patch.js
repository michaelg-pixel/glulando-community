/**
 * admin-home-greeting-patch.js v2.0
 * v2.0: Text UND Buttons der ersten Nachricht werden synchron ersetzt.
 *       Kein Mismatch mehr zwischen Nachrichtentext und Button-Labels.
 * v1.0: Nur Buttons ersetzt
 */
(function(){

var LOW_CREDITS = 5;

// Vollständige Kontext-Definition: Text + Buttons immer zusammen
var CONTEXTS = {
    no_credits: {
        text: 'Guten Morgen! Deine Credits sind aufgebraucht &#128579; &mdash; ohne Credits kann ich keine KI-Anfragen bearbeiten. Soll ich dir die Credit-Pakete zeigen?',
        buttons: [
            { label:'&#128142; Credits kaufen',   msg:'Credits kaufen',         primary:true },
            { label:'Plattform erkunden',         msg:'Was kann ich hier tun?', primary:false }
        ]
    },
    low_credits: {
        text: 'Deine Credits werden knapp &#9888;&#65039; &mdash; ich empfehle bald aufzuladen damit nichts unterbrochen wird. Soll ich die Pakete anzeigen?',
        buttons: [
            { label:'&#128142; Credits aufladen', msg:'Credits aufladen',       primary:true },
            { label:'Sp&auml;ter',                msg:'Was kann ich hier tun?', primary:false }
        ]
    },
    no_course: {
        text: 'Willkommen! &#128075; Ich bin dein KI-Assistent. Du hast noch keinen Kurs erstellt &mdash; soll ich dir dabei helfen, deinen ersten zu starten?',
        buttons: [
            { label:'&#127891; Ersten Kurs erstellen', msg:'Kurs erstellen',        primary:true },
            { label:'Plattform erkunden',              msg:'Was kann ich hier tun?', primary:false }
        ]
    },
    normal: {
        text: 'Willkommen zur&uuml;ck! &#128075; Was m&ouml;chtest du heute angehen?',
        buttons: [
            { label:'&#128200; Analytics',  msg:'Analytics anzeigen', primary:true },
            { label:'Member einladen',      msg:'Member einladen',    primary:false }
        ]
    }
};

function applyContext(key){
    var ctx = CONTEXTS[key] || CONTEXTS.normal;
    var firstBub = document.querySelector('#ah-msgs .ah-msg-ai:first-child .ah-bub');
    if(!firstBub) return;

    // Text + Buttons gemeinsam ersetzen
    var btnsHtml = ctx.buttons.map(function(d){
        return '<button class="ah-act'+(d.primary?' ah-act-p':'')+'" data-msg="'+H.esc(d.msg)+'">'+d.label+'</button>';
    }).join('');

    firstBub.innerHTML = ctx.text + '<div class="ah-actions">' + btnsHtml + '</div>';

    // Events binden
    firstBub.querySelectorAll('.ah-act[data-msg]').forEach(function(btn){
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
        var bal = typeof res?.balance === 'number' ? res.balance : null;
        if(bal !== null && bal <= 0)       { applyContext('no_credits');  return; }
        if(bal !== null && bal < LOW_CREDITS){ applyContext('low_credits'); return; }
    } catch(_){}

    try {
        var courses = await API.get('/admin/courses?limit=1');
        var hasCourse = Array.isArray(courses?.data) ? courses.data.length > 0
                      : (Array.isArray(courses) ? courses.length > 0 : false);
        if(!hasCourse){ applyContext('no_course'); return; }
    } catch(_){}

    applyContext('normal');
}

// DOM-Observer: reagiert sobald #ah-wrap gerendert ist
var _obs = new MutationObserver(function(muts){
    for(var i=0; i<muts.length; i++){
        for(var j=0; j<muts[i].addedNodes.length; j++){
            var n = muts[i].addedNodes[j];
            if(!n || n.nodeType !== 1) continue;
            if(n.id === 'ah-wrap' || n.querySelector?.('#ah-wrap')){
                _obs.disconnect();
                setTimeout(adaptGreeting, 150);
                return;
            }
        }
    }
});
_obs.observe(document.body, {childList:true, subtree:true});

// Fallback
setTimeout(function(){
    if(location.pathname === '/admin/home' && document.getElementById('ah-msgs')) adaptGreeting();
}, 600);

// Route-Wechsel
var _lastPath = '';
setInterval(function(){
    var p = location.pathname;
    if(p !== _lastPath && p === '/admin/home'){ setTimeout(adaptGreeting, 400); }
    _lastPath = p;
}, 300);

console.log('[HomeGreetingPatch] v2.0 — Text + Buttons synchron');
})();
