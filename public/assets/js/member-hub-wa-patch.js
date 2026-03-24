/**
 * member-hub-wa-patch.js — Prevents BubbleAgent from hijacking /dashboard
 * The WhatsApp-style Hub now owns /dashboard
 * 20260324-v001
 */
(function(){
    var _wait = setInterval(function(){
        if(typeof BubbleAgent === 'undefined') return;
        clearInterval(_wait);
        var _origHome = BubbleAgent.isHomePage.bind(BubbleAgent);
        BubbleAgent.isHomePage = function(){
            if(location.pathname === '/dashboard') return false;
            return _origHome();
        };
        /* Also prevent AgentBubble (v1) from hiding on /dashboard */
        if(typeof AgentBubble !== 'undefined'){
            AgentBubble.destroy();
        }
    }, 50);
})();
