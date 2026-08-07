/**
 * member-onboarding-tour.js v1.7 (07.08.2026)
 *
 * v1.7: + ERZWUNGENER START via ?tour=1. Workshop-Leads kommen ueber den
 *       Magic-Link (/zugang?t=…&to=feed) in den Feed und standen dort vor
 *       einer fertigen Community ohne jede Fuehrung — die Tour lief nur,
 *       wenn Rolle, localStorage UND Checklist-Status zufaellig passten.
 *       Genau bei diesen Nutzern ist die Fuehrung aber am wichtigsten, denn
 *       sie haben sich nie regulaer registriert.
 *       Mit ?tour=1 startet die Tour unabhaengig von localStorage und vom
 *       Checklist-Status; auch Admins bekommen sie dann (bewusst, damit der
 *       Flow ueberhaupt testbar ist — ohne Flag bleiben Admins wie bisher
 *       aussen vor). Das Flag wird EINMAL beim Laden gelesen und gemerkt,
 *       weil der SPA-Router die Query-Parameter spaeter entfernen kann.
 * v1.6: FIX Werbelink-Step fiel auf Mobile still aus. Der Step (v1.5) sucht
 *       eine SICHTBARE .cw-card. Auf dem Handy liegen die Widgets im
 *       Widgets-Panel/Drawer — waehrend der Tour auf /dashboard ist das zu,
 *       also lieferte findReferralWidget() null und der Step wurde durch
 *       "Ziel fehlt -> skippen" kommentarlos verschluckt. Genau der Schritt,
 *       der am wichtigsten ist (Empfehlungsprogramm = viraler Loop).
 *       Neu: Steps koennen "noSkip:true" + "altText" tragen. Fehlt das Ziel,
 *       wird der Step NICHT uebersprungen, sondern zentriert ohne Spotlight
 *       gezeigt — mit altText, der den Weg zum Widget beschreibt.
 *       Generischer Mechanismus, gilt fuer jeden Step. Nur der Werbelink-Step
 *       nutzt ihn aktuell; alle anderen verhalten sich unveraendert.
 * v1.5: + Werbelink-Step (my_referral). Zeigt auf die Werbelink-Karte in der
 *       rechten Widget-Sidebar (gerendert von community-widgets-sidebar.js).
 *       Das Widget wird seit UserWidgetController v1.8 jedem Member
 *       automatisch angelegt, ist also normalerweise vorhanden.
 * v1.4: + Abnehm-Tagebuch-Widget als LETZTER inhaltlicher Step (vor dem
 *       Abschluss). Zeigt direkt auf das Tagebuch-Widget in der rechten
 *       Sidebar (.cw-card[data-gl-dy], gerendert von
 *       community-widget-diary-patch.js); Fallback: der /diary-CTA-Link im
 *       Widget bzw. ein sichtbarer a[href="/diary"]. Fehlt beides, wird der
 *       Step wie gehabt automatisch uebersprungen. Abschlusstext verweist
 *       jetzt aufs Tagebuch statt auf den Feed.
 * v1.3: + Kurse-Step (zeigt auf den Kurse-Button in der Navigation:
 *       Rail-Button bzw. Mobile-Tab [data-s="courses"]) — weist neue Member
 *       auf die Videokurse hin. Tagebuch-Step-Text verweist zusaetzlich auf
 *       das Erfolgs-Tagebuch-Widget in der rechten Sidebar. Fehlt ein Ziel,
 *       wird der Step wie gehabt automatisch uebersprungen.
 * v1.2: + 2 Feature-Steps: Erfolgs-Tagebuch-Space und Kuehlschrank-Check-Space.
 * v1.1: (a) Boot-Loop beendet sich sauber fuer Nicht-Member (Admins),
 *       (b) Auto-Start wartet aktiv bis das Welcome-Video-Popup zu ist.
 *
 * Mobile-taugliche Spotlight-Tour fuer neue Member auf /dashboard.
 * Startet automatisch NACH dem Welcome-Video-Popup (#member-welcome-modal)
 * oder manuell via Event 'gl:start-onbtour' (Checklist-Task).
 *
 * Spotlight via box-shadow-Cutout (kein z-index-Hack an Targets).
 * Eigene Overlay-ID gl-onbtour-overlay — bewusst NICHT gl-tour-overlay,
 * da community-widget-tour-conflict-patch.js diese auf Mobile killt.
 *
 * Abschluss: POST /gamification/onboarding-tour-done (einmalige Punkte)
 * + POST /engagement/tour-complete (deaktiviert alte Desktop-Tour)
 * + localStorage gl_obtour_done.
 *
 * Schritte mit fehlendem Selektor werden uebersprungen — ausser sie
 * tragen noSkip:true (dann zentriert ohne Spotlight, siehe v1.6).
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

/** Sichtbarkeitspruefung: Element hat Groesse und liegt im Viewport. */
function isVisible(el){
    if(!el) return false;
    var r=el.getBoundingClientRect();
    return r.width>4 && r.height>4 && r.bottom>0 && r.top<window.innerHeight;
}

