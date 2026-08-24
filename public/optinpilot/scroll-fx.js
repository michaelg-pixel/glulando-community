/* /optinpilot/scroll-fx.js v2 - Scroll-Effekte + grafische Auflockerung
   Fuer /optinpilot/ (Meta-Ads) und /optinpilot/partner/.
   Additiv & fail-silent: ohne JS bleiben beide Seiten voll funktionsfaehig.
   Kein MutationObserver, nur IntersectionObserver + rAF. */
(function () {
  'use strict';

  var reduce = !!(window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches);

  /* ---------- Deko: laeuft IMMER (auch bei reduced motion) ---------- */
  var DECO = [
    /* Hintergrund: feines Punktraster + zwei weiche Farbnebel */
    'html{background:#070b12}',
    'body{background:transparent}',
    'body::before,body::after{content:"";position:fixed;inset:0;pointer-events:none;z-index:-2}',
    'body::before{background-image:radial-gradient(rgba(255,255,255,.05) 1px,transparent 1px);',
    'background-size:26px 26px;',
    '-webkit-mask-image:linear-gradient(180deg,rgba(0,0,0,.85),rgba(0,0,0,.2) 55%,transparent);',
    'mask-image:linear-gradient(180deg,rgba(0,0,0,.85),rgba(0,0,0,.2) 55%,transparent)}',
    'body::after{background:',
    'radial-gradient(38% 30% at 8% 22%,rgba(34,197,94,.09),transparent 70%),',
    'radial-gradient(42% 34% at 96% 68%,rgba(245,158,11,.08),transparent 72%),',
    'radial-gradient(36% 28% at 50% 108%,rgba(56,189,248,.07),transparent 70%)}',

    /* Ueberschriften bekommen einen kurzen Akzentstrich */
    'section:not(.hero) h2::before{content:"";display:block;width:44px;height:3px;border-radius:2px;',
    'background:linear-gradient(90deg,var(--acc),var(--warn));margin-bottom:14px}',

    /* Karten: Akzentkante oben + grosse Geisterziffer */
    '.card{position:relative}',
    '.card::before{content:"";position:absolute;left:0;top:0;height:2px;width:64%;',
    'border-radius:var(--r) 0 0 0;background:linear-gradient(90deg,var(--acc),transparent);opacity:.75}',
    '.card[data-num]::after{content:attr(data-num);position:absolute;right:12px;top:4px;',
    'font-size:58px;font-weight:800;line-height:1;color:rgba(255,255,255,.045);pointer-events:none}',

    /* Schritt-Label als Pille */
    '.card .n{display:inline-block;padding:4px 11px;border-radius:999px;',
    'background:rgba(255,255,255,.05);border:1px solid var(--line)}',

    /* Emoji-Icons als abgerundete Kachel */
    '.ico{width:46px;height:46px;border-radius:14px;display:grid;place-items:center;font-size:23px;',
    'background:linear-gradient(140deg,rgba(34,197,94,.18),rgba(56,189,248,.10));',
    'border:1px solid rgba(255,255,255,.08)}',

    /* Trust-Block: leuchtende Trennlinien */
    '.trust{position:relative}',
    '.trust::before,.trust::after{content:"";position:absolute;left:0;right:0;height:1px;',
    'background:linear-gradient(90deg,transparent,rgba(34,197,94,.45),rgba(245,158,11,.35),transparent)}',
    '.trust::before{top:-1px}.trust::after{bottom:-1px}',

    /* Formularkarte: Akzentkante oben */
    '.formcard{position:relative}',
    '.formcard::before{content:"";position:absolute;left:0;right:0;top:0;height:3px;',
    'border-radius:var(--r) var(--r) 0 0;background:linear-gradient(90deg,var(--acc),var(--acc2),var(--warn))}',

    /* Avatar-Ring */
    '.ava{position:relative}',
    '.ava::after{content:"";position:absolute;inset:-5px;border-radius:50%;',
    'border:1px solid rgba(34,197,94,.35)}',

    /* Vergleichstabelle: Haken in der Ergebnisspalte */
    '.cmp td:last-child::before{content:"✓";color:var(--acc);font-weight:800;margin-right:8px}',

    /* FAQ: geoeffnete Box wird hervorgehoben */
    'details{transition:border-color .25s ease,background .25s ease}',
    'details[open]{border-color:rgba(34,197,94,.35);background:linear-gradient(180deg,rgba(34,197,94,.05),transparent 60%),var(--card)}',

    /* CTA-Button mit Verlauf */
    '.btn{background:linear-gradient(135deg,#22c55e,#16a34a);box-shadow:0 12px 30px -14px rgba(34,197,94,.7)}',

    /* Footer-Trenner */
    'footer{position:relative}',
    'footer::before{content:"";position:absolute;top:-1px;left:50%;transform:translateX(-50%);',
    'width:min(420px,70%);height:1px;background:linear-gradient(90deg,transparent,rgba(34,197,94,.5),transparent)}',

    '@media(max-width:560px){.card[data-num]::after{font-size:46px;right:10px}}'
  ].join('');

  /* ---------- Bewegung: nur ohne reduced motion ---------- */
  var MOTION = [
    '.gl-rv{opacity:0;will-change:opacity,transform;',
    'transition:opacity .55s cubic-bezier(.22,.61,.36,1),transform .55s cubic-bezier(.22,.61,.36,1)}',
    '.gl-rv-up{transform:translate3d(0,22px,0)}',
    '.gl-rv-left{transform:translate3d(-18px,0,0)}',
    '.gl-rv-zoom{transform:scale(.96)}',
    '.gl-in{opacity:1;transform:none}',
    '.gl-fx-done{will-change:auto}',
    '.top{transition:box-shadow .3s,background .3s}',
    '.gl-scrolled .top{box-shadow:0 10px 30px -18px rgba(0,0,0,.95)}',
    '@media(hover:hover){',
    '.card{transition:transform .25s ease,border-color .25s ease,box-shadow .25s ease}',
    '.card:hover{transform:translateY(-4px);border-color:rgba(34,197,94,.45);',
    'box-shadow:0 20px 42px -26px rgba(0,0,0,.95)}',
    '.cmp tbody tr{transition:background .25s}',
    '.cmp tbody tr:hover{background:rgba(34,197,94,.05)}}'
  ].join('');

  var PROG = '.gl-prog{position:fixed;top:0;left:0;height:3px;width:100%;z-index:60;' +
    'background:linear-gradient(90deg,#22c55e,#f59e0b);transform:scaleX(0);transform-origin:0 50%;' +
    'transition:transform .12s linear;pointer-events:none}';

  function inject(css) {
    var st = document.createElement('style');
    st.textContent = css;
    document.head.appendChild(st);
  }

  function reveal() {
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
        if (!entries[i].isIntersecting) continue;
        var el = entries[i].target;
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

    var parents = [], counters = [];
    function nextIndex(p) {
      var i = parents.indexOf(p);
      if (i === -1) { parents.push(p); counters.push(0); return 0; }
      counters[i] += 1;
      return counters[i];
    }

    for (var g = 0; g < GROUPS.length; g++) {
      var nodes = document.querySelectorAll(GROUPS[g][0]);
      for (var n = 0; n < nodes.length; n++) {
        var el = nodes[n];
        if (el.classList.contains('gl-rv')) continue;
        if (el.closest && el.closest('.bar')) continue;   /* Sticky-CTA nie ausblenden */
        if (el.closest && el.closest('.hero')) continue;  /* Above the fold sofort sichtbar */
        el.classList.add('gl-rv', GROUPS[g][1]);
        var d = Math.min(nextIndex(el.parentNode), 5) * 60;
        if (d) el.style.transitionDelay = d + 'ms';
        io.observe(el);
      }
    }
  }

  function progress() {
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
        if (r < 0) r = 0;
        if (r > 1) r = 1;
        bar.style.transform = 'scaleX(' + r.toFixed(4) + ')';
        document.documentElement.classList.toggle('gl-scrolled', y > 24);
        ticking = false;
      });
    }
    window.addEventListener('scroll', onScroll, { passive: true });
    window.addEventListener('resize', onScroll, { passive: true });
    onScroll();
  }

  function boot() {
    try {
      inject(DECO + PROG + (reduce ? '' : MOTION));

      /* Geisterziffer aus dem Schritt-Label ableiten (SCHRITT 01 -> 01) */
      var labels = document.querySelectorAll('.card .n');
      for (var i = 0; i < labels.length; i++) {
        var m = (labels[i].textContent || '').match(/\d{1,2}/);
        if (m && labels[i].parentNode) labels[i].parentNode.setAttribute('data-num', m[0]);
      }

      if (!reduce && 'IntersectionObserver' in window) reveal();
      progress();
    } catch (e) { /* fail-silent */ }
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', boot);
  } else {
    boot();
  }
})();
