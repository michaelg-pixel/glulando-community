/**
 * glulando — Widget Click Navigation + Chips Hide v1.1
 * v1.1: Chips-Leiste komplett ausblenden, Widgets klickbar machen
 */
(function(){
  if(typeof BubbleAgent==='undefined') return;

  // === 1. CHIPS KOMPLETT AUSBLENDEN ===
  BubbleAgent.renderHomeChips = function(){
    var el = document.getElementById('ba-home-chips');
    if(el){
      el.innerHTML = '';
      el.style.display = 'none';
    }
  };

  // === 2. WIDGET-KLICK-NAVIGATION ===
  var WIDGET_ROUTES = {
    credits:  '/admin/credits',
    members:  '/admin/members',
    courses:  '/admin/courses',
    support:  '/admin/support',
    posts:    '/feed',
    chats:    '/chat'
  };

  // Member-Routen (falls nicht Admin)
  var WIDGET_ROUTES_MEMBER = {
    credits:  '/credits',
    members:  '/feed',
    courses:  '/courses',
    support:  '/support',
    posts:    '/feed',
    chats:    '/chat'
  };

  function getRoutes(){
    var role = State.user?.role;
    return (role === 'admin' || role === 'superadmin')
      ? WIDGET_ROUTES : WIDGET_ROUTES_MEMBER;
  }

  // Patch: Widget-Grid bekommt Click-Handler
  if(typeof HomeWidgets !== 'undefined'){
    var _origBindEvents = HomeWidgets.bindEvents.bind(HomeWidgets);
    HomeWidgets.bindEvents = function(){
      _origBindEvents();

      var grid = document.getElementById('bw-grid');
      if(!grid) return;

      // Click auf Widget-Box navigiert
      grid.addEventListener('click', function(e){
        // Nicht bei Remove-Button
        if(e.target.closest('.bw-box-remove')) return;
        var box = e.target.closest('.bw-box');
        if(!box) return;
        var type = box.dataset.type;
        var routes = getRoutes();
        var route = routes[type];
        if(route && typeof Router !== 'undefined'){
          Router.navigate(route);
        }
      });
    };

    // Patch renderGrid: cursor pointer auf Widgets
    var _origRenderGrid = HomeWidgets.renderGrid.bind(HomeWidgets);
    HomeWidgets.renderGrid = async function(){
      await _origRenderGrid();
      // Widgets als klickbar stylen
      var boxes = document.querySelectorAll('.bw-box');
      boxes.forEach(function(box){
        box.style.cursor = 'pointer';
      });
    };
  }

  // === 3. CSS: Widget Hover-Feedback ===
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
