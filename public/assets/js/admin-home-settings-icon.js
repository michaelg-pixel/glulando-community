/**
 * glulando — Admin Home Settings Icon v1.0
 * F\u00fcgt ein Zahnrad-Icon links neben dem Logout-Button in der mobilen Admin-Home-Header ein.
 */
(function(){

var _si = '<svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.65 1.65 0 00.33 1.82l.06.06a2 2 0 010 2.83 2 2 0 01-2.83 0l-.06-.06a1.65 1.65 0 00-1.82-.33 1.65 1.65 0 00-1 1.51V21a2 2 0 01-4 0v-.09A1.65 1.65 0 009 19.4a1.65 1.65 0 00-1.82.33l-.06.06a2 2 0 01-2.83-2.83l.06-.06A1.65 1.65 0 004.68 15a1.65 1.65 0 00-1.51-1H3a2 2 0 010-4h.09A1.65 1.65 0 004.6 9a1.65 1.65 0 00-.33-1.82l-.06-.06a2 2 0 012.83-2.83l.06.06A1.65 1.65 0 009 4.68a1.65 1.65 0 001-1.51V3a2 2 0 014 0v.09a1.65 1.65 0 001 1.51 1.65 1.65 0 001.82-.33l.06-.06a2 2 0 012.83 2.83l-.06.06A1.65 1.65 0 0019.4 9a1.65 1.65 0 001.51 1H21a2 2 0 010 4h-.09a1.65 1.65 0 00-1.51 1z"/></svg>';

setInterval(function(){
    if(location.pathname !== '/admin/home') return;
    var header = document.querySelector('.layout-header') || document.querySelector('header');
    if(!header || header.querySelector('#ah-settings-btn')) return;

    // Logout-Button finden (rechts aussen)
    var logout = header.querySelector('[data-logout]') || header.querySelector('.logout-btn') || header.querySelector('a[href="#logout"]');
    if(!logout){
        // Fallback: letztes klickbares Element rechts
        var rights = header.querySelectorAll('button, a');
        if(rights.length) logout = rights[rights.length - 1];
    }
    if(!logout) return;

    var btn = document.createElement('button');
    btn.id = 'ah-settings-btn';
    btn.title = 'Einstellungen';
    btn.style.cssText = 'background:none;border:none;cursor:pointer;color:#64748b;padding:6px;display:flex;align-items:center;justify-content:center;border-radius:8px;transition:all .15s;-webkit-tap-highlight-color:transparent;';
    btn.innerHTML = _si;
    btn.addEventListener('click', function(){ Router.navigate('/admin/settings'); });
    btn.addEventListener('mouseenter', function(){ btn.style.color = '#4f46e5'; btn.style.background = 'rgba(79,70,229,.08)'; });
    btn.addEventListener('mouseleave', function(){ btn.style.color = '#64748b'; btn.style.background = 'none'; });

    logout.parentNode.insertBefore(btn, logout);
}, 500);

})();
