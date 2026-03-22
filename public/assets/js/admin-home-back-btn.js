/**
 * glulando — Admin Back-to-Bubble Button v2.0
 * v2.0: Fix — kein MutationObserver mehr (Timing-Bug), saubere Positionierung
 *       neben dem Hamburger-Menu, nicht davor. Kein Overlap mit Titel.
 * Zeigt auf /admin/* Unterseiten (NICHT /admin/home) einen
 * Back-Button in der Topbar der zu /admin/home navigiert.
 */
(function(){

var CSS_ID = 'ah-back-css';
function injectCSS(){
    if(document.getElementById(CSS_ID)) return;
    var s = document.createElement('style'); s.id = CSS_ID;
    s.textContent = [
    '.ah-back{display:inline-flex;align-items:center;gap:5px;padding:4px 10px 4px 5px;border-radius:18px;cursor:pointer;transition:all .25s;text-decoration:none;flex-shrink:0;border:none;font-family:inherit;margin-right:8px;vertical-align:middle}',
    '.dark .ah-back{background:rgba(124,58,237,0.1);border:1px solid rgba(124,58,237,0.2)}',
    'body:not(.dark) .ah-back{background:rgba(79,70,229,0.06);border:1px solid rgba(79,70,229,0.15)}',
    '.ah-back:hover{transform:translateX(-2px)}',
    '.dark .ah-back:hover{background:rgba(124,58,237,0.18);border-color:rgba(124,58,237,0.35)}',
    'body:not(.dark) .ah-back:hover{background:rgba(79,70,229,0.1);border-color:rgba(79,70,229,0.25)}',
    '.ah-back-dot{width:20px;height:20px;border-radius:50%;position:relative;flex-shrink:0;overflow:hidden}',
    '.dark .ah-back-dot{background:radial-gradient(circle at 35% 35%,#c084fc,#7c3aed)}',
    'body:not(.dark) .ah-back-dot{background:radial-gradient(circle at 35% 35%,#a5b4fc,#4f46e5)}',
    '.ah-back-dot::after{content:"";position:absolute;inset:-1px;border-radius:50%;border:1.5px solid rgba(124,92,255,0.3);animation:ahbPulse 2s ease-in-out infinite}',
    '@keyframes ahbPulse{0%,100%{opacity:.3;transform:scale(1)}50%{opacity:.6;transform:scale(1.08)}}',
    '.ah-back-arrow{font-size:10px;opacity:.6;transition:transform .2s}',
    '.ah-back:hover .ah-back-arrow{transform:translateX(-2px);opacity:1}',
    '.ah-back-label{font-size:11px;font-weight:500;line-height:1}',
    '.dark .ah-back-label{color:#c4b5fd}',
    'body:not(.dark) .ah-back-label{color:#4f46e5}',
    '@media(max-width:480px){.ah-back-label{display:none}}'
    ].join('\n');
    document.head.appendChild(s);
}

function isAdminSubPage(){
    var p = location.pathname;
    // Nicht auf /admin/home
    if(p === '/admin/home') return false;
    // Auf allen /admin und /admin/* Seiten
    if(p === '/admin' || p.startsWith('/admin/')) return true;
    return false;
}

function remove(){
    var el = document.getElementById('ah-back-btn');
    if(el) el.remove();
}

function inject(){
    // Immer zuerst entfernen, dann ggf. neu einfuegen
    remove();

    if(!isAdminSubPage()) return;

    // Finde die topbar-left div (enthaelt menu-toggle + page-title)
    var topbarLeft = document.querySelector('.topbar-left');
    if(!topbarLeft) return;

    var titleEl = document.getElementById('page-title');
    if(!titleEl) return;

    var btn = document.createElement('button');
    btn.id = 'ah-back-btn';
    btn.className = 'ah-back';
    btn.title = 'Zurueck zur KI-Home';
    btn.innerHTML = '<span class="ah-back-arrow">&#8592;</span>' +
        '<div class="ah-back-dot"></div>' +
        '<span class="ah-back-label">KI-Home</span>';
    btn.addEventListener('click', function(e){
        e.preventDefault();
        e.stopPropagation();
        Router.navigate('/admin/home');
    });

    // NACH dem menu-toggle und VOR dem title einfuegen
    topbarLeft.insertBefore(btn, titleEl);
}

injectCSS();

// Nur Route-Wechsel ueberwachen — KEIN MutationObserver
var _lastPath = '';
setInterval(function(){
    var p = location.pathname;
    if(p === _lastPath) return;
    _lastPath = p;
    // Delay damit Layout.shell() fertig gerendert hat
    setTimeout(inject, 150);
}, 250);

// Initial nach Boot
setTimeout(inject, 500);

})();
