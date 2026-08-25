/**
 * member-autoresponder-nav.js v1.4 (25.08.2026)
 *
 * v1.4: + Eintrag "Absenderdomain". Steht als letzter Bereich, aber ueber
 *       dem Fussbereich: er wird selten aufgerufen (einmal einrichten,
 *       danach nie wieder) und darf die taeglich genutzten Eintraege nicht
 *       nach unten druecken.
 * v1.3: + Eintrag "Kampagnen" (grafische Ablaeufe). Steht NACH Sequenzen:
 *       die Sequenz ist der schnelle Einstieg, die Kampagne der Ausbau.
 * v1.2: + Eintrag "Sequenzen". Reihenfolge folgt dem Arbeitsablauf:
 *       erst Kontakte sammeln, dann automatisch anschreiben.
 * v1.1: SCROLL-FIX. Der Bereich blendet die App-Huelle aus. Die Huelle
 *       scrollt normalerweise ueber .main-content mit fester Hoehe; sobald
 *       Sidebar und Topbar weg sind, behaelt dieser Container seine Hoehe
 *       bzw. sein overflow und die laenger gewordene Startseite wurde
 *       unten abgeschnitten — ohne Scrollbalken. Die Regeln unter
 *       "Scrollbarkeit" heben das fuer body.gl-ar-immersive auf.
 *       Bewusst breit formuliert (height/max-height/overflow/position),
 *       weil je nach Viewport eine andere dieser Eigenschaften klemmt, und
 *       eng begrenzt auf die Body-Klasse dieses Bereichs, damit der Rest
 *       der App unberuehrt bleibt.
 * v1.0: Linke Navigation des Arbeitsbereichs samt Dark Mode.
 *
 * WARUM EIGENE DATEI: member-autoresponder.js blendet die App-Huelle aus
 * (Immersive). Dadurch fehlte jede Orientierung ausser dem Zurueck-Knopf.
 * Diese Datei ergaenzt die Navigation additiv — die Shell-Datei bleibt
 * unberuehrt, damit Routing und Aktivierung nicht angefasst werden muessen.
 *
 * DARK MODE ist bewusst auf body.gl-ar-dark begrenzt und NICHT die globale
 * Klasse `dark`: dark-mode-kill.js beobachtet `dark` und entfernt sie je
 * nach Rolle wieder. Eine eigene Klasse kollidiert damit nicht und der
 * Rest der App bleibt unveraendert. Beim Verlassen des Bereichs wird sie
 * entfernt.
 *
 * Kein MutationObserver (CPU-Freeze) — Zustand per setInterval.
 */