/**
 * v1.2: Findet ein Space-Element in der Spaces-Leiste per Text-Regex
 * (Name/Title/aria-label). Liefert das kleinste klickbare Eltern-Item.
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

/**
 * v1.3: Findet den sichtbaren Kurse-Navigationsbutton.
 * Desktop: Rail-Button .wa-rb[data-s="courses"]
 * Mobile: Tab .wa-mob-tabs button[data-s="courses"] (nur vorhanden wenn
 *         Kurse als Mobile-Tab konfiguriert ist)
 */
function findCoursesNav(){
    var cands=document.querySelectorAll('[data-s="courses"]');
    for(var i=0;i<cands.length;i++){
        if(isVisible(cands[i])) return cands[i];
    }
    return null;
}

/**
 * v1.4: Findet das Abnehm-Tagebuch-Widget in der rechten Sidebar.
 * Primaer: die vom Diary-Patch markierte Karte (.cw-card[data-gl-dy]).
 * Fallback: ein sichtbarer Link auf /diary (CTA im Widget). Nur sichtbare
 * Elemente qualifizieren (Widgets koennen im Mobile-Drawer verborgen sein).
 */
function findDiaryWidget(){
    var cands=document.querySelectorAll('.cw-card[data-gl-dy], a[href="/diary"]');
    for(var i=0;i<cands.length;i++){
        if(isVisible(cands[i])) return cands[i];
    }
    return null;
}

/**
 * v1.5: Findet die Werbelink-Karte (my_referral) in der rechten Sidebar.
 * Die Karte traegt keine eigene data-Marke, daher Identifikation ueber den
 * Label-Text im Karten-Kopf (".cw-h" -> "Mein Werbelink").
 * Nur sichtbare Karten qualifizieren. Auf Mobile liegt die Karte im
 * Widgets-Drawer und ist waehrend der Tour meist NICHT sichtbar — deshalb
 * traegt der Step seit v1.6 noSkip:true + altText.
 */
function findReferralWidget(){
    var cards=document.querySelectorAll('.cw-card');
    for(var i=0;i<cards.length;i++){
        var c=cards[i];
        var head=c.querySelector('.cw-h');
        var txt=(head?head.textContent:'')||'';
        if(!/werbelink|einladen|referral/i.test(txt)) continue;
        if(isVisible(c)) return c;
    }
    return null;
}

