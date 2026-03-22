/**
 * glulando — Back-Button Patch v2.0
 * v2.0: CRITICAL FIX — /admin/home darf NICHT als BubbleAgent-Home gelten,
 *       sonst erzwingt _setFullscreen(true) Dark Mode + localStorage gl_dark=1.
 *       admin-home.js hat seine eigene Chat-UI → BubbleAgent wird dort zerstoert.
 *
 * Aenderungen:
 * - "Zur Bubble" Button → "← Home" auf allen Feature-Seiten
 * - Ziel: /admin/home (Admin) / /superadmin (SuperAdmin)
 * - /admin/home: BubbleAgent wird komplett deaktiviert (hat eigene UI)
 * - /admin: Kein Bubble-Fullscreen-Home mehr (ist jetzt normales Dashboard)
 *
 * Muss NACH member-agent-bubble-v2.js geladen werden.
 */
(function(){
if(typeof BubbleAgent==='undefined') return;

// 1) _homeRoute: /admin/home fuer Admin, /superadmin fuer SuperAdmin
BubbleAgent._homeRoute = function(){
    var r = State.user?.role;
    if(r === 'superadmin') return '/superadmin';
    if(r === 'admin') return '/admin/home';
    return '/dashboard';
};

// 2) _addBackButton: neuer Text + Style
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

// 3) isHomePage: /admin/home und /admin sind KEINE BubbleAgent Home-Seiten
//    /admin/home hat eigene Chat-UI (admin-home.js)
//    /admin ist normales Dashboard (superadmin-dashboard-v2.js / PageAdmin)
var _origIsHome = BubbleAgent.isHomePage;
BubbleAgent.isHomePage = function(){
    var p = location.pathname;
    // NIEMALS Fullscreen-Bubble auf diesen Seiten
    if(p === '/admin/home') return false;
    if(p === '/admin') return false;
    return _origIsHome.call(this);
};

// 4) checkRoute: /admin/home komplett von BubbleAgent befreien
//    admin-home.js hat seine eigene Chat-Bubble + Input
var _origCheckRoute = BubbleAgent.checkRoute.bind(BubbleAgent);
BubbleAgent.checkRoute = async function(){
    var path = location.pathname;

    // /admin/home: BubbleAgent zerstoeren — admin-home.js hat eigene UI
    if(path === '/admin/home'){
        this.destroy();
        return;
    }

    return _origCheckRoute();
};

console.log('[BackBtnPatch] v2.0 — Dark-Mode-Force-Fix + Home-Routing');
})();
