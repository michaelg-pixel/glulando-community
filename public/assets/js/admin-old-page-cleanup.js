/**
 * admin-old-page-cleanup.js v1.7
 * FIX v1.7: + /admin/courses (Videokurse) im Admin-Menue ausblenden (Sidebar + Autopin)
 * FIX v1.6: /dashboard Redirect ENTFERNT — Admins brauchen Zugang zur Community
 * FIX v1.5: Links per display:none statt remove() (kein Flicker mit sidebar-patches)
 * FIX v1.4: + Autopin /admin/credits Pin entfernen
 * FIX v1.3: + /admin/credits Sidebar-Link ausblenden
 */
(function(){
if(typeof Router==='undefined')return;

/* v1.6: KEIN Redirect von /dashboard mehr!
   Admins muessen die Community erreichen koennen. */

/* Links die fuer Admins ausgeblendet werden (display:none statt remove,
   damit sidebar-patches.js sie nicht staendig neu einfuegt) */
var HIDDEN = ['/credits','/admin/credits','/admin/courses'];

function cleanupSidebar(){
    if(!State.user || State.user.role!=='admin') return;
    var sb = document.querySelector('.sidebar-nav');
    if(!sb || sb.dataset.autopinActive) return;
    HIDDEN.forEach(function(href){
        var a = sb.querySelector('a[href="'+href+'"]');
        if(a) a.style.display='none';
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
            var c = p.filter(function(x){ return x.route!=='/admin/credits' && x.route!=='/admin/courses'; });
            if(c.length!==p.length){ SidebarAutoPin.savePinned(c); SidebarAutoPin.renderNav(); }
        }catch(e){}
    }
    var pin = document.querySelector('.sidebar-pin-item[data-route="/admin/credits"]');
    if(pin) pin.style.display='none';
    var pinC = document.querySelector('.sidebar-pin-item[data-route="/admin/courses"]');
    if(pinC) pinC.style.display='none';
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
