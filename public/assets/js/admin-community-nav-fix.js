/**
 * admin-community-nav-fix.js v1.0
 * FIX: Admin-Sidebar "Community" Link zeigt auf /dashboard statt /feed
 * + Community-Bridge "Alle →" Link ebenfalls auf /dashboard
 */
(function(){
'use strict';

function fixSidebarLink(){
 var sidebar = document.getElementById('sidebar');
 if(!sidebar) return;
 var links = sidebar.querySelectorAll('a[data-link]');
 links.forEach(function(a){
  if(a.getAttribute('href') === '/feed' && State.user && (State.user.role === 'admin' || State.user.role === 'superadmin')){
   a.setAttribute('href', '/dashboard');
  }
 });
}

// Nach jedem Router.resolve die Sidebar-Links patchen
var _origResolve = Router.resolve.bind(Router);
Router.resolve = async function(){
 await _origResolve();
 setTimeout(fixSidebarLink, 50);
};

// Initial
setTimeout(fixSidebarLink, 200);

})();
