/**
 * admin-old-page-cleanup.js v1.3
 * FIX v1.3: + /admin/credits Sidebar-Link fuer Admins ausblenden
 * FIX v1.2: SuperAdmin -> /superadmin statt /admin/home
 * FIX v1.1: Router.resolve Wrapper statt Router.add (load-order-sicher)
 * Verhindert, dass Admins alte Seiten sehen:
 * 1) /dashboard -> redirect auf /admin/home bzw /superadmin
 * 2) Sidebar-Links entfernen: /dashboard, /credits, /admin/credits
 * 3) Credits-Box in Sidebar-Autopin ausblenden (Abo-Modell)
 */
(function(){
if(typeof Router==='undefined')return;

/* ================================================================
   1) Router.resolve wrappen: Admins von /dashboard abfangen
   ================================================================ */
var _prevResolve = Router.resolve.bind(Router);
Router.resolve = async function(){
    var path = location.pathname;
    if(path==='/dashboard' && State.user){
        if(State.user.role==='superadmin'){
            return Router.navigate('/superadmin', true);
        }
        if(State.user.role==='admin'){
            return Router.navigate('/admin/home', true);
        }
    }
    return _prevResolve();
};

/* ================================================================
   2) Sidebar: Alte Links fuer Admins entfernen
   ================================================================ */
function cleanupAdminSidebar(){
    var role = State.user && State.user.role;
    if(role!=='admin') return;

    var sidebar = document.querySelector('.sidebar-nav');
    if(!sidebar) return;
    if(sidebar.dataset.autopinActive) return;

    /* Links die Admins nicht mehr brauchen */
    var removeLinks = ['/dashboard', '/credits', '/admin/credits'];
    removeLinks.forEach(function(href){
        var link = sidebar.querySelector('a[href="'+href+'"]');
        if(!link) return;
        var prev = link.previousElementSibling;
        link.remove();
        /* Section-Header entfernen wenn keine Links mehr folgen */
        if(prev && prev.classList.contains('sidebar-section')){
            var next = prev.nextElementSibling;
            if(!next || next.classList.contains('sidebar-section')){
                prev.remove();
            }
        }
    });
}

/* ================================================================
   3) Sidebar-Autopin: Credits-Stat ausblenden (Abo-Modell)
   ================================================================ */
function hideAutopinCredits(){
    if(!State.user || State.user.role!=='admin') return;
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
    if(!State.user || State.user.role!=='admin') return;

    var crBox = document.querySelector('.ask-cr-box');
    if(crBox) crBox.style.display='none';

    var crStat = document.getElementById('as-credits');
    if(crStat) crStat.style.display='none';
}

/* ================================================================
   Polling: DOM aufraumen sobald User geladen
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
