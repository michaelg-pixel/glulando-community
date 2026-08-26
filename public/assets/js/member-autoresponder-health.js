/**
 * member-autoresponder-health.js v1.0 (26.08.2026)
 *
 * Bereich "Zustellbarkeit": Versandkontingent, Bounce-/Beschwerdequote,
 * Sperrliste. Backend: GET /api/v1/member/autoresponder/health
 *
 * WARUM: ArMailSender pausiert bei erschoepftem Kontingent und ueberspringt
 * gesperrte Adressen — bisher unsichtbar. Wer das erst am Ausbleiben der
 * Mails merkt, erlebt es als Ausfall.
 *
 * KEIN FREIGEBEN IM UI: eine gesperrte Adresse bleibt gesperrt. Ein Knopf
 * "wieder anschreiben" waere die schnellste Art, die Reputation zu
 * verlieren — sie haengt an unserem AWS-Konto, nicht am einzelnen Kunden.
 *
 * Eigenes CSS (Praefix gl-hlt-) fuer den Direktaufruf. Kein
 * MutationObserver (CPU-Freeze). Seitengroesse 25, wie im Controller.
 */
(function () {
  'use strict';

  var PATH = '/autoresponder/zustellbarkeit';
  var API_BASE = '/member/autoresponder/health';
  var S = { status: '', offset: 0, total: 0 };

  function G() { return window.GLAutoresponder || {}; }

  function esc(s) {
    var g = G();
    if (g.esc) return g.esc(s);
    return String(s == null ? '' : s).replace(/[&<>"]/g, function (c) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c];
    });
  }

  var ST = {
    bounced: 'Unzustellbar', complained: 'Beschwerde', unsubscribed: 'Abgemeldet'
  };
  var RS = {
    hard_bounce: 'Adresse existiert nicht',
    blocked: 'Vom Anbieter abgewiesen',
    spam: 'Als Spam gemeldet',
    unsub: 'Abgemeldet',
    invalid: 'Ung\u00fcltige Adresse'
  };

  function fmt(ts) {
    if (!ts) return '';
    var d = String(ts);
    return d.slice(8, 10) + '.' + d.slice(5, 7) + '.' + d.slice(0, 4);
  }

  // ── Styles ───────────────────────────────────────────────────────
  function styles() {
    if (document.getElementById('gl-hlt-styles')) return;
    var css =
      '.gl-hlt-wrap{max-width:640px;margin:0 auto;padding:16px}' +
      '.gl-hlt-h1{font-size:19px;font-weight:700;margin:0 0 12px;color:var(--text,#1e293b)}' +
      '.gl-hlt-card{background:var(--card-bg,#fff);border:1px solid var(--border,#e5e7eb);border-radius:12px;padding:14px;margin-bottom:12px}' +
      '.gl-hlt-sec{font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:.5px;color:var(--text-muted,#94a3b8);margin:18px 0 8px}' +
      '.gl-hlt-top{display:flex;justify-content:space-between;gap:10px;font-size:12.5px;color:var(--text-muted,#64748b);margin-bottom:7px}' +
      '.gl-hlt-top b{color:var(--text,#1e293b);font-size:13px}' +
      '.gl-hlt-bar{height:6px;border-radius:99px;background:#e2e8f0;overflow:hidden}' +
      '.gl-hlt-bar i{display:block;height:100%;background:#0891B2;border-radius:99px}' +
      '.gl-hlt-bar.warn i{background:#d97706}.gl-hlt-bar.full i{background:#dc2626}' +
      '.gl-hlt-note{font-size:12px;line-height:1.6;color:var(--text-muted,#94a3b8);margin-top:9px}' +
      '.gl-hlt-kpis{display:grid;grid-template-columns:1fr 1fr;gap:8px}' +
      '.gl-hlt-kpi{background:var(--card-bg,#fff);border:1px solid var(--border,#e5e7eb);border-radius:12px;padding:12px 13px}' +
      '.gl-hlt-kpi b{display:block;font-size:20px;font-weight:700;letter-spacing:-.4px;color:var(--text,#0f172a);line-height:1.15}' +
      '.gl-hlt-kpi small{display:block;font-size:11px;line-height:1.4;margin-top:3px;color:var(--text-muted,#94a3b8)}' +
      '.gl-hlt-kpi.bad{border-color:#fca5a5;background:rgba(220,38,38,.04)}.gl-hlt-kpi.bad b{color:#b91c1c}' +
      '.gl-hlt-st{display:flex;gap:9px;align-items:flex-start;font-size:12.5px;line-height:1.6;border-radius:11px;padding:11px 12px;margin-bottom:12px}' +
      '.gl-hlt-st.ok{background:#ECFEFF;color:#155E75}.gl-hlt-st.no{background:#FFF7ED;color:#9A3412}' +
      '.gl-hlt-warn{border-color:#fca5a5;background:rgba(220,38,38,.04)}.gl-hlt-warn .gl-hlt-note{color:#b91c1c}' +
      '.gl-hlt-chips{display:flex;gap:6px;overflow-x:auto;padding-bottom:9px;-webkit-overflow-scrolling:touch;scrollbar-width:none}' +
      '.gl-hlt-chips::-webkit-scrollbar{display:none}' +
      '.gl-hlt-chip{flex-shrink:0;padding:6px 13px;font-size:12.5px;border-radius:99px;' +
        'border:1px solid var(--border,#e2e8f0);background:var(--card-bg,#fff);' +
        'color:var(--text-muted,#64748b);cursor:pointer;white-space:nowrap;font-family:inherit}' +
      '.gl-hlt-chip.on{background:#0891B2;color:#fff;border-color:#0891B2;font-weight:600}' +
      '.gl-hlt-row{display:flex;align-items:center;gap:11px;padding:11px 13px;background:var(--card-bg,#fff);border:1px solid var(--border,#e5e7eb);border-radius:11px;margin-bottom:7px}' +
      '.gl-hlt-info{flex:1;min-width:0}' +
      '.gl-hlt-mail{font-size:13.5px;font-weight:600;color:var(--text,#1e293b);overflow:hidden;text-overflow:ellipsis;white-space:nowrap}' +
      '.gl-hlt-sub{font-size:11.5px;color:var(--text-muted,#94a3b8);margin-top:2px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}' +
      '.gl-hlt-dot{width:9px;height:9px;border-radius:50%;flex-shrink:0;background:#94a3b8}' +
      '.gl-hlt-dot.bounced,.gl-hlt-dot.complained{background:#dc2626}' +
      '.gl-hlt-more{width:100%;padding:11px;margin-top:4px;font-size:13px;font-weight:600;border:1px solid var(--border,#e2e8f0);border-radius:9px;background:var(--card-bg,#fff);color:#0E7490;cursor:pointer;font-family:inherit}' +
      '.gl-hlt-empty{padding:28px 18px;text-align:center;font-size:13.5px;line-height:1.6;color:var(--text-muted,#94a3b8)}' +
      'body.gl-ar-dark .gl-hlt-h1,body.gl-ar-dark .gl-hlt-kpi b,' +
        'body.gl-ar-dark .gl-hlt-mail,body.gl-ar-dark .gl-hlt-top b{color:#e2e8f0}' +
      'body.gl-ar-dark .gl-hlt-card,body.gl-ar-dark .gl-hlt-kpi,' +
        'body.gl-ar-dark .gl-hlt-row,body.gl-ar-dark .gl-hlt-chip,' +
        'body.gl-ar-dark .gl-hlt-more{background:#111C33;border-color:#1e2d4d}' +
      'body.gl-ar-dark .gl-hlt-bar{background:#1e2d4d}' +
      'body.gl-ar-dark .gl-hlt-st.ok{background:rgba(34,211,238,.16);color:#a5f3fc}' +
      'body.gl-ar-dark .gl-hlt-st.no{background:rgba(245,158,11,.16);color:#fcd34d}';
    var s = document.createElement('style');
    s.id = 'gl-hlt-styles';
    s.textContent = css;
    document.head.appendChild(s);
  }

  // ── Bausteine ────────────────────────────────────────────────────
  function status(d) {
    if (d.send_ready) {
      return '<div class="gl-hlt-st ok"><span>\u2713</span>' +
        '<span><b>Versand l\u00e4uft.</b> Kontingent und Quoten sind im gr\u00fcnen Bereich.</span></div>';
    }
    return '<div class="gl-hlt-st no"><span>!</span><span><b>Versand pausiert.</b> ' +
      esc(d.reason || 'Bitte Einrichtung pr\u00fcfen.') + '</span></div>';
  }

  function quota(m) {
    var cls = m.pct >= 100 ? ' full' : (m.pct >= 80 ? ' warn' : '');
    return '<div class="gl-hlt-card">' +
      '<div class="gl-hlt-top"><span><b>' + m.used + '</b> von ' + m.limit +
        ' Mails</span><span>' + m.pct + '%</span></div>' +
      '<div class="gl-hlt-bar' + cls + '"><i style="width:' + m.pct + '%"></i></div>' +
      '<div class="gl-hlt-note">' + (m.exceeded
        ? 'Kontingent f\u00fcr diesen Monat aufgebraucht. Der Versand pausiert und ' +
          'l\u00e4uft am Monatsanfang automatisch weiter \u2014 es geht nichts verloren.'
        : 'Z\u00e4hler f\u00fcr ' + esc(m.month) + '. Er setzt sich zum Monatswechsel ' +
          'von selbst zur\u00fcck.') + '</div></div>';
  }

  function pct(v) { return (v === null || v === undefined) ? '\u2013' : v + '%'; }

  function rates(r) {
    if (!r.measurable) {
      return '<div class="gl-hlt-card"><div class="gl-hlt-note" style="margin-top:0">' +
        'Quoten werden ab ' + r.min_base + ' Kontakten mit Einwilligung berechnet. ' +
        'Darunter sagt eine Prozentzahl mehr \u00fcber den Zufall aus als \u00fcber ' +
        'deine Liste.</div></div>';
    }
    var bBad = r.bounce >= r.bounce_warn;
    var cBad = r.complaint >= r.complaint_warn;
    return '<div class="gl-hlt-kpis">' +
      '<div class="gl-hlt-kpi' + (bBad ? ' bad' : '') + '"><b>' + pct(r.bounce) + '</b>' +
        '<small>Unzustellbar<br>Grenze ' + r.bounce_warn + '%</small></div>' +
      '<div class="gl-hlt-kpi' + (cBad ? ' bad' : '') + '"><b>' + pct(r.complaint) + '</b>' +
        '<small>Beschwerden<br>Grenze ' + r.complaint_warn + '%</small></div></div>' +
      (r.warn
        ? '<div class="gl-hlt-card gl-hlt-warn" style="margin-top:9px">' +
          '<div class="gl-hlt-note" style="margin-top:0">Diese Werte sind zu hoch. ' +
          'Anbieter drosseln ab hier die Zustellung, im Ernstfall wird der Versand ' +
          'gesperrt. Schreibe nur noch best\u00e4tigte Kontakte an und sende ' +
          'seltener, bis die Quote f\u00e4llt.</div></div>'
        : '');
  }

  function chips() {
    var f = [['', 'Alle'], ['bounced', 'Unzustellbar'],
             ['complained', 'Beschwerde'], ['unsubscribed', 'Abgemeldet']];
    return '<div class="gl-hlt-chips">' + f.map(function (x) {
      return '<button class="gl-hlt-chip' + (S.status === x[0] ? ' on' : '') +
        '" data-st="' + x[0] + '">' + x[1] + '</button>';
    }).join('') + '</div>';
  }

  function row(c) {
    var parts = [ST[c.status] || c.status];
    if (c.reason && RS[c.reason] && c.reason !== 'unsub') parts.push(RS[c.reason]);
    if (c.at) parts.push(fmt(c.at));
    return '<div class="gl-hlt-row">' +
      '<div class="gl-hlt-info"><div class="gl-hlt-mail">' + esc(c.email) + '</div>' +
      '<div class="gl-hlt-sub">' + esc(parts.join(' \u00b7 ')) + '</div></div>' +
      '<span class="gl-hlt-dot ' + esc(c.status) + '"></span></div>';
  }

  // ── Laden ────────────────────────────────────────────────────────
  async function fetchData() {
    var qs = '?offset=' + S.offset + (S.status ? '&status=' + encodeURIComponent(S.status) : '');
    try { return await API.get(API_BASE + qs); } catch (e) { return null; }
  }

  async function loadList(append) {
    var box = document.getElementById('gl-hlt-list');
    if (!box) return;
    if (!append) box.innerHTML = '<div class="skeleton" style="height:60px;border-radius:11px"></div>';

    var d = await fetchData();
    if (!d) {
      box.innerHTML = '<div class="gl-hlt-empty">Liste gerade nicht abrufbar.</div>';
      return;
    }

    S.total = d.blocked_total || 0;
    var list = d.blocked || [];
    var html = list.map(row).join('');

    if (append) {
      var old = document.getElementById('gl-hlt-more');
      if (old) old.remove();
      box.insertAdjacentHTML('beforeend', html);
    } else {
      box.innerHTML = html || '<div class="gl-hlt-empty">' +
        (S.status ? 'Keine Eintr\u00e4ge in dieser Kategorie.'
                  : 'Noch keine gesperrten oder abgemeldeten Adressen.') + '</div>';
    }

    var shown = S.offset + list.length;
    if (shown < S.total) {
      box.insertAdjacentHTML('beforeend',
        '<button class="gl-hlt-more" id="gl-hlt-more">Weitere laden (' +
        (S.total - shown) + ')</button>');
    }
  }

  function view(root, d) {
    root.innerHTML = '<div class="gl-hlt-wrap">' +
      '<h1 class="gl-hlt-h1">Zustellbarkeit</h1>' +
      status(d) +
      '<div class="gl-hlt-sec">Versand diesen Monat</div>' + quota(d.mails) +
      '<div class="gl-hlt-sec">Quoten</div>' + rates(d.rates) +
      '<div class="gl-hlt-sec">Gesperrt und abgemeldet</div>' +
      chips() +
      '<div id="gl-hlt-list"></div>' +
      '<div class="gl-hlt-note">Gesperrte Adressen werden nie wieder ' +
        'angeschrieben \u2014 auch nicht versehentlich durch eine neue Kampagne. ' +
        'Das l\u00e4sst sich bewusst nicht aufheben.</div>' +
      '</div>';

    bind(root);
    loadList(false);
  }

  // Delegierter Handler genau EINMAL je Container — er ueberlebt das
  // Neuzeichnen, ein zweiter wuerde jeden Klick doppelt ausloesen.
  function bind(root) {
    if (root.__glHltBound) return;
    root.__glHltBound = true;

    root.addEventListener('click', function (e) {
      var t = e.target;
      if (!t || !t.closest) return;

      var chip = t.closest('.gl-hlt-chip');
      if (chip) {
        S.status = chip.getAttribute('data-st') || '';
        S.offset = 0;
        var all = root.querySelectorAll('.gl-hlt-chip');
        for (var i = 0; i < all.length; i++) all[i].classList.remove('on');
        chip.classList.add('on');
        loadList(false);
        return;
      }
      if (t.closest('#gl-hlt-more')) {
        S.offset += 25;
        loadList(true);
      }
    });
  }

  async function render(el) {
    if (!el) return;
    styles();
    S.status = '';
    S.offset = 0;

    el.innerHTML = '<div class="gl-hlt-wrap">' +
      '<div class="skeleton" style="height:200px;border-radius:14px"></div></div>';

    var d = await fetchData();
    if (!d) {
      el.innerHTML = '<div class="gl-hlt-wrap"><div class="gl-hlt-empty">' +
        'Bereich gerade nicht erreichbar. Falls du den Autoresponder noch nicht ' +
        'aktiviert hast, starte auf der \u00dcbersicht.</div></div>';
      return;
    }
    view(el, d);
  }

  async function Page(_, el) {
    if (typeof Layout !== 'undefined' && Layout.setTitle) Layout.setTitle('Zustellbarkeit');
    await render(el);
  }

  if (typeof Router !== 'undefined' && Router.add) {
    Router.add(PATH, Page, { auth: true });
  }

  // ── Menueeintrag: gehoert zu "Bereiche", nicht zur Einrichtung ───
  var IC = '<svg viewBox="0 0 24 24" width="17" height="17" fill="none" ' +
    'stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">' +
    '<path d="M3 12h4l2.5 6 5-13L17 12h4"/></svg>';

  function railSync() {
    var rail = document.getElementById('gl-ar-rail');
    if (!rail || rail.querySelector('[data-go="' + PATH + '"]')) return;

    // Vor die Beschriftung "Einrichtung" — dieser Bereich wird taeglich
    // gelesen, die Einrichtung einmal.
    var anchor = null;
    var lbls = rail.querySelectorAll('div.gl-arn-lbl');
    for (var i = 0; i < lbls.length; i++) {
      if ((lbls[i].textContent || '').indexOf('Einrichtung') !== -1) { anchor = lbls[i]; break; }
    }
    if (!anchor) anchor = rail.querySelector('div.gl-arn-sp');
    if (!anchor || !anchor.parentNode) return;

    var b = document.createElement('button');
    b.className = 'gl-arn-i';
    b.type = 'button';
    b.setAttribute('data-go', PATH);
    b.innerHTML = IC + '<span>Zustellbarkeit</span>';
    anchor.parentNode.insertBefore(b, anchor);
    if (location.pathname === PATH) b.classList.add('on');
  }
  setInterval(railSync, 500);
  railSync();

  // ── Kachel auf der Startseite ────────────────────────────────────
  (function patchTiles() {
    var g = window.GLAutoresponder;
    if (!g || !g.tiles) { setTimeout(patchTiles, 300); return; }
    if (g.__hltTiles) return;
    var orig = g.tiles;
    g.__hltTiles = true;
    g.tiles = function () {
      var html = orig.apply(null, arguments);
      if (typeof html !== 'string' || html.indexOf(PATH) !== -1) return html;
      var tile = '<button class="gl-ar-tile" data-go="' + PATH + '">' +
        '<span class="gl-ar-tile-ic">\uD83D\uDCC8</span><span>' +
        '<span class="gl-ar-tile-t">Zustellbarkeit</span>' +
        '<span class="gl-ar-tile-s" style="display:block">Kontingent, Quoten, Sperrliste</span>' +
        '</span></button>';
      var i = html.lastIndexOf('</div>');
      return i === -1 ? html + tile : html.slice(0, i) + tile + html.slice(i);
    };
  })();
})();
