/**
 * member-ar-ds24-affiliate-patch.js v1.2 (04.09.2026)
 *
 * v1.2: KENNZAHL "UMSATZ" WIEDER DRIN. In v1.1 war sie entfernt worden,
 *       weil Digistore24 den Platzhalter {amount_gross} ablehnt. Die
 *       offizielle Platzhalter-Liste kennt den Brutto-Betrag aber sehr
 *       wohl — er heisst {amount_brutto} (siehe ArSalesService v1.6).
 *       Damit ist der Umsatz wieder messbar und die Kachel gehoert zurueck.
 * v1.1: "Umsatz" entfernt (durch v1.2 ueberholt).
 *
 * Menuepunkt "Digistore24" in der Autoresponder-Schiene, dahinter ein
 * Blatt mit der S2S-Postback-Adresse und den verbuchten Verkaeufen.
 *
 * WARUM ES DAS BRAUCHT: das Backend (ArDs24PostbackController) liefert die
 * Adresse laengst, nur kam niemand an sie heran — es gab keine Oberflaeche.
 * Ohne die Adresse meldet Digistore24 keinen Affiliate-Kauf zurueck, und
 * ohne diese Meldung endet jede Messung beim Klick: kein Kaufstopp, keine
 * Tags, keine Folgekampagne.
 *
 * WARUM EIN BLATT UND KEINE SEITE: eine eigene Seite braeuchte einen
 * Eintrag in der Routing-Datei der Shell. Die ist gross und traegt das
 * Immersive-Verhalten des ganzen Bereichs. Fuer eine Adresse zum Kopieren
 * plus eine Liste rechtfertigt das den Eingriff nicht. Das Blatt oeffnet
 * ueber der aktuellen Seite und schliesst wieder — der Nutzer verliert
 * seinen Platz nicht.
 *
 * WARUM DER KNOPF KEIN data-go TRAEGT: die Schiene bindet einen delegierten
 * Klick-Handler auf ihren Container und navigiert bei jedem [data-go]. Ein
 * Knopf ohne dieses Attribut wird davon nicht erfasst — der eigene Handler
 * hier laeuft allein. Mit data-go liefe beides gleichzeitig.
 *
 * MOBIL: unten angedockt (Daumenreichweite), Kopierknopf und Schliessen
 * mindestens 44px, Adresse bricht um statt zu ueberlaufen.
 *
 * Kein MutationObserver (CPU-Freeze) — Abgleich per setInterval, wie in
 * member-autoresponder-nav-domain-patch.js.
 */
