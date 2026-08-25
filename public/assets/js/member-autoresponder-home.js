/**
 * member-autoresponder-home.js v2.2 (25.08.2026)
 *
 * v2.2: Kennzahlen sind Einstiege, keine Anzeigen. Ein Klick auf
 *       "Best\u00e4tigt", "Neu (7 Tage)" oder "Abgemeldet" oeffnet die
 *       Kontaktliste bereits gefiltert. Dazu die Erste-Schritte-Liste
 *       (member-autoresponder-onboarding.js) ganz oben, solange nicht alles
 *       eingerichtet ist. "In Sequenzen" bleibt bewusst ohne Klick — dafuer
 *       gibt es noch keinen Filter, und ein Klick ins Leere ist schlimmer
 *       als keiner.
 * v2.1: Diagramm wird immer gezeichnet, Block "Letzte Kampagnen".
 * v2.0: Echtes Diagramm statt Balkenband — Saeulen fuer Zugaenge, Linie fuer
 *       Abmeldungen, gemeinsame Skala. Getrennte Skalen waeren huebscher und
 *       irrefuehrend: nur im selben Massstab ist ablesbar, ob die Liste netto
 *       waechst.
 * v1.0: Kontingent, Kennzahlen, Balkenband, Tags, Bereichsnavigation.
 *
 * Backend: GET /api/v1/member/autoresponder/overview
 *
 * KEINE PLATZHALTERZAHLEN: Versand-Kennzahlen werden erst gezeigt, wenn
 * tatsaechlich versendet wurde.
 */
