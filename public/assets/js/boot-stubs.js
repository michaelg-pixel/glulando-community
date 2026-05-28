/**
 * boot-stubs.js v1.3
 * v1.3: Router.go als Alias fuer Router.navigate (Core hat nur navigate(),
 *       viele Patches rufen aber Router.go() -> liefen ins Leere/auf
 *       window.history.back(): u.a. Kurs-Sales "Zurueck"-Button fuehrte
 *       in frischen Vorschau-Tabs zu kaputter Seite. Jetzt einheitlich.
 * v1.2: Universeller 404-Schutz + /admin/home Placeholder
 * v1.1: Placeholder-Routen fuer spaet ladende Scripts
 * v1.0: Sichere No-Op Stubs
 */
if (typeof initAdminTutorialBanner === 'undefined') {
    window.initAdminTutorialBanner = async function() {};
}

(function(){

/* Router.go als Alias auf Router.navigate (dynamischer Lookup, damit immer
   die aktuell ueberschriebene navigate-Variante genutzt wird). Definiert nur,
   falls Core kein eigenes Router.go besitzt. */
if (typeof Router !== 'undefined' && typeof Router.go !== 'function') {
    Router.go = function(path, replace){
        if (typeof Router.navigate === 'function') return Router.navigate(path, replace);
        location.href = path;
    };
}

/* Placeholder-Routen: Zeigen Lade-Spinner statt 404-Flash.
   Die echten Handler ueberschreiben diese automatisch via Router.add(). */
var placeholders = [
    { p: '/admin/home',           opts: { auth: true, admin: true } },
    { p: '/admin/funnels/:id',    opts: { auth: true, admin: true } },
    { p: '/admin/page-builder/:id', opts: { auth: true, admin: true } }
];

function showLoader(params, el) {
    if (!el) el = document.getElementById('page-content');
    if (!el) return;
    el.innerHTML = '<div style="display:flex;align-items:center;justify-content:center;'
        + 'min-height:60vh;color:#94a3b8;font-size:14px;gap:8px">'
        + '<span class="spinner-sm"></span> Laden\u2026</div>';
    /* Re-resolve nach kurzer Wartezeit wenn echter Handler geladen ist */
    setTimeout(function(){ Router.resolve(); }, 350);
}

placeholders.forEach(function(r){
    if (!Router.routes[r.p]) {
        Router.add(r.p, showLoader, r.opts);
    }
});

/* Universeller 404-Schutz: Wenn eingeloggter User eine 404 bekommt,
   1x nach 500ms re-resolven (Route koennte inzwischen registriert sein) */
var _origPage404 = typeof Page404 === 'function' ? Page404 : null;
window.Page404 = function(params, el) {
    if (State.token && !window._404retried) {
        window._404retried = true;
        /* Zeige Loader statt 404 */
        var target = el || document.getElementById('page-content') || document.getElementById('app');
        if (target) {
            target.innerHTML = '<div style="display:flex;align-items:center;justify-content:center;'
                + 'min-height:60vh;color:#94a3b8;font-size:14px;gap:8px">'
                + '<span class="spinner-sm"></span> Laden\u2026</div>';
        }
        setTimeout(function(){
            /* Pruefen ob Route jetzt existiert */
            var path = location.pathname;
            var found = false;
            for (var pattern in Router.routes) {
                var regex = new RegExp('^' + pattern.replace(/:(\w+)/g, '(?<$1>[^/]+)') + '$');
                if (regex.test(path) && pattern !== '/404') { found = true; break; }
            }
            if (found) {
                Router.resolve();
            } else if (_origPage404) {
                _origPage404(params, el);
            }
            window._404retried = false;
        }, 500);
        return;
    }
    window._404retried = false;
    if (_origPage404) _origPage404(params, el);
};

/* Reset retry-Flag bei jeder Navigation */
var _origNav = Router.navigate;
Router.navigate = function(path, replace) {
    window._404retried = false;
    return _origNav.call(Router, path, replace);
};

})();
