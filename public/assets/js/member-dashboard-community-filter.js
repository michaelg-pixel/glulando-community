/**
 * member-dashboard-community-filter.js v1.0
 * Fix: Spaces/Channels/Feed nur fuer die aktuell gewaehlte Community laden
 * Patcht API.get auf /dashboard um ?webapp_id= automatisch anzuhaengen
 */
(function(){
var DASHBOARD_PATHS = ['/spaces', '/hub/channels', '/feed', '/courses'];

function getSelectedWid(){
    try { return localStorage.getItem('gl_last_community') || ''; }
    catch(e) { return ''; }
}

function needsFilter(path){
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
})();
