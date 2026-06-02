/**
 * member-wp-plugins.js v1.2 (02.06.2026)
 *
 * v1.2: + Bonus-Kurs. Wenn die Lizenz einen verknuepften (published) Kurs hat,
 *        zeigt die Karte einen Hinweis "Bonus-Kurs inklusive" + Button zum Kurs.
 *        So sieht der Kaeufer direkt, dass ein Kurs dabei ist (course_url/title
 *        kommen aus GET /my/wp-plugins).
 * v1.1: Off-Label je Status; Sidebar-Link nur eingeloggte Member; API-Fehler
 *        vs. "keine Plugins" unterschieden.
 *
 * Member-Seite "Meine Plugins" (/my-plugins): zeigt dem eingeloggten Kaeufer
 * seine WP-Plugin-Lizenzen mit Lizenz-Key + Direkt-Download (.zip).
 * Backend: GET /api/v1/my/wp-plugins
 */
(function () {
  'use strict';

  var esc = function (s) {
    if (typeof H !== 'undefined' && H.esc) return H.esc(s);
    return String(s == null ? '' : s).replace(/[&<>"]/g, function (c) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c];
    });
  };
  var toastOk = function (m) { if (typeof Toast !== 'undefined') Toast.success(m); };

  function injectStyles() {
    if (document.getElementById('mwp-styles')) return;
    var css =
      '.mwp-wrap{max-width:720px;margin:0 auto;padding:16px}' +
      '.mwp-card{display:flex;gap:14px;padding:16px;background:var(--card-bg,#fff);border:1px solid var(--border,#e5e7eb);border-radius:14px;margin-bottom:12px}' +
      '.mwp-thumb{width:54px;height:72px;flex-shrink:0;border-radius:10px;object-fit:contain;background:#f1f5f9;padding:3px}' +
      '.mwp-thumb-ph{width:54px;height:72px;flex-shrink:0;border-radius:10px;background:linear-gradient(135deg,#dbeafe,#e0e7ff);display:flex;align-items:center;justify-content:center;font-size:26px}' +
      '.mwp-body{flex:1;min-width:0}' +
      '.mwp-name{font-weight:700;font-size:15px;color:var(--text,#1e293b);margin-bottom:4px}' +
      '.mwp-meta{font-size:12px;color:var(--text-muted,#64748b);margin-bottom:10px;display:flex;gap:8px;flex-wrap:wrap;align-items:center}' +
      '.mwp-badge{font-size:10.5px;font-weight:700;padding:2px 8px;border-radius:999px}' +
      '.mwp-b-active{background:#dcfce7;color:#15803d}.mwp-b-expired{background:#fef3c7;color:#92400e}.mwp-b-susp{background:#fee2e2;color:#b91c1c}' +
      '.mwp-key{display:flex;gap:6px;align-items:center;margin-bottom:10px}' +
      '.mwp-key code{flex:1;font-family:monospace;font-size:13px;background:#f8fafc;border:1px solid #e2e8f0;border-radius:7px;padding:8px 10px;color:#1e293b;overflow-x:auto;white-space:nowrap}' +
      '.mwp-course{display:flex;align-items:center;gap:10px;background:#faf5ff;border:1px solid #e9d5ff;border-radius:10px;padding:10px 12px;margin-bottom:10px}' +
      '.mwp-course-ico{font-size:20px;flex-shrink:0}' +
      '.mwp-course-txt{flex:1;min-width:0}' +
      '.mwp-course-lbl{font-size:11px;font-weight:700;color:#7c3aed;text-transform:uppercase;letter-spacing:.3px}' +
      '.mwp-course-name{font-size:13px;color:#581c87;font-weight:600;line-height:1.3;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}' +
      '.mwp-course-btn{flex-shrink:0;background:#7c3aed;color:#fff;text-decoration:none;font-weight:700;font-size:12.5px;padding:8px 14px;border-radius:8px;white-space:nowrap}' +
      '.mwp-actions{display:flex;gap:8px;flex-wrap:wrap}' +
      '.mwp-dl{display:inline-flex;align-items:center;gap:6px;background:#1E40AF;color:#fff;text-decoration:none;font-weight:700;font-size:13.5px;padding:10px 18px;border-radius:9px}' +
      '.mwp-dl-off{display:inline-flex;align-items:center;gap:6px;background:#e2e8f0;color:#64748b;font-weight:600;font-size:12.5px;padding:10px 14px;border-radius:9px}' +
      '.mwp-link{display:inline-flex;align-items:center;gap:6px;background:transparent;color:#4f46e5;text-decoration:none;font-weight:600;font-size:13px;padding:10px 12px;border:1px solid #c7d2fe;border-radius:9px}' +
      '.mwp-copy{background:#f1f5f9;border:1px solid #e2e8f0;border-radius:7px;padding:8px 12px;cursor:pointer;font-size:13px}' +
      '.mwp-hint{font-size:11.5px;color:var(--text-muted,#94a3b8);margin-top:8px;line-height:1.45}' +
      '.mwp-empty{padding:40px 18px;text-align:center;color:var(--text-muted,#94a3b8);font-size:14px;line-height:1.6}' +
      '@media (max-width:480px){.mwp-card{padding:13px;gap:11px}.mwp-thumb,.mwp-thumb-ph{width:46px;height:61px}.mwp-actions{flex-direction:column;align-items:stretch}.mwp-dl,.mwp-dl-off,.mwp-link{justify-content:center}.mwp-course{flex-wrap:wrap}.mwp-course-btn{width:100%;text-align:center}}';
    var s = document.createElement('style');
    s.id = 'mwp-styles';
    s.textContent = css;
    document.head.appendChild(s);
  }

  function statusBadge(st, active) {
    if (active) return '<span class="mwp-badge mwp-b-active">\u2713 Aktiv</span>';
    if (st === 'expired') return '<span class="mwp-badge mwp-b-expired">Abgelaufen</span>';
    if (st === 'suspended') return '<span class="mwp-badge mwp-b-susp">Gesperrt</span>';
    return '<span class="mwp-badge mwp-b-expired">' + esc(st) + '</span>';
  }

  function card(p) {
    var active = p.status === 'active' && !!p.download_url;
    var thumb = p.cover_url
      ? '<img class="mwp-thumb" src="' + esc(p.cover_url) + '" alt="">'
      : '<div class="mwp-thumb-ph">\uD83D\uDD0C</div>';
    var ver = p.version ? '<span>v' + esc(p.version) + '</span>' : '';

    // Off-Label je Status korrekt (kein "bald verfuegbar" bei abgelaufen/gesperrt)
    var dlBtn;
    if (p.download_url) {
      dlBtn = '<a class="mwp-dl" href="' + esc(p.download_url) + '">\u2B07 Plugin herunterladen (.zip)</a>';
    } else if (p.status === 'active') {
      dlBtn = '<span class="mwp-dl-off">Download bald verf\u00fcgbar</span>';
    } else {
      dlBtn = '<span class="mwp-dl-off">Download nicht verf\u00fcgbar</span>';
    }

    var supBtn = p.support_url
      ? '<a class="mwp-link" href="' + esc(p.support_url) + '">\uD83D\uDCAC Fragen &amp; Hilfe</a>'
      : '';

    // v1.2: Bonus-Kurs-Block (nur wenn course_url geliefert wird)
    var courseBlock = '';
    if (p.course_url) {
      courseBlock =
        '<div class="mwp-course">' +
          '<div class="mwp-course-ico">\uD83C\uDF93</div>' +
          '<div class="mwp-course-txt">' +
            '<div class="mwp-course-lbl">Bonus-Kurs inklusive</div>' +
            '<div class="mwp-course-name">' + esc(p.course_title || 'Schulungskurs') + '</div>' +
          '</div>' +
          '<a class="mwp-course-btn" href="' + esc(p.course_url) + '">Ansehen \u2192</a>' +
        '</div>';
    }

    return '<div class="mwp-card">' +
      thumb +
      '<div class="mwp-body">' +
        '<div class="mwp-name">' + esc(p.name) + '</div>' +
        '<div class="mwp-meta">' + statusBadge(p.status, active) + ver +
          (p.plan ? '<span>' + esc(p.plan) + '</span>' : '') + '</div>' +
        courseBlock +
        '<div class="mwp-key"><code>' + esc(p.license_key) + '</code>' +
          '<button class="mwp-copy" data-key="' + esc(p.license_key) + '">\uD83D\uDCCB</button></div>' +
        '<div class="mwp-actions">' + dlBtn + supBtn + '</div>' +
        '<div class="mwp-hint">WordPress \u2192 Plugins \u2192 Neu hinzuf\u00fcgen \u2192 Plugin hochladen \u2192 .zip w\u00e4hlen. Danach Lizenz-Key in den Plugin-Einstellungen eintragen.</div>' +
      '</div></div>';
  }

  async function PageMyWpPlugins(_, el) {
    if (typeof Layout !== 'undefined' && Layout.setTitle) Layout.setTitle('Meine Plugins');
    injectStyles();
    el.innerHTML = '<div class="mwp-wrap"><h1 class="page-title">\uD83D\uDD0C Meine Plugins</h1>' +
      '<div id="mwp-list"><div class="skeleton" style="height:120px;border-radius:14px"></div></div></div>';

    var list = document.getElementById('mwp-list');
    var r, failed = false;
    try { r = await API.get('/my/wp-plugins'); } catch (e) { failed = true; r = null; }
    var plugins = (r && r.plugins) ? r.plugins : [];

    if (failed) {
      list.innerHTML = '<div class="mwp-empty">Konnte deine Plugins gerade nicht laden.<br>' +
        'Bitte sp\u00e4ter erneut versuchen \u2014 den Download bekommst du auch per E-Mail.</div>';
      return;
    }
    if (!plugins.length) {
      list.innerHTML = '<div class="mwp-empty">Du hast noch keine Plugins.<br>' +
        'Nach einem Kauf erscheinen sie hier \u2014 und du bekommst den Download zus\u00e4tzlich per E-Mail.</div>';
      return;
    }
    list.innerHTML = plugins.map(card).join('');

    list.querySelectorAll('.mwp-copy').forEach(function (b) {
      b.onclick = function () {
        var k = b.getAttribute('data-key') || '';
        navigator.clipboard.writeText(k).then(function () { toastOk('Lizenz-Key kopiert'); })
          .catch(function () { toastOk('Lizenz-Key kopiert'); });
      };
    });
  }

  // ── Route registrieren ──────────────────────────────────────────
  if (typeof Router !== 'undefined' && Router.add) {
    Router.add('/my-plugins', PageMyWpPlugins, { auth: true });
    console.log('[member-wp-plugins v1.2] route registered');
  }

  // ── Sidebar-Link injizieren (nur eingeloggte Member) ────────────
  var PLUG_SVG = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="width:18px;height:18px"><path d="M12 22c5.523 0 10-4.477 10-10S17.523 2 12 2 2 6.477 2 12s4.477 10 10 10z"/><path d="M8 12h8M12 8v8"/></svg>';
  var iv = setInterval(function () {
    // nur fuer eingeloggte Member (nicht Gast, nicht Admin/SuperAdmin)
    if (typeof State === 'undefined' || !State.user) return;
    var role = State.user.role || '';
    if (role === 'admin' || role === 'superadmin') return;

    var nav = document.querySelector('.sidebar-nav');
    if (!nav) return;
    if (document.getElementById('member-link-my-plugins')) return;

    var link = document.createElement('a');
    link.id = 'member-link-my-plugins';
    link.href = '/my-plugins';
    link.setAttribute('data-link', '');
    link.innerHTML = '<span class="icon">' + PLUG_SVG + '</span> Meine Plugins';

    var profile = nav.querySelector('a[data-link][href="/profile"]')
      || nav.querySelector('a[data-link][href="/spaces"]');
    if (profile && profile.parentNode) profile.parentNode.insertBefore(link, profile);
    else nav.appendChild(link);
  }, 700);
  window.addEventListener('beforeunload', function () { clearInterval(iv); });
})();
