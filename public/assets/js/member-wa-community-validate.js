/**
 * member-wa-community-validate.js v1.1
 * v1.1: Validiert gl_last_community bei jedem Dashboard-Load
 *       Setzt Default auf erste aktive Community wenn fehlend/stale
 *       Steuert Feed-Reload nach Community-Auswahl
 */
(function(){
'use strict';

/* Beim Dashboard-Load: gl_last_community pruefen */
function validateOnLoad(){
    if(location.pathname !== '/dashboard') return;
    if(typeof API === 'undefined') return;

    API.get('/hub/communities').then(function(r){
        var coms = (r && r.communities) ? r.communities : [];
        if(!coms.length) return;

        var stored = '';
        try { stored = localStorage.getItem('gl_last_community') || ''; } catch(e){}

        if(!stored){
            try { localStorage.setItem('gl_last_community', '' + coms[0].webapp_id); } catch(e){}
            return;
        }

        var found = coms.some(function(c){ return '' + c.webapp_id === stored; });
        if(!found){
            try { localStorage.setItem('gl_last_community', '' + coms[0].webapp_id); } catch(e){}
        }
    }).catch(function(){});
}

/* Validierung bei jedem Dashboard-Aufruf */
var _lastPath = '';
setInterval(function(){
    var p = location.pathname;
    if(p === '/dashboard' && _lastPath !== '/dashboard'){
        _lastPath = p;
        setTimeout(validateOnLoad, 600);
    }
    _lastPath = p;
}, 500);

/* Sofort ausfuehren wenn bereits auf Dashboard */
if(location.pathname === '/dashboard'){
    setTimeout(validateOnLoad, 800);
}
})();
