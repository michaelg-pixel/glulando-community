/**
 * glulando — Back-Button Patch v1.0
 * Ändert den "Zur Bubble" Button auf allen Feature-Seiten:
 * - Text: "← Home" statt "Zur Bubble"
 * - Ziel: /admin/home statt Fullscreen-Bubble
 * Muss NACH member-agent-bubble-v2.js geladen werden.
 */
(function(){
if(typeof BubbleAgent==='undefined') return;

// 1) _homeRoute: immer /admin/home für Admin/SuperAdmin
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

// 3) isHomePage: /admin/home ist die Home-Seite, nicht /admin
var _origIsHome = BubbleAgent.isHomePage;
BubbleAgent.isHomePage = function(){
    var p = location.pathname;
    if(p === '/admin/home') return true;
    if(p === '/admin') return false; // /admin ist Dashboard, keine Bubble-Home
    return _origIsHome.call(this);
};

console.log('[BackBtnPatch] v1.0 — Zur Bubble → Home');
})();
