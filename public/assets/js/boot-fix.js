/**
 * Boot-Fix v2.0: Shell-Reuse + Re-resolve fuer spaet registrierte Routes
 * FIX: Sidebar-Flash bei Navigation — Shell wird nur einmal gebaut,
 *   danach nur page-content geleert + active-state aktualisiert.
 * 20260317-v002
 */
(function(){

// Shell-Reuse: Router.resolve ueberschreiben
var _origResolve = Router.resolve;
Router.resolve = async function(){
  var path = location.pathname;
  var matched = null, params = {};

  for (var [pattern, route] of Object.entries(Router.routes)) {
    var regex = new RegExp('^' + pattern.replace(/:(\w+)/g, '(?<$1>[^/]+)') + '$');
    var m = path.match(regex);
    if (m) { matched = route; params = m.groups || {}; break; }
  }

  if (!matched) matched = Router.routes['/404'] || { handler: function(){ Page404(); } };
  if (matched.auth && !State.token) return Router.navigate('/login', true);
  if (matched.superadmin && State.user?.role !== 'superadmin') {
    Toast.error('Zugriff nur fuer SuperAdmin');
    return Router.navigate(Router.homeForRole(), true);
  }
  if (matched.admin && State.user?.role !== 'admin' && State.user?.role !== 'superadmin') {
    return Router.navigate(Router.homeForRole(), true);
  }

  Router.current = path;
  var app = document.getElementById('app');

  if (matched.auth !== false && State.token) {
    var existing = document.getElementById('page-content');
    if (existing) {
      // Shell existiert — nur Content leeren + Nav updaten
      existing.innerHTML = '';
      _updateActiveNav(path);
      await matched.handler(params, existing);
    } else {
      // Erstmaliger Shell-Aufbau
      app.innerHTML = Layout.shell();
      Layout.bindEvents();
      var content = document.getElementById('page-content');
      if (content) await matched.handler(params, content);
    }
  } else {
    // Auth-Seiten ohne Shell
    await matched.handler(params, app);
  }
};

function _updateActiveNav(path){
  var nav = document.querySelector('.sidebar-nav');
  if (!nav) return;
  nav.querySelectorAll('a[data-link]').forEach(function(a){
    var href = a.getAttribute('href');
    var isActive = (path === href) ||
      (href.length > 1 && path.startsWith(href) &&
       !Object.keys(Router.routes).some(function(r){
         return r !== href && r.startsWith(href) && path.startsWith(r);
       }));
    a.classList.toggle('active', isActive);
  });
}

// Boot-Fix: Re-resolve fuer spaet registrierte Public-Routes
if (!State.token && !State.user) {
  var path = location.pathname;
  if (Router.routes[path] && Router.routes[path].auth === false) {
    Router.resolve();
  }
}

})();
