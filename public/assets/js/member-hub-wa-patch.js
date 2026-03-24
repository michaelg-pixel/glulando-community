/**
 * member-hub-wa-patch.js v4
 * 1. Prevents BubbleAgent from hijacking /dashboard (Hub owns it)
 * 2. Prevents BubbleAgent feature-mode on member pages like /settings
 *    (no back-btn, no chrome hiding, no fullscreen)
 * 20260324-v004
 */
(function(){
    /* Pages where BubbleAgent should NOT render at all */
    var SKIP_PAGES = ['/dashboard', '/settings', '/profile'];

    function shouldSkip(){
        var p = location.pathname;
        return SKIP_PAGES.indexOf(p) !== -1;
    }

    var _w = setInterval(function(){
        if(typeof BubbleAgent === 'undefined') return;
        clearInterval(_w);

        /* 1. isHomePage: /dashboard is NOT bubble home */
        var _origHP = BubbleAgent.isHomePage;
        BubbleAgent.isHomePage = function(){
            if(location.pathname === '/dashboard') return false;
            return _origHP.call(BubbleAgent);
        };

        /* 2. checkRoute: skip bubble on protected pages */
        var _origCR = BubbleAgent.checkRoute;
        BubbleAgent.checkRoute = async function(){
            if(shouldSkip()){
                _cleanup();
                return;
            }
            return _origCR.call(BubbleAgent);
        };
    }, 50);

    function _cleanup(){
        /* Back button */
        var bb = document.getElementById('ba-back-btn');
        if(bb) bb.remove();
        /* Feature wrap */
        var fw = document.getElementById('ba-feature-wrap');
        if(fw) fw.style.display = 'none';
        /* Old AgentBubble wrap */
        var ab = document.getElementById('gl-agent-bubble-wrap');
        if(ab) ab.style.display = 'none';
        /* Restore sidebar/topbar */
        document.querySelectorAll('.sidebar,.topbar').forEach(function(e){
            e.classList.remove('ba-hide');
        });
        /* Restore main-content */
        var mc = document.querySelector('.main-content');
        if(mc){ mc.style.marginLeft=''; mc.style.width=''; mc.style.maxWidth=''; }
        /* Remove fullscreen classes */
        document.querySelectorAll('.ba-fullscreen').forEach(function(e){
            e.classList.remove('ba-fullscreen');
        });
        document.body.style.overflow = '';
    }

    /* Polling fallback — catches late BubbleAgent renders */
    setInterval(function(){
        if(!shouldSkip()) return;
        var bb = document.getElementById('ba-back-btn');
        var fw = document.getElementById('ba-feature-wrap');
        var ab = document.getElementById('gl-agent-bubble-wrap');
        if(bb) bb.remove();
        if(fw && fw.style.display !== 'none') fw.style.display = 'none';
        if(ab && ab.style.display !== 'none') ab.style.display = 'none';
        /* Always restore chrome on these pages */
        document.querySelectorAll('.ba-hide').forEach(function(e){
            e.classList.remove('ba-hide');
        });
    }, 500);
})();
