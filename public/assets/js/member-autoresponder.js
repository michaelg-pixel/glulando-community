/**
 * member-autoresponder.js v1.0 (25.08.2026)
 *
 * Kundenoberflaeche des Autoresponders im Mitgliederbereich (/autoresponder).
 * Backend: /api/v1/member/autoresponder/*
 *
 * Zwei Zustaende: nicht aktiviert -> Startbildschirm mit einem Button.
 * Aktiviert -> Kontingentbalken, Filter, Kontaktliste.
 *
 * Das Detail-Sheet und die Tag-Verwaltung liegen in
 * member-autoresponder-detail.js, damit beide Dateien klein bleiben.
 *
 * Mobil zuerst: Karten statt Tabelle, Filter als Chip-Leiste, kein
 * horizontales Scrollen. Kein MutationObserver (CPU-Freeze), Shell-Watcher
 * per setInterval wie in member-wp-plugins.js.
 */
(function () {
  'use strict';

  var IMMERSIVE = 'gl-ar-immersive';
  var PATH = '/autoresponder';
  var _shell = false;

  var esc = function (s) {
    if (typeof H !== 'undefined' && H.esc) return H.esc(s);
    return String(s == null ? '' : s).replace(/[&<>"]/g, function (c) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c];
    });
  };

  var STATUS_LABEL = {
    pending: 'Offen', confirmed: 'Best\u00e4tigt', unsubscribed: 'Abgemeldet',
    bounced: 'Unzustellbar', complained: 'Beschwerde'
  };

  // State bewusst im Modul, nicht im Browser-Speicher.
  var S = { q: '', status: '', tag: '', offset: 0, total: 0, acc: null };

  function injectStyles() {
    if (document.getElementById('gl-ar-styles')) return;
    var css =
      '.gl-ar-wrap{max-width:720px;margin:0 auto;padding:16px}' +
      '.gl-ar-hero{text-align:center;padding:44px 20px}' +
      '.gl-ar-hero h2{font-size:20px;font-weight:700;margin:12px 0 8px;color:var(--text,#1e293b)}' +
      '.gl-ar-hero p{font-size:14px;line-height:1.6;color:var(--text-muted,#64748b);margin:0 auto 20px;max-width:400px}' +
      '.gl-ar-btn{background:#1E40AF;color:#fff;border:0;font-weight:700;font-size:14px;padding:12px 22px;border-radius:10px;cursor:pointer;font-family:inherit}' +
      '.gl-ar-btn:disabled{opacity:.55;cursor:default}' +
      '.gl-ar-quota{background:var(--card-bg,#fff);border:1px solid var(--border,#e5e7eb);border-radius:12px;padding:12px 14px;margin-bottom:12px}' +
      '.gl-ar-quota-top{display:flex;justify-content:space-between;font-size:12.5px;color:var(--text-muted,#64748b);margin-bottom:7px}' +
      '.gl-ar-quota-top b{color:var(--text,#1e293b);font-size:13px}' +
      '.gl-ar-bar{height:6px;border-radius:99px;background:#e2e8f0;overflow:hidden}' +
      '.gl-ar-bar i{display:block;height:100%;background:#1E40AF;border-radius:99px;transition:width .3s}' +
      '.gl-ar-bar.warn i{background:#d97706}.gl-ar-bar.full i{background:#dc2626}' +
      '.gl-ar-tools{display:flex;gap:7px;margin-bottom:10px}' +
      '.gl-ar-search{flex:1;min-width:0;padding:10px 12px;font-size:14px;border:1px solid var(--border,#e2e8f0);border-radius:9px;background:var(--card-bg,#fff);color:var(--text,#1e293b);font-family:inherit}' +
      '.gl-ar-add{flex-shrink:0;background:#1E40AF;color:#fff;border:0;border-radius:9px;padding:0 15px;font-size:19px;cursor:pointer;font-family:inherit}' +
      '.gl-ar-chips{display:flex;gap:6px;overflow-x:auto;padding-bottom:9px;margin-bottom:4px;-webkit-overflow-scrolling:touch;scrollbar-width:none}' +
      '.gl-ar-chips::-webkit-scrollbar{display:none}' +
      '.gl-ar-chip{flex-shrink:0;padding:6px 13px;font-size:12.5px;border-radius:99px;border:1px solid var(--border,#e2e8f0);background:var(--card-bg,#fff);color:var(--text-muted,#64748b);cursor:pointer;white-space:nowrap;font-family:inherit}' +
      '.gl-ar-chip.on{background:#1E40AF;color:#fff;border-color:#1E40AF;font-weight:600}' +
      '.gl-ar-row{display:flex;align-items:center;gap:11px;padding:12px 13px;background:var(--card-bg,#fff);border:1px solid var(--border,#e5e7eb);border-radius:11px;margin-bottom:7px;cursor:pointer}' +
      '.gl-ar-row:active{background:#f8fafc}' +
      '.gl-ar-av{width:36px;height:36px;flex-shrink:0;border-radius:50%;background:#e0e7ff;color:#3730a3;display:flex;align-items:center;justify-content:center;font-weight:700;font-size:14px;text-transform:uppercase}' +
      '.gl-ar-info{flex:1;min-width:0}' +
      '.gl-ar-mail{font-size:13.5px;font-weight:600;color:var(--text,#1e293b);overflow:hidden;text-overflow:ellipsis;white-space:nowrap}' +
      '.gl-ar-sub{font-size:11.5px;color:var(--text-muted,#94a3b8);margin-top:2px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}' +
      '.gl-ar-dot{width:9px;height:9px;border-radius:50%;flex-shrink:0}' +
      '.gl-ar-d-confirmed{background:#16a34a}.gl-ar-d-pending{background:#d97706}' +
      '.gl-ar-d-unsubscribed{background:#94a3b8}.gl-ar-d-bounced{background:#dc2626}.gl-ar-d-complained{background:#dc2626}' +
      '.gl-ar-more{width:100%;padding:11px;margin-top:4px;font-size:13px;border:1px solid var(--border,#e2e8f0);border-radius:9px;background:var(--card-bg,#fff);color:#1E40AF;font-weight:600;cursor:pointer;font-family:inherit}' +
      '.gl-ar-empty{padding:40px 18px;text-align:center;color:var(--text-muted,#94a3b8);font-size:14px;line-height:1.6}' +
      'body.' + IMMERSIVE + ' .sidebar,body.' + IMMERSIVE + ' .topbar{display:none !important}' +
      'body.' + IMMERSIVE + ' .main-content{margin-left:0 !important}' +
      'body.' + IMMERSIVE + ' #page-content{padding:60px 0 80px !important;max-width:none !important}' +
      '#gl-ar-back{position:fixed;top:14px;left:14px;z-index:10000;background:#fff;color:#0f172a;padding:8px 14px;border-radius:8px;border:1px solid #e2e8f0;font-size:13px;font-weight:600;box-shadow:0 2px 6px rgba(0,0,0,.06);cursor:pointer;font-family:inherit}' +
      '@media(max-width:480px){.gl-ar-wrap{padding:12px}.gl-ar-row{padding:11px}}';
    var s = document.createElement('style');
    s.id = 'gl-ar-styles';
    s.textContent = css;
    document.head.appendChild(s);
  }

  // ── Shell ────────────────────────────────────────────────────────
  function backBtn() {
    if (document.getElementById('gl-ar-back')) return;
    var b = document.createElement('button');
    b.id = 'gl-ar-back';
    b.type = 'button';
    b.innerHTML = '\u2190 Zur\u00fcck';
    b.addEventListener('click', function () {
      if (typeof Router !== 'undefined' && Router.navigate) Router.navigate('/dashboard');
      else location.href = '/dashboard';
    });
    document.body.appendChild(b);
  }
  function manageShell() {
    if (location.pathname === PATH) {
      if (_shell) return;
      document.body.classList.add(IMMERSIVE);
      if (typeof Layout !== 'undefined' && Layout.hideShell) Layout.hideShell();
      _shell = true;
      backBtn();
    } else if (_shell || document.body.classList.contains(IMMERSIVE)) {
      document.body.classList.remove(IMMERSIVE);
      if (typeof Layout !== 'undefined' && Layout.showShell) Layout.showShell();
      _shell = false;
      var b = document.getElementById('gl-ar-back');
      if (b) b.remove();
    }
  }

  // ── Render ───────────────────────────────────────────────────────
  function hero() {
    var c = (S.acc && S.acc.free_contacts) || 500;
    return '<div class="gl-ar-hero"><div style="font-size:44px">\u2709\uFE0F</div>' +
      '<h2>Dein Autoresponder</h2>' +
      '<p>Sammle Kontakte, ordne sie mit Tags und schreibe sie automatisch an. ' +
      'Bis ' + c + ' Kontakte kostenlos.</p>' +
      '<button class="gl-ar-btn" id="gl-ar-go">Jetzt aktivieren</button></div>';
  }

  function quota(u) {
    var pct = u.limit > 0 ? Math.min(100, Math.round(u.used / u.limit * 100)) : 0;
    var cls = pct >= 100 ? ' full' : (pct >= 80 ? ' warn' : '');
    return '<div class="gl-ar-quota"><div class="gl-ar-quota-top">' +
      '<span><b>' + u.used + '</b> von ' + u.limit + ' Kontakten</span>' +
      '<span>' + pct + '%</span></div>' +
      '<div class="gl-ar-bar' + cls + '"><i style="width:' + pct + '%"></i></div></div>';
  }

  function row(c) {
    var initial = esc((c.email || '?').charAt(0));
    var name = c.name ? esc(c.name) : '';
    var sub = (name ? name + ' \u00b7 ' : '') + (STATUS_LABEL[c.status] || esc(c.status));
    return '<div class="gl-ar-row" data-id="' + c.id + '">' +
      '<div class="gl-ar-av">' + initial + '</div>' +
      '<div class="gl-ar-info"><div class="gl-ar-mail">' + esc(c.email) + '</div>' +
      '<div class="gl-ar-sub">' + sub + '</div></div>' +
      '<span class="gl-ar-dot gl-ar-d-' + esc(c.status) + '"></span></div>';
  }

  function chips() {
    var f = [['', 'Alle'], ['confirmed', 'Best\u00e4tigt'], ['pending', 'Offen'],
             ['unsubscribed', 'Abgemeldet'], ['bounced', 'Unzustellbar']];
    return '<div class="gl-ar-chips">' + f.map(function (x) {
      return '<button class="gl-ar-chip' + (S.status === x[0] ? ' on' : '') +
        '" data-st="' + x[0] + '">' + x[1] + '</button>';
    }).join('') + '</div>';
  }

  async function loadList(append) {
    var box = document.getElementById('gl-ar-list');
    if (!box) return;
    if (!append) box.innerHTML = '<div class="skeleton" style="height:70px;border-radius:11px"></div>';

    var qs = '?limit=25&offset=' + S.offset +
      (S.q ? '&q=' + encodeURIComponent(S.q) : '') +
      (S.status ? '&status=' + encodeURIComponent(S.status) : '') +
      (S.tag ? '&tag=' + encodeURIComponent(S.tag) : '');

    var r = null;
    try { r = await API.get('/member/autoresponder/contacts' + qs); } catch (e) { r = null; }
    if (!r) { box.innerHTML = '<div class="gl-ar-empty">Konnte die Kontakte nicht laden.</div>'; return; }

    S.total = r.total || 0;
    var list = r.contacts || [];
    var html = list.map(row).join('');

    if (!append) {
      box.innerHTML = html || '<div class="gl-ar-empty">Noch keine Kontakte.<br>' +
        'Sie entstehen automatisch aus deinen Anmeldeformularen.</div>';
    } else {
      var more = document.getElementById('gl-ar-more');
      if (more) more.remove();
      box.insertAdjacentHTML('beforeend', html);
    }

    if (S.offset + list.length < S.total) {
      box.insertAdjacentHTML('beforeend',
        '<button class="gl-ar-more" id="gl-ar-more">Weitere laden (' +
        (S.total - S.offset - list.length) + ')</button>');
    }
    if (r.usage) {
      var q = document.getElementById('gl-ar-quota');
      if (q) q.innerHTML = quota(r.usage);
    }
  }

  function renderActive(st) {
    return '<div id="gl-ar-quota">' + quota(st.usage) + '</div>' +
      '<div class="gl-ar-tools">' +
      '<input class="gl-ar-search" id="gl-ar-q" placeholder="E-Mail oder Name suchen\u2026">' +
      '<button class="gl-ar-add" id="gl-ar-add" title="Kontakt hinzuf\u00fcgen">+</button></div>' +
      chips() + '<div id="gl-ar-list"></div>';
  }

  // ── Seite ────────────────────────────────────────────────────────
  async function PageAutoresponder(_, el) {
    if (typeof Layout !== 'undefined' && Layout.setTitle) Layout.setTitle('Autoresponder');
    injectStyles();
    manageShell();
    el.innerHTML = '<div class="gl-ar-wrap" id="gl-ar-root">' +
      '<div class="skeleton" style="height:200px;border-radius:14px"></div></div>';

    var st = null;
    try { st = await API.get('/member/autoresponder/status'); } catch (e) { st = null; }
    var root = document.getElementById('gl-ar-root');
    if (!root) return;

    if (!st) {
      root.innerHTML = '<div class="gl-ar-empty">Bereich gerade nicht erreichbar.</div>';
      return;
    }

    S.acc = st;
    S.q = ''; S.status = ''; S.tag = ''; S.offset = 0;

    if (!st.active) {
      root.innerHTML = hero();
      var go = document.getElementById('gl-ar-go');
      if (go) go.onclick = async function () {
        go.disabled = true;
        go.textContent = 'Wird eingerichtet\u2026';
        var r = null;
        try { r = await API.post('/member/autoresponder/activate', {}); } catch (e) { r = null; }
        if (r) {
          if (typeof Toast !== 'undefined') Toast.success('Autoresponder aktiviert');
          PageAutoresponder(_, el);
        } else {
          go.disabled = false;
          go.textContent = 'Jetzt aktivieren';
          if (typeof Toast !== 'undefined') Toast.error('Aktivierung fehlgeschlagen');
        }
      };
      return;
    }

    root.innerHTML = renderActive(st);
    loadList(false);

    var timer = null;
    var q = document.getElementById('gl-ar-q');
    if (q) q.addEventListener('input', function () {
      clearTimeout(timer);
      timer = setTimeout(function () { S.q = q.value.trim(); S.offset = 0; loadList(false); }, 350);
    });

    var add = document.getElementById('gl-ar-add');
    if (add) add.onclick = function () {
      if (window.GLAutoresponderDetail) window.GLAutoresponderDetail.openNew(function () {
        S.offset = 0; loadList(false);
      });
    };

    root.addEventListener('click', function (e) {
      var chip = e.target.closest('.gl-ar-chip');
      if (chip) {
        S.status = chip.getAttribute('data-st') || '';
        S.offset = 0;
        root.querySelectorAll('.gl-ar-chip').forEach(function (c) { c.classList.remove('on'); });
        chip.classList.add('on');
        loadList(false);
        return;
      }
      if (e.target.id === 'gl-ar-more') {
        S.offset += 25;
        loadList(true);
        return;
      }
      var r = e.target.closest('.gl-ar-row');
      if (r && window.GLAutoresponderDetail) {
        window.GLAutoresponderDetail.open(parseInt(r.getAttribute('data-id'), 10), function () {
          S.offset = 0; loadList(false);
        });
      }
    });
  }

  if (typeof Router !== 'undefined' && Router.add) {
    Router.add(PATH, PageAutoresponder, { auth: true });
  }

  setInterval(manageShell, 400);
  window.addEventListener('popstate', manageShell);
})();
