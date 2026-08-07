/**
 * member-onboarding-tour.js v2.4 (07.08.2026)
 *
 * v2.4: FIX — beim Feed-Step verschwand die Sprechblase komplett.
 *   Ursache: die Blase wird relativ zum Ziel gesetzt. Passt sie nicht mehr
 *   darunter, landete sie im else-Zweig ueber dem Ziel:
 *       bottom = innerHeight - r.top + 18
 *   #wa-ct (die mittlere Spalte) beginnt aber fast ganz oben und ist fast so
 *   hoch wie der Bildschirm -> r.top ~ 0 -> bottom ~ innerHeight -> die Blase
 *   stand vollstaendig OBERHALB des sichtbaren Bereichs. Bei kleinen Zielen
 *   (Chip, Composer) fiel das nie auf.
 *   Jetzt: placeBubble() prueft beide Richtungen auf echten Platz und faellt
 *   sonst auf eine feste Position unten zurueck (der Spotlight ist ohnehin auf
 *   50% Bildschirmhoehe gedeckelt, unten ist also abgedunkelter Raum frei).
 *   Zusaetzlich clampBubble() NACH dem Rendern: die Hoehe der Blase steht erst
 *   mit dem Inhalt fest (z.B. die Punkte-Liste ist deutlich hoeher) — ragt sie
 *   aus dem Viewport, wird sie zurueckgeholt. Damit kann kein Step mehr
 *   unsichtbar werden.
 *
 * v2.3: (a) Feed-Step zeigte die falsche Spalte (#wa-items = linke Liste),
 *   korrigiert auf #wa-ct. (b) Serverseitiger Marker member_tour_status ueber
 *   GET /engagement/tour-status + POST /engagement/tour-complete, damit die
 *   Tour geraeteuebergreifend nur einmal laeuft.
 * v2.2: TOUR LAEUFT NUR NOCH EINMAL — ?tour=1 haengt den localStorage-Marker
 *   nicht mehr aus, Marker wird bereits beim START gesetzt. Offene Schritte
 *   bleiben in der "Erste Schritte"-Karte links sichtbar
 *   (member-onboarding-checklist.js), die die Tour per Klick erneut startet.
 * v2.1: Start-Guard (targetReady), Retry statt Sofort-Fallback (`retries`),
 *   Werbelink-Karte wird in den Viewport gescrollt, Punkte-Uebersicht-Step
 *   mit html()-Funktion (earn_rules).
 * v2.0: Tour neu geschnitten — von "Feature-Rundgang" zu "was tue ich jetzt".
 * v1.7: + erzwungener Start via ?tour=1 (einmal beim Laden gelesen).
 * v1.6: noSkip + altText statt kommentarlosem Verschlucken.
 * v1.5–v1.1: Werbelink-, Kurse-, Tagebuch-, Space-Steps; Admin-Guard.
 *
 * Spotlight via box-shadow-Cutout (kein z-index-Hack an Targets).
 * Overlay-ID gl-onbtour-overlay — bewusst NICHT gl-tour-overlay, da
 * community-widget-tour-conflict-patch.js diese auf Mobile killt.
 *
 * Abschluss: POST /gamification/onboarding-tour-done (einmalige Punkte)
 * + POST /engagement/tour-complete + localStorage gl_obtour_done.
 */
