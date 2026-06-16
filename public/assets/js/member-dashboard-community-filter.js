/**
 * member-dashboard-community-filter.js v3.0
 * v3.0 16.06.2026: MULTI-COMMUNITY FIX. webapp_id wird jetzt unabhaengig von
 *       location.pathname angehaengt (vorher nur auf '/dashboard'). Dadurch
 *       greift der Community-Filter auch im Kurse-Space / auf Kurs-Detail- &
 *       Player-Routen, sodass beim Community-Wechsel (Switcher, gleiche
 *       Subdomain) die Kurse der GEWAEHLTEN Community geladen werden.
 *       + Kurs-Subpfade (/courses/<slug>, /courses/<slug>/learn) gefiltert.
 *       Backend (MemberCourseController v1.9) gated webapp_id gegen die
 *       Mitgliedschaft -> fremde Kurse bleiben unzugaenglich.
 * v2.0: FIX doppelte webapp_id — skip wenn URL bereits webapp_id enthaelt
 *       FIX validiert gl_last_community gegen geladene Communities
 *       FIX stale Referenzen auf geloeschte Webapps bereinigen
 * v1.0: Patcht API.get auf /dashboard um ?webapp_id= automatisch anzuhaengen
 */
(function(){
/* Pfad-Praefixe, die community-gefiltert werden. Sowohl exakte Treffer als
   auch Subpfade (z.B. /courses/<slug>/learn) werden erfasst. */
var FILTER_PREFIXES = ['/spaces', '/hub/channels', '/feed', '/courses', '/bundles'];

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

    /* nur den Pfadteil ohne Query vergleichen */
    var bare = path.split('?')[0];
    for (var i = 0; i < FILTER_PREFIXES.length; i++) {
        var p = FILTER_PREFIXES[i];
        if (bare === p || bare.indexOf(p + '/') === 0) return true;
    }
    return false;
}

var _origGet = API.get;
API.get = function(path) {
    /* v3.0: NICHT mehr auf location.pathname === '/dashboard' beschraenkt.
       Der Filter soll ueberall greifen, wo eine gewaehlte Community aktiv ist. */
    if (needsFilter(path)) {
        var wid = getSelectedWid();
        if (wid) {
            var sep = path.indexOf('?') !== -1 ? '&' : '?';
            path = path + sep + 'webapp_id=' + encodeURIComponent(wid);
        }
    }
    return _origGet.call(API, path);
};

/* Stale-Check: Wenn Communities geladen werden, gl_last_community validieren */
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
