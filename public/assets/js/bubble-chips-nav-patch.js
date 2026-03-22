/**
 * glulando — Widget Click Navigation + Chips Hide v1.3
 * v1.3: Neue Widgets: revenue, online, funnels, leads
 * v1.2: Kurse-Route entfernt
 */
(function(){
  if(typeof BubbleAgent==='undefined') return;

  BubbleAgent.renderHomeChips = function(){
    var el = document.getElementById('ba-home-chips');
    if(el){ el.innerHTML = ''; el.style.display = 'none'; }
  };

  var WIDGET_ROUTES = {
    credits:  '/admin/credits',
    members:  '/admin/members',
    revenue:  '/admin/credits',
    online:   '/admin/members',
    funnels:  '/admin/funnels',
    leads:    '/admin/members',
    support:  '/admin/support',
    posts:    '/feed',
  };

  var WIDGET_ROUTES_MEMBER = {
    credits:  '/credits',
    members:  '/feed',
    revenue:  '/credits',
    online:   '/feed',
    funnels:  '/feed',
    leads:    '/feed',
    support:  '/support',
    posts:    '/feed',
  };

  function getRoutes(){
    var role = State.user?.role;
    return (role === 'admin' || role === 'superadmin')
      ? WIDGET_ROUTES : WIDGET_ROUTES_MEMBER;
  }

  if(typeof HomeWidgets !== 'undefined'){
    var _origBindEvents = HomeWidgets.bindEvents.bind(HomeWidgets);
    HomeWidgets.bindEvents = function(){
      _origBindEvents();
      var grid = document.getElementById('bw-grid');
      if(!grid) return;
      grid.addEventListener('click', function(e){
        if(e.target.closest('.bw-box-remove')) return;
        var box = e.target.closest('.bw-box');
        if(!box) return;
        var type = box.dataset.type;
        var routes = getRoutes();
        var route = routes[type];
        if(route && typeof Router !== 'undefined') Router.navigate(route);
      });
    };

    var _origRenderGrid = HomeWidgets.renderGrid.bind(HomeWidgets);
    HomeWidgets.renderGrid = async function(){
      await _origRenderGrid();
      document.querySelectorAll('.bw-box').forEach(function(box){
        box.style.cursor = 'pointer';
      });
    };
  }

  var style = document.createElement('style');
  style.id = 'bw-click-nav-css';
  style.textContent = [
    '.ba-chips{display:none!important}',
    '.bw-box{cursor:pointer!important;transition:all .2s ease!important}',
    '.bw-box:hover{transform:translateY(-2px)!important}',
    '.dark .bw-box:hover{',
    '  background:rgba(100,150,255,0.12)!important;',
    '  border-color:rgba(100,150,255,0.35)!important;',
    '  box-shadow:0 4px 20px rgba(100,150,255,0.15)!important',
    '}',
    'body:not(.dark) .bw-box:hover{',
    '  border-color:#3b82f6!important;',
    '  box-shadow:0 4px 16px rgba(59,130,246,0.12)!important',
    '}',
    '@media(max-width:768px){',
    '  .bw-box:active{transform:scale(0.96)!important;transition:transform .1s!important}',
    '}'
  ].join('\n');
  document.head.appendChild(style);
})();
