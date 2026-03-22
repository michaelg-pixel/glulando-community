/**
 * glulando — Back-Button Patch v2.1
 * v2.1: FIX — #ba-back-btn auf /admin/home entfernen (blieb im DOM haengen)
 * v2.0: /admin/home nicht als BubbleAgent-Home, eigene Chat-UI
 *
 * Muss NACH member-agent-bubble-v2.js geladen werden.
 */
(function(){
if(typeof BubbleAgent==='undefined') return;

// 1) _homeRoute
BubbleAgent._homeRoute = function(){
    var r = State.user?.role;
    if(r === 'superadmin') return '/superadmin';
    if(r === 'admin') return '/admin/home';
    return '/dashboard';
};

// 2) _addBackButton
BubbleAgent._addBackButton = function(){
    if(document.getElementById('ba-back-btn')) return;
    var btn = document.createElement('button');
    btn.id = 'ba-back-btn';
    btn.innerHTML = '<span style="font-size:14px;margin-right:4px;">&#8592;</span><span>Home</span>';
    btn.addEventListener('click', function(){
        Router.navigate(BubbleAgent._homeRoute());
    });
    document.body.appendChild(btn);
};

// 3) isHomePage
var _origIsHome = BubbleAgent.isHomePage;
BubbleAgent.isHomePage = function(){
    var p = location.pathname;
    if(p === '/admin/home') return false;
    if(p === '/admin') return false;
    return _origIsHome.call(this);
};

// 4) checkRoute — /admin/home: BubbleAgent + Back-Button entfernen
var _origCheckRoute = BubbleAgent.checkRoute.bind(BubbleAgent);
BubbleAgent.checkRoute = async function(){
    var path = location.pathname;

    if(path === '/admin/home'){
        // Back-Button entfernen — bleibt sonst im DOM haengen
        var bb = document.getElementById('ba-back-btn');
        if(bb) bb.remove();
        this.destroy();
        return;
    }

    return _origCheckRoute();
};

console.log('[BackBtnPatch] v2.1 — Back-btn cleanup on /admin/home');
})();