(function () {
  'use strict';

  var EP = '/member/autoresponder/ds24';

  var IC_CARD = '<svg viewBox="0 0 24 24" width="17" height="17" fill="none" ' +
    'stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">' +
    '<rect x="2" y="5" width="20" height="14" rx="2.5"/><path d="M2 10h20"/>' +
    '<path d="M6 15h4"/></svg>';

  function esc(s) {
    var g = window.GLAutoresponder || {};
    if (g.esc) return g.esc(s);
    return String(s == null ? '' : s).replace(/[&<>"]/g, function (c) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c];
    });
  }

  function toast(ok, m) {
    if (typeof Toast === 'undefined' || !m) return;
    if (ok) { if (Toast.success) Toast.success(m); }
    else if (Toast.error) Toast.error(m);
  }

  function money(v, cur) {
    var n = Number(v || 0);
    return n.toFixed(2).replace('.', ',') + '\u00a0' + esc(cur || 'EUR');
  }

  function styles() {
    if (document.getElementById('gl-arda-styles')) return;
    var css =
      '.gl-arda-bg{position:fixed;inset:0;background:rgba(15,23,42,.45);z-index:10075;' +
        'display:flex;align-items:center;justify-content:center;padding:20px 16px}' +
      '.gl-arda{background:#fff;width:100%;max-width:600px;border-radius:16px;max-height:86vh;' +
        'overflow-y:auto;box-shadow:0 18px 50px rgba(15,23,42,.28)}' +
      '.gl-arda-h{display:flex;align-items:center;justify-content:space-between;gap:8px;' +
        'padding:15px 18px 9px;position:sticky;top:0;background:#fff;z-index:2}' +
      '.gl-arda-h b{font-size:15px;color:#0f172a}' +
      '.gl-arda-x{background:none;border:0;font-size:24px;line-height:1;cursor:pointer;' +
        'color:#94a3b8;font-family:inherit;min-width:44px;min-height:44px}' +
      '.gl-arda-b{padding:0 18px 22px}' +
      '.gl-arda-lead{font-size:13px;line-height:1.65;color:#64748b;margin:0 0 12px}' +
      '.gl-arda-lbl{font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:.4px;' +
        'color:#94a3b8;margin:16px 0 7px}' +
      '.gl-arda-url{display:flex;gap:8px;align-items:flex-start}' +
      '.gl-arda-url code{flex:1;min-width:0;font-size:11.5px;line-height:1.55;padding:9px 10px;' +
        'border-radius:9px;background:#f1f5f9;color:#0f172a;overflow-wrap:anywhere;' +
        'word-break:break-word;font-family:ui-monospace,SFMono-Regular,Menlo,monospace}' +
      '.gl-arda-cp{flex-shrink:0;border:1px solid #e2e8f0;background:#fff;border-radius:9px;' +
        'padding:0 14px;min-height:44px;font-size:12.5px;font-weight:700;cursor:pointer;' +
        'font-family:inherit;color:#0E7490}' +
      '.gl-arda-steps{margin:0;padding-left:19px;font-size:12.5px;line-height:1.75;color:#334155}' +
      '.gl-arda-note{font-size:11.5px;line-height:1.6;color:#94a3b8;margin-top:9px}' +
      '.gl-arda-kpis{display:grid;grid-template-columns:1fr 1fr;gap:8px}' +
      '.gl-arda-kpi{background:#F8FAFC;border:1px solid #e2e8f0;border-radius:11px;padding:10px 11px}' +
      '.gl-arda-kpi.wide{grid-column:1 / -1}' +
      '.gl-arda-kpi span{display:block;font-size:10.5px;font-weight:700;text-transform:uppercase;' +
        'letter-spacing:.4px;color:#94a3b8}' +
      '.gl-arda-kpi b{display:block;font-size:16px;margin-top:3px;color:#0f172a}' +
      '.gl-arda-row{border:1px solid #e2e8f0;border-radius:11px;padding:10px 11px;margin-bottom:7px}' +
      '.gl-arda-row .t{display:flex;justify-content:space-between;gap:8px;align-items:baseline}' +
      '.gl-arda-row .t b{font-size:13px;color:#0f172a;min-width:0;overflow-wrap:anywhere}' +
      '.gl-arda-row .t i{font-style:normal;font-size:13px;font-weight:700;flex-shrink:0;color:#0E7490}' +
      '.gl-arda-row .m{font-size:11.5px;color:#94a3b8;margin-top:3px;line-height:1.5}' +
      '.gl-arda-row.neg .t i{color:#dc2626}' +
      '.gl-arda-empty{font-size:12.5px;line-height:1.65;color:#94a3b8;background:#F8FAFC;' +
        'border-radius:11px;padding:12px}' +
      '@media(max-width:760px){.gl-arda-bg{align-items:flex-end;padding:0}' +
        '.gl-arda{border-radius:18px 18px 0 0;max-height:90vh}' +
        '.gl-arda-kpis{grid-template-columns:1fr 1fr}}' +
      'body.gl-ar-dark .gl-arda,body.gl-ar-dark .gl-arda-h{background:#111C33}' +
      'body.gl-ar-dark .gl-arda-h b,body.gl-ar-dark .gl-arda-kpi b,' +
        'body.gl-ar-dark .gl-arda-row .t b{color:#f1f5f9}' +
      'body.gl-ar-dark .gl-arda-url code,body.gl-ar-dark .gl-arda-kpi,' +
        'body.gl-ar-dark .gl-arda-empty{background:#0B1220;color:#e2e8f0;border-color:#1e2d4d}' +
      'body.gl-ar-dark .gl-arda-cp,body.gl-ar-dark .gl-arda-row{background:#0B1220;' +
        'border-color:#1e2d4d;color:#e2e8f0}' +
      'body.gl-ar-dark .gl-arda-steps{color:#cbd5e1}';
    var s = document.createElement('style');
    s.id = 'gl-arda-styles';
    s.textContent = css;
    document.head.appendChild(s);
  }

  // ── Kopieren ─────────────────────────────────────────────────────
  function copy(text, btn) {
    if (!text) return;
    function done() {
      var old = btn.textContent;
      btn.textContent = 'Kopiert';
      setTimeout(function () { btn.textContent = old; }, 1500);
    }
    if (navigator.clipboard && navigator.clipboard.writeText) {
      navigator.clipboard.writeText(text).then(done).catch(function () {
        window.prompt('Postback-Adresse:', text);
      });
    } else {
      window.prompt('Postback-Adresse:', text);
    }
  }

  // ── Bausteine ────────────────────────────────────────────────────
  /**
   * "Umsatz" ist der Brutto-Betrag des Produkts, nicht deine Einnahme —
   * die steht unter "Provision". Beides nebeneinander zeigt, wie viel
   * Volumen die Kampagne bewegt und was davon bei dir bleibt.
   */
  function kpis(t) {
    t = t || {};
    var box = function (l, v) {
      return '<div class="gl-arda-kpi"><span>' + esc(l) + '</span><b>' + v + '</b></div>';
    };
    return '<div class="gl-arda-kpis">' +
      box('Verk\u00e4ufe', Number(t.count || 0)) +
      box('davon zugeordnet', Number(t.attributed || 0)) +
      box('Provision', money(t.commission, 'EUR')) +
      box('Umsatz', money(t.revenue, 'EUR')) + '</div>';
  }

  function saleRow(s) {
    var neg = (s.status === 'refund' || s.status === 'chargeback');
    var name = s.product_name || ('Produkt #' + (s.product_id || '?'));
    var meta = [];
    meta.push(esc(String(s.created_at || '').substring(0, 16)));
    meta.push(s.flow_name ? ('Kampagne: ' + esc(s.flow_name)) : 'keiner Kampagne zugeordnet');
    if (neg) meta.push(s.status === 'refund' ? 'R\u00fcckerstattung' : 'R\u00fccklastschrift');
    return '<div class="gl-arda-row' + (neg ? ' neg' : '') + '">' +
      '<div class="t"><b>' + esc(name) + '</b><i>' +
        money(s.commission, s.currency) + '</i></div>' +
      '<div class="m">' + meta.join(' \u00b7 ') + '</div></div>';
  }

  function body(info, sales) {
    var url = (info && info.postback_url) || '';
    var steps = (info && info.steps) || [];
    var list = (sales && sales.sales) || [];

    return '<p class="gl-arda-lead">Diese Adresse tr\u00e4gst du einmalig in deinem ' +
        'Digistore24-Konto ein. Erst danach erf\u00e4hrt der Autoresponder von einem ' +
        'Affiliate-Kauf \u2014 und kann die Verkaufskampagne stoppen, den Kontakt ' +
        'als K\u00e4ufer markieren und die Folgekampagne starten.</p>' +

      '<div class="gl-arda-lbl" style="margin-top:0">Postback-Adresse</div>' +
      '<div class="gl-arda-url"><code id="gl-arda-url">' + esc(url) + '</code>' +
        '<button class="gl-arda-cp" type="button" id="gl-arda-cp">Kopieren</button></div>' +
      '<div class="gl-arda-note">Die Adresse enth\u00e4lt einen Schl\u00fcssel, der nur ' +
        'zu deinem Konto passt. Nicht weitergeben. Unver\u00e4ndert \u00fcbernehmen \u2014 ' +
        'ein Platzhalter, den Digistore24 nicht kennt, macht die ganze Adresse ' +
        'ung\u00fcltig, nicht nur den einen Parameter.</div>' +

      '<div class="gl-arda-lbl">So tr\u00e4gst du sie ein</div>' +
      '<ol class="gl-arda-steps">' +
        steps.map(function (s) { return '<li>' + esc(s) + '</li>'; }).join('') +
      '</ol>' +
      ((info && info.hint) ? '<div class="gl-arda-note">' + esc(info.hint) + '</div>' : '') +

      '<div class="gl-arda-lbl">Letzte 90 Tage</div>' +
      kpis(sales && sales.totals) +

      '<div class="gl-arda-lbl">Verk\u00e4ufe</div>' +
      (list.length
        ? list.map(saleRow).join('')
        : '<div class="gl-arda-empty">Noch kein Verkauf eingegangen. Solange hier ' +
          'nichts steht, ist entweder die Adresse in Digistore24 noch nicht ' +
          'hinterlegt \u2014 oder es gab noch keinen Kauf \u00fcber deinen Link. ' +
          'Ein Verbindungstest z\u00e4hlt hier bewusst nicht mit: er wird erkannt ' +
          'und nicht als Verkauf verbucht.</div>');
  }

  // ── Blatt ────────────────────────────────────────────────────────
  function open() {
    if (document.getElementById('gl-arda-bg')) return;
    if (typeof API === 'undefined' || !API.get) return;
    styles();

    var bg = document.createElement('div');
    bg.className = 'gl-arda-bg';
    bg.id = 'gl-arda-bg';
    bg.innerHTML = '<div class="gl-arda">' +
      '<div class="gl-arda-h"><b>Digistore24 \u2014 Affiliate-Verk\u00e4ufe</b>' +
        '<button class="gl-arda-x" type="button" data-x="1">\u00d7</button></div>' +
      '<div class="gl-arda-b" id="gl-arda-body">' +
        '<p class="gl-arda-lead">Wird geladen\u2026</p></div></div>';
    document.body.appendChild(bg);

    bg.addEventListener('click', function (e) {
      var t = e.target;
      if (t === bg || (t.getAttribute && t.getAttribute('data-x'))) { bg.remove(); return; }
      if (t.id === 'gl-arda-cp') {
        var el = document.getElementById('gl-arda-url');
        copy(el ? el.textContent : '', t);
      }
    });

    // Beide Abrufe parallel: die Adresse ist das Wichtigste, die Liste
    // darf sie nicht aufhalten. Faellt die Liste aus, bleibt der Rest.
    Promise.all([
      Promise.resolve(API.get(EP)).catch(function () { return null; }),
      Promise.resolve(API.get(EP + '/sales?days=90')).catch(function () { return null; })
    ]).then(function (r) {
      if (!bg.parentNode) return;
      var box = document.getElementById('gl-arda-body');
      if (!box) return;
      if (!r[0]) {
        box.innerHTML = '<div class="gl-arda-empty">Bereich gerade nicht erreichbar. ' +
          'Bitte sp\u00e4ter noch einmal versuchen.</div>';
        toast(false, 'Digistore24-Daten nicht abrufbar.');
        return;
      }
      box.innerHTML = body(r[0], r[1]);
    });
  }

  // ── Menuepunkt ───────────────────────────────────────────────────
  function sync() {
    var rail = document.getElementById('gl-ar-rail');
    if (!rail || rail.querySelector('#gl-arda-nav')) return;

    // Der Flex-Abstandhalter ist ein <div>; der Dark-Mode-Knopf enthaelt
    // ein <span> derselben Klasse. Die Einschraenkung trifft den richtigen.
    var spacer = rail.querySelector('div.gl-arn-sp');
    if (!spacer || !spacer.parentNode) return;

    var btn = document.createElement('button');
    btn.className = 'gl-arn-i';
    btn.id = 'gl-arda-nav';
    btn.type = 'button';
    btn.innerHTML = IC_CARD + '<span>Digistore24</span>';
    btn.addEventListener('click', function (e) {
      e.stopPropagation();
      open();
    });

    spacer.parentNode.insertBefore(btn, spacer);
  }

  setInterval(sync, 500);
  sync();
})();
