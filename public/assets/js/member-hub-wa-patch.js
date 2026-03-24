/**
 * member-hub-wa-patch.js v3
 * Fully prevents BubbleAgent from interfering with /dashboard
 * Removes: back-button, floating bubble, fullscreen mode, chrome hiding
 * 20260324-v003
 */
(function(){
    var _w = setInterval(function(){
        if(typeof BubbleAgent === 'undefined') return;
        clearInterval(_w);

        /* 1. isHomePage: /dashboard is NOT bubble home */
        var _origHP = BubbleAgent.isHomePage;
        BubbleAgent.isHomePage = function(){
            if(location.pathname === '/dashboard') return false;
            return _origHP.call(BubbleAgent);
        };

        /* 2. checkRoute: completely skip /dashboard */
        var _origCR = BubbleAgent.checkRoute;
        BubbleAgent.checkRoute = async function(){
            if(location.pathname === '/dashboard'){
                _cleanupBubble();
                return;
            }
            return _origCR.call(BubbleAgent);
        };
    }, 50);

    /* Cleanup function — remove all BubbleAgent artifacts from /dashboard */
    function _cleanupBubble(){
        /* Back button */
        var bb = document.getElementById('ba-back-btn');
        if(bb) bb.remove();
        /* Feature wrap (floating bubble circle + panel) */
        var fw = document.getElementById('ba-feature-wrap');
        if(fw) fw.style.display = 'none';
        /* Old AgentBubble wrap */
        var ab = document.getElementById('gl-agent-bubble-wrap');
        if(ab) ab.style.display = 'none';
        /* Restore sidebar/topbar if hidden */
        document.querySelectorAll('.sidebar,.topbar').forEach(function(e){
            e.classList.remove('ba-hide');
        });
        /* Restore main-content styles */
        var mc = document.querySelector('.main-content');
        if(mc){ mc.style.marginLeft=''; mc.style.width=''; mc.style.maxWidth=''; }
        /* Remove fullscreen classes */
        document.querySelectorAll('.ba-fullscreen').forEach(function(e){
            e.classList.remove('ba-fullscreen');
        });
        document.body.style.overflow = '';
    }

    /* Polling fallback — catches late renders */
    var _poll = setInterval(function(){
        if(location.pathname !== '/dashboard') return;
        var bb = document.getElementById('ba-back-btn');
        var fw = document.getElementById('ba-feature-wrap');
        var ab = document.getElementById('gl-agent-bubble-wrap');
        if(bb) bb.remove();
        if(fw && fw.style.display !== 'none') fw.style.display = 'none';
        if(ab && ab.style.display !== 'none') ab.style.display = 'none';
    }, 500);
})();