(function(){
'use strict';
if(typeof API==='undefined') return;

var OV_ID='gl-onbtour-overlay', LS_KEY='gl_obtour_done';
var active=false, autoChecked=false;

// v1.7: EINMAL beim Laden lesen — der SPA-Router raeumt die Query spaeter weg.
var FORCED=(function(){
    try{ return new URLSearchParams(location.search).get('tour')==='1'; }
    catch(e){ return false; }
})();

function isMember(){
    return typeof State!=='undefined' && State.user &&
        (State.user.role==='member' || State.user.role==='free');
}
function onDash(){ return location.pathname==='/dashboard'; }
function lsDone(){ try{ return localStorage.getItem(LS_KEY)==='1'; }catch(e){ return false; } }
function setLsDone(){ try{ localStorage.setItem(LS_KEY,'1'); }catch(e){} }
function welcomeOpen(){ return !!document.getElementById('member-welcome-modal'); }

function esc(s){
    return String(s==null?'':s).replace(/[&<>"']/g,function(c){
        return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c];
    });
}

/** Sichtbarkeitspruefung: Element hat Groesse und liegt im Viewport. */
function isVisible(el){
    if(!el) return false;
    var r=el.getBoundingClientRect();
    return r.width>4 && r.height>4 && r.bottom>0 && r.top<window.innerHeight;
}

/** Ersten sichtbaren Treffer aus einer Selektor-Liste. */
function firstVisible(sels){
    for(var i=0;i<sels.length;i++){
        var list=document.querySelectorAll(sels[i]);
        for(var j=0;j<list.length;j++){ if(isVisible(list[j])) return list[j]; }
    }
    return null;
}

/**
 * v2.1: Ist das Dashboard soweit gerendert, dass die Tour Ziele findet?
 * Ohne diese Pruefung startete die Tour beim Sprung aus dem Webinarraum
 * zu frueh und fiel reihenweise auf Ersatztexte zurueck.
 */
function targetReady(){
    return !!firstVisible(['#wa-items','#wa-spaces-strip','#wa-spaces-strip-desk',
        '[data-s="spaces"]','#m-rew-chip']);
}

/**
 * v2.0: Spaces — Desktop-Leiste ODER Mobile-Tab. Vorher nur die Leiste,
 * dadurch fiel der Step auf dem Handy komplett aus.
 */
function findSpaces(){
    return firstVisible(['#wa-spaces-strip','#wa-spaces-strip-desk',
        '[data-s="spaces"]','.wa-spaces-strip','#wa-spaces']);
}

/**
 * v1.2: Space in der Leiste per Text-Regex (Name/Title/aria-label).
 * Liefert das kleinste klickbare Eltern-Item.
 */
function findSpaceInStrip(re){
    var strips=document.querySelectorAll('#wa-spaces-strip, #wa-spaces-strip-desk');
    for(var s=0;s<strips.length;s++){
        var items=strips[s].querySelectorAll('*');
        for(var i=0;i<items.length;i++){
            var el=items[i];
            if(el.children.length>3) continue; // nur Blatt-nahe Elemente
            var txt=((el.textContent||'')+' '+(el.getAttribute('title')||'')+' '+(el.getAttribute('aria-label')||'')).toLowerCase();
            if(!re.test(txt)) continue;
            var item=el.closest('[data-space-id], a, button, [role="button"], li') || el;
            if(isVisible(item)) return item;
        }
    }
    return null;
}

/** v1.3: Kurse-Navigation (Desktop-Rail bzw. Mobile-Tab). */
function findCoursesNav(){
    return firstVisible(['[data-s="courses"]']);
}

/**
 * v2.0: Post-Composer. Die Textarea-IDs stammen aus
 * member-wa-composer-extras.js (identisch zu member-composer-points-hint.js).
 * Gespotlightet wird der umgebende Block, damit der Hinweistext mit im
 * Ausschnitt liegt.
 */
function findComposer(){
    var ids=['wfc-ta','wa-post-ta','cf-post-ta','post-content'];
    for(var i=0;i<ids.length;i++){
        var ta=document.getElementById(ids[i]);
        if(isVisible(ta)) return ta.parentElement || ta;
    }
    return firstVisible(['#wa-composer','.wfc','.wa-composer','[data-composer]']);
}

/** v1.4: Abnehm-Tagebuch-Widget bzw. dessen /diary-CTA. */
function findDiaryWidget(){
    return firstVisible(['.cw-card[data-gl-dy]','a[href="/diary"]']);
}

// ── Widget-Drawer (rechte Sidebar / Mobile-Drawer) ────────────────
// #cw-drawer + #cw-toggle stammen aus community-widgets-sidebar.js,
// die offen-Klasse cw-d-open aus community-widget-tab-tap-fix.js.
function widgetsOpen(){
    var d=document.getElementById('cw-drawer');
    return !!(d && d.classList.contains('cw-d-open'));
}
function openWidgets(){
    if(widgetsOpen()) return;
    var t=document.getElementById('cw-toggle');
    if(t){ try{ t.click(); }catch(e){} }
}

/**
 * v1.5: Werbelink-Karte (my_referral). Die Karte traegt keine data-Marke,
 * daher ueber den Label-Text im Kartenkopf (".cw-h").
 * v2.1: Karte wird aktiv in den Viewport gescrollt. Im Drawer liegt sie
 * haeufig unterhalb des sichtbaren Bereichs — isVisible() schlug fehl und
 * der Step zeigte nur den Ersatztext ohne den echten Link. Der Retry des
 * Step-Loops misst danach neu.
 */
function findReferralWidget(){
    var cards=document.querySelectorAll('.cw-card');
    var hit=null;
    for(var i=0;i<cards.length;i++){
        var head=cards[i].querySelector('.cw-h');
        var txt=(head?head.textContent:'')||'';
        if(!/werbelink|einladen|empfehl|referral/i.test(txt)) continue;
        hit=cards[i];
        break;
    }
    if(!hit) return null;
    if(isVisible(hit)) return hit;
    try{ hit.scrollIntoView({block:'center'}); }catch(e){}
    return isVisible(hit) ? hit : null;
}

// ── v2.1: Punkte-Aktionen (earn_rules) fuer den Uebersichts-Step ──
var EARN_HTML='';
function loadEarnRules(){
    if(EARN_HTML || typeof API.get!=='function') return;
    API.get('/gamification/earn-rules').then(function(r){
        var rules=(r && (r.rules || r.earn_rules)) || [];
        if(!rules.length) return;
        rules.sort(function(a,b){ return (parseInt(b.points,10)||0)-(parseInt(a.points,10)||0); });
        var li='';
        rules.slice(0,5).forEach(function(x){
            li+='<li><span>'+esc(x.icon||'\u2B50')+' '+esc(x.label||'')+'</span>'
              + '<b>+'+(parseInt(x.points,10)||0)+'</b></li>';
        });
        if(li) EARN_HTML='<ul class="gl-obt-earn">'+li+'</ul>';
    }).catch(function(){});
}

/**
 * v2.0/v2.1: Reihenfolge = Orientierung -> erste Handlung -> Belohnung ->
 * Weitergeben. Tenant-spezifische Steps bleiben optional (skippen still).
 */
function steps(){
    return [
        { sel:null,
          text:'\uD83D\uDC4B <b>Willkommen!</b><br>In 60 Sekunden zeige ich dir, wo alles liegt \u2014 und womit du am besten startest.' },
        { find:findSpaces, noSkip:true, retries:6,
          text:'\uD83D\uDCC1 <b>Deine Spaces</b><br>Die Themenbereiche der Community. Tippe dich durch \u2014 jeder Space hat seinen eigenen Feed.',
          altText:'\uD83D\uDCC1 <b>Deine Spaces</b><br>Die Themenbereiche der Community findest du \u00FCber den Reiter <b>Spaces</b>. Jeder Space hat seinen eigenen Feed.' },
        // v2.3: Mitte (#wa-ct), NICHT #wa-items (das ist die linke Liste).
        { sel:'#wa-ct, .wa-ct', noSkip:true, retries:8,
          text:'\uD83D\uDCAC <b>Der Feed</b><br>Hier laufen alle Beitr\u00E4ge zusammen \u2014 von der Community und von den KI-Experten.',
          altText:'\uD83D\uDCAC <b>Der Feed</b><br>Hier laufen alle Beitr\u00E4ge zusammen \u2014 von der Community und von den KI-Experten.' },
        { find:findComposer, noSkip:true, retries:6,
          text:'\u270D\uFE0F <b>Schritt 1: Stell dich kurz vor</b><br>Schreib hier deinen ersten Beitrag \u2014 wer du bist und was du dir vornimmst. Ab <b>40 Zeichen</b> gibt es daf\u00FCr Punkte.',
          altText:'\u270D\uFE0F <b>Schritt 1: Stell dich kurz vor</b><br>Ganz oben im Feed schreibst du deinen ersten Beitrag \u2014 wer du bist und was du dir vornimmst. Ab <b>40 Zeichen</b> gibt es daf\u00FCr Punkte.' },
        { sel:null,
          text:'\uD83D\uDC4D <b>Schritt 2: Reagiere und kommentiere</b><br>Unter jedem Beitrag findest du Reaktionen und ein Kommentarfeld. Beides bringt dir Punkte \u2014 und die KI-Experten antworten dir auf deine Fragen.' },
        { sel:'#m-rew-chip', noSkip:true, retries:6,
          text:'\u2B50 <b>Deine Punkte & dein Level</b><br>Jede Aktivit\u00E4t z\u00E4hlt. Mit Punkten steigst du im Level auf und l\u00F6st Belohnungen ein.',
          altText:'\u2B50 <b>Deine Punkte & dein Level</b><br>Deinen Punktestand siehst du oben in der Leiste. Jede Aktivit\u00E4t z\u00E4hlt \u2014 mit Punkten steigst du im Level auf und l\u00F6st Belohnungen ein.' },
        // v2.1: Uebersicht der Punkte-Aktionen — Text wird erst beim Anzeigen
        // gebaut, weil die Regeln asynchron nachgeladen werden.
        { sel:null,
          html:function(){
              return '\uD83C\uDFAF <b>Daf\u00FCr bekommst du Punkte</b>'
                  + (EARN_HTML || '<br>Beitrag schreiben, kommentieren, reagieren, t\u00E4glich vorbeischauen \u2014 und Freunde einladen.')
                  + '<div class="gl-obt-sm">Die komplette Liste findest du jederzeit unter \u201ERewards\u201C.</div>';
          } },
        { find:findCoursesNav,
          text:'\uD83C\uDF93 <b>Deine Kurse</b><br>Alle Videokurse liegen hier \u2014 Schritt f\u00FCr Schritt zum Ziel.' },
        { find:function(){ return findSpaceInStrip(/tagebuch|diary|erfolgs/); },
          text:'\uD83D\uDCD3 <b>Dein Erfolgs-Tagebuch</b><br>T\u00E4glich 2 Minuten einchecken: Der KI-Coach erkennt deine Muster \u2014 und du sammelst Punkte + Streaks. \uD83D\uDD25' },
        { find:function(){ return findSpaceInStrip(/k\u00fchlschrank|kuehlschrank|kuhlschrank|fridge/); },
          text:'\uD83E\uDD57 <b>K\u00FChlschrank-Check</b><br>Fotografiere deinen K\u00FChlschrank \u2014 die KI zeigt dir per Ampel, was dich unterst\u00FCtzt. 3 Scans gratis!' },
        { find:findDiaryWidget,
          text:'\uD83D\uDCD3 <b>Tagebuch-Widget</b><br>Hier siehst du deinen Streak auf einen Blick \u2014 f\u00FCr deinen ersten Check-in gibt es <b>+50 Punkte</b>.' },
        // v2.0: LETZTER inhaltlicher Step — oeffnet den Widget-Drawer und
        // laesst ihn offen, damit der Link sofort kopierbar ist.
        // v2.1: retries, weil der Drawer seine Karten per API nachlaedt.
        { find:findReferralWidget, noSkip:true, before:openWidgets, wait:700, retries:10,
          text:'\uD83C\uDF81 <b>Dein pers\u00F6nlicher Einladungslink</b><br>Teile ihn per WhatsApp \u2014 f\u00FCr jede Person, die \u00FCber deinen Link beitritt, bekommst du Punkte. \uD83C\uDF1F',
          altText:'\uD83C\uDF81 <b>Dein pers\u00F6nlicher Einladungslink</b><br>Du findest ihn jederzeit in deinen <b>Widgets</b> unter \u201EMein Werbelink\u201C. F\u00FCr jede Person, die \u00FCber deinen Link beitritt, bekommst du Punkte. \uD83C\uDF1F' },
        { sel:null,
          text:'\uD83C\uDF89 <b>Du bist startklar!</b><br>Dein n\u00E4chster Schritt: Schreib deine kurze Vorstellung in den Feed \u2014 danach l\u00E4uft der Rest von allein.' }
    ];
}

function injectCSS(){
    if(document.getElementById('gl-onbtour-css')) return;
    var s=document.createElement('style'); s.id='gl-onbtour-css';
    s.textContent=[
        '#'+OV_ID+'{position:fixed;inset:0;z-index:100000}',
        '.gl-obt-spot{position:fixed;border-radius:14px;',
        'box-shadow:0 0 0 9999px rgba(15,23,42,.62);transition:all .3s ease;pointer-events:none}',
        '.gl-obt-bubble{position:fixed;background:#fff;border-radius:14px;padding:16px;',
        'box-shadow:0 8px 30px rgba(0,0,0,.3);max-width:320px;z-index:100001;',
        'left:12px;right:12px;margin:0 auto;max-height:calc(100vh - 32px);overflow-y:auto;',
        'transition:top .3s ease,bottom .3s ease}',
        '.gl-obt-txt{font-size:14.5px;line-height:1.5;color:#111b21}',
        '.gl-obt-txt b{color:#00a884}',
        '.gl-obt-earn{list-style:none;margin:10px 0 0;padding:0;font-size:13px;line-height:1.35}',
        '.gl-obt-earn li{display:flex;align-items:center;justify-content:space-between;gap:10px;',
        'padding:6px 0;border-bottom:1px solid #eef2f5}',
        '.gl-obt-earn li:last-child{border-bottom:none}',
        '.gl-obt-earn li span{min-width:0;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}',
        '.gl-obt-earn li b{color:#00a884;flex-shrink:0}',
        '.gl-obt-sm{font-size:12px;color:#8696a0;margin-top:8px}',
        '.gl-obt-row{display:flex;align-items:center;justify-content:space-between;margin-top:14px;gap:10px}',
        '.gl-obt-dots{display:flex;gap:5px;flex-wrap:wrap;max-width:120px}',
        '.gl-obt-dot{width:7px;height:7px;border-radius:50%;background:#e2e8f0}',
        '.gl-obt-dot.on{background:#00a884}',
        '.gl-obt-btns{display:flex;gap:8px}',
        '.gl-obt-skip{background:none;border:none;color:#8696a0;font-size:13px;cursor:pointer;',
        'padding:10px 8px;min-height:44px;-webkit-tap-highlight-color:transparent}',
        '.gl-obt-next{background:linear-gradient(135deg,#00a884,#22d3ee);color:#fff;border:none;',
        'border-radius:11px;padding:10px 20px;font-size:14px;font-weight:700;cursor:pointer;',
        'min-height:44px;-webkit-tap-highlight-color:transparent}',
        '.gl-obt-next:active{transform:scale(.96)}',
        '@media(min-width:769px){.gl-obt-bubble{left:auto;right:auto;width:320px}}'
    ].join('');
    document.head.appendChild(s);
}

/**
 * v2.4: Blase relativ zum Ziel setzen — mit echtem Platz-Check in BEIDE
 * Richtungen. Fuellt das Ziel den Bildschirm (z.B. die mittlere Spalte),
 * gibt es weder unter noch ueber ihm Platz; dann steht die Blase fest unten.
 * Der Spotlight ist auf 50% Bildschirmhoehe gedeckelt, unten bleibt also
 * abgedunkelter Raum frei.
 */
function placeBubble(bub, r, pad){
    var H = window.innerHeight, need = 200;
    bub.style.transform = '';
    var below = r.bottom + pad + 12;
    if(H - below >= need){ bub.style.top = below + 'px'; bub.style.bottom = 'auto'; return; }
    if(r.top - pad - 12 >= need){ bub.style.top = 'auto'; bub.style.bottom = (H - r.top + pad + 12) + 'px'; return; }
    bub.style.top = 'auto'; bub.style.bottom = '20px';
}

/**
 * v2.4: Sicherheitsnetz NACH dem Rendern. Die Hoehe der Blase steht erst mit
 * dem Inhalt fest (die Punkte-Liste ist z.B. deutlich hoeher als ein
 * Zweizeiler). Ragt sie aus dem Viewport, wird sie zurueckgeholt — kein Step
 * darf unsichtbar sein.
 */
function clampBubble(bub){
    var H = window.innerHeight;
    var br = bub.getBoundingClientRect();
    if(br.top >= 8 && br.bottom <= H - 8) return;
    bub.style.transform = '';
    bub.style.top = 'auto';
    bub.style.bottom = '20px';
    br = bub.getBoundingClientRect();
    if(br.top < 8){ bub.style.bottom = 'auto'; bub.style.top = '8px'; }
}

/** v2.0: Abschluss fuehrt in den Composer statt ins Leere. */
function focusComposer(){
    var ids=['wfc-ta','wa-post-ta','cf-post-ta','post-content'];
    for(var i=0;i<ids.length;i++){
        var ta=document.getElementById(ids[i]);
        if(ta && isVisible(ta)){
            try{ ta.scrollIntoView({behavior:'smooth',block:'center'}); ta.focus(); }catch(e){}
            return;
        }
    }
}

function endTour(completed){
    active=false;
    var ov=document.getElementById(OV_ID);
    if(ov) ov.remove();
    setLsDone();
    // Alte Desktop-Tour (member-engagement.js) dauerhaft deaktivieren
    API.post('/engagement/tour-complete').catch(function(){});
    if(!completed) return;
    setTimeout(focusComposer,400);
    API.post('/gamification/onboarding-tour-done').then(function(res){
        var a=res && res.awarded;
        if(a && a.points){
            if(typeof Toast!=='undefined' && Toast.success)
                Toast.success('\uD83E\uDDED +'+a.points+' Punkte \u2014 Tour abgeschlossen!');
            try{ window.dispatchEvent(new CustomEvent('gulu:points-changed')); }catch(e){}
        } else if(typeof Toast!=='undefined' && Toast.success){
            Toast.success('Tour abgeschlossen! \uD83C\uDF89');
        }
    }).catch(function(){});
}

function startTour(){
    if(active || !onDash() || welcomeOpen()) return;
    var old=document.getElementById('gl-tour-overlay');
    if(old) old.remove();
    var ex=document.getElementById(OV_ID);
    if(ex) ex.remove();

    active=true;
    setLsDone(); // v2.2: gilt ab jetzt als gezeigt (auch bei Abbruch)
    // v2.3: serverseitiger Marker (member_tour_status) — ueberlebt
    // Browserwechsel und geleerten localStorage.
    try{ API.post('/engagement/tour-complete').catch(function(){}); }catch(e){}
    injectCSS();
    loadEarnRules(); // v2.1: laeuft parallel, Step wartet nicht darauf

    var st=steps(), idx=0;
    var ov=document.createElement('div');
    ov.id=OV_ID;
    ov.innerHTML='<div class="gl-obt-spot" id="gl-obt-spot"></div><div class="gl-obt-bubble" id="gl-obt-bubble"></div>';
    document.body.appendChild(ov);

    function visibleTarget(s){
        if(typeof s.find==='function'){
            try{ return s.find(); }catch(e){ return null; }
        }
        if(!s.sel) return null;
        return firstVisible(s.sel.split(',').map(function(x){ return x.trim(); }));
    }

    function show(){
        if(!active) return;
        if(idx>=st.length){ endTour(true); return; }
        var s=st[idx];

        // v2.0: Vorbereitende Aktion (z.B. Widget-Drawer oeffnen), dann warten
        // bis das UI nachgezogen hat. Laeuft pro Step genau einmal.
        if(typeof s.before==='function' && !s._prepped){
            s._prepped=1;
            try{ s.before(); }catch(e){}
            setTimeout(show, s.wait||500);
            return;
        }

        var spot=document.getElementById('gl-obt-spot');
        var bub=document.getElementById('gl-obt-bubble');
        if(!spot || !bub){ endTour(false); return; }

        var hasTarget=!!(s.sel || s.find);
        var el=hasTarget?visibleTarget(s):null;

        // v2.1: Ziel noch nicht da -> erneut versuchen statt sofort Ersatztext.
        if(hasTarget && !el && (s.retries||0) > (s._tries||0)){
            s._tries=(s._tries||0)+1;
            setTimeout(show, 400);
            return;
        }
        if(hasTarget && !el && !s.noSkip){ idx++; show(); return; }

        var base=(typeof s.html==='function') ? s.html() : s.text;
        var txt=(!el && s.altText) ? s.altText : base;

        if(el){
            var r=el.getBoundingClientRect();
            var pad=6;
            spot.style.display='block';
            spot.style.top=(r.top-pad)+'px';
            spot.style.left=(r.left-pad)+'px';
            spot.style.width=(r.width+pad*2)+'px';
            spot.style.height=Math.min(r.height+pad*2, window.innerHeight*0.5)+'px';
            placeBubble(bub, r, pad); // v2.4
        } else {
            spot.style.display='none';
            bub.style.top='50%'; bub.style.bottom='auto';
            bub.style.transform='translateY(-50%)';
        }

        var isLast=(idx===st.length-1);
        bub.innerHTML=
            '<div class="gl-obt-txt">'+txt+'</div>'+
            '<div class="gl-obt-row">'+
            '<div class="gl-obt-dots">'+st.map(function(_,i){
                return '<span class="gl-obt-dot'+(i===idx?' on':'')+'"></span>';
            }).join('')+'</div>'+
            '<div class="gl-obt-btns">'+
            (isLast?'':'<button class="gl-obt-skip" data-obt-skip>\u00DCberspringen</button>')+
            '<button class="gl-obt-next" data-obt-next>'+(isLast?'Los geht\u0027s! \uD83D\uDE80':'Weiter \u2192')+'</button>'+
            '</div></div>';

        clampBubble(bub); // v2.4: erst jetzt steht die Hoehe fest

        bub.querySelector('[data-obt-next]').addEventListener('click',function(){
            if(isLast){ endTour(true); } else { bub.style.transform=''; idx++; show(); }
        });
        var skip=bub.querySelector('[data-obt-skip]');
        if(skip) skip.addEventListener('click',function(){ endTour(false); });
    }

    show();
}

// v1.1/v2.1: startet die Tour sobald das Welcome-Popup zu UND das Dashboard
// gerendert ist (max ~10 Min warten).
function startWhenWelcomeClosed(){
    var tries=0;
    var t=setInterval(function(){
        tries++;
        if(tries>600){ clearInterval(t); return; }
        if(!onDash()){ clearInterval(t); return; }
        if(welcomeOpen()) return;
        if(!targetReady() && tries<120) return; // v2.1: Render abwarten (~60s)
        clearInterval(t);
        setTimeout(startTour,800);
    },1000);
}

// Manueller Start (Checklist-Task) — immer erlaubt, auch nach lsDone
window.addEventListener('gl:start-onbtour',function(){
    if(!onDash()){
        if(typeof Router!=='undefined' && Router.navigate){
            Router.navigate('/dashboard');
            setTimeout(startTour,900);
            return;
        }
    }
    startTour();
});

// Auto-Start: einmalig, Backend-Check -> dann auf Welcome-Popup-Ende warten
var bootInt=setInterval(async function(){
    // v2.2: lsDone() gewinnt immer — ?tour=1 haengt den Marker NICHT mehr aus.
    if(autoChecked || lsDone()){ clearInterval(bootInt); return; }
    if(!FORCED && typeof State!=='undefined' && State.user && !isMember()){ clearInterval(bootInt); return; }
    if(!FORCED && !isMember()) return;
    if(!onDash()) return;
    if(typeof API==='undefined' || typeof API.get!=='function') return;
    autoChecked=true;
    clearInterval(bootInt);
    // v2.3: Server-Marker zuerst — gilt geraeteuebergreifend.
    try{
        var ts=await API.get('/engagement/tour-status');
        if(ts && ts.completed){ setLsDone(); return; }
    }catch(e){ /* Endpoint nicht erreichbar -> Checkliste entscheidet */ }
    // v2.2: Backend bleibt Quelle der Wahrheit — auch bei ?tour=1.
    try{
        var r=await API.get('/gamification/onboarding-checklist');
        var t=(r && r.tasks || []).find(function(x){ return x.key==='onboarding_tour'; });
        if(t && t.done){ setLsDone(); return; }
    }catch(e){ if(!FORCED) return; }
    startWhenWelcomeClosed();
},900);

window.__glObtourLoaded='2.4';
})();
