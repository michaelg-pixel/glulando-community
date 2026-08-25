/**
 * member-autoresponder-campaigns.js v1.1 (25.08.2026)
 *
 * v1.1: BUGFIX Prefix-Kollision. v1.0 benutzte `gl-arc-` und die Style-ID
 *       `gl-arc-styles` — beides gehoert member-autoresponder-contacts.js.
 *       Da beide Dateien per `getElementById` pruefen, ob ihr Stylesheet
 *       schon existiert, haette je nach Aufrufreihenfolge einer der beiden
 *       Bereiche komplett ohne CSS dagestanden. Jetzt `gl-arcam-`.
 * v1.0: Block "Letzte Kampagnen".
 *
 * Liefert nur HTML zurueck, gerendert wird in member-autoresponder-home.js.
 * WARUM EIGENE DATEI: home.js waere sonst ueber 300 Zeilen gewachsen.
 *
 * WELCHE KENNZAHLEN: Empfaenger, Zugestellt, Fehler — mehr misst
 * bulk_mail_recipients nicht. Es gibt hier bewusst KEINE Oeffnungs- oder
 * Klickrate. Solche Zahlen liessen sich nicht berechnen, nur erfinden, und
 * eine erfundene Kennzahl entwertet auch die echten daneben. Der Hinweis
 * unter der Liste sagt das offen.
 */
(function () {
  'use strict';

  var LBL = {
    draft:     ['Entwurf',     's'],
    scheduled: ['Geplant',     'a'],
    sending:   ['L\u00e4uft',  'i'],
    sent:      ['Versendet',   'g'],
    cancelled: ['Abgebrochen', 's'],
    failed:    ['Fehler',      'r']
  };

  function esc(s) {
    var g = window.GLAutoresponder || {};
    if (g.esc) return g.esc(s);
    return String(s == null ? '' : s).replace(/[&<>"]/g, function (c) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c];
    });
  }

  /** '2026-08-25 14:03:00' -> '25.08.2026'. Ohne Date(), das je nach
   *  Browser bei diesem Format als UTC oder lokal geparst wird. */
  function day(ts) {
    var s = String(ts || '');
    if (s.length < 10) return '';
    return s.slice(8, 10) + '.' + s.slice(5, 7) + '.' + s.slice(0, 4);
  }

  function styles() {
    if (document.getElementById('gl-arcam-styles')) return;
    var css =
      '.gl-arcam-list{display:flex;flex-direction:column;gap:8px}' +
      '.gl-arcam-it{background:var(--card-bg,#fff);border:1px solid var(--border,#e5e7eb);' +
        'border-radius:12px;padding:12px 13px}' +
      '.gl-arcam-top{display:flex;align-items:flex-start;gap:9px;margin-bottom:9px}' +
      '.gl-arcam-sub{flex:1;min-width:0;font-size:13.5px;font-weight:600;line-height:1.35;' +
        'color:var(--text,#0f172a);overflow:hidden;text-overflow:ellipsis;' +
        'display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical}' +
      '.gl-arcam-when{font-size:11px;color:var(--text-muted,#94a3b8);flex-shrink:0;' +
        'white-space:nowrap;padding-top:2px}' +
      '.gl-arcam-b{display:inline-block;font-size:10.5px;font-weight:700;padding:3px 8px;' +
        'border-radius:99px;letter-spacing:.2px;margin-bottom:8px}' +
      '.gl-arcam-b.g{background:rgba(16,185,129,.14);color:#047857}' +
      '.gl-arcam-b.i{background:rgba(79,70,229,.14);color:#4338ca}' +
      '.gl-arcam-b.a{background:rgba(245,158,11,.16);color:#b45309}' +
      '.gl-arcam-b.r{background:rgba(220,38,38,.13);color:#b91c1c}' +
      '.gl-arcam-b.s{background:rgba(100,116,139,.15);color:#475569}' +
      '.gl-arcam-kpis{display:flex;gap:16px;flex-wrap:wrap}' +
      '.gl-arcam-k{font-size:11px;color:var(--text-muted,#94a3b8);line-height:1.3}' +
      '.gl-arcam-k b{display:block;font-size:15px;font-weight:700;color:var(--text,#0f172a);' +
        'letter-spacing:-.2px}' +
      '.gl-arcam-k.bad b{color:#dc2626}' +
      '.gl-arcam-k.ok b{color:#059669}' +
      '.gl-arcam-rate{height:5px;border-radius:99px;background:#e2e8f0;overflow:hidden;margin-top:9px}' +
      '.gl-arcam-rate i{display:block;height:100%;border-radius:99px;' +
        'background:linear-gradient(90deg,#10B981,#059669)}' +
      'body.gl-ar-dark .gl-arcam-it{background:#111C33;border-color:#1e2d4d}' +
      'body.gl-ar-dark .gl-arcam-sub,body.gl-ar-dark .gl-arcam-k b{color:#e2e8f0}' +
      'body.gl-ar-dark .gl-arcam-rate{background:#1e2d4d}';
    var s = document.createElement('style');
    s.id = 'gl-arcam-styles';
    s.textContent = css;
    document.head.appendChild(s);
  }

  function kpi(value, label, tone) {
    return '<div class="gl-arcam-k ' + (tone || '') + '"><b>' + value + '</b>' +
      esc(label) + '</div>';
  }

  function item(c) {
    var m = LBL[c.status] || [c.status, 's'];
    var rate = (c.rate === null || c.rate === undefined) ? null : c.rate;

    return '<div class="gl-arcam-it">' +
      '<div class="gl-arcam-top">' +
        '<div class="gl-arcam-sub">' + esc(c.subject || 'Ohne Betreff') + '</div>' +
        '<div class="gl-arcam-when">' + esc(day(c.ts)) + '</div>' +
      '</div>' +
      '<span class="gl-arcam-b ' + m[1] + '">' + esc(m[0]) + '</span>' +
      '<div class="gl-arcam-kpis">' +
        kpi(c.total || 0, 'Empf\u00e4nger') +
        kpi(c.sent || 0, 'Zugestellt', (c.sent > 0 ? 'ok' : '')) +
        kpi(c.failed || 0, 'Fehler', (c.failed > 0 ? 'bad' : '')) +
        (rate !== null ? kpi(rate + '%', 'Zustellquote') : '') +
      '</div>' +
      (rate !== null
        ? '<div class="gl-arcam-rate"><i style="width:' + Math.min(100, rate) + '%"></i></div>'
        : '') +
      '</div>';
  }

  function block(list) {
    styles();

    if (!list || !list.length) {
      return '<div class="gl-ar-card"><div class="gl-ar-note">' +
        'Noch keine Kampagne versendet. Sobald du eine Aussendung startest, ' +
        'stehen hier Empf\u00e4nger, Zustellungen und Fehler.' +
        '</div></div>';
    }

    return '<div class="gl-arcam-list">' + list.map(item).join('') + '</div>' +
      '<div class="gl-ar-note" style="margin-top:9px">' +
      '\u00d6ffnungen und Klicks werden noch nicht erfasst \u2014 hier steht nur, ' +
      'was tats\u00e4chlich gemessen wurde.</div>';
  }

  window.GLAutoresponderCampaigns = { block: block };
})();
