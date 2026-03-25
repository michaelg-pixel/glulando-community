/**
 * dashboard-bugfix-patch.js v1.0
 * Behebt:
 * 1. Topbar + Home-Button oben links auf /dashboard entfernen (CSS-first)
 * 2. FAB + "Neuer Beitrag" oeffnet Feed-Composer korrekt
 * 3. KI-Seitenkontext fuer /dashboard
 * 4. Darstellungsfehler (z-index, Scrolling, Composer-Toggle)
 */
(function(){
'use strict';

/* ═══════════════════════════════════════════
   1. CSS-FIRST: Topbar + Sidebar sofort verstecken
   Verhindert Flash des Hamburger-Buttons
   ═══════════════════════════════════════════ */
var css = document.createElement('style');
css.id = 'dash-bugfix-css';
css.textContent = [
  /* Topbar + Sidebar + Back-Btn auf /dashboard komplett weg */
  'body.gl-dash .topbar{display:none!important}',
  'body.gl-dash .sidebar{display:none!important}',
  'body.gl-dash .sidebar-backdrop{display:none!important}',
  'body.gl-dash #ah-back-btn{display:none!important}',
  'body.gl-dash #ba-back-btn{display:none!important}',
  'body.gl-dash #ba-feature-wrap{display:none!important}',
  'body.gl-dash .bubble-toggle{display:none!important}',

  /* page-content ohne Padding auf /dashboard */
  'body.gl-dash .page-content{padding:0!important;margin:0!important;' +
    'height:100vh!important;height:100dvh!important;overflow:hidden!important}',
  'body.gl-dash .main-content{margin:0!important;padding:0!important}',

  /* Composer-Fix: sichtbar und klickbar */
  '.wfc-compose{cursor:pointer!important;-webkit-tap-highlight-color:transparent}',
  '#wfc-composer{transition:all .2s ease}',
  '#wfc-composer textarea{min-height:60px}',

  /* FAB korrektes z-index auf Mobile */
  '@media(max-width:768px){',
    '.wa-fab{z-index:55!important;bottom:76px!important;right:16px!important}',
    /* Composer full-width auf Mobile */
    '#wfc-composer{border-radius:0!important;margin:0 -12px!important;' +
      'border-left:none!important;border-right:none!important}',
    '#wfc-composer textarea{font-size:16px!important;' +
      '-webkit-appearance:none!important}',
    '.wfc-comp-toolbar{flex-wrap:wrap!important}',
    '.wfc-comp-right{width:100%!important;justify-content:flex-end!important}',
  '}',
].join('\n');
document.head.appendChild(css);

/* Body-Klasse setzen/entfernen je nach Route */
function syncBodyClass() {
  var on = location.pathname === '/dashboard';
  document.body.classList.toggle('gl-dash', on);
}
syncBodyClass();
setInterval(syncBodyClass, 200);

/* ═══════════════════════════════════════════
   2. FAB + "Neuer Beitrag" → Composer oeffnen
   ═══════════════════════════════════════════ */

/* FAB-Klick: Wenn Community-Feed offen → Composer toggeln */
function patchFAB() {
  var fab = document.getElementById('wa-fab');
  if (!fab || fab.dataset.bugfix) return;
  fab.dataset.bugfix = '1';

  /* Neuen Handler DAVOR setzen (capturing) */
  fab.addEventListener('click', function(e) {
    /* Pruefen ob Community-Feed mit Composer sichtbar ist */
    var composer = document.getElementById('wfc-composer');
    var composeBtn = document.getElementById('wfc-compose-btn');
    if (composer && composeBtn) {
      e.stopImmediatePropagation();
      e.preventDefault();
      /* Composer oeffnen */
      composer.style.display = 'block';
      var ta = document.getElementById('wfc-ta');
      if (ta) setTimeout(function() { ta.focus(); }, 100);
      return;
    }
    /* Sonst: Default-Verhalten (Plus-Menu) */
  }, true); /* capturing phase! */
}

/* createPost() in Plus-Menu patchen */
function patchCreatePost() {
  if (!window.WaDash) return;

  /* Beobachte Plus-Menu und patche "Neuer Beitrag" */
  var obs = new MutationObserver(function() {
    var overlay = document.getElementById('wa-plus-overlay');
    if (!overlay || overlay.dataset.bugfix) return;
    overlay.dataset.bugfix = '1';

    var postBtn = overlay.querySelector('[data-act="post"]');
    if (!postBtn) return;

    /* Eigenen Handler davor setzen */
    postBtn.addEventListener('click', function(e) {
      e.stopImmediatePropagation();
      e.preventDefault();
      overlay.remove();

      /* Zur Community wechseln und Composer oeffnen */
      WaDash.switchSection('community');
      setTimeout(function() {
        /* Warte bis Feed geladen, dann erste Community oeffnen */
        var firstCom = document.querySelector('#wa-items .wa-it[data-id]');
        if (firstCom) firstCom.click();

        setTimeout(function() {
          var composer = document.getElementById('wfc-composer');
          if (composer) {
            composer.style.display = 'block';
            var ta = document.getElementById('wfc-ta');
            if (ta) ta.focus();
          }
        }, 500);
      }, 600);
    }, true);
  });
  obs.observe(document.body, { childList: true, subtree: true });
}

/* ═══════════════════════════════════════════
   3. KI-Seitenkontext fuer /dashboard
   ═══════════════════════════════════════════ */
function injectPageContext() {
  if (typeof BubbleAgent === 'undefined') return;
  if (BubbleAgent._dashCtxPatched) return;
  BubbleAgent._dashCtxPatched = true;

  var _origCtx = BubbleAgent.getPageContext;
  if (!_origCtx) return;

  BubbleAgent.getPageContext = function() {
    if (location.pathname === '/dashboard') {
      return {
        type: 'member_dashboard',
        page: '/dashboard',
        page_title: 'Member Dashboard (WhatsApp-Style)',
        page_content: 'AKTUELLE SEITE: Member-Dashboard im WhatsApp-Design. ' +
          'Sektionen: Community (Feed-Posts), Chats (DMs + Gruppen), ' +
          'Kanaele (Spaces), Kurse, KI-Coach, Updates, Medien, Einstellungen. ' +
          'Der User kann Posts erstellen, Medien hochladen, mit dem Coach chatten ' +
          'und durch Communities navigieren.'
      };
    }
    return _origCtx.call(this);
  };
}

/* ═══════════════════════════════════════════
   4. Composer-Toggle Fix (Race-Condition)
   ═══════════════════════════════════════════ */
function fixComposerToggle() {
  /* Beobachte ob wfc-compose-btn existiert und binde Event korrekt */
  var obs = new MutationObserver(function() {
    if (location.pathname !== '/dashboard') return;

    var btn = document.getElementById('wfc-compose-btn');
    if (!btn || btn.dataset.bugfix) return;
    btn.dataset.bugfix = '1';

    btn.addEventListener('click', function(e) {
      e.preventDefault();
      e.stopPropagation();
      var composer = document.getElementById('wfc-composer');
      if (!composer) return;
      var isHidden = composer.style.display === 'none' || !composer.style.display;
      composer.style.display = isHidden ? 'block' : 'none';
      if (isHidden) {
        var ta = document.getElementById('wfc-ta');
        if (ta) setTimeout(function() { ta.focus(); }, 50);
      }
    }, true); /* capturing — vor dem Original-Handler */
  });
  obs.observe(document.body, { childList: true, subtree: true });
}

/* ═══════════════════════════════════════════
   5. Back-Button Fix auf Mobile
   ═══════════════════════════════════════════ */
function fixBackButton() {
  var obs = new MutationObserver(function() {
    if (location.pathname !== '/dashboard') return;
    var back = document.getElementById('wa-back-btn');
    if (!back || back.dataset.bugfix) return;
    back.dataset.bugfix = '1';

    back.addEventListener('click', function(e) {
      e.preventDefault();
      e.stopPropagation();
      var shell = document.getElementById('wa-shell');
      if (shell) shell.classList.remove('wa-show-ct');
    }, true);
  });
  obs.observe(document.body, { childList: true, subtree: true });
}

/* ═══════════════════════════════════════════
   INIT
   ═══════════════════════════════════════════ */
var _initDone = false;
function initAll() {
  if (_initDone) return;
  if (location.pathname !== '/dashboard') return;
  _initDone = true;

  patchFAB();
  patchCreatePost();
  fixComposerToggle();
  fixBackButton();
}

/* Auf Route-Wechsel reagieren */
var _lastP = '';
setInterval(function() {
  var p = location.pathname;
  if (p === _lastP) return;
  _lastP = p;
  if (p === '/dashboard') {
    _initDone = false;
    setTimeout(initAll, 300);
  }
}, 200);

/* BubbleAgent patchen sobald verfuegbar */
var _waitBA = setInterval(function() {
  if (typeof BubbleAgent === 'undefined') return;
  clearInterval(_waitBA);
  injectPageContext();
}, 200);

/* Erster Init */
setTimeout(initAll, 300);

})();
