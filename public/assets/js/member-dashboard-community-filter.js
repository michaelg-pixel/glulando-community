/**
 * member-dashboard-community-filter.js v2.0
 * v2.0: FIX doppelte webapp_id — skip wenn URL bereits webapp_id enthaelt
 *       FIX validiert gl_last_community gegen geladene Communities
 *       FIX stale Referenzen auf geloeschte Webapps bereinigen
 * v1.0: Patcht API.get auf /dashboard um ?webapp_id= automatisch anzuhaengen
 */
(function(){
var DASHBOARD_PATHS = ['/spaces', '/hub/channels', '/feed', '/courses'];

function getSelectedWid(){
    try { return localStorage.getItem('gl_last_community') || ''; }
    catch(e) { return ''; }
}

function pathAlreadyHasWid(path){
    return path.indexOf('webapp_id=') !== -1;
}

function needsFilter(path){
    /* Wenn webapp_id bereits im Query-String → NICHT nochmal anhaengen */
    if(pathAlreadyHasWid(path)) return false;

    for (var i = 0; i < DASHBOARD_PATHS.length; i++) {
        if (path === DASHBOARD_PATHS[i] || path.indexOf(DASHBOARD_PATHS[i] + '?') === 0) return true;
    }
    return false;
}

var _origGet = API.get;
API.get = function(path) {
    if (location.pathname === '/dashboard' && needsFilter(path)) {
        var wid = getSelectedWid();
        if (wid) {
            var sep = path.indexOf('?') !== -1 ? '&' : '?';
            path = path + sep + 'webapp_id=' + encodeURIComponent(wid);
        }
    }
    return _origGet.call(API, path);
};

/* Stale-Check: Wenn Communities geladen werden, gl_last_community validieren */
var _origGetFull = API.get;
var _validationDone = false;

function validateLastCommunity(communities){
    if(_validationDone || !communities || !communities.length) return;
    _validationDone = true;
    try {
        var stored = localStorage.getItem('gl_last_community');
        if(!stored) return;
        var found = communities.some(function(c){ return '' + c.webapp_id === stored; });
        if(!found){
            /* Stale Referenz — auf erste aktive Community setzen */
            localStorage.setItem('gl_last_community', '' + communities[0].webapp_id);
        }
    } catch(e){}
}

/* Globaler Hook: wird von loadSection('community') gefuellt */
window._glValidateLastCommunity = validateLastCommunity;
})();
