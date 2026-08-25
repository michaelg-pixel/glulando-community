/**
 * member-autoresponder.js v2.4 (25.08.2026)
 * v2.4: + Bereich "Absenderdomain" (/autoresponder/domain). Steht in den
 *       Kacheln bewusst NICHT an erster Stelle: ohne Kontakte gibt es
 *       nichts zu senden, die Domain wird erst vor der ersten Aussendung
 *       gebraucht. Die Reihenfolge folgt dem Arbeitsablauf, nicht der
 *       technischen Wichtigkeit. Gerendert wird in
 *       member-autoresponder-domain.js.
 * v2.3: + Bereich "Kampagnen" (/autoresponder/kampagnen). Die grafische
 *       Buehne selbst bekommt bewusst KEINE eigene Route — sie legt sich
 *       als Vollbild-Ebene ueber die Liste und haelt ungespeicherte
 *       Aenderungen im Speicher. Ein Routenwechsel waere Datenverlust.
 * v2.2: + Bereich "Sequenzen" (/autoresponder/sequenzen). Route und Kachel
 *       liegen hier, das Rendern in member-autoresponder-sequences.js. Die
 *       neuen Unterseiten bringen ihre Farben selbst mit (Petrol direkt im
 *       CSS), deshalb waechst theme() nicht mit.
 * v2.1: FARBSCHEMA. Lila/Indigo raus, Petrol (Teal/Cyan) rein. Die
 *       Akzentfarben lagen verstreut in fuenf Dateien; statt fuenf Dateien
 *       anzufassen, definiert diese Shell die Palette an EINER Stelle und
 *       ueberschreibt die alten Werte gezielt (siehe theme()). Das ist
 *       bewusst mit !important geloest: die Stylesheets der Unterseiten
 *       werden erst beim Rendern eingehaengt, kaemen also SPAETER in den
 *       Kopf und wuerden bei gleicher Spezifitaet gewinnen.
 *       Neue Palette an einer Stelle aenderbar: Konstante C weiter unten.
 * v2.0: Umbau zum Arbeitsbereich mit eigener Navigation. Die Startseite ist
 *       jetzt das KPI-Dashboard (member-autoresponder-home.js), die
 *       Kontaktliste liegt eine Ebene tiefer
 *       (member-autoresponder-contacts.js). Diese Datei ist nur noch Shell:
 *       Routing, Navigation, Aktivierung, gemeinsames CSS.
 * v1.0: Startbildschirm + Kontaktliste in einer Datei.
 *
 * Backend: /api/v1/member/autoresponder/*
 *
 * NAVIGATION: Es stehen nur Bereiche im Menue, die es wirklich gibt.
 * Ausgegraute "bald verfuegbar"-Eintraege sind Werbeflaeche im
 * Arbeitsbereich — siehe docs/AUTORESPONDER_UI_ZIELBILD.md §6.2.
 *
 * MOBIL: keine Seitenspalte. Die Startseite ist selbst das Menue
 * (Kacheln), Zurueck fuehrt immer dorthin.
 *
 * Kein MutationObserver (CPU-Freeze), Shell-Watcher per setInterval.
 */
