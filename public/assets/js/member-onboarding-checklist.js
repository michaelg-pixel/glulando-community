/**
 * member-onboarding-checklist.js v1.6 (20.08.2026)
 *
 * v1.6: + Task-Zweig fuer link==='push' (Benachrichtigungen aktivieren,
 *       Backend v1.4). 'push' ist bewusst KEIN Router-Ziel: der Opt-in muss
 *       synchron aus diesem Klick heraus laufen, weil
 *       Notification.requestPermission() eine echte User-Geste verlangt.
 *       Ohne diesen Zweig wuerde Router.navigate('push') ins Leere laufen.
 *       Umgesetzt wird der Opt-in von window.GlPushOptin()
 *       (member-push-reask-patch.js v1.1); fehlt die Funktion, passiert
 *       nichts statt einer kaputten Navigation.
 * v1.5: FIX — der Tagebuch-Task (link='/diary') navigierte per Router auf die
 *       alte Standalone-Route. Die rendert im ALTEN Shell (kaputte Sidebar,
 *       kein Community-Kontext). Jetzt: wenn die WA-Shell offen ist, oeffnet
 *       der Task das Tagebuch direkt im Feed (window.GlDiaryWaOpen aus
 *       member-diary-wa-open-patch.js v1.1). Fallback bleibt der Router.
 * v1.4: FIX — die Karte verschwand nach kurzer Zeit dauerhaft, obwohl noch
 *       Schritte offen waren. Ursache: ein EINZIGER fehlgeschlagener Request
 *       (Token-Refresh waehrend des SPA-Boots, kurzer Netzaussetzer, 401 beim
 *       Community-Wechsel) setzte im catch-Zweig `allDone = true`. Diese
 *       Variable wird in tick() VOR dem Fetch geprueft — die Karte kam danach
 *       bis zum Reload nie zurueck.
 *       Jetzt: Fehler lassen den bisherigen Stand unangetastet (allDone bleibt
 *       wie es war, cache wird nicht ueberschrieben) und der naechste Tick
 *       versucht es erneut. `allDone` wird ausserdem nur noch aus einer
 *       ECHTEN Antwort gesetzt.
 * v1.3: KI-Coach-Task entfernt. Ersetzt durch Tagebuch-Task (link='/diary',
 *       vom Backend geliefert) -> laeuft ueber den normalen Router-Zweig.
 * v1.2: KI-Coach-Task (link==='coach') oeffnete den Coach-Chat via
 *       WaContent.openCoach() (entfaellt mit v1.3).
 * v1.1: Render-Hash — Card wird nur neu gerendert wenn sich der Task-Status
 *       aendert. Vorher: innerHTML-Reset bei jedem Tick (Flackern moeglich).
 *
 * "Erste Schritte"-Card fuer neue Member auf /dashboard (WA-Layout).
 * Wird in .wa-list zwischen Spaces-Strip (#wa-spaces-strip) und #wa-items
 * eingehaengt — also links ueber der Community-Auswahl. Zeigt die Tasks mit
 * Punkten (Backend leitet Status aus Aktivitaeten ab). Verschwindet nur wenn
 * alle Tasks done sind oder per X dismissed (localStorage gl_obcl_dismissed).
 *
 * Task 'onboarding_tour' startet die Spotlight-Tour via Event
 * 'gl:start-onbtour' (member-onboarding-tour.js). Das ist bewusst der einzige
 * Weg, die Tour ein zweites Mal zu sehen.
 * Alle anderen Tasks navigieren via Router auf ihren link.
 *
 * Backend: GET /api/v1/gamification/onboarding-checklist
 */
