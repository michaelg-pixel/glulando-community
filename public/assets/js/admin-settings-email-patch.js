/**
 * admin-settings-email-patch.js v1.0
 * Fuegt E-Mail & Autoresponder Tab in /admin/settings ein
 * Navigiert zu /admin/settings/email (vollstaendige Seite)
 */
(function(){
'use strict';

var _injected = false;

function injectTab(){
    if(_injected) return;
    var tabs = document.getElementById('settings-tabs');
    if(!tabs) return;
    if(tabs.querySelector('[data-tab="email-ar"]')) return;
    _injected = true;

    var btn = document.createElement('button');
    btn.className = 'tab';
    btn.dataset.tab = 'email-ar';
    btn.innerHTML = '&#128231; E-Mail';
    tabs.appendChild(btn);

    btn.addEventListener('click', function(){
        if(typeof Router !== 'undefined') Router.navigate('/admin/settings/email');
    });
}

var _obs = new MutationObserver(function(){
    if(location.pathname !== '/admin/settings'){ _injected = false; return; }
    if(document.getElementById('settings-tabs') && !document.querySelector('[data-tab="email-ar"]')){
        _injected = false; injectTab();
    }
});
_obs.observe(document.body, {childList:true, subtree:true});

var _lp = '';
setInterval(function(){
    var p = location.pathname;
    if(p === _lp) return; _lp = p;
    if(p === '/admin/settings'){ _injected = false; setTimeout(injectTab, 200); }
}, 400);

if(location.pathname === '/admin/settings') setTimeout(injectTab, 300);
})();
