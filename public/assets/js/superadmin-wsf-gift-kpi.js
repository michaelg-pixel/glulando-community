/**
 * glulando.de — superadmin-wsf-gift-kpi.js v1.0 (18.08.2026)
 *
 * Zeigt oben im Workshop-Funnel-Sheet, wie oft das Geschenk abgeholt wurde.
 * Ohne diese Zahl war nicht zu beurteilen, ob das Freebie zieht — der Download
 * ist zugleich der staerkste Kaufindikator im Funnel.
 *
 * ADDITIV: superadmin-wsf-funnel.js bleibt unangetastet. Die Karte wird nach
 * dem Rendern in #wsfMain eingehaengt und je Webinar genau einmal gebaut
 * (data-wid-Vergleich), deshalb kein Ping-Pong mit der Test-Versand-Karte,
 * die nach demselben Muster an Position 1 sitzt.
 *
 * Mobile-first: Kennzahlen als flexibles 3er-Raster, Balken statt Chart,
 * keine feste Breite, Tap-Ziel >= 44px fuer "Aktualisieren".
 */
(function () {
  'use strict';

  var BASE = '/api/v1/superadmin/webinars';

  function token() {
    try {
      if (typeof State !== 'undefined' && State && State.token) return State.token;
      if (typeof window.getValidToken === 'function') return window.getValidToken() || '';
      return localStorage.getItem('gl_token') || '';
    } catch (e) { return ''; }
  }

  function req(path) {
    var opt = { method: 'GET', credentials: 'include', headers: { 'Accept': 'application/json' } };
    var t = token();
    if (t) opt.headers['Authorization'] = 'Bearer ' + t;
    return fetch(path, opt).then(function (r) { return r.json(); });
  }

  function esc(s) {
    var d = document.createElement('span');
    d.textContent = s == null ? '' : String(s);
    return d.innerHTML;
  }

  function wid() {
    var p = document.getElementById('wsfPick');
    return p ? (parseInt(p.value, 10) || 0) : 0;
  }

  var SRC_LABEL = {
    gift_post: 'Geschenk-Beitrag',
    mail_gift: 'Geschenk-Mail',
    feed: 'Feed',
    mail: 'E-Mail',
    direct: 'Direkt / geteilt'
  };

  function stat(value, label, color) {
    return '<div style="flex:1 1 90px;min-width:90px;background:#f9fafb;border-radius:10px;padding:10px 8px;text-align:center">' +
      '<div style="font-size:21px;font-weight:800;color:' + color + ';line-height:1.15">' + esc(value) + '</div>' +
      '<div style="font-size:10.5px;color:#6b7280;margin-top:3px;line-height:1.3">' + esc(label) + '</div>' +
    '</div>';
  }

  function pct(a, b) {
    if (!b) return '–';
    return Math.round((a / b) * 100) + '%';
  }

  function bars(days) {
    if (!days || !days.length) return '';
    var max = 1;
    days.forEach(function (d) { if (+d.hits > max) max = +d.hits; });
    var cells = days.map(function (d) {
      var h = Math.max(3, Math.round((+d.hits / max) * 34));
      var lbl = String(d.d || '').slice(8) + '.' + String(d.d || '').slice(5, 7);
      return '<div style="flex:1 1 0;min-width:0;text-align:center">' +
        '<div style="height:36px;display:flex;align-items:flex-end;justify-content:center">' +
          '<div title="' + esc(d.hits) + '" style="width:70%;height:' + h + 'px;background:#6366f1;border-radius:3px 3px 0 0"></div>' +
        '</div>' +
        '<div style="font-size:8.5px;color:#9ca3af;margin-top:3px">' + esc(lbl) + '</div>' +
      '</div>';
    }).join('');
    return '<div style="margin-top:12px">' +
      '<div style="font-size:11px;color:#6b7280;font-weight:700;margin-bottom:4px">Letzte 14 Tage</div>' +
      '<div style="display:flex;gap:2px;align-items:flex-end">' + cells + '</div>' +
    '</div>';
  }

  function render(card, d) {
    if (!d.has_gift) {
      card.innerHTML = head(0) +
        '<p style="margin:0;font-size:12.5px;color:#b45309;line-height:1.5">' +
        'In dieser Sequenz ist kein Geschenk verlinkt. Sobald ein Schritt auf ' +
        '<code>/resources/{id}</code> zeigt, wird hier gez\u00e4hlt.</p>';
      return;
    }

    var t = d.totals || {};
    var quota = pct(t.identified || 0, d.eligible || 0);
    var buyQuota = pct(d.buyers || 0, t.identified || 0);

    var srcRows = (d.by_source || []).map(function (s) {
      return '<div style="display:flex;align-items:center;gap:8px;padding:8px 0;border-top:1px solid #f3f4f6">' +
        '<div style="flex:1;font-size:12.5px;color:#374151">' + esc(SRC_LABEL[s.source] || s.source) + '</div>' +
        '<div style="font-size:12.5px;font-weight:800;color:#111827">' + esc(s.hits) + '</div>' +
      '</div>';
    }).join('');

    var resRows = (d.resources || []).map(function (r) {
      return '<div style="display:flex;align-items:center;gap:8px;padding:8px 0;border-top:1px solid #f3f4f6">' +
        '<div style="flex:1;min-width:0;font-size:12.5px;color:#374151;overflow:hidden;' +
        'text-overflow:ellipsis;white-space:nowrap">' + esc(r.title) + '</div>' +
        '<div style="font-size:12.5px;font-weight:800;color:#111827;flex:0 0 auto">' + esc(r.download_count) + '</div>' +
      '</div>';
    }).join('');

    card.innerHTML = head(t.downloads || 0) +
      '<div style="display:flex;gap:6px;flex-wrap:wrap">' +
        stat(t.unique || 0, 'Abholer', '#111827') +
        stat(quota, 'Abhol-Quote', '#4f46e5') +
        stat(buyQuota, 'davon gekauft', '#059669') +
      '</div>' +
      '<p style="font-size:11px;color:#9ca3af;line-height:1.5;margin:8px 0 0">' +
        esc(t.downloads || 0) + ' Abrufe gesamt \u00b7 ' + esc(t.identified || 0) +
        ' zuordenbar \u00b7 ' + esc(d.eligible || 0) + ' Teilnehmer mit \u2265 40 % Sehquote. ' +
        'Anonyme Abrufe (geteilte Links) z\u00e4hlen nicht in die Quote.' +
      '</p>' +
      (srcRows ? '<div style="margin-top:12px"><div style="font-size:11px;color:#6b7280;font-weight:700">Kanal</div>' + srcRows + '</div>' : '') +
      (resRows ? '<div style="margin-top:12px"><div style="font-size:11px;color:#6b7280;font-weight:700">Ressourcen</div>' + resRows + '</div>' : '') +
      bars(d.days);
  }

  function head(total) {
    return '<div style="display:flex;align-items:center;gap:8px;margin-bottom:10px">' +
      '<strong style="flex:1;font-size:14px;color:#111827">\uD83C\uDF81 Geschenk-Abholungen</strong>' +
      '<button type="button" data-gk-reload="1" style="min-height:36px;padding:0 12px;background:#f3f4f6;' +
      'color:#374151;border:0;border-radius:8px;font-size:12px;font-weight:700;cursor:pointer">Aktualisieren</button>' +
    '</div>';
  }

  function load(id, card) {
    req(BASE + '/' + id + '/gift-kpi').then(function (res) {
      if (!document.body.contains(card)) return;
      if (!res || !res.success) throw new Error('bad');
      render(card, (res && res.data) || {});
    }).catch(function () {
      if (!document.body.contains(card)) return;
      card.innerHTML = head(0) +
        '<p style="margin:0;font-size:12.5px;color:#b91c1c">Kennzahlen konnten nicht geladen werden.</p>';
    });
  }

  function tick() {
    var main = document.getElementById('wsfMain');
    if (!main || !main.querySelector('#wsfSaveSeq')) return;

    var id = wid();
    if (!id) return;

    var card = document.getElementById('wsfGiftKpi');
    if (card && card.getAttribute('data-wid') === String(id)) return;
    if (card) card.remove();

    card = document.createElement('div');
    card.id = 'wsfGiftKpi';
    card.setAttribute('data-wid', String(id));
    card.style.cssText = 'background:#fff;border:1px solid #e5e7eb;border-radius:12px;' +
      'padding:14px;margin-bottom:12px';
    card.innerHTML = head(0) + '<p style="margin:0;color:#9ca3af;font-size:13px">Wird geladen \u2026</p>';

    // Ganz nach oben: die Zahl ist der Grund, warum man das Sheet oeffnet.
    if (main.firstChild) main.insertBefore(card, main.firstChild);
    else main.appendChild(card);

    card.addEventListener('click', function (ev) {
      var b = ev.target && ev.target.closest ? ev.target.closest('[data-gk-reload]') : null;
      if (!b) return;
      ev.preventDefault();
      card.innerHTML = head(0) + '<p style="margin:0;color:#9ca3af;font-size:13px">Wird geladen \u2026</p>';
      load(id, card);
    });

    load(id, card);
  }

  setInterval(function () {
    if (document.getElementById('wsfSheet')) tick();
  }, 900);
})();
