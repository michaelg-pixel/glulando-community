/**
 * member-autoresponder-home.js v1.0 (25.08.2026)
 *
 * Startseite des Autoresponders: Kontingent, Kennzahlen, Verlauf,
 * groesste Tags, Bereichsnavigation.
 * Backend: GET /api/v1/member/autoresponder/overview
 *
 * KEINE PLATZHALTERZAHLEN: Versand-Kennzahlen (Oeffnungen, Klicks) werden
 * erst gezeigt, wenn tatsaechlich versendet wurde. Vorher steht dort ein
 * Hinweis. Eine Kennzahl, die wie eine Messung aussieht, aber keine ist,
 * entwertet auch die echten Zahlen daneben.
 *
 * Der Verlauf ist bewusst ein schlichtes Balkenband statt eines Diagramms:
 * auf dem Telefon ist eine Achsenbeschriftung ohnehin nicht lesbar, und
 * eine Bibliothek dafuer zu laden waere unverhaeltnismaessig.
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

  function styles() {
    if (document.getElementById('gl-arh-styles')) return;
    var css =
      '.gl-arh-kpis{display:grid;grid-template-columns:1fr 1fr 1fr;gap:8px;margin-bottom:12px}' +
      '.gl-arh-kpi{background:var(--card-bg,#fff);border:1px solid var(--border,#e5e7eb);border-radius:12px;padding:12px 11px}' +
      '.gl-arh-kpi b{display:block;font-size:20px;font-weight:700;color:var(--text,#1e293b);line-height:1.2}' +
      '.gl-arh-kpi small{display:block;font-size:11px;color:var(--text-muted,#94a3b8);margin-top:3px;line-height:1.3}' +
      '.gl-arh-kpi.warn{border-color:#fca5a5;background:rgba(220,38,38,.04)}' +
      '.gl-arh-kpi.warn b{color:#b91c1c}' +
      '.gl-arh-sec{font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:.4px;' +
        'color:var(--text-muted,#94a3b8);margin:18px 0 8px}' +
      '.gl-arh-spark{display:flex;align-items:flex-end;gap:2px;height:56px}' +
      '.gl-arh-spark i{flex:1;background:#c7d2fe;border-radius:2px 2px 0 0;min-height:2px}' +
      '.gl-arh-spark i.on{background:#1E40AF}' +
      '.gl-arh-sparkx{display:flex;justify-content:space-between;font-size:10.5px;' +
        'color:var(--text-muted,#94a3b8);margin-top:6px}' +
      '.gl-arh-tags{display:flex;flex-wrap:wrap;gap:6px}' +
      '.gl-arh-tag{display:inline-flex;align-items:center;gap:6px;padding:6px 11px;font-size:12px;' +
        'border-radius:99px;background:#eef2ff;color:#3730a3;font-weight:600;cursor:pointer;' +
        'border:0;font-family:inherit}' +
      '.gl-arh-tag em{font-style:normal;opacity:.65;font-weight:500}' +
      '@media(max-width:380px){.gl-arh-kpis{grid-template-columns:1fr 1fr}}';
    var s = document.createElement('style');
    s.id = 'gl-arh-styles';
    s.textContent = css;
    document.head.appendChild(s);
  }

  function kpi(value, label, warn) {
    return '<div class="gl-arh-kpi' + (warn ? ' warn' : '') + '">' +
      '<b>' + value + '</b><small>' + esc(label) + '</small></div>';
  }

  function spark(series) {
    if (!series || !series.length) return '';
    var max = 0, i;
    for (i = 0; i < series.length; i++) if (series[i].c > max) max = series[i].c;
    if (max <= 0) {
      return '<div class="gl-ar-note">In den letzten 30 Tagen sind keine neuen ' +
        'Kontakte dazugekommen.</div>';
    }
    var bars = series.map(function (p, idx) {
      var h = Math.max(2, Math.round(p.c / max * 100));
      var last = idx >= series.length - 7;
      return '<i class="' + (last ? 'on' : '') + '" style="height:' + h + '%" title="' +
        esc(p.d) + ': ' + p.c + '"></i>';
    }).join('');
    var first = series[0].d.slice(8) + '.' + series[0].d.slice(5, 7) + '.';
    return '<div class="gl-arh-spark">' + bars + '</div>' +
      '<div class="gl-arh-sparkx"><span>' + first + '</span><span>heute</span></div>';
  }

  function health(h) {
    if (!h || h.bounce_rate === null) {
      return '<div class="gl-ar-card"><div class="gl-ar-note">' +
        'Zustellbarkeit wird ausgewertet, sobald du \u00fcber das System versendest. ' +
        'Dann stehen hier \u00d6ffnungen, Klicks, Bounces und Beschwerden.' +
        '</div></div>';
    }
    var warn = h.warn;
    return '<div class="gl-arh-kpis">' +
      kpi(h.bounce_rate + '%', 'Unzustellbar', h.bounce_rate >= 5) +
      kpi(h.complaint_rate + '%', 'Beschwerden', h.complaint_rate >= 0.1) +
      '</div>' +
      (warn ? '<div class="gl-ar-card" style="border-color:#fca5a5;background:rgba(220,38,38,.04)">' +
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
      (g.head ? g.head('Autoresponder') : '') +
      (g.quota ? g.quota(r.usage) : '') +

      '<div class="gl-arh-kpis">' +
        kpi(c.confirmed || 0, 'Best\u00e4tigt') +
        kpi(w.new_7 || 0, 'Neu (7 Tage)') +
        kpi(w.new_30 || 0, 'Neu (30 Tage)') +
      '</div>' +
      '<div class="gl-arh-kpis">' +
        kpi(c.pending || 0, 'Offen') +
        kpi(w.unsub_30 || 0, 'Abgemeldet (30 T.)') +
        kpi(s.sequences || 0, 'In Sequenzen') +
      '</div>' +

      '<div class="gl-arh-sec">Neue Kontakte, 30 Tage</div>' +
      '<div class="gl-ar-card">' + spark(r.series) + '</div>' +

      '<div class="gl-arh-sec">Zustellbarkeit</div>' +
      health(s.health) +

      '<div class="gl-arh-sec">Gr\u00f6\u00dfte Tags</div>' +
      tags(r.tags) +

      '<div class="gl-arh-sec">Bereiche</div>' +
      (g.tiles ? g.tiles() : '') +

      (r.domain && !r.domain.verified
        ? '<div class="gl-ar-card" style="margin-top:14px">' +
          '<div class="gl-ar-note"><b style="color:var(--text,#1e293b)">Absenderdomain fehlt.</b><br>' +
          'Zum Versenden brauchst du eine eigene Domain mit DKIM. Sie sorgt daf\u00fcr, ' +
          'dass deine Mails ankommen und unter deinem Namen zugestellt werden.</div></div>'
        : '');

    // Ein Klick auf ein Tag oeffnet die Kontaktliste bereits gefiltert —
    // die Kennzahl ist damit ein Einstieg statt nur einer Anzeige.
    root.addEventListener('click', function (e) {
      var t = e.target.closest ? e.target.closest('.gl-arh-tag') : null;
      if (t) {
        var key = t.getAttribute('data-tag') || '';
        if (window.GLAutoresponderContacts) window.GLAutoresponderContacts.presetTag(key);
        if (g.nav) g.nav(g.CONTACTS);
        return;
      }
      var tile = e.target.closest ? e.target.closest('.gl-ar-tile') : null;
      if (tile && g.nav) g.nav(tile.getAttribute('data-go') || g.HOME);
    });
  }

  window.GLAutoresponderHome = { render: render };
})();