(function () {
  'use strict';

  var HOME = '/autoresponder';
  var CONTACTS = '/autoresponder/kontakte';
  var SEQUENCES = '/autoresponder/sequenzen';
  var FLOWS = '/autoresponder/kampagnen';
  var DOMAIN = '/autoresponder/domain';
  var KEY = 'gl_ar_dark';
  var DARK = 'gl-ar-dark';
  var HASNAV = 'gl-ar-hasnav';

  var IC_HOME = '<svg viewBox="0 0 24 24" width="17" height="17" fill="none" ' +
    'stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">' +
    '<rect x="3" y="3" width="7" height="9" rx="1.5"/><rect x="14" y="3" width="7" height="5" rx="1.5"/>' +
    '<rect x="14" y="12" width="7" height="9" rx="1.5"/><rect x="3" y="16" width="7" height="5" rx="1.5"/></svg>';
  var IC_USERS = '<svg viewBox="0 0 24 24" width="17" height="17" fill="none" ' +
    'stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">' +
    '<path d="M16 20v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="3.4"/>' +
    '<path d="M22 20v-2a4 4 0 0 0-3-3.8"/><path d="M16.5 3.6a4 4 0 0 1 0 6.8"/></svg>';
  var IC_FLOW = '<svg viewBox="0 0 24 24" width="17" height="17" fill="none" ' +
    'stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">' +
    '<circle cx="6" cy="5" r="2.4"/><circle cx="6" cy="19" r="2.4"/><circle cx="18" cy="12" r="2.4"/>' +
    '<path d="M8.2 6.4 15.8 11"/><path d="M8.2 17.6 15.8 13"/></svg>';
  var IC_GRAPH = '<svg viewBox="0 0 24 24" width="17" height="17" fill="none" ' +
    'stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">' +
    '<rect x="3" y="3" width="7" height="6" rx="1.5"/><rect x="14" y="15" width="7" height="6" rx="1.5"/>' +
    '<rect x="3" y="15" width="7" height="6" rx="1.5"/><path d="M6.5 9v6"/><path d="M10 18h4"/></svg>';
  var IC_GLOBE = '<svg viewBox="0 0 24 24" width="17" height="17" fill="none" ' +
    'stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">' +
    '<circle cx="12" cy="12" r="9"/><path d="M3 12h18"/>' +
    '<path d="M12 3a14 14 0 0 1 0 18a14 14 0 0 1 0-18z"/></svg>';

  function onAr() {
    return location.pathname === HOME || location.pathname.indexOf(HOME + '/') === 0;
  }

  function isDark() {
    try { return localStorage.getItem(KEY) === '1'; } catch (e) { return false; }
  }

  function setDark(on) {
    document.body.classList.toggle(DARK, !!on);
    try { localStorage.setItem(KEY, on ? '1' : '0'); } catch (e) {}
    var t = document.getElementById('gl-arn-dark');
    if (t) t.setAttribute('aria-pressed', on ? 'true' : 'false');
  }

  function styles() {
    if (document.getElementById('gl-arn-styles')) return;
    var css =
      /* ── Scrollbarkeit (siehe Kopfkommentar v1.1) ────────────── */
      'html.' + HASNAV + ',body.' + HASNAV + '{height:auto !important;' +
        'min-height:100% !important;overflow-y:auto !important}' +
      'body.gl-ar-immersive .main-content{height:auto !important;' +
        'min-height:100vh !important;max-height:none !important;' +
        'overflow:visible !important;position:static !important}' +
      'body.gl-ar-immersive #page-content{height:auto !important;' +
        'max-height:none !important;overflow:visible !important}' +
      /* ── Schiene ─────────────────────────────────────────────── */
      '#gl-ar-rail{position:fixed;top:0;left:0;bottom:0;width:224px;z-index:10001;' +
        'background:#0F172A;color:#94a3b8;display:flex;flex-direction:column;' +
        'padding:18px 12px 14px;transform:translateX(-100%);transition:transform .22s ease;' +
        'font-family:inherit;overflow-y:auto}' +
      '#gl-ar-rail.open{transform:none}' +
      '.gl-arn-brand{display:flex;align-items:center;gap:9px;padding:0 8px 16px;color:#fff;' +
        'font-size:14.5px;font-weight:700;letter-spacing:-.2px}' +
      '.gl-arn-dot{width:26px;height:26px;border-radius:8px;flex-shrink:0;' +
        'background:linear-gradient(135deg,#6366F1,#8B5CF6);display:flex;align-items:center;' +
        'justify-content:center;font-size:13px}' +
      '.gl-arn-lbl{font-size:10px;font-weight:700;text-transform:uppercase;letter-spacing:.6px;' +
        'color:#475569;padding:6px 9px 4px}' +
      '.gl-arn-i{display:flex;align-items:center;gap:10px;width:100%;padding:9px 10px;' +
        'border:0;background:transparent;color:#cbd5e1;font-size:13.5px;font-weight:600;' +
        'border-radius:9px;cursor:pointer;font-family:inherit;text-align:left;margin-bottom:2px}' +
      '.gl-arn-i:hover{background:rgba(148,163,184,.12);color:#fff}' +
      '.gl-arn-i.on{background:linear-gradient(135deg,#4F46E5,#6D28D9);color:#fff;' +
        'box-shadow:0 4px 12px rgba(79,70,229,.32)}' +
      '.gl-arn-sp{flex:1}' +
      '.gl-arn-foot{border-top:1px solid rgba(148,163,184,.16);padding-top:10px}' +
      '.gl-arn-sw{width:34px;height:19px;border-radius:99px;background:rgba(148,163,184,.3);' +
        'position:relative;flex-shrink:0;transition:background .2s}' +
      '.gl-arn-sw::after{content:"";position:absolute;top:2px;left:2px;width:15px;height:15px;' +
        'border-radius:50%;background:#fff;transition:transform .2s}' +
      '#gl-arn-dark[aria-pressed="true"] .gl-arn-sw{background:#4F46E5}' +
      '#gl-arn-dark[aria-pressed="true"] .gl-arn-sw::after{transform:translateX(15px)}' +
      /* ── Mobil: Schublade ────────────────────────────────────── */
      '#gl-ar-menu{position:fixed;top:14px;right:14px;z-index:10002;width:40px;height:40px;' +
        'border-radius:10px;border:1px solid var(--border,#e2e8f0);background:#fff;color:#0f172a;' +
        'cursor:pointer;font-size:17px;line-height:1;box-shadow:0 2px 6px rgba(0,0,0,.06)}' +
      '#gl-ar-scrim{position:fixed;inset:0;z-index:10000;background:rgba(15,23,42,.45);' +
        'opacity:0;pointer-events:none;transition:opacity .22s}' +
      '#gl-ar-scrim.on{opacity:1;pointer-events:auto}' +
      '@media(min-width:900px){#gl-ar-rail{transform:none}#gl-ar-menu,#gl-ar-scrim{display:none}' +
        'body.gl-ar-immersive.' + HASNAV + ' #page-content{padding-left:248px !important}' +
        'body.' + HASNAV + ' #gl-ar-back{display:none !important}}' +
      /* ── Dark Mode (nur in diesem Bereich) ───────────────────── */
      'body.' + DARK + '.gl-ar-immersive{background:#0B1220}' +
      'body.' + DARK + '.gl-ar-immersive .main-content,' +
        'body.' + DARK + '.gl-ar-immersive #page-content{background:#0B1220}' +
      'body.' + DARK + ' #gl-ar-rail{background:#060B16}' +
      'body.' + DARK + ' .gl-ar-head h1,body.' + DARK + ' .gl-ar-hero h2{color:#f1f5f9}' +
      'body.' + DARK + ' .gl-ar-card,body.' + DARK + ' .gl-ar-tile,' +
        'body.' + DARK + ' .gl-arh-kpi{background:#111C33;border-color:#1e2d4d}' +
      'body.' + DARK + ' .gl-ar-tile,body.' + DARK + ' .gl-arh-kpi b,' +
        'body.' + DARK + ' .gl-arh-ch-y{color:#e2e8f0}' +
      'body.' + DARK + ' .gl-ar-quota-top b{color:#f1f5f9}' +
      'body.' + DARK + ' .gl-ar-bar{background:#1e2d4d}' +
      'body.' + DARK + ' .gl-arh-tag{background:rgba(99,102,241,.18);color:#c7d2fe}' +
      'body.' + DARK + ' .gl-arh-ch-grid{stroke:#1e2d4d}' +
      'body.' + DARK + ' #gl-ar-menu,body.' + DARK + ' #gl-ar-back{background:#111C33;' +
        'color:#e2e8f0;border-color:#1e2d4d}';
    var s = document.createElement('style');
    s.id = 'gl-arn-styles';
    s.textContent = css;
    document.head.appendChild(s);
  }

  function go(path) {
    if (typeof Router !== 'undefined' && Router.navigate) Router.navigate(path);
    else location.href = path;
    close();
  }

  function close() {
    var r = document.getElementById('gl-ar-rail');
    var s = document.getElementById('gl-ar-scrim');
    if (r) r.classList.remove('open');
    if (s) s.classList.remove('on');
  }

  function item(icon, label, path) {
    return '<button class="gl-arn-i" data-go="' + path + '">' + icon +
      '<span>' + label + '</span></button>';
  }

  function build() {
    if (document.getElementById('gl-ar-rail')) return;

    var scrim = document.createElement('div');
    scrim.id = 'gl-ar-scrim';
    scrim.onclick = close;
    document.body.appendChild(scrim);

    var rail = document.createElement('nav');
    rail.id = 'gl-ar-rail';
    rail.innerHTML =
      '<div class="gl-arn-brand"><span class="gl-arn-dot">\u2709</span>Autoresponder</div>' +
      '<div class="gl-arn-lbl">Bereiche</div>' +
      item(IC_HOME, '\u00dcbersicht', HOME) +
      item(IC_USERS, 'Kontakte', CONTACTS) +
      item(IC_FLOW, 'Sequenzen', SEQUENCES) +
      item(IC_GRAPH, 'Kampagnen', FLOWS) +
      '<div class="gl-arn-lbl">Einrichtung</div>' +
      item(IC_GLOBE, 'Absenderdomain', DOMAIN) +
      '<div class="gl-arn-sp"></div>' +
      '<div class="gl-arn-foot">' +
        '<button class="gl-arn-i" id="gl-arn-dark" aria-pressed="false">' +
          '<span style="font-size:15px">\uD83C\uDF19</span><span>Dark Mode</span>' +
          '<span class="gl-arn-sp"></span><span class="gl-arn-sw"></span></button>' +
        '<button class="gl-arn-i" data-go="/dashboard">' +
          '<span style="font-size:15px">\u2190</span><span>Dashboard</span></button>' +
      '</div>';
    document.body.appendChild(rail);

    rail.addEventListener('click', function (e) {
      var d = e.target.closest ? e.target.closest('#gl-arn-dark') : null;
      if (d) { setDark(!document.body.classList.contains(DARK)); return; }
      var b = e.target.closest ? e.target.closest('[data-go]') : null;
      if (b) go(b.getAttribute('data-go'));
    });

    var btn = document.createElement('button');
    btn.id = 'gl-ar-menu';
    btn.type = 'button';
    btn.setAttribute('aria-label', 'Men\u00fc');
    btn.innerHTML = '\u2630';
    btn.onclick = function () {
      rail.classList.toggle('open');
      scrim.classList.toggle('on', rail.classList.contains('open'));
    };
    document.body.appendChild(btn);
  }

  function markActive() {
    var p = location.pathname;
    var els = document.querySelectorAll('#gl-ar-rail .gl-arn-i[data-go]');
    for (var i = 0; i < els.length; i++) {
      var t = els[i].getAttribute('data-go');
      els[i].classList.toggle('on', t !== '/dashboard' && t === p);
    }
  }

  function teardown() {
    ['gl-ar-rail', 'gl-ar-scrim', 'gl-ar-menu'].forEach(function (id) {
      var el = document.getElementById(id);
      if (el) el.remove();
    });
    document.body.classList.remove(HASNAV, DARK);
    document.documentElement.classList.remove(HASNAV);
  }

  function sync() {
    if (onAr()) {
      styles();
      build();
      document.body.classList.add(HASNAV);
      // Auch am <html>-Element: je nach Viewport klemmt dort das overflow.
      document.documentElement.classList.add(HASNAV);
      if (isDark() && !document.body.classList.contains(DARK)) setDark(true);
      markActive();
    } else if (document.getElementById('gl-ar-rail') ||
               document.body.classList.contains(HASNAV)) {
      teardown();
    }
  }

  setInterval(sync, 400);
  sync();
  window.addEventListener('popstate', sync);
})();