(function () {
  'use strict';

  var IMMERSIVE = 'gl-ar-immersive';
  var HOME = '/autoresponder';
  var CONTACTS = '/autoresponder/kontakte';
  var SEQUENCES = '/autoresponder/sequenzen';
  var FLOWS = '/autoresponder/kampagnen';
  var DOMAIN = '/autoresponder/domain';
  var _shell = false;

  // ── Palette ──────────────────────────────────────────────────────
  // Petrol als Leitfarbe, Bernstein bleibt Warn-/Abmeldefarbe. Beide
  // liegen weit auseinander im Farbkreis und sind auch bei Rotgruen-
  // schwaeche unterscheidbar.
  var C = {
    main: '#0891B2',   // Knoepfe, aktive Zustaende
    lite: '#22D3EE',   // Verlauf hell
    dark: '#0E7490',   // Verlauf dunkel, Text auf Hell
    soft: '#ECFEFF',   // Chip-Hintergrund
    softT: '#155E75',  // Text auf soft
    av: '#CFFAFE',     // Avatarkreis
    ring: '#a5f3fc'    // Rahmen bei Hover
  };

  function esc(s) {
    if (typeof H !== 'undefined' && H.esc) return H.esc(s);
    return String(s == null ? '' : s).replace(/[&<>"]/g, function (c) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c];
    });
  }

  function onAr() {
    return location.pathname === HOME || location.pathname.indexOf(HOME + '/') === 0;
  }

  /**
   * Farbkorrektur fuer die Unterseiten. Nur Farbwerte, keine Geometrie —
   * damit hier nichts kaputtgeht, wenn eine Unterseite ihr Layout aendert.
   */
  function theme() {
    var I = '!important';
    return (
      /* Navigationsschiene */
      '.gl-arn-dot{background:linear-gradient(135deg,' + C.lite + ',' + C.main + ')' + I + '}' +
      '#gl-ar-rail .gl-arn-i.on{background:linear-gradient(135deg,' + C.main + ',' + C.dark + ')' + I +
        ';box-shadow:0 4px 12px rgba(8,145,178,.32)' + I + '}' +
      '#gl-arn-dark[aria-pressed="true"] .gl-arn-sw{background:' + C.main + I + '}' +
      /* Startseite */
      '.gl-arh-kpi.t1::before{background:linear-gradient(180deg,' + C.lite + ',' + C.main + ')' + I + '}' +
      '.gl-arh-kpi.go:hover{border-color:' + C.ring + I +
        ';box-shadow:0 3px 10px rgba(8,145,178,.12)' + I + '}' +
      '.gl-arh-net b{color:' + C.dark + I + '}' +
      '.gl-arh-net b.neg{color:#dc2626' + I + '}' +
      '.gl-arh-tag{background:' + C.soft + I + ';color:' + C.softT + I + '}' +
      '.gl-arh-leg span:first-child i{background:linear-gradient(180deg,' + C.lite + ',' +
        C.main + ')' + I + '}' +
      /* Saeulen im Diagramm: Farbverlauf steckt im SVG, per stop-color erreichbar */
      '#glArGrad stop:first-child{stop-color:' + C.lite + I + '}' +
      '#glArGrad stop:last-child{stop-color:' + C.main + I + '}' +
      '.gl-ar-wrap .gl-ar-bar i{background:linear-gradient(90deg,' + C.lite + ',' + C.main + ')' + I + '}' +
      /* Erste Schritte */
      '.gl-aron{background:linear-gradient(135deg,' + C.main + ',' + C.dark + ')' + I + '}' +
      /* Kontaktliste */
      '.gl-arc-add{background:' + C.main + I + '}' +
      '.gl-arc-chip.on{background:' + C.main + I + ';border-color:' + C.main + I + '}' +
      '.gl-arc-tagbar{background:' + C.soft + I + ';color:' + C.softT + I + '}' +
      '.gl-arc-tagbar button{color:' + C.softT + I + '}' +
      '.gl-arc-av{background:' + C.av + I + ';color:' + C.softT + I + '}' +
      '.gl-arc-more{color:' + C.main + I + '}' +
      /* Detail-Sheet */
      '.gl-ard-tag{background:' + C.soft + I + ';color:' + C.softT + I + '}' +
      '.gl-ard-seg button.on{background:' + C.main + I + ';border-color:' + C.main + I + '}' +
      '.gl-ard-go{background:' + C.main + I + '}' +
      /* Dark Mode: nach den Hellwerten, damit es hier gewinnt */
      'body.gl-ar-dark .gl-arh-tag,body.gl-ar-dark .gl-arc-tagbar{' +
        'background:rgba(34,211,238,.16)' + I + ';color:' + C.ring + I + '}' +
      'body.gl-ar-dark .gl-arc-tagbar button{color:' + C.ring + I + '}'
    );
  }

  function injectStyles() {
    if (document.getElementById('gl-ar-styles')) return;
    var css =
      '.gl-ar-wrap{max-width:900px;margin:0 auto;padding:16px}' +
      '.gl-ar-head{display:flex;align-items:center;gap:10px;margin-bottom:14px}' +
      '.gl-ar-head h1{font-size:19px;font-weight:700;margin:0;color:var(--text,#1e293b)}' +
      '.gl-ar-hero{text-align:center;padding:44px 20px}' +
      '.gl-ar-hero h2{font-size:20px;font-weight:700;margin:12px 0 8px;color:var(--text,#1e293b)}' +
      '.gl-ar-hero p{font-size:14px;line-height:1.6;color:var(--text-muted,#64748b);margin:0 auto 20px;max-width:400px}' +
      '.gl-ar-btn{background:' + C.main + ';color:#fff;border:0;font-weight:700;font-size:14px;padding:12px 22px;border-radius:10px;cursor:pointer;font-family:inherit}' +
      '.gl-ar-btn:disabled{opacity:.55;cursor:default}' +
      '.gl-ar-card{background:var(--card-bg,#fff);border:1px solid var(--border,#e5e7eb);border-radius:12px;padding:14px}' +
      '.gl-ar-empty{padding:40px 18px;text-align:center;color:var(--text-muted,#94a3b8);font-size:14px;line-height:1.6}' +
      '.gl-ar-note{font-size:12px;line-height:1.6;color:var(--text-muted,#94a3b8)}' +
      '.gl-ar-quota-top{display:flex;justify-content:space-between;font-size:12.5px;color:var(--text-muted,#64748b);margin-bottom:7px}' +
      '.gl-ar-quota-top b{color:var(--text,#1e293b);font-size:13px}' +
      '.gl-ar-bar{height:6px;border-radius:99px;background:#e2e8f0;overflow:hidden}' +
      '.gl-ar-bar i{display:block;height:100%;background:' + C.main + ';border-radius:99px;transition:width .3s}' +
      '.gl-ar-bar.warn i{background:#d97706}.gl-ar-bar.full i{background:#dc2626}' +
      '.gl-ar-tiles{display:grid;grid-template-columns:1fr 1fr;gap:9px;margin-top:14px}' +
      '.gl-ar-tile{display:flex;align-items:center;gap:10px;padding:14px 13px;background:var(--card-bg,#fff);border:1px solid var(--border,#e5e7eb);border-radius:12px;cursor:pointer;text-align:left;font-family:inherit;color:var(--text,#1e293b)}' +
      '.gl-ar-tile:active{background:#f8fafc}' +
      '.gl-ar-tile-ic{font-size:20px;flex-shrink:0}' +
      '.gl-ar-tile-t{font-size:13.5px;font-weight:600}' +
      '.gl-ar-tile-s{font-size:11.5px;color:var(--text-muted,#94a3b8);margin-top:1px}' +
      'body.' + IMMERSIVE + ' .sidebar,body.' + IMMERSIVE + ' .topbar{display:none !important}' +
      'body.' + IMMERSIVE + ' .main-content{margin-left:0 !important}' +
      'body.' + IMMERSIVE + ' #page-content{padding:60px 0 80px !important;max-width:none !important}' +
      '#gl-ar-back{position:fixed;top:14px;left:14px;z-index:10000;background:#fff;color:#0f172a;padding:8px 14px;border-radius:8px;border:1px solid #e2e8f0;font-size:13px;font-weight:600;box-shadow:0 2px 6px rgba(0,0,0,.06);cursor:pointer;font-family:inherit}' +
      '@media(max-width:480px){.gl-ar-wrap{padding:12px}.gl-ar-tiles{grid-template-columns:1fr}}' +
      theme();
    var s = document.createElement('style');
    s.id = 'gl-ar-styles';
    s.textContent = css;
    document.head.appendChild(s);
  }

  // ── Shell ────────────────────────────────────────────────────────
  function backBtn() {
    var b = document.getElementById('gl-ar-back');
    if (!b) {
      b = document.createElement('button');
      b.id = 'gl-ar-back';
      b.type = 'button';
      document.body.appendChild(b);
    }
    // Aus einem Unterbereich zurueck zur Startseite, von dort aus der App.
    var deep = location.pathname !== HOME;
    b.innerHTML = deep ? '\u2190 \u00dcbersicht' : '\u2190 Zur\u00fcck';
    b.onclick = function () {
      var t = deep ? HOME : '/dashboard';
      if (typeof Router !== 'undefined' && Router.navigate) Router.navigate(t);
      else location.href = t;
    };
  }

  function manageShell() {
    if (onAr()) {
      if (!_shell) {
        document.body.classList.add(IMMERSIVE);
        if (typeof Layout !== 'undefined' && Layout.hideShell) Layout.hideShell();
        _shell = true;
      }
      backBtn();
    } else if (_shell || document.body.classList.contains(IMMERSIVE)) {
      document.body.classList.remove(IMMERSIVE);
      if (typeof Layout !== 'undefined' && Layout.showShell) Layout.showShell();
      _shell = false;
      var b = document.getElementById('gl-ar-back');
      if (b) b.remove();
    }
  }

  // ── Bausteine, die beide Unterseiten nutzen ──────────────────────
  function quota(u) {
    if (!u) return '';
    var pct = u.limit > 0 ? Math.min(100, Math.round(u.used / u.limit * 100)) : 0;
    var cls = pct >= 100 ? ' full' : (pct >= 80 ? ' warn' : '');
    return '<div class="gl-ar-card" style="margin-bottom:12px">' +
      '<div class="gl-ar-quota-top"><span><b>' + u.used + '</b> von ' + u.limit +
      ' Kontakten</span><span>' + pct + '%</span></div>' +
      '<div class="gl-ar-bar' + cls + '"><i style="width:' + pct + '%"></i></div></div>';
  }

  function nav(path) {
    if (typeof Router !== 'undefined' && Router.navigate) Router.navigate(path);
    else location.href = path;
  }

  function tiles() {
    // Nur Bereiche, die es gibt. Waechst mit den Ausbaustufen.
    var items = [
      ['\uD83D\uDC65', 'Kontakte', 'Liste, Suche, Tags', CONTACTS],
      ['\u26A1', 'Sequenzen', 'Automatisch anschreiben', SEQUENCES],
      ['\uD83E\uDDE9', 'Kampagnen', 'Abl\u00e4ufe mit Verzweigung', FLOWS],
      ['\uD83C\uDF10', 'Absenderdomain', 'Damit Mails ankommen', DOMAIN]
    ];
    return '<div class="gl-ar-tiles">' + items.map(function (i) {
      return '<button class="gl-ar-tile" data-go="' + i[3] + '">' +
        '<span class="gl-ar-tile-ic">' + i[0] + '</span><span>' +
        '<span class="gl-ar-tile-t">' + esc(i[1]) + '</span>' +
        '<span class="gl-ar-tile-s" style="display:block">' + esc(i[2]) + '</span>' +
        '</span></button>';
    }).join('') + '</div>';
  }

  function head(title) {
    return '<div class="gl-ar-head"><h1>' + esc(title) + '</h1></div>';
  }

  // ── Aktivierung ──────────────────────────────────────────────────
  function hero(st) {
    var c = (st && st.free_contacts) || 500;
    return '<div class="gl-ar-hero"><div style="font-size:44px">\u2709\uFE0F</div>' +
      '<h2>Dein Autoresponder</h2>' +
      '<p>Sammle Kontakte, ordne sie mit Tags und schreibe sie automatisch an. ' +
      'Bis ' + c + ' Kontakte kostenlos.</p>' +
      '<button class="gl-ar-btn" id="gl-ar-go">Jetzt aktivieren</button></div>';
  }

  function bindActivate(rerender) {
    var go = document.getElementById('gl-ar-go');
    if (!go) return;
    go.onclick = async function () {
      go.disabled = true;
      go.textContent = 'Wird eingerichtet\u2026';
      var r = null;
      try { r = await API.post('/member/autoresponder/activate', {}); } catch (e) { r = null; }
      if (r) {
        if (typeof Toast !== 'undefined') Toast.success('Autoresponder aktiviert');
        rerender();
      } else {
        go.disabled = false;
        go.textContent = 'Jetzt aktivieren';
        if (typeof Toast !== 'undefined') Toast.error('Aktivierung fehlgeschlagen');
      }
    };
  }

  /**
   * Gemeinsamer Einstieg beider Seiten: Status holen, bei fehlendem Zugang
   * den Startbildschirm zeigen. true = es darf weitergebaut werden.
   */
  async function guard(rerender) {
    var st = null;
    try { st = await API.get('/member/autoresponder/status'); } catch (e) { st = null; }
    var root = document.getElementById('gl-ar-root');
    if (!root) return false;

    if (!st) {
      root.innerHTML = '<div class="gl-ar-empty">Bereich gerade nicht erreichbar.</div>';
      return false;
    }
    if (!st.active) {
      root.innerHTML = hero(st);
      bindActivate(rerender);
      return false;
    }
    return true;
  }

  function frame(el) {
    el.innerHTML = '<div class="gl-ar-wrap" id="gl-ar-root">' +
      '<div class="skeleton" style="height:180px;border-radius:14px"></div></div>';
  }

  // ── Seiten ───────────────────────────────────────────────────────
  async function PageHome(_, el) {
    if (typeof Layout !== 'undefined' && Layout.setTitle) Layout.setTitle('Autoresponder');
    injectStyles();
    manageShell();
    frame(el);
    var ok = await guard(function () { PageHome(_, el); });
    if (!ok) return;
    if (window.GLAutoresponderHome) {
      window.GLAutoresponderHome.render(document.getElementById('gl-ar-root'));
    }
  }

  async function PageContacts(_, el) {
    if (typeof Layout !== 'undefined' && Layout.setTitle) Layout.setTitle('Kontakte');
    injectStyles();
    manageShell();
    frame(el);
    var ok = await guard(function () { PageContacts(_, el); });
    if (!ok) return;
    if (window.GLAutoresponderContacts) {
      window.GLAutoresponderContacts.render(document.getElementById('gl-ar-root'));
    }
  }

  async function PageSequences(_, el) {
    if (typeof Layout !== 'undefined' && Layout.setTitle) Layout.setTitle('Sequenzen');
    injectStyles();
    manageShell();
    frame(el);
    var ok = await guard(function () { PageSequences(_, el); });
    if (!ok) return;
    if (window.GLAutoresponderSequences) {
      window.GLAutoresponderSequences.render(document.getElementById('gl-ar-root'));
    } else {
      document.getElementById('gl-ar-root').innerHTML =
        '<div class="gl-ar-empty">Bereich wird gerade geladen. Bitte neu laden.</div>';
    }
  }

  async function PageFlows(_, el) {
    if (typeof Layout !== 'undefined' && Layout.setTitle) Layout.setTitle('Kampagnen');
    injectStyles();
    manageShell();
    frame(el);
    var ok = await guard(function () { PageFlows(_, el); });
    if (!ok) return;
    if (window.GLArFlows) {
      window.GLArFlows.render(document.getElementById('gl-ar-root'));
    } else {
      document.getElementById('gl-ar-root').innerHTML =
        '<div class="gl-ar-empty">Bereich wird gerade geladen. Bitte neu laden.</div>';
    }
  }

  async function PageDomain(_, el) {
    if (typeof Layout !== 'undefined' && Layout.setTitle) Layout.setTitle('Absenderdomain');
    injectStyles();
    manageShell();
    frame(el);
    var ok = await guard(function () { PageDomain(_, el); });
    if (!ok) return;
    if (window.GLArDomain) {
      window.GLArDomain.render(document.getElementById('gl-ar-root'));
    } else {
      document.getElementById('gl-ar-root').innerHTML =
        '<div class="gl-ar-empty">Bereich wird gerade geladen. Bitte neu laden.</div>';
    }
  }

  // Von den Unterseiten genutzt.
  window.GLAutoresponder = {
    HOME: HOME,
    CONTACTS: CONTACTS,
    SEQUENCES: SEQUENCES,
    FLOWS: FLOWS,
    DOMAIN: DOMAIN,
    COLORS: C,
    esc: esc,
    quota: quota,
    tiles: tiles,
    head: head,
    nav: nav
  };

  if (typeof Router !== 'undefined' && Router.add) {
    // Statische Unterrouten VOR der Startseite registrieren.
    Router.add(CONTACTS, PageContacts, { auth: true });
    Router.add(SEQUENCES, PageSequences, { auth: true });
    Router.add(FLOWS, PageFlows, { auth: true });
    Router.add(DOMAIN, PageDomain, { auth: true });
    Router.add(HOME, PageHome, { auth: true });
  }

  setInterval(manageShell, 400);
  window.addEventListener('popstate', manageShell);
})();
