/* /optinpilot/scroll-fx.js - Scroll-Effekte fuer OptinPilot Landingpages
   Additiv & fail-silent: ohne JS bleibt die Seite exakt wie bisher sichtbar.
   Kein MutationObserver, nur IntersectionObserver + rAF. */
(function () {
  'use strict';
  if (!('IntersectionObserver' in window)) return;
  if (window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches) return;

  var CSS = [
    '.gl-rv{opacity:0;will-change:opacity,transform;',
    'transition:opacity .55s cubic-bezier(.22,.61,.36,1),transform .55s cubic-bezier(.22,.61,.36,1)}',
    '.gl-rv-up{transform:translate3d(0,22px,0)}',
    '.gl-rv-left{transform:translate3d(-18px,0,0)}',
    '.gl-rv-zoom{transform:scale(.96)}',
    '.gl-in{opacity:1;transform:none}',
    '.gl-fx-done{will-change:auto}',
    '.gl-prog{position:fixed;top:0;left:0;height:3px;width:100%;z-index:60;',
    'background:linear-gradient(90deg,#22c55e,#38bdf8);transform:scaleX(0);transform-origin:0 50%;',
    'transition:transform .12s linear;pointer-events:none}',
    '.top{transition:box-shadow .3s,background .3s}',
    '.gl-scrolled .top{box-shadow:0 10px 30px -18px rgba(0,0,0,.95)}',
    '@media(hover:hover){',
    '.card{transition:transform .25s ease,border-color .25s ease,box-shadow .25s ease}',
    '.card:hover{transform:translateY(-4px);border-color:rgba(34,197,94,.45);',
    'box-shadow:0 20px 42px -26px rgba(0,0,0,.95)}',
    '.cmp tbody tr{transition:background .25s}',
    '.cmp tbody tr:hover{background:rgba(34,197,94,.05)}}'
  ].join('');

  function boot() {
    try {
      var st = document.createElement('style');
      st.textContent = CSS;
      document.head.appendChild(st);

      /* ---------- 1. Reveal on scroll ---------- */
      var GROUPS = [
        ['section:not(.hero) h2', 'gl-rv-up'],
        ['section:not(.hero) > .wrap > p', 'gl-rv-up'],
        ['.trust .cards > div > p', 'gl-rv-up'],
        ['.card', 'gl-rv-zoom'],
        ['.pain li', 'gl-rv-left'],
        ['.cmp tbody tr', 'gl-rv-left'],
        ['details', 'gl-rv-up'],
        ['.host', 'gl-rv-up'],
        ['section .btn', 'gl-rv-up']
      ];

      var io = new IntersectionObserver(function (entries) {
        for (var i = 0; i < entries.length; i++) {
          var en = entries[i];
          if (!en.isIntersecting) continue;
          var el = en.target;
          el.classList.add('gl-in');
          io.unobserve(el);
          (function (n) {
            setTimeout(function () {
              n.classList.add('gl-fx-done');
              n.style.transitionDelay = '';
            }, 1000);
          })(el);
        }
      }, { rootMargin: '0px 0px -6% 0px', threshold: 0.08 });

      var counters = [];
      var parents = [];
      function nextIndex(parent) {
        var p = parents.indexOf(parent);
        if (p === -1) { parents.push(parent); counters.push(0); return 0; }
        counters[p] += 1;
        return counters[p];
      }

      for (var g = 0; g < GROUPS.length; g++) {
        var nodes = document.querySelectorAll(GROUPS[g][0]);
        for (var n = 0; n < nodes.length; n++) {
          var el = nodes[n];
          if (el.classList.contains('gl-rv')) continue;
          if (el.closest && el.closest('.bar')) continue;      /* Mobile-Sticky-Bar nie ausblenden */
          if (el.closest && el.closest('.hero')) continue;      /* Above the fold bleibt sofort da */
          el.classList.add('gl-rv', GROUPS[g][1]);
          var d = Math.min(nextIndex(el.parentNode), 5) * 60;
          if (d) el.style.transitionDelay = d + 'ms';
          io.observe(el);
        }
      }

      /* ---------- 2. Lesefortschritt oben ---------- */
      var bar = document.createElement('div');
      bar.className = 'gl-prog';
      document.body.appendChild(bar);

      var ticking = false;
      function onScroll() {
        if (ticking) return;
        ticking = true;
        window.requestAnimationFrame(function () {
          var h = document.documentElement.scrollHeight - window.innerHeight;
          var y = window.pageYOffset || document.documentElement.scrollTop || 0;
          var r = h > 0 ? y / h : 0;
          if (r < 0) r = 0; if (r > 1) r = 1;
          bar.style.transform = 'scaleX(' + r.toFixed(4) + ')';
          document.documentElement.classList.toggle('gl-scrolled', y > 24);
          ticking = false;
        });
      }
      window.addEventListener('scroll', onScroll, { passive: true });
      window.addEventListener('resize', onScroll, { passive: true });
      onScroll();
    } catch (e) { /* fail-silent */ }
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', boot);
  } else {
    boot();
  }
})();