(function () {
  'use strict';

  function G() { return window.GLAutoresponder || {}; }
  function esc(s) {
    var g = G();
    if (g.esc) return g.esc(s);
    return String(s == null ? '' : s).replace(/[&<>"]/g, function (c) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c];
    });
  }
  function fmtD(d) {
    return String(d || '').slice(8) + '.' + String(d || '').slice(5, 7) + '.';
  }

  function styles() {
    if (document.getElementById('gl-arh-styles')) return;
    var css =
      '.gl-arh-kpis{display:grid;grid-template-columns:1fr 1fr 1fr;gap:8px;margin-bottom:8px}' +
      '.gl-arh-kpi{position:relative;overflow:hidden;background:var(--card-bg,#fff);' +
        'border:1px solid var(--border,#e5e7eb);border-radius:12px;padding:12px 11px 12px 14px;' +
        'text-align:left;font-family:inherit;width:100%;display:block}' +
      '.gl-arh-kpi::before{content:"";position:absolute;left:0;top:0;bottom:0;width:3px;' +
        'background:#cbd5e1}' +
      '.gl-arh-kpi.t1::before{background:linear-gradient(180deg,#4F46E5,#7C3AED)}' +
      '.gl-arh-kpi.t2::before{background:#10B981}' +
      '.gl-arh-kpi.t3::before{background:#F59E0B}' +
      '.gl-arh-kpi.go{cursor:pointer}' +
      '.gl-arh-kpi.go:hover{border-color:#c7d2fe;box-shadow:0 3px 10px rgba(79,70,229,.1)}' +
      '.gl-arh-kpi b{display:block;font-size:21px;font-weight:700;color:var(--text,#0f172a);' +
        'line-height:1.15;letter-spacing:-.4px}' +
      '.gl-arh-kpi small{display:block;font-size:11px;color:var(--text-muted,#94a3b8);' +
        'margin-top:3px;line-height:1.3}' +
      '.gl-arh-kpi.warn{border-color:#fca5a5;background:rgba(220,38,38,.04)}' +
      '.gl-arh-kpi.warn b{color:#b91c1c}' +
      '.gl-arh-sec{font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:.5px;' +
        'color:var(--text-muted,#94a3b8);margin:20px 0 8px}' +
      '.gl-arh-ch{width:100%;height:auto;display:block;overflow:visible}' +
      '.gl-arh-ch-grid{stroke:#e2e8f0;stroke-width:1}' +
      '.gl-arh-ch-y,.gl-arh-ch-e{font-size:11px;fill:currentColor;opacity:.55;' +
        'font-family:inherit}' +
      '.gl-arh-ch-e{font-size:13px;opacity:.45}' +
      '.gl-arh-leg{display:flex;gap:14px;flex-wrap:wrap;margin-bottom:10px;font-size:11.5px;' +
        'color:var(--text-muted,#64748b);font-weight:600}' +
      '.gl-arh-leg span{display:inline-flex;align-items:center;gap:6px}' +
      '.gl-arh-leg i{width:9px;height:9px;border-radius:3px;display:inline-block}' +
      '.gl-arh-xax{display:flex;justify-content:space-between;font-size:10.5px;' +
        'color:var(--text-muted,#94a3b8);margin-top:6px}' +
      '.gl-arh-net{margin-top:10px;padding-top:10px;border-top:1px dashed var(--border,#e5e7eb);' +
        'font-size:12px;color:var(--text-muted,#64748b)}' +
      '.gl-arh-net b{color:#4F46E5;font-weight:700}' +
      '.gl-arh-net b.neg{color:#dc2626}' +
      '.gl-arh-tags{display:flex;flex-wrap:wrap;gap:6px}' +
      '.gl-arh-tag{display:inline-flex;align-items:center;gap:6px;padding:6px 11px;font-size:12px;' +
        'border-radius:99px;background:#eef2ff;color:#3730a3;font-weight:600;cursor:pointer;' +
        'border:0;font-family:inherit}' +
      '.gl-arh-tag em{font-style:normal;opacity:.65;font-weight:500}' +
      '.gl-ar-wrap .gl-ar-bar i{background:linear-gradient(90deg,#4F46E5,#8B5CF6)}' +
      '@media(max-width:380px){.gl-arh-kpis{grid-template-columns:1fr 1fr}}';
    var s = document.createElement('style');
    s.id = 'gl-arh-styles';
    s.textContent = css;
    document.head.appendChild(s);
  }

  /**
   * @param f Filter fuer die Kontaktliste, z.B. {status:'confirmed'} oder
   *          {days:7}. Ohne f wird die Karte nicht klickbar.
   */
  function kpi(value, label, tone, f, warn) {
    var go = f ? ' go' : '';
    var tag = f ? 'button' : 'div';
    var attr = f ? ' type="button" data-f=\'' + JSON.stringify(f) + '\'' : '';
    return '<' + tag + ' class="gl-arh-kpi ' + (tone || '') + go + (warn ? ' warn' : '') +
      '"' + attr + '><b>' + value + '</b><small>' + esc(label) + '</small></' + tag + '>';
  }

  /**
   * Saeulen = Zugaenge, Linie = Abmeldungen, gemeinsame Skala.
   * Auch ohne Daten wird das Raster gezeichnet — ein leerer Bereich soll
   * erkennbar leer sein, nicht kaputt.
   */
  function chart(series) {
    if (!series || !series.length) return '';
    var W = 600, TOP = 12, BASE = 150;
    var n = series.length, sw = W / n, i, p, max = 0;

    for (i = 0; i < n; i++) {
      p = series[i];
      if (p.c > max) max = p.c;
      if ((p.u || 0) > max) max = p.u || 0;
    }
    var empty = max <= 0;
    if (empty) max = 1;

    var y = function (v) { return BASE - (v / max) * (BASE - TOP); };
    var bars = '', dots = '', hov = '', pts = [];

    for (i = 0; i < n; i++) {
      p = series[i];
      var cx = i * sw + sw / 2;
      var u = p.u || 0;
      var h = p.c > 0 ? Math.max(3, BASE - y(p.c)) : 0;
      if (h > 0) {
        bars += '<rect x="' + (cx - sw * 0.3).toFixed(1) + '" y="' + (BASE - h).toFixed(1) +
          '" width="' + (sw * 0.6).toFixed(1) + '" height="' + h.toFixed(1) +
          '" rx="2" fill="url(#glArGrad)"/>';
      }
      pts.push(cx.toFixed(1) + ',' + y(u).toFixed(1));
      if (u > 0) {
        dots += '<circle cx="' + cx.toFixed(1) + '" cy="' + y(u).toFixed(1) +
          '" r="3.2" fill="#F59E0B"/>';
      }
      hov += '<rect x="' + (i * sw).toFixed(1) + '" y="0" width="' + sw.toFixed(1) +
        '" height="' + BASE + '" fill="transparent"><title>' + esc(fmtD(p.d)) + ' \u2014 ' +
        p.c + ' neu, ' + u + ' abgemeldet</title></rect>';
    }

    var grid = '';
    [0, 0.5, 1].forEach(function (f) {
      var gy = (TOP + (BASE - TOP) * f).toFixed(1);
      grid += '<line class="gl-arh-ch-grid" x1="0" y1="' + gy + '" x2="' + W + '" y2="' + gy +
        '" stroke-dasharray="' + (f === 1 ? '0' : '3 4') + '"/>';
    });

    return '<div class="gl-arh-leg">' +
        '<span><i style="background:linear-gradient(180deg,#6366F1,#4F46E5)"></i>Neue Kontakte</span>' +
        '<span><i style="background:#F59E0B"></i>Abmeldungen</span></div>' +
      '<svg class="gl-arh-ch" viewBox="0 0 ' + W + ' ' + (BASE + 12) + '" ' +
        'role="img" aria-label="Verlauf der letzten 30 Tage">' +
        '<defs><linearGradient id="glArGrad" x1="0" y1="0" x2="0" y2="1">' +
        '<stop offset="0" stop-color="#6366F1"/><stop offset="1" stop-color="#4F46E5"/>' +
        '</linearGradient></defs>' +
        grid +
        (empty
          ? '<text class="gl-arh-ch-e" x="' + (W / 2) + '" y="85" text-anchor="middle">' +
            'Noch keine Bewegung in diesem Zeitraum</text>'
          : '<text class="gl-arh-ch-y" x="2" y="' + (TOP - 2) + '">' + max + '</text>' +
            bars +
            '<polyline points="' + pts.join(' ') + '" fill="none" stroke="#F59E0B" ' +
            'stroke-width="2" stroke-linejoin="round"/>' + dots + hov) +
      '</svg>' +
      '<div class="gl-arh-xax"><span>' + esc(fmtD(series[0].d)) + '</span>' +
        '<span>' + esc(fmtD(series[Math.floor(n / 2)].d)) + '</span><span>heute</span></div>';
  }

  function net(w) {
    var v = (w.new_30 || 0) - (w.unsub_30 || 0);
    return '<div class="gl-arh-net">Netto 30 Tage: <b class="' + (v < 0 ? 'neg' : '') + '">' +
      (v > 0 ? '+' : '') + v + '</b> Kontakte</div>';
  }

  function health(h) {
    if (!h || h.bounce_rate === null) {
      return '<div class="gl-ar-card"><div class="gl-ar-note">' +
        'Zustellbarkeit wird ausgewertet, sobald du \u00fcber das System versendest. ' +
        'Dann stehen hier \u00d6ffnungen, Klicks, Bounces und Beschwerden.' +
        '</div></div>';
    }
    return '<div class="gl-arh-kpis">' +
      kpi(h.bounce_rate + '%', 'Unzustellbar', 't3', { status: 'bounced' }, h.bounce_rate >= 5) +
      kpi(h.complaint_rate + '%', 'Beschwerden', 't3', { status: 'complained' },
          h.complaint_rate >= 0.1) +
      '</div>' +
      (h.warn ? '<div class="gl-ar-card" style="border-color:#fca5a5;background:rgba(220,38,38,.04)">' +
        '<div class="gl-ar-note" style="color:#b91c1c">Diese Werte sind zu hoch. ' +
        'Ab 5 % unzustellbaren Adressen oder 0,1 % Beschwerden drosseln Anbieter ' +
        'die Zustellung. Bereinige die Liste, bevor du weiter versendest.</div></div>' : '');
  }

  function tags(list) {
    if (!list || !list.length) {
      return '<div class="gl-ar-note">Noch keine Tags vergeben. ' +
        'Tags sind die Grundlage daf\u00fcr, gezielt statt an alle zu senden.</div>';
    }
    return '<div class="gl-arh-tags">' + list.map(function (t) {
      return '<button class="gl-arh-tag" data-tag="' + esc(t.key) + '">' +
        esc(t.label) + ' <em>' + t.count + '</em></button>';
    }).join('') + '</div>';
  }

  function ext(name, arg) {
    var m = window[name];
    return m && m.block ? m.block(arg) : '';
  }

  /** Zur gefilterten Kontaktliste springen. */
  function openContacts(f) {
    var g = G();
    if (window.GLAutoresponderContacts &&
        window.GLAutoresponderContacts.presetFilter) {
      window.GLAutoresponderContacts.presetFilter(f);
    }
    if (g.nav) g.nav(g.CONTACTS);
  }

  async function render(root) {
    if (!root) return;
    styles();
    var g = G();

    var r = null;
    try { r = await API.get('/member/autoresponder/overview'); } catch (e) { r = null; }
    if (!r) {
      root.innerHTML = '<div class="gl-ar-empty">Kennzahlen gerade nicht abrufbar.</div>';
      return;
    }

    var s = r.stats || {};
    var c = s.contacts || {};
    var w = s.growth || {};

    root.innerHTML =
      (g.head ? g.head('\u00dcbersicht') : '') +
      ext('GLAutoresponderOnboarding', r) +
      (g.quota ? g.quota(r.usage) : '') +

      '<div class="gl-arh-kpis">' +
        kpi(c.confirmed || 0, 'Best\u00e4tigt', 't2', { status: 'confirmed' }) +
        kpi(w.new_7 || 0, 'Neu (7 Tage)', 't1', { days: 7 }) +
        kpi(w.new_30 || 0, 'Neu (30 Tage)', 't1', { days: 30 }) +
      '</div>' +
      '<div class="gl-arh-kpis">' +
        kpi(c.pending || 0, 'Offen', 't3', { status: 'pending' }) +
        kpi(w.unsub_30 || 0, 'Abgemeldet (30 T.)', 't3', { status: 'unsubscribed' }) +
        kpi(s.sequences || 0, 'In Sequenzen', 't1') +
      '</div>' +

      '<div class="gl-arh-sec">Verlauf, 30 Tage</div>' +
      '<div class="gl-ar-card">' + chart(r.series) + net(w) + '</div>' +

      '<div class="gl-arh-sec">Zustellbarkeit</div>' +
      health(s.health) +

      '<div class="gl-arh-sec">Gr\u00f6\u00dfte Tags</div>' +
      tags(r.tags) +

      '<div class="gl-arh-sec">Letzte Kampagnen</div>' +
      ext('GLAutoresponderCampaigns', r.campaigns) +

      '<div class="gl-arh-sec">Bereiche</div>' +
      (g.tiles ? g.tiles() : '') +

      (r.domain && !r.domain.verified
        ? '<div class="gl-ar-card" style="margin-top:14px">' +
          '<div class="gl-ar-note"><b style="color:var(--text,#1e293b)">Absenderdomain fehlt.</b><br>' +
          'Zum Versenden brauchst du eine eigene Domain mit DKIM. Sie sorgt daf\u00fcr, ' +
          'dass deine Mails ankommen und unter deinem Namen zugestellt werden.</div></div>'
        : '');

    root.addEventListener('click', function (e) {
      var cl = e.target.closest ? e.target.closest.bind(e.target) : null;
      if (!cl) return;

      var k = cl('.gl-arh-kpi.go');
      if (k) {
        var f = null;
        try { f = JSON.parse(k.getAttribute('data-f') || 'null'); } catch (err) { f = null; }
        if (f) openContacts(f);
        return;
      }
      var t = cl('.gl-arh-tag');
      if (t) { openContacts({ tag: t.getAttribute('data-tag') || '' }); return; }

      var o = cl('.gl-aron-s[data-go]');
      if (o && g.nav) { g.nav(o.getAttribute('data-go')); return; }

      var tile = cl('.gl-ar-tile');
      if (tile && g.nav) g.nav(tile.getAttribute('data-go') || g.HOME);
    });
  }

  window.GLAutoresponderHome = { render: render };
})();
