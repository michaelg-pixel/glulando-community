/**
 * member-dark-toggle.js v2.0
 * Dark-Mode-Umschalter NUR fuer Member-Community-Ansicht (.wa-shell).
 *
 * v2.0: Mobile-UX aufgeraeumt. Der Header-Button (.wa-lh-btns) kollidierte
 *       auf Mobile mit Glocke/DM/Punkte-Chip (Punkte-Chip ist fixed
 *       top-right und ueberdeckte den Toggle). Neu:
 *       - Mobile (<=768px): KEIN Header-Button mehr. Stattdessen eigene
 *         Settings-Zeile "Dunkles Design" mit Switch im Menue-Tab
 *         (#wa-items, .wa-settings-item — Muster aus
 *         member-wa-settings-lite.js, eingefuegt vor Benachrichtigungen).
 *       - Desktop (>768px): Button unten im linken Rail wie gehabt.
 * v1.0: Rail-Button (Desktop) + Header-Button (Mobile).
 *
 * Persistenz: localStorage 'gl_member_dark'. Admin/SuperAdmin unberuehrt.
 */
(function(){
'use strict';

var KEY = 'gl_member_dark';
var booted = false;

/* FOUC-Fix: dark sofort setzen, noch bevor State.user geladen ist. */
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
function isMobile(){ return window.innerWidth <= 768; }

function injectCSS(){
    if(document.getElementById('gl-dark-tgl-css')) return;
    var s = document.createElement('style');
    s.id = 'gl-dark-tgl-css';
    s.textContent =
        /* Switch-Optik der Settings-Zeile (Mobile-Menue) */
        '.gl-dark-switch{margin-left:auto;width:46px;height:26px;border-radius:13px;'+
        'background:#cbd5e1;position:relative;flex-shrink:0;transition:background .2s}'+
        '.gl-dark-switch::after{content:"";position:absolute;top:3px;left:3px;'+
        'width:20px;height:20px;border-radius:50%;background:#fff;transition:left .2s;'+
        'box-shadow:0 1px 3px rgba(0,0,0,.25)}'+
        'body.dark .gl-dark-switch{background:#00a884}'+
        'body.dark .gl-dark-switch::after{left:23px}';
    document.head.appendChild(s);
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
    var lbl = document.querySelector('[data-gl-dark-row] .gl-dark-row-sub');
    if(lbl) lbl.textContent = on ? 'Aktiv' : 'Aus';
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

/* Mobile: Settings-Zeile im Menue-Tab (Muster: member-wa-settings-lite.js) */
function buildSettingsRow(){
    var el = document.createElement('div');
    el.className = 'wa-settings-item';
    el.setAttribute('data-gl-dark-row', '1');
    el.style.cursor = 'pointer';
    el.innerHTML =
        '<div style="font-size:22px;width:36px;text-align:center">\u{1F319}</div>'+
        '<div>'+
            '<div style="font-weight:600;font-size:15px">Dunkles Design</div>'+
            '<div class="wa-it-msg gl-dark-row-sub">'+(isDark()?'Aktiv':'Aus')+'</div>'+
        '</div>'+
        '<div class="gl-dark-switch" aria-hidden="true"></div>';
    el.addEventListener('click', function(e){
        e.preventDefault();
        e.stopPropagation();
        toggle();
    });
    return el;
}

function mountSettingsRow(){
    var box = document.getElementById('wa-items');
    if(!box || !box.querySelector('.wa-settings-item')) return;
    if(box.querySelector('[data-gl-dark-row]')) return;

    /* Vor Benachrichtigungen (settings-lite), sonst vor Support/Logout */
    var anchor = box.querySelector('[data-lite-add="notifications"]')
              || box.querySelector('.wa-settings-item[data-nav="/support"]')
              || box.querySelector('.wa-settings-item[data-act="logout"]');
    var row = buildSettingsRow();
    if(anchor) anchor.parentNode.insertBefore(row, anchor);
    else box.appendChild(row);
}

/* Idempotentes Mounten — laeuft bei jedem Re-Render erneut */
function mount(){
    var shell = document.querySelector('.wa-shell');
    if(!shell) return false;

    /* Desktop: unten im Rail */
    var rail = shell.querySelector('.wa-rail-bot');
    if(rail && !rail.querySelector('.wa-theme-tgl')){
        rail.insertBefore(makeBtn(), rail.firstChild);
    }

    /* v2.0: Header-Button auf Mobile ENTFERNEN (kollidierte mit
       Punkte-Chip fixed top-right). Falls v1.0 ihn gesetzt hat: weg. */
    var lh = shell.querySelector('.wa-lh-btns .wa-theme-tgl');
    if(lh) lh.remove();

    /* Mobile: Settings-Zeile im Menue-Tab */
    if(isMobile()) mountSettingsRow();

    apply(isDark());
    return true;
}

function init(){
    if(booted) return;
    if(!isMember()) return;
    if(!document.querySelector('.wa-shell')) return;
    booted = true;

    injectCSS();
    apply(isDark());
    mount();

    /* SPA-Re-Renders abfangen. Kein MutationObserver auf body/subtree
       (CPU-Freeze-Regel) — Intervall mit Guard. */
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
