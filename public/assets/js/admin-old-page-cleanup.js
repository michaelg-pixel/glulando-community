/**
 * admin-old-page-cleanup.js v1.0
 * Verhindert, dass Admins alte Seiten sehen:
 * 1) /dashboard -> redirect auf /admin/home fuer Admin-Rolle
 * 2) Sidebar-Link "/dashboard" fuer Admins entfernen
 * 3) Credits-Box in Sidebar-Autopin ausblenden (Abo-Modell)
 */
(function(){
if(typeof Router==='undefined')return;

/* ================================================================
   1) /dashboard Route: Admins sofort auf /admin/home redirecten
   ================================================================ */
var _origDashHandler = Router.routes['/dashboard']
    ? Router.routes['/dashboard'].handler : null;

Router.add('/dashboard', async function(params, el){
    /* Admin/SuperAdmin? -> /admin/home */
    if(State.user && (State.user.role==='admin'||State.user.role==='superadmin')){
        Router.navigate('/admin/home', true);
        return;
    }
    /* Member: normalen Handler aufrufen oder Fallback */
    if(typeof _origDashHandler==='function'){
        await _origDashHandler(params, el);
    } else {
        el.innerHTML = '<div style="display:flex;align-items:center;justify-content:center;'
            +'min-height:60vh;color:#94a3b8;font-size:14px;gap:8px">'
            +'<span class="spinner-sm"></span> Dashboard wird geladen\u2026</div>';
        /* WaDash nachladen */
        var tries=0;
        var iv=setInterval(function(){
            tries++;
            if(typeof WaDash!=='undefined'){clearInterval(iv);Router.navigate('/dashboard',true);}
            if(tries>20)clearInterval(iv);
        },200);
    }
}, {auth:true});

/* ================================================================
   2) Sidebar: /dashboard Link fuer Admins entfernen
   ================================================================ */
function cleanupAdminSidebar(){
    var role = State.user && State.user.role;
    if(role!=='admin' && role!=='superadmin') return;

    var sidebar = document.querySelector('.sidebar-nav');
    if(!sidebar) return;

    /* /dashboard Link entfernen */
    var dashLink = sidebar.querySelector('a[href="/dashboard"]');
    if(dashLink){
        /* Section-Header "COMMUNITY" entfernen wenn nur Dashboard drin war */
        var prev = dashLink.previousElementSibling;
        dashLink.remove();
        /* Pruefen ob Section-Header jetzt leer ist */
        if(prev && prev.classList.contains('sidebar-section')){
            var next = prev.nextElementSibling;
            if(!next || next.classList.contains('sidebar-section')){
                prev.remove();
            }
        }
    }

    /* /credits Link aus Admin-Sidebar verstecken (Abo-Modell) */
    var creditsLink = sidebar.querySelector('a[href="/credits"]');
    if(creditsLink && role==='admin'){
        creditsLink.style.display='none';
    }
}

/* ================================================================
   3) Sidebar-Autopin: Credits-Box ausblenden (Abo-Modell)
   ================================================================ */
function hideAutopinCredits(){
    var role = State.user && State.user.role;
    if(role!=='admin') return;

    /* Credits-Stat in Autopin-Sidebar ausblenden */
    var stats = document.querySelectorAll('.sidebar-stat');
    stats.forEach(function(s){
        var label = s.querySelector('.sidebar-stat-label');
        if(label && label.textContent.trim()==='Credits'){
            s.style.display='none';
        }
    });
}

/* ================================================================
   4) Admin-Home: Credits-Box ausblenden
   ================================================================ */
function hideAdminHomeCredits(){
    if(location.pathname!=='/admin/home') return;

    /* ask-cr-box (Credit-Guthaben Box rechts) */
    var crBox = document.querySelector('.ask-cr-box');
    if(crBox) crBox.style.display='none';

    /* Credits-Stat in Stats-Grid */
    var crStat = document.getElementById('as-credits');
    if(crStat) crStat.style.display='none';
}

/* Polling: Sidebar aufraumen sobald geladen */
var _cleanupRuns = 0;
var _cleanupIv = setInterval(function(){
    _cleanupRuns++;
    if(!State.user){ if(_cleanupRuns>100) clearInterval(_cleanupIv); return; }
    cleanupAdminSidebar();
    hideAutopinCredits();
    hideAdminHomeCredits();
    /* Nach 10s nur noch alle 2s pruefen */
    if(_cleanupRuns===50){
        clearInterval(_cleanupIv);
        _cleanupIv = setInterval(function(){
            cleanupAdminSidebar();
            hideAutopinCredits();
            hideAdminHomeCredits();
        }, 2000);
    }
}, 200);

})();
