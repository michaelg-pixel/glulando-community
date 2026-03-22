/**
 * glulando — Admin Back-to-Bubble Button v1.0
 * Zeigt auf allen /admin/* Unterseiten (nicht /admin/home) einen
 * schoenen Back-Button in der Topbar, der zurueck zu /admin/home fuehrt.
 * Animated Bubble-Icon + "KI-Home" Label
 */
(function(){

var CSS_ID = 'ah-back-css';
function injectCSS(){
    if(document.getElementById(CSS_ID)) return;
    var s = document.createElement('style'); s.id = CSS_ID;
    s.textContent = [
    '.ah-back{display:inline-flex;align-items:center;gap:6px;padding:4px 12px 4px 6px;border-radius:20px;cursor:pointer;transition:all .25s;text-decoration:none;flex-shrink:0;border:none;font-family:inherit}',
    '.dark .ah-back{background:rgba(124,58,237,0.1);border:1px solid rgba(124,58,237,0.2)}',
    'body:not(.dark) .ah-back{background:rgba(79,70,229,0.06);border:1px solid rgba(79,70,229,0.15)}',
    '.ah-back:hover{transform:translateX(-2px)}',
    '.dark .ah-back:hover{background:rgba(124,58,237,0.18);border-color:rgba(124,58,237,0.35)}',
    'body:not(.dark) .ah-back:hover{background:rgba(79,70,229,0.1);border-color:rgba(79,70,229,0.25)}',
    '.ah-back-dot{width:22px;height:22px;border-radius:50%;position:relative;flex-shrink:0;overflow:hidden}',
    '.dark .ah-back-dot{background:radial-gradient(circle at 35% 35%,#c084fc,#7c3aed)}',
    'body:not(.dark) .ah-back-dot{background:radial-gradient(circle at 35% 35%,#a5b4fc,#4f46e5)}',
    '.ah-back-dot::after{content:"";position:absolute;inset:-1px;border-radius:50%;border:1.5px solid rgba(124,92,255,0.3);animation:ahbPulse 2s ease-in-out infinite}',
    '@keyframes ahbPulse{0%,100%{opacity:.3;transform:scale(1)}50%{opacity:.6;transform:scale(1.08)}}',
    '.ah-back-arrow{font-size:10px;opacity:.6;transition:transform .2s}',
    '.ah-back:hover .ah-back-arrow{transform:translateX(-2px);opacity:1}',
    '.ah-back-label{font-size:12px;font-weight:500;line-height:1}',
    '.dark .ah-back-label{color:#c4b5fd}',
    'body:not(.dark) .ah-back-label{color:#4f46e5}',
    '@media(max-width:480px){.ah-back{padding:4px 8px 4px 4px;gap:4px}.ah-back-label{font-size:11px}.ah-back-dot{width:20px;height:20px}}'
    ].join('\n');
    document.head.appendChild(s);
}

function shouldShow(){
    var p = location.pathname;
    if(p === '/admin/home') return false;
    if(p.startsWith('/admin/')) return true;
    if(p === '/admin') return true;
    return false;
}

function inject(){
    if(!shouldShow()){
        document.getElementById('ah-back-btn')?.remove();
        return;
    }
    var titleEl = document.getElementById('page-title');
    if(!titleEl) return;
    if(document.getElementById('ah-back-btn')) return;

    var btn = document.createElement('button');
    btn.id = 'ah-back-btn';
    btn.className = 'ah-back';
    btn.title = 'Zurueck zur KI-Home';
    btn.innerHTML = '<span class="ah-back-arrow">&#8592;</span>' +
        '<div class="ah-back-dot"></div>' +
        '<span class="ah-back-label">KI-Home</span>';
    btn.addEventListener('click', function(e){
        e.preventDefault();
        Router.navigate('/admin/home');
    });

    titleEl.parentNode.insertBefore(btn, titleEl);
}

injectCSS();

// MutationObserver: reagiert auf Layout-Rerender
var obs = new MutationObserver(function(){
    inject();
});
obs.observe(document.body, {childList:true, subtree:true});

// Auch auf Route-Wechsel pruefen
var lastPath = '';
setInterval(function(){
    var p = location.pathname;
    if(p === lastPath) return;
    lastPath = p;
    // Kleines Delay weil Layout neu rendert
    setTimeout(inject, 100);
}, 200);

setTimeout(inject, 300);

})();
