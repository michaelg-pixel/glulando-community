/**
 * member-dark-toggle.js v1.0
 * Dark-Mode-Umschalter NUR fuer Member-Community-Ansicht (.wa-shell).
 * - Desktop: Button unten im linken Rail (.wa-rail-bot)
 * - Mobile:  Button im Listen-Header (.wa-lh-btns)
 * Persistenz: localStorage 'gl_member_dark' (eigener Key, kollidiert NICHT
 * mit dem alten 'gl_dark', das von dark-mode-kill.js geloescht wird).
 * Admin/SuperAdmin bleibt unberuehrt: greift nur wenn .wa-shell existiert
 * UND role === 'member'.
 */
(function(){
'use strict';

var KEY = 'gl_member_dark';
var booted = false;

/* FOUC-Fix: dark sofort setzen, noch bevor State.user geladen ist.
   Ohne das blitzt beim Reload kurz das helle Design auf.
   Greift nur auf .wa-shell-Seiten (Member-Community), nie auf /admin. */
try{
    if(localStorage.getItem(KEY) === '1' && location.pathname.indexOf('/admin') !== 0){
        document.body.classList.add('dark');
    }
}catch(e){}

function isMember(){
    return typeof State !== 'undefined' && State.user && State.user.role === 'member';
}

function isDark(){
    try { return localStorage.getItem(KEY) === '1'; } catch(e){ return false; }
}

function apply(on){
    document.body.classList.toggle('dark', !!on);
    try { localStorage.setItem(KEY, on ? '1' : '0'); } catch(e){}
    document.querySelectorAll('.wa-theme-tgl').forEach(function(b){
        b.innerHTML = on ? '\u2600\uFE0F' : '\u{1F319}';
        b.setAttribute('aria-label', on ? 'Helles Design' : 'Dunkles Design');
        b.setAttribute('aria-pressed', on ? 'true' : 'false');
        b.title = on ? 'Helles Design' : 'Dunkles Design';
    });
}

function toggle(){
    apply(!document.body.classList.contains('dark'));
}

function makeBtn(){
    var b = document.createElement('button');
    b.type = 'button';
    b.className = 'wa-theme-tgl';
    b.addEventListener('click', function(e){
        e.preventDefault();
        e.stopPropagation();
        toggle();
    });
    return b;
}

/* Buttons einhaengen — idempotent, laeuft bei jedem Re-Render erneut */
function mount(){
    var shell = document.querySelector('.wa-shell');
    if(!shell) return false;

    /* Desktop: unten im Rail */
    var rail = shell.querySelector('.wa-rail-bot');
    if(rail && !rail.querySelector('.wa-theme-tgl')){
        rail.insertBefore(makeBtn(), rail.firstChild);
    }

    /* Mobile: Header-Buttonleiste (Rail ist dort ausgeblendet) */
    var lh = shell.querySelector('.wa-lh-btns');
    if(lh && !lh.querySelector('.wa-theme-tgl')){
        var m = makeBtn();
        m.style.width = '34px';
        m.style.height = '34px';
        m.style.fontSize = '17px';
        m.style.borderRadius = '50%';
        lh.insertBefore(m, lh.firstChild);
    }

    apply(isDark());
    return true;
}

function init(){
    if(booted) return;
    if(!isMember()) return;
    if(!document.querySelector('.wa-shell')) return;
    booted = true;

    apply(isDark());
    mount();

    /* SPA: Router rendert .wa-shell neu -> Button erneut einhaengen.
       Kein MutationObserver auf body/subtree (CPU-Freeze-Regel),
       stattdessen leichtgewichtiges Intervall mit Guard. */
    setInterval(function(){
        if(document.querySelector('.wa-shell')) mount();
    }, 1200);
}

/* Boot-Guard analog member-wa-mobile-rewards-chip.js */
var bootInt = setInterval(function(){
    if(typeof State !== 'undefined' && State.user && State.user.role){
        init();
        if(booted) clearInterval(bootInt);
    }
}, 500);

/* Fallback: falls .wa-shell erst spaeter gerendert wird */
setTimeout(function(){
    if(!booted && isMember() && document.querySelector('.wa-shell')) init();
}, 4000);

})();
