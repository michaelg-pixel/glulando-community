/**
 * glulando — Admin Back-to-Bubble Button v3.0
 * v3: Komplett neu — Hook in Router.resolve statt Interval/MutationObserver
 *     Garantiert: NICHT auf /admin/home, korrekte Position, kein Overlap
 */
(function(){

/* === CSS === */
var s = document.createElement('style'); s.id = 'ah-back-css';
s.textContent = [
'#ah-back-btn{display:inline-flex;align-items:center;gap:5px;padding:4px 10px 4px 5px;border-radius:18px;cursor:pointer;transition:all .25s;text-decoration:none;flex-shrink:0;border:none;font-family:inherit;margin-left:4px}',
'.dark #ah-back-btn{background:rgba(124,58,237,0.1);border:1px solid rgba(124,58,237,0.2)}',
'body:not(.dark) #ah-back-btn{background:rgba(79,70,229,0.06);border:1px solid rgba(79,70,229,0.15)}',
'#ah-back-btn:hover{transform:translateX(-2px)}',
'.dark #ah-back-btn:hover{background:rgba(124,58,237,0.18)}',
'body:not(.dark) #ah-back-btn:hover{background:rgba(79,70,229,0.1)}',
'.ahb-dot{width:20px;height:20px;border-radius:50%;flex-shrink:0;overflow:hidden;background:radial-gradient(circle at 35% 35%,#c084fc,#7c3aed)}',
'body:not(.dark) .ahb-dot{background:radial-gradient(circle at 35% 35%,#a5b4fc,#4f46e5)}',
'.ahb-lbl{font-size:11px;font-weight:500}',
'.dark .ahb-lbl{color:#c4b5fd}body:not(.dark) .ahb-lbl{color:#4f46e5}',
'@media(max-width:480px){.ahb-lbl{display:none}}'
].join('\n');
document.head.appendChild(s);

/* === Hook into Router === */
function patchRouter(){
    if(typeof Router === 'undefined') return false;
    if(Router._backBtnPatched) return true;
    Router._backBtnPatched = true;

    var origResolve = Router.resolve.bind(Router);
    Router.resolve = async function(){
        await origResolve();
        // Nach jedem Route-Resolve: Button pruefen
        setTimeout(updateBackBtn, 50);
    };
    return true;
}

function updateBackBtn(){
    var existing = document.getElementById('ah-back-btn');

    // Auf /admin/home: Button IMMER entfernen
    var p = location.pathname;
    var show = (p === '/admin' || p.startsWith('/admin/')) && p !== '/admin/home';

    if(!show){
        if(existing) existing.remove();
        return;
    }

    // Topbar-Left finden
    var topbarLeft = document.querySelector('.topbar-left');
    if(!topbarLeft) return;

    // Schon vorhanden und korrekt positioniert?
    if(existing && existing.parentNode === topbarLeft) return;
    if(existing) existing.remove();

    var btn = document.createElement('button');
    btn.id = 'ah-back-btn';
    btn.title = 'Zurueck zur KI-Home';
    btn.innerHTML = '<span style="font-size:10px;opacity:.6">&#8592;</span><div class="ahb-dot"></div><span class="ahb-lbl">KI-Home</span>';
    btn.addEventListener('click', function(e){
        e.preventDefault();
        e.stopPropagation();
        Router.navigate('/admin/home');
    });

    // NACH page-title einfuegen (nicht davor!)
    var title = document.getElementById('page-title');
    if(title && title.nextSibling){
        topbarLeft.insertBefore(btn, title.nextSibling);
    } else {
        topbarLeft.appendChild(btn);
    }
}

/* === Init === */
var poll = setInterval(function(){
    if(patchRouter()){
        clearInterval(poll);
        updateBackBtn();
    }
}, 100);

})();
