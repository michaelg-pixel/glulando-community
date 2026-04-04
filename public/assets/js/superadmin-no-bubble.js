/**
 * glulando — SuperAdmin No-Bubble v5.0
 * CSS-FIRST ANSATZ — kein JS-Patching von BubbleAgent mehr!
 * 1) Setzt body.sa-active Klasse per setInterval
 * 2) Injiziert CSS das ALLE Bubble-Elemente per !important versteckt
 * 3) Stellt SA Dashboard wieder her falls Bubble es zerstoert hat
 */
(function(){
'use strict';

/* ── 1) CSS injizieren — greift SOFORT, keine Race Condition ── */
var css = document.createElement('style');
css.id = 'sa-no-bubble-css';
css.textContent = [
    'body.sa-active .ba-home{display:none!important;visibility:hidden!important;height:0!important;overflow:hidden!important}',
    'body.sa-active #ba-feature-wrap{display:none!important}',
    'body.sa-active #ba-back-btn{display:none!important}',
    'body.sa-active .ba-circle{display:none!important}',
    'body.sa-active .ba-panel{display:none!important}',
    'body.sa-active .bubble-toggle{display:none!important}',
    'body.sa-active .ba-topbar-home{display:none!important}',
    'body.sa-active .ba-input-wrap{display:none!important}',
    'body.sa-active .ba-home-top{display:none!important}',
    'body.sa-active .ba-quick-menu{display:none!important}',
    'body.sa-active .sidebar{display:flex!important;transform:none!important}',
    'body.sa-active .topbar{display:flex!important}',
    'body.sa-active .sidebar.ba-hide{display:flex!important}',
    'body.sa-active .topbar.ba-hide{display:flex!important}',
    'body.sa-active .ba-fullscreen{all:unset!important}',
    'body.sa-active .main-content{margin-left:var(--sidebar-width,240px)!important;width:auto!important;max-width:none!important}',
    '@media(max-width:768px){body.sa-active .main-content{margin-left:0!important}}',
].join('\n');
document.head.appendChild(css);

/* ── 2) body.sa-active Klasse synchron halten ── */
function syncSA(){
    if(!document.body) return;
    var isSA = location.pathname.startsWith('/superadmin');
    document.body.classList.toggle('sa-active', isSA);
    if(isSA) checkAndRestore();
}
syncSA();
setInterval(syncSA, 400);
document.addEventListener('DOMContentLoaded', syncSA);

/* ── 3) Dashboard wiederherstellen ── */
function checkAndRestore(){
    var pc = document.getElementById('page-content');
    if(!pc) return;
    /* Bubble-Reste entfernen */
    var baHome = pc.querySelector('.ba-home');
    if(baHome) baHome.remove();
    /* Fullscreen-Klassen entfernen */
    document.querySelectorAll('.ba-fullscreen').forEach(function(e){
        e.classList.remove('ba-fullscreen');
    });
    document.querySelectorAll('.ba-hide').forEach(function(e){
        e.classList.remove('ba-hide');
    });
    var mc = document.querySelector('.main-content');
    if(mc){
        mc.style.marginLeft = '';
        mc.style.width = '';
        mc.style.maxWidth = '';
    }
    document.body.style.overflow = '';
    /* Dashboard rendern falls leer oder nur Bubble-Reste */
    if(location.pathname === '/superadmin'){
        var hasDash = pc.querySelector('#sa-dash') || pc.querySelector('.page-title');
        if(!hasDash && typeof Router !== 'undefined' && Router.routes['/superadmin']){
            Router.routes['/superadmin'].handler({}, pc);
        }
    }
}

/* ── 4) BubbleAgent Patches (zusaetzlich, nicht primaer) ── */
function tryPatch(){
    if(typeof BubbleAgent === 'undefined' || BubbleAgent._saV5) return;
    BubbleAgent._saV5 = true;
    var _rh = BubbleAgent.renderHome;
    BubbleAgent.renderHome = function(){
        if(location.pathname.startsWith('/superadmin')) return;
        return _rh.apply(this, arguments);
    };
    var _rf = BubbleAgent.renderFeature;
    BubbleAgent.renderFeature = function(){
        if(location.pathname.startsWith('/superadmin')) return;
        return _rf.apply(this, arguments);
    };
    var _cr = BubbleAgent.checkRoute;
    BubbleAgent.checkRoute = async function(){
        if(location.pathname.startsWith('/superadmin')){
            this.destroy(); this._restoreChrome(); return;
        }
        return _cr.apply(this, arguments);
    };
    var _ih = BubbleAgent.isHomePage;
    BubbleAgent.isHomePage = function(){
        if(location.pathname.startsWith('/superadmin')) return false;
        return _ih.apply(this, arguments);
    };
}
tryPatch();
var _pi = setInterval(function(){
    tryPatch();
    if(typeof BubbleAgent !== 'undefined' && BubbleAgent._saV5) clearInterval(_pi);
}, 100);
setTimeout(function(){ clearInterval(_pi); }, 8000);

})();