(function(){
'use strict';
if(typeof API==='undefined') return;

var CARD_ID='gl-obcl-card', LS_KEY='gl_obcl_dismissed', COOL=15000;
var lastFetch=0, cache=null, allDone=false, lastHash='';

function isMember(){
    return typeof State!=='undefined' && State.user &&
        (State.user.role==='member' || State.user.role==='free');
}
function onDash(){ return location.pathname==='/dashboard'; }
function dismissed(){ try{ return localStorage.getItem(LS_KEY)==='1'; }catch(e){ return false; } }

function esc(s){
    return String(s==null?'':s).replace(/[&<>"']/g,function(c){
        return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c];
    });
}

function injectCSS(){
    if(document.getElementById('gl-obcl-css')) return;
    var s=document.createElement('style'); s.id='gl-obcl-css';
    s.textContent=[
        '#'+CARD_ID+'{margin:8px 10px;background:#fff;border:1px solid #e9edef;border-radius:14px;',
        'padding:12px 14px;flex-shrink:0;box-shadow:0 1px 3px rgba(0,0,0,.05)}',
        '.gl-obcl-head{display:flex;align-items:center;justify-content:space-between;gap:8px;margin-bottom:8px}',
        '.gl-obcl-title{font-size:14px;font-weight:700;color:#111b21;display:flex;align-items:center;gap:6px}',
        '.gl-obcl-x{background:none;border:none;font-size:18px;color:#8696a0;cursor:pointer;',
        'padding:4px 8px;line-height:1;min-width:44px;min-height:32px;-webkit-tap-highlight-color:transparent}',
        '.gl-obcl-bar{height:6px;background:#f0f2f5;border-radius:3px;margin-bottom:10px;overflow:hidden}',
        '.gl-obcl-fill{height:100%;background:linear-gradient(90deg,#00a884,#22d3ee);border-radius:3px;transition:width .4s ease}',
        '.gl-obcl-task{display:flex;align-items:center;gap:10px;padding:9px 2px;cursor:pointer;',
        'border-bottom:1px solid #f0f2f5;min-height:44px;-webkit-tap-highlight-color:transparent}',
        '.gl-obcl-task:last-child{border-bottom:none}',
        '.gl-obcl-chk{width:22px;height:22px;border-radius:50%;border:2px solid #cbd5e1;flex-shrink:0;',
        'display:flex;align-items:center;justify-content:center;font-size:13px;color:#fff}',
        '.gl-obcl-task.done .gl-obcl-chk{background:#00a884;border-color:#00a884}',
        '.gl-obcl-lbl{flex:1;font-size:13.5px;color:#111b21;line-height:1.3;min-width:0}',
        '.gl-obcl-task.done .gl-obcl-lbl{color:#8696a0;text-decoration:line-through}',
        '.gl-obcl-pts{background:linear-gradient(135deg,#FFD700,#FFA500);color:#5a3a00;',
        'padding:3px 9px;border-radius:10px;font-size:11.5px;font-weight:700;flex-shrink:0;line-height:1}',
        '.gl-obcl-task.done .gl-obcl-pts{background:#e9edef;color:#8696a0}',
        '@media(min-width:769px){#'+CARD_ID+'{margin:10px 12px}}'
    ].join('');
    document.head.appendChild(s);
}

/**
 * v1.4: Liefert bei einem Fehler den ZULETZT bekannten Stand zurueck statt
 * "alles erledigt" zu behaupten. Ein Aussetzer darf die Karte nicht killen.
 */
async function fetchStatus(force){
    var now=Date.now();
    if(!force && cache && now-lastFetch<COOL) return cache;
    lastFetch=now;
    try{
        var r=await API.get('/gamification/onboarding-checklist');
        if(r && r.tasks){
            cache=r;
            allDone=!!r.all_done;
        }
    }catch(e){ /* v1.4: Stand unveraendert lassen, naechster Tick versucht es erneut */ }
    return cache;
}

function removeCard(){
    var c=document.getElementById(CARD_ID);
    if(c){ c.remove(); lastHash=''; }
}

function handleTask(t){
    if(t.done) return;
    if(t.link==='tour'){
        try{ window.dispatchEvent(new CustomEvent('gl:start-onbtour')); }catch(e){}
        return;
    }
    var link=String(t.link||'');

    // v1.6: Push-Opt-in laeuft direkt hier — Notification.requestPermission()
    // verlangt eine User-Geste, ein Umweg ueber den Router wuerde sie
    // verlieren (und '/push' existiert als Route ohnehin nicht).
    if(link==='push'){
        if(typeof window.GlPushOptin==='function'){
            try{
                window.GlPushOptin().then(function(ok){ if(ok) tick(true); });
            }catch(e){}
        }
        return;
    }

    // v1.5: Tagebuch NIE ueber die alte /diary-Route oeffnen (alter Shell,
    // kaputte Sidebar). In der WA-Shell direkt im Feed rendern.
    if(link.indexOf('/diary')===0
       && typeof window.GlDiaryWaOpen==='function'
       && document.getElementById('wa-ct')){
        try{
            if(window.GlDiaryWaOpen()!==false) return;
        }catch(e){}
    }
    if(typeof Router!=='undefined' && Router.navigate) Router.navigate(t.link);
    else window.location.href=t.link;
}

function render(data){
    var list=document.querySelector('.wa-list');
    var items=document.getElementById('wa-items');
    if(!list || !items){ removeCard(); return; }

    var tasks=(data && data.tasks) || [];
    if(!tasks.length || data.all_done){ removeCard(); return; }

    // v1.1: nur rendern wenn Status sich geaendert hat ODER Card fehlt
    var hash=tasks.map(function(t){return t.key+':'+(t.done?1:0)+':'+t.points;}).join(',');
    var card=document.getElementById(CARD_ID);
    if(card && hash===lastHash) return;
    lastHash=hash;

    var doneCount=tasks.filter(function(t){return t.done;}).length;
    var pct=Math.round(doneCount/tasks.length*100);
    var openPts=tasks.filter(function(t){return !t.done;})
        .reduce(function(a,t){return a+(parseInt(t.points,10)||0);},0);

    var html=
        '<div class="gl-obcl-head">'+
        '<div class="gl-obcl-title">\uD83D\uDE80 Erste Schritte'+
        (openPts>0?' <span class="gl-obcl-pts">+'+openPts+' P offen</span>':'')+'</div>'+
        '<button class="gl-obcl-x" aria-label="Ausblenden" data-obcl-x>\u00D7</button></div>'+
        '<div class="gl-obcl-bar"><div class="gl-obcl-fill" style="width:'+pct+'%"></div></div>'+
        tasks.map(function(t,i){
            return '<div class="gl-obcl-task'+(t.done?' done':'')+'" data-obcl-i="'+i+'">'+
                '<div class="gl-obcl-chk">'+(t.done?'\u2713':'')+'</div>'+
                '<div class="gl-obcl-lbl">'+esc(t.icon)+' '+esc(t.label)+'</div>'+
                '<div class="gl-obcl-pts">+'+(parseInt(t.points,10)||0)+'</div></div>';
        }).join('');

    if(!card){
        card=document.createElement('div');
        card.id=CARD_ID;
        var strip=document.getElementById('wa-spaces-strip');
        if(strip && strip.parentNode===list) list.insertBefore(card, strip.nextSibling);
        else list.insertBefore(card, items);
    }
    card.innerHTML=html;

    card.querySelector('[data-obcl-x]').addEventListener('click',function(){
        try{ localStorage.setItem(LS_KEY,'1'); }catch(e){}
        removeCard();
    });
    card.querySelectorAll('[data-obcl-i]').forEach(function(el){
        el.addEventListener('click',function(){
            var t=tasks[parseInt(el.dataset.obclI,10)];
            if(t) handleTask(t);
        });
    });
}

async function tick(force){
    if(!isMember() || !onDash() || dismissed() || allDone){ removeCard(); return; }
    var data=await fetchStatus(force);
    if(!data) return;                                  // v1.4: noch kein Stand -> spaeter erneut
    if(!onDash()){ removeCard(); return; }             // Pfad kann sich waehrend fetch aendern
    render(data);
}

injectCSS();

var lastPath='';
setInterval(function(){
    if(typeof State==='undefined' || !State.user) return;
    var force=false;
    if(location.pathname!==lastPath){
        lastPath=location.pathname;
        force=onDash(); // bei Rueckkehr aufs Dashboard frisch laden
    }
    tick(force);
},1200);

// Sofort-Refresh wenn Punkte vergeben wurden (Toast-Event existiert bereits)
window.addEventListener('gulu:points-changed',function(){
    setTimeout(function(){ tick(true); },500);
});

window.__glObclLoaded='1.6';
})();
