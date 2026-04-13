/**
 * admin-old-page-cleanup.js v1.4
 * FIX v1.4: + Autopin /admin/credits Pin entfernen
 * FIX v1.3: + /admin/credits Sidebar-Link ausblenden
 * FIX v1.2: SuperAdmin -> /superadmin
 * FIX v1.1: Router.resolve Wrapper (load-order-sicher)
 */
(function(){
if(typeof Router==='undefined')return;

var _prevResolve = Router.resolve.bind(Router);
Router.resolve = async function(){
    var path = location.pathname;
    if(path==='/dashboard' && State.user){
        if(State.user.role==='superadmin') return Router.navigate('/superadmin',true);
        if(State.user.role==='admin') return Router.navigate('/admin/home',true);
    }
    return _prevResolve();
};

var REMOVED = ['/dashboard','/credits','/admin/credits'];

function cleanupSidebar(){
    if(!State.user || State.user.role!=='admin') return;
    var sb = document.querySelector('.sidebar-nav');
    if(!sb || sb.dataset.autopinActive) return;
    REMOVED.forEach(function(href){
        var a = sb.querySelector('a[href="'+href+'"]');
        if(!a) return;
        var prev = a.previousElementSibling;
        a.remove();
        if(prev && prev.classList.contains('sidebar-section')){
            var next = prev.nextElementSibling;
            if(!next || next.classList.contains('sidebar-section')) prev.remove();
        }
    });
}

var _apDone = false;
function cleanupAutopin(){
    if(!State.user || State.user.role!=='admin') return;
    document.querySelectorAll('.sidebar-stat').forEach(function(s){
        var l = s.querySelector('.sidebar-stat-label');
        if(l && l.textContent.trim()==='Credits') s.style.display='none';
    });
    if(!_apDone && typeof SidebarAutoPin!=='undefined'){
        _apDone = true;
        try{
            var p = SidebarAutoPin.getPinned();
            var c = p.filter(function(x){ return x.route!=='/admin/credits'; });
            if(c.length!==p.length){ SidebarAutoPin.savePinned(c); SidebarAutoPin.renderNav(); }
        }catch(e){}
    }
    var pin = document.querySelector('.sidebar-pin-item[data-route="/admin/credits"]');
    if(pin) pin.style.display='none';
}

function hideHomeCredits(){
    if(location.pathname!=='/admin/home') return;
    if(!State.user || State.user.role!=='admin') return;
    var b = document.querySelector('.ask-cr-box'); if(b) b.style.display='none';
    var s = document.getElementById('as-credits'); if(s) s.style.display='none';
}

var _r = 0;
var _iv = setInterval(function(){
    _r++;
    if(!State.user){ if(_r>100) clearInterval(_iv); return; }
    cleanupSidebar(); cleanupAutopin(); hideHomeCredits();
    if(_r===50){
        clearInterval(_iv);
        _iv = setInterval(function(){ cleanupSidebar(); cleanupAutopin(); hideHomeCredits(); }, 2000);
    }
}, 200);

})();