function steps(){
    return [
        { sel:'#wa-spaces-strip, #wa-spaces-strip-desk',
          text:'\uD83D\uDCC1 <b>Deine Spaces</b><br>Themenbereiche der Community \u2014 tippe dich durch!' },
        { find:function(){ return findSpaceInStrip(/tagebuch|diary|erfolgs/); },
          text:'\uD83D\uDCD3 <b>Dein Erfolgs-Tagebuch</b><br>Check t\u00E4glich in 2 Minuten ein: Der KI-Coach erkennt deine Muster \u2014 und du sammelst Punkte + Streaks! Deinen aktuellen Streak siehst du jederzeit im Tagebuch-Widget rechts. \uD83D\uDD25' },
        { find:function(){ return findSpaceInStrip(/k\u00fchlschrank|kuehlschrank|kuhlschrank|fridge/); },
          text:'\uD83E\uDD57 <b>K\u00FChlschrank-Check</b><br>Fotografiere deinen K\u00FChlschrank \u2014 die KI zeigt dir sofort per Ampel, was dich unterst\u00FCtzt. 3 Scans gratis!' },
        { find:findCoursesNav,
          text:'\uD83C\uDF93 <b>Deine Kurse</b><br>Hier findest du alle Videokurse \u2014 Schritt f\u00FCr Schritt zum Ziel. Schau als N\u00E4chstes rein!' },
        { sel:'#wa-items',
          text:'\uD83D\uDCAC <b>Der Feed</b><br>Hier findest du alle Beitr\u00E4ge. Kommentiere und like \u2014 daf\u00FCr gibt\u0027s Punkte!' },
        { sel:'#m-rew-chip',
          text:'\u2B50 <b>Deine Punkte & dein Level</b><br>Sammle Punkte durch Aktivit\u00E4t, steige im Level auf und l\u00F6se Punkte gegen Belohnungen ein.' },
        // v1.6: noSkip — dieser Step MUSS gezeigt werden, auch wenn das
        // Widget im Mobile-Drawer liegt und damit nicht sichtbar ist.
        { find:findReferralWidget, noSkip:true,
          text:'\uD83C\uDF81 <b>Dein pers\u00F6nlicher Einladungslink</b><br>Lade eine Freundin ein \u2014 f\u00FCr jede, die beitritt, bekommst du Punkte. Einfach Link kopieren und per WhatsApp teilen! \uD83C\uDF1F',
          altText:'\uD83C\uDF81 <b>Dein pers\u00F6nlicher Einladungslink</b><br>Lade eine Freundin ein \u2014 f\u00FCr jede, die beitritt, bekommst du Punkte. Du findest deinen Link jederzeit in deinen <b>Widgets</b> unter \u201EMein Werbelink\u201C. \uD83C\uDF1F' },
        { find:findDiaryWidget,
          text:'\uD83D\uDCD3 <b>Dein Abnehm-Tagebuch</b><br>Dein wichtigstes Werkzeug: Check hier jeden Tag in 2 Minuten ein. Der KI-Coach erkennt deine Muster \u2014 f\u00FCr deinen ersten Check-in gibt\u0027s <b>+50 Punkte</b>! \uD83D\uDD25' },
        { sel:null,
          text:'\uD83C\uDF89 <b>Du bist startklar!</b><br>Starte am besten gleich mit deinem ersten Eintrag im Abnehm-Tagebuch \u2014 los geht\u0027s!' }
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
        'left:12px;right:12px;margin:0 auto;transition:top .3s ease,bottom .3s ease}',
        '.gl-obt-txt{font-size:14.5px;line-height:1.5;color:#111b21}',
        '.gl-obt-txt b{color:#00a884}',
        '.gl-obt-row{display:flex;align-items:center;justify-content:space-between;margin-top:14px;gap:10px}',
        '.gl-obt-dots{display:flex;gap:5px}',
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

function endTour(completed){
    active=false;
    var ov=document.getElementById(OV_ID);
    if(ov) ov.remove();
    setLsDone();
    // Alte Desktop-Tour (member-engagement.js) dauerhaft deaktivieren
    API.post('/engagement/tour-complete').catch(function(){});
    if(!completed) return;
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
    // Fremde/alte Tour-Overlays entfernen (Desktop-Tour aus member-engagement.js)
    var old=document.getElementById('gl-tour-overlay');
    if(old) old.remove();
    var ex=document.getElementById(OV_ID);
    if(ex) ex.remove();

    active=true;
    injectCSS();

    var st=steps(), idx=0;
    var ov=document.createElement('div');
    ov.id=OV_ID;
    ov.innerHTML='<div class="gl-obt-spot" id="gl-obt-spot"></div><div class="gl-obt-bubble" id="gl-obt-bubble"></div>';
    document.body.appendChild(ov);

    function visibleTarget(s){
        // v1.2: eigene Finder-Funktion pro Step (z.B. Space in der Leiste)
        if(typeof s.find==='function'){
            try{ return s.find(); }catch(e){ return null; }
        }
        if(!s.sel) return null;
        var cands=s.sel.split(',');
        for(var i=0;i<cands.length;i++){
            var el=document.querySelector(cands[i].trim());
            if(isVisible(el)) return el;
        }
        return null;
    }

    function show(){
        if(!active) return;
        if(idx>=st.length){ endTour(true); return; }
        var s=st[idx];
        var spot=document.getElementById('gl-obt-spot');
        var bub=document.getElementById('gl-obt-bubble');
        if(!spot || !bub){ endTour(false); return; }

        var hasTarget=!!(s.sel || s.find);
        var el=hasTarget?visibleTarget(s):null;
        // v1.6: Ziel fehlt -> normal skippen, ausser der Step ist als
        // noSkip markiert (dann zentriert ohne Spotlight zeigen).
        if(hasTarget && !el && !s.noSkip){ idx++; show(); return; }

        // v1.6: ohne sichtbares Ziel ggf. den erklaerenden Alternativtext
        var txt=(!el && s.altText) ? s.altText : s.text;

        if(el){
            var r=el.getBoundingClientRect();
            var pad=6;
            spot.style.display='block';
            spot.style.top=(r.top-pad)+'px';
            spot.style.left=(r.left-pad)+'px';
            spot.style.width=(r.width+pad*2)+'px';
            spot.style.height=Math.min(r.height+pad*2, window.innerHeight*0.5)+'px';
            bub.style.transform='';
            // Bubble unterhalb, sonst oberhalb
            var below=r.bottom+pad+12;
            if(below+170<window.innerHeight){
                bub.style.top=below+'px'; bub.style.bottom='auto';
            } else {
                bub.style.top='auto';
                bub.style.bottom=(window.innerHeight-r.top+pad+12)+'px';
            }
        } else {
            // Kein Ziel (Abschluss-Schritt oder noSkip ohne Widget):
            // zentriert, kein Spotlight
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

        bub.querySelector('[data-obt-next]').addEventListener('click',function(){
            if(isLast){ endTour(true); } else { bub.style.transform=''; idx++; show(); }
        });
        var skip=bub.querySelector('[data-obt-skip]');
        if(skip) skip.addEventListener('click',function(){ endTour(false); });
    }

    show();
}

// v1.1: startet die Tour sobald das Welcome-Popup zu ist (max ~10 Min warten)
function startWhenWelcomeClosed(){
    var tries=0;
    var t=setInterval(function(){
        tries++;
        if(tries>600){ clearInterval(t); return; }
        if(!onDash()){ clearInterval(t); return; }
        if(welcomeOpen()) return;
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
// v1.7: FORCED (?tour=1) haengt localStorage und Checklist-Status aus.
var bootInt=setInterval(async function(){
    if(autoChecked || (lsDone() && !FORCED)){ clearInterval(bootInt); return; }
    // v1.1: Admins raus — v1.7: ausser bei ?tour=1 (Testbarkeit)
    if(!FORCED && typeof State!=='undefined' && State.user && !isMember()){ clearInterval(bootInt); return; }
    if(!FORCED && !isMember()) return;
    if(!onDash()) return;
    if(typeof API==='undefined' || typeof API.get!=='function') return;
    autoChecked=true;
    clearInterval(bootInt);
    if(FORCED){ startWhenWelcomeClosed(); return; }
    try{
        var r=await API.get('/gamification/onboarding-checklist');
        var t=(r && r.tasks || []).find(function(x){ return x.key==='onboarding_tour'; });
        if(t && t.done){ setLsDone(); return; }
    }catch(e){ return; }  // Fehler -> kein Auto-Start, manueller bleibt moeglich
    startWhenWelcomeClosed();
},900);

window.__glObtourLoaded='1.7';
})();
