/**
 * admin-old-page-cleanup.js v1.1
 * FIX v1.1: Router.resolve Wrapper statt Router.add (load-order-sicher)
 * Verhindert, dass Admins alte Seiten sehen:
 * 1) /dashboard -> redirect auf /admin/home fuer Admin-Rolle
 * 2) Sidebar-Link "/dashboard" fuer Admins entfernen
 * 3) Credits-Box in Sidebar-Autopin ausblenden (Abo-Modell)
 */
(function(){
if(typeof Router==='undefined')return;

/* ================================================================
   1) Router.resolve wrappen: Admins von /dashboard abfangen
      Funktioniert unabhaengig von der Script-Ladereihenfolge,
      weil es den Router selbst patcht statt die Route zu ueberschreiben.
   ================================================================ */
var _prevResolve = Router.resolve.bind(Router);
Router.resolve = async function(){
    var path = location.pathname;
    /* Admin/SuperAdmin auf /dashboard? -> sofort zu /admin/home */
    if(path==='/dashboard' && State.user &&
       (State.user.role==='admin' || State.user.role==='superadmin')){
        return Router.navigate('/admin/home', true);
    }
    return _prevResolve();
};

/* ================================================================
   2) Sidebar: /dashboard Link fuer Admins entfernen
   ================================================================ */
function cleanupAdminSidebar(){
    var role = State.user && State.user.role;
    if(role!=='admin' && role!=='superadmin') return;

    var sidebar = document.querySelector('.sidebar-nav');
    if(!sidebar) return;
    /* Nicht aufraeumen wenn Autopin aktiv (hat eigene Nav) */
    if(sidebar.dataset.autopinActive) return;

    /* /dashboard Link entfernen */
    var dashLink = sidebar.querySelector('a[href="/dashboard"]');
    if(dashLink){
        var prev = dashLink.previousElementSibling;
        dashLink.remove();
        /* Section-Header entfernen wenn keine Links mehr folgen */
        if(prev && prev.classList.contains('sidebar-section')){
            var next = prev.nextElementSibling;
            if(!next || next.classList.contains('sidebar-section')){
                prev.remove();
            }
        }
    }

    /* /credits Member-Link verstecken (Abo-Modell, nicht /admin/credits) */
    var creditsLink = sidebar.querySelector('a[href="/credits"]');
    if(creditsLink && role==='admin'){
        creditsLink.style.display='none';
    }
}

/* ================================================================
   3) Sidebar-Autopin: Credits-Stat ausblenden (Abo-Modell)
   ================================================================ */
function hideAutopinCredits(){
    var role = State.user && State.user.role;
    if(role!=='admin') return;

    var stats = document.querySelectorAll('.sidebar-stat');
    stats.forEach(function(s){
        var label = s.querySelector('.sidebar-stat-label');
        if(label && label.textContent.trim()==='Credits'){
            s.style.display='none';
        }
    });
}

/* ================================================================
   4) Admin-Home: Credits-Box + Credits-Stat ausblenden
   ================================================================ */
function hideAdminHomeCredits(){
    if(location.pathname!=='/admin/home') return;
    var role = State.user && State.user.role;
    if(role!=='admin') return;

    var crBox = document.querySelector('.ask-cr-box');
    if(crBox) crBox.style.display='none';

    var crStat = document.getElementById('as-credits');
    if(crStat) crStat.style.display='none';
}

/* ================================================================
   Polling: Sidebar aufraumen sobald DOM bereit
   ================================================================ */
var _runs = 0;
var _iv = setInterval(function(){
    _runs++;
    if(!State.user){ if(_runs>100) clearInterval(_iv); return; }
    cleanupAdminSidebar();
    hideAutopinCredits();
    hideAdminHomeCredits();
    if(_runs===50){
        clearInterval(_iv);
        _iv = setInterval(function(){
            cleanupAdminSidebar();
            hideAutopinCredits();
            hideAdminHomeCredits();
        }, 2000);
    }
}, 200);

})();
