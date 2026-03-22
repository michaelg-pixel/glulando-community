/**
 * glulando — Chips Navigation + Scroll Fix v1.0
 * - Chips navigieren direkt zu Seiten statt Nachrichten zu senden
 * - Mobile horizontal-scroll fix
 * - Admin + Member Varianten
 */
(function(){
  if(typeof BubbleAgent==='undefined') return;

  // === 1. CHIPS MIT NAVIGATION ===
  var CHIPS_ADMIN = [
    {icon:'&#127916;', label:'Webinar',   route:'/admin/webinars'},
    {icon:'&#128218;', label:'Kurse',     route:'/admin/courses'},
    {icon:'&#128196;', label:'Pages',     route:'/admin/landing-pages'},
    {icon:'&#128279;', label:'Funnels',   route:'/admin/funnels'},
    {icon:'&#128202;', label:'Analytics', route:'/admin/analytics'},
    {icon:'&#128101;', label:'Members',   route:'/admin/members'},
    {icon:'&#128142;', label:'Credits',   route:'/admin/credits'},
    {icon:'&#129302;', label:'KI-Coach',  route:'/chat'}
  ];

  var CHIPS_MEMBER = [
    {icon:'&#128218;', label:'Kurse',      route:'/courses'},
    {icon:'&#128101;', label:'Community',   route:'/feed'},
    {icon:'&#128142;', label:'Credits',     route:'/credits'},
    {icon:'&#129302;', label:'KI-Coach',    route:'/chat'},
    {icon:'&#128200;', label:'Fortschritt', route:'/dashboard'},
    {icon:'&#128172;', label:'Support',     route:'/support'}
  ];

  // Override renderHomeChips
  BubbleAgent.renderHomeChips = function(){
    var el = document.getElementById('ba-home-chips');
    if(!el) return;

    var role = State.user?.role;
    var isAdmin = (role === 'admin' || role === 'superadmin');
    var chips = isAdmin ? CHIPS_ADMIN : CHIPS_MEMBER;

    el.innerHTML = chips.map(function(c){
      return '<a class="ba-chip ba-chip-nav" href="' + c.route + '" data-link data-route="' + c.route + '">'
        + c.icon + ' ' + c.label + '</a>';
    }).join('');

    el.style.display = '';
  };

  // === 2. CLICK HANDLER: Navigate statt Message ===
  // Override den bestehenden chip-click handler
  var origBindHome = BubbleAgent.bindHomeEvents;
  BubbleAgent.bindHomeEvents = function(){
    origBindHome.call(this);

    var chipsEl = document.getElementById('ba-home-chips');
    if(!chipsEl) return;

    // Entferne alten click-handler indem wir neu binden
    chipsEl.addEventListener('click', function(e){
      var chip = e.target.closest('.ba-chip-nav');
      if(!chip) return;
      e.preventDefault();
      e.stopPropagation();
      var route = chip.dataset.route;
      if(route && typeof Router !== 'undefined'){
        Router.navigate(route);
      }
    }, true); // capture phase, damit es vor dem alten handler greift
  };

  // === 3. MOBILE SCROLL FIX ===
  var style = document.createElement('style');
  style.id = 'ba-chips-scroll-fix';
  style.textContent = [
    /* Chips Container: immer horizontal scrollbar */
    '.ba-chips{',
    '  display:flex!important;',
    '  flex-wrap:nowrap!important;',
    '  overflow-x:auto!important;',
    '  overflow-y:hidden!important;',
    '  -webkit-overflow-scrolling:touch!important;',
    '  scroll-snap-type:x proximity;',
    '  scrollbar-width:none;',
    '  padding:6px 4px!important;',
    '  gap:8px!important;',
    '  max-width:100%!important;',
    '  justify-content:flex-start!important;',
    '  touch-action:pan-x!important;',
    '  position:relative;',
    '  z-index:5',
    '}',
    '.ba-chips::-webkit-scrollbar{display:none}',
    /* Chip Item */
    '.ba-chip-nav{',
    '  flex-shrink:0!important;',
    '  scroll-snap-align:start;',
    '  text-decoration:none!important;',
    '  display:inline-flex!important;',
    '  align-items:center;',
    '  gap:6px;',
    '  padding:10px 18px!important;',
    '  border-radius:24px!important;',
    '  font-size:13px!important;',
    '  font-weight:500;',
    '  white-space:nowrap;',
    '  transition:all .25s ease;',
    '  cursor:pointer;',
    '  background:rgba(15,17,32,0.85);',
    '  border:1px solid rgba(100,150,255,0.12);',
    '  color:rgba(200,215,255,0.7);',
    '  backdrop-filter:blur(12px)',
    '}',
    '.ba-chip-nav:hover,.ba-chip-nav:active{',
    '  border-color:rgba(100,150,255,0.5);',
    '  color:#fff;',
    '  background:rgba(100,150,255,0.1);',
    '  box-shadow:0 0 20px rgba(100,150,255,0.12)',
    '}',
    /* Fix: Parent darf horizontal scroll nicht blocken */
    '.ba-home{',
    '  overflow-x:hidden!important;',
    '  overflow-y:auto!important',
    '}',
    '.ba-home-top{',
    '  overflow:visible!important',
    '}',
    /* Light mode */
    'body:not(.dark) .ba-chip-nav{',
    '  background:rgba(255,255,255,0.9);',
    '  border-color:rgba(59,108,245,0.1);',
    '  color:#3b6cf5',
    '}',
    'body:not(.dark) .ba-chip-nav:hover{',
    '  border-color:rgba(59,108,245,0.4);',
    '  background:rgba(59,108,245,0.06);',
    '  box-shadow:0 0 20px rgba(59,108,245,0.08)',
    '}',
    /* Mobile tweaks */
    '@media(max-width:768px){',
    '  .ba-chip-nav{padding:8px 14px!important;font-size:12px!important;gap:5px}',
    '  .ba-chips{gap:6px!important;padding:4px 2px!important}',
    '}',
    '@media(max-width:380px){',
    '  .ba-chip-nav{padding:7px 12px!important;font-size:11px!important}',
    '}'
  ].join('\n');
  document.head.appendChild(style);

})();
