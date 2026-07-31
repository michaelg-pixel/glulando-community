/**
 * superadmin-consents.js v1.1 (31.07.2026)
 * SuperAdmin-Ansicht "Einwilligungen" — Nachweis nach Art. 7 Abs. 1 DSGVO.
 *
 * v1.1: + Typ "Kurs-Aufklaerung" (course_disclaimer). Bei diesem Typ wird
 *       zusaetzlich der Bezug (Kurstitel zum Zeitpunkt der Bestaetigung,
 *       ref_label) angezeigt und ist mitdurchsuchbar.
 * v1.0: Erstfassung.
 *
 * Enthaelt Seite UND Sidebar-Link in einer Datei (spart einen scripts.json-
 * Eintrag; Muster wie superadmin-sidebar-*-patch.js).
 *
 * Zeigt je Typ den aktuellen Stand (letzter Eintrag pro Nutzer, bei Kursen
 * pro Nutzer und Kurs) sowie das vollstaendige Protokoll mit Zeitpunkt,
 * Textversion, Aktion und IP. Read-only — das Protokoll ist der Nachweis und
 * darf aus der UI heraus nicht veraenderbar sein.
 *
 * Backend: SuperAdminConsentController v1.1.
 */
(function () {
  'use strict';

  var ROUTE = '/superadmin/consents';
  var LABEL = 'Einwilligungen';
  // Lucide "shield-check"
  var ICON = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/><polyline points="9 12 11 14 15 10"/></svg>';

  var TYPE_LABEL = {
    health_diary:      'Erfolgs-Tagebuch',
    health_nutrition:  'Ern\u00e4hrungs-Journal',
    course_disclaimer: 'Kurs-Aufkl\u00e4rung',
    ai_disclosure:     'KI-Hinweis',
    ai_profiling:      'KI-Profiling'
  };

  var S = { items: [], offset: 0, limit: 50, type: '', action: '', q: '', done: false, busy: false };

  function esc(s) {
    var d = document.createElement('div');
    d.textContent = String(s == null ? '' : s);
    return d.innerHTML;
  }

  function dt(iso) {
    if (!iso) return '';
    var d = new Date(String(iso).replace(' ', 'T'));
    if (isNaN(d)) return String(iso);
    return d.toLocaleDateString('de-DE', { day: '2-digit', month: '2-digit', year: '2-digit' }) +
      ' ' + d.toLocaleTimeString('de-DE', { hour: '2-digit', minute: '2-digit' });
  }

  function css() {
    if (document.getElementById('gl-sac-css')) return;
    var s = document.createElement('style');
    s.id = 'gl-sac-css';
    s.textContent =
      '.gl-sac{max-width:960px;margin:0 auto;padding:16px}' +
      '.gl-sac-lead{font-size:13px;color:#64748b;line-height:1.6;margin-bottom:16px}' +
      '.gl-sac-stats{display:grid;grid-template-columns:repeat(auto-fit,minmax(150px,1fr));gap:10px;margin-bottom:16px}' +
      '.gl-sac-st{background:#fff;border:1px solid #e5e7eb;border-radius:14px;padding:13px}' +
      '.gl-sac-st-t{font-size:11.5px;font-weight:800;color:#64748b;margin-bottom:6px}' +
      '.gl-sac-st-v{font-size:22px;font-weight:900;color:#15803d;line-height:1}' +
      '.gl-sac-st-m{font-size:11px;color:#94a3b8;margin-top:4px}' +
      '.gl-sac-bar{display:flex;flex-wrap:wrap;gap:8px;margin-bottom:14px}' +
      '.gl-sac-in{flex:1;min-width:140px;min-height:42px;padding:9px 11px;border:1px solid #e2e8f0;' +
        'border-radius:11px;font-size:14px;font-family:inherit;background:#fff;color:#1e293b;box-sizing:border-box}' +
      '.gl-sac-btn{min-height:42px;padding:0 15px;border-radius:11px;border:0;background:#00a884;color:#fff;' +
        'font-size:13.5px;font-weight:800;cursor:pointer;font-family:inherit}' +
      '.gl-sac-btn.sec{background:#fff;color:#475569;border:1px solid #e2e8f0}' +
      '.gl-sac-btn:disabled{opacity:.55}' +
      '.gl-sac-row{background:#fff;border:1px solid #e5e7eb;border-radius:13px;padding:12px 14px;margin-bottom:8px}' +
      '.gl-sac-r1{display:flex;justify-content:space-between;align-items:flex-start;gap:10px}' +
      '.gl-sac-who{font-size:13.5px;font-weight:800;color:#1e293b;word-break:break-word}' +
      '.gl-sac-mail{font-size:11.5px;color:#94a3b8;word-break:break-all}' +
      '.gl-sac-pill{flex-shrink:0;font-size:10.5px;font-weight:800;padding:3px 9px;border-radius:999px}' +
      '.gl-sac-ok{background:#f0fdf6;color:#15803d;border:1px solid #bbf7d0}' +
      '.gl-sac-no{background:#fef2f2;color:#b91c1c;border:1px solid #fecaca}' +
      '.gl-sac-meta{font-size:11.5px;color:#64748b;margin-top:7px;line-height:1.6}' +
      '.gl-sac-ref{font-size:11.5px;font-weight:700;color:#0f172a;margin-top:5px;word-break:break-word}' +
      '.gl-sac-empty{text-align:center;color:#94a3b8;font-size:13px;padding:26px 10px}' +
      '@media(max-width:520px){.gl-sac{padding:12px}.gl-sac-in{min-width:100%}}';
    document.head.appendChild(s);
  }

  function statsHtml(st) {
    var keys = Object.keys(TYPE_LABEL);
    return '<div class="gl-sac-stats">' + keys.map(function (k) {
      var v = (st && st[k]) || { active: 0, revoked: 0, events: 0 };
      return '<div class="gl-sac-st">' +
        '<div class="gl-sac-st-t">' + esc(TYPE_LABEL[k]) + '</div>' +
        '<div class="gl-sac-st-v">' + v.active + '</div>' +
        '<div class="gl-sac-st-m">aktiv \u00b7 ' + v.revoked + ' widerrufen \u00b7 ' + v.events + ' Ereignisse</div>' +
      '</div>';
    }).join('') + '</div>';
  }

  function rowHtml(it) {
    var ok = it.action === 'accepted';
    return '<div class="gl-sac-row">' +
      '<div class="gl-sac-r1">' +
        '<div><div class="gl-sac-who">' + esc(it.name || ('Nutzer #' + (it.user_id || '?'))) + '</div>' +
          '<div class="gl-sac-mail">' + esc(it.email || '') + '</div></div>' +
        '<span class="gl-sac-pill ' + (ok ? 'gl-sac-ok">erteilt' : 'gl-sac-no">widerrufen') + '</span>' +
      '</div>' +
      (it.ref_label ? '<div class="gl-sac-ref">\uD83D\uDCDA ' + esc(it.ref_label) + '</div>' : '') +
      '<div class="gl-sac-meta">' +
        esc(TYPE_LABEL[it.type] || it.type) + ' \u00b7 Version ' + esc(it.version || '?') + '<br>' +
        esc(dt(it.created_at)) +
        (it.community ? ' \u00b7 ' + esc(it.community) : '') +
        (it.ip ? ' \u00b7 IP ' + esc(it.ip) : '') +
      '</div>' +
    '</div>';
  }

  function qs() {
    var p = ['limit=' + S.limit, 'offset=' + S.offset];
    if (S.type) p.push('type=' + encodeURIComponent(S.type));
    if (S.action) p.push('action=' + encodeURIComponent(S.action));
    if (S.q) p.push('q=' + encodeURIComponent(S.q));
    return p.join('&');
  }

  async function loadPage(reset) {
    if (S.busy) return;
    S.busy = true;
    if (reset) { S.offset = 0; S.items = []; S.done = false; }
    var list = document.getElementById('gl-sac-list');
    if (list && reset) list.innerHTML = '<div class="gl-sac-empty">L\u00e4dt \u2026</div>';
    try {
      var r = await API.get('/superadmin/consents?' + qs());
      var items = (r && r.items) || [];
      S.items = S.items.concat(items);
      S.offset += items.length;
      if (items.length < S.limit) S.done = true;
    } catch (e) { S.done = true; }
    S.busy = false;
    renderList();
  }

  function renderList() {
    var list = document.getElementById('gl-sac-list');
    if (!list) return;
    list.innerHTML = S.items.length
      ? S.items.map(rowHtml).join('')
      : '<div class="gl-sac-empty">Keine Eintr\u00e4ge gefunden.</div>';
    var more = document.getElementById('gl-sac-more');
    if (more) more.style.display = (S.done || !S.items.length) ? 'none' : 'block';
  }

  async function loadStats() {
    try {
      var r = await API.get('/superadmin/consents/stats');
      var box = document.getElementById('gl-sac-stats');
      if (box) box.innerHTML = statsHtml(r && r.stats);
    } catch (e) { /* fail-silent */ }
  }

  async function render(_, el) {
    css();
    if (typeof Layout !== 'undefined' && Layout.setTitle) Layout.setTitle('Einwilligungen');

    if (typeof State === 'undefined' || !State.user || State.user.role !== 'superadmin') {
      el.innerHTML = '<div class="gl-sac"><div class="gl-sac-empty">Kein Zugriff.</div></div>';
      return;
    }

    var opts = Object.keys(TYPE_LABEL).map(function (k) {
      return '<option value="' + k + '">' + esc(TYPE_LABEL[k]) + '</option>';
    }).join('');

    el.innerHTML =
      '<div class="gl-sac">' +
        '<h1 class="page-title">\uD83D\uDD10 Einwilligungen</h1>' +
        '<p class="gl-sac-lead">Nachweis nach Art. 7 Abs. 1 DSGVO. Die gro\u00dfe Zahl ist der ' +
          '<b>aktuelle Stand</b> (letzter Eintrag pro Mitglied, bei Kursen pro Mitglied und Kurs). ' +
          'Das Protokoll darunter ist vollst\u00e4ndig und nicht editierbar.</p>' +
        '<div id="gl-sac-stats"></div>' +
        '<div class="gl-sac-bar">' +
          '<select class="gl-sac-in" id="gl-sac-type"><option value="">Alle Typen</option>' + opts + '</select>' +
          '<select class="gl-sac-in" id="gl-sac-action"><option value="">Erteilt + widerrufen</option>' +
            '<option value="accepted">Nur erteilt</option><option value="revoked">Nur widerrufen</option></select>' +
          '<input class="gl-sac-in" id="gl-sac-q" placeholder="Name, E-Mail oder Kurs \u2026">' +
          '<button class="gl-sac-btn" id="gl-sac-go">Filtern</button>' +
          '<button class="gl-sac-btn sec" id="gl-sac-csv">CSV</button>' +
        '</div>' +
        '<div id="gl-sac-list"></div>' +
        '<button class="gl-sac-btn sec" id="gl-sac-more" style="width:100%;margin-top:8px;display:none">Mehr laden</button>' +
      '</div>';

    document.getElementById('gl-sac-go').onclick = function () {
      S.type = document.getElementById('gl-sac-type').value;
      S.action = document.getElementById('gl-sac-action').value;
      S.q = document.getElementById('gl-sac-q').value.trim();
      loadPage(true);
    };
    document.getElementById('gl-sac-q').onkeydown = function (e) {
      if (e.key === 'Enter') document.getElementById('gl-sac-go').click();
    };
    document.getElementById('gl-sac-more').onclick = function () { loadPage(false); };
    document.getElementById('gl-sac-csv').onclick = function () {
      // GET-Auth per Query-Token (AuthMiddleware v2.1 erlaubt das fuer GET)
      window.open(API.base + '/superadmin/consents/export?token=' + encodeURIComponent(State.token), '_blank');
    };

    loadStats();
    loadPage(true);
  }

  if (typeof Router !== 'undefined' && Router.add) {
    Router.add(ROUTE, render, { auth: true });
  }

  /* ── Sidebar-Link (Muster: superadmin-sidebar-*-patch.js) ── */
  function injectLink() {
    if (typeof State === 'undefined' || !State.user || State.user.role !== 'superadmin') return;
    var nav = document.querySelector('.sidebar-nav');
    if (!nav) return;
    if (nav.querySelector('a[href="' + ROUTE + '"]')) return;

    var anchor = nav.querySelector('a[href="/superadmin/audit"]')
              || nav.querySelector('a[href="/superadmin/settings"]')
              || nav.lastElementChild;
    if (!anchor) return;

    var cur = (typeof Router !== 'undefined' && Router.current) || location.pathname;
    var a = document.createElement('a');
    a.href = ROUTE;
    a.setAttribute('data-link', '');
    if (cur === ROUTE) a.classList.add('active');
    a.innerHTML = '<span class="icon">' + ICON + '</span> ' + LABEL;
    anchor.insertAdjacentElement('afterend', a);
  }

  function start() {
    var app = document.getElementById('app');
    if (!app) return;
    new MutationObserver(function () { injectLink(); })
      .observe(app, { childList: true, subtree: true });
    injectLink();
    console.log('[superadmin-consents v1.1] active');
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start);
  else start();
})();
