/**
 * member-ar-mail-ds24-cta-patch.js v1.1.1 (04.09.2026)
 *
 * v1.1.1 — LEERE LISTE: war der Abruf einmal ohne Produkte zurueckgekommen,
 *       oeffnete der zweite Klick eine leere Auswahl statt des Hinweises.
 *       Der Zwischenspeicher gilt jetzt nur als gefuellt, wenn auch
 *       wirklich Produkte drin sind.
 * v1.1 — GILT FUER ALLE DREI MAIL-EDITOREN. Bisher hing die Produktwahl
 *       allein am Kampagnen-Blatt (#f-cta_url). Auf der Sequenzseite und
 *       in der Sequenz-Buehne musste der Bestell-Link weiter von Hand
 *       abgetippt werden — obwohl dort dieselbe Mail entsteht. Statt am
 *       Blatt (.gl-arne-bg) haengt der Waechter deshalb jetzt am Feld
 *       selbst, so wie Spam-Ampel, Vorlagen und Vorschau es auch tun.
 *       Abgedeckt: f-* (Kampagne), sq-* (Sequenz-Buehne),
 *       sqp-* (Sequenzseite).
 *
 * Eigene Digistore24-Produkte MITTEN im Funnel bewerben.
 *
 * BISHER: das Produkt liess sich nur am Anfang einer Kampagne angeben —
 * als Ausloeser ("Kauf ueber Digistore24"). Wer sein Produkt in einer Mail
 * anbieten wollte, musste den Bestell-Link von Hand aus Digistore24 holen
 * und abtippen. Jetzt steht die Produktliste des eigenen Kontos direkt im
 * Mail-Element und setzt Link und Beschriftung.
 *
 * WAS GESPEICHERT WIRD: nichts Eigenes. Der Link landet im vorhandenen
 * Feld cta_url, genau wie eine von Hand eingetippte Adresse. Damit aendert
 * sich am Speicherformat und am Versand nichts.
 *
 * Backend: GET /member/autoresponder/ds24-own/products
 * Kein MutationObserver — Intervall mit Wachflagge am Feld.
 */
(function () {
  'use strict';

  var EP = '/member/autoresponder/ds24-own/products';
  var BUY = 'https://www.digistore24.com/product/';
  var NONE = 'Keine Produkte gefunden. Pr\u00fcfe den API-Schl\u00fcssel im Startelement ' +
    '"Kauf \u00fcber Digistore24".';

  var SETS = [
    { url: 'f-cta_url',   text: 'f-cta_text' },
    { url: 'sq-cta_url',  text: 'sq-cta_text' },
    { url: 'sqp-cta_url', text: 'sqp-cta_text' }
  ];

  var esc = function (s) {
    return String(s == null ? '' : s).replace(/[&<>"]/g, function (c) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c];
    });
  };
  var toast = function (ok, m) {
    if (typeof Toast === 'undefined') return;
    ok ? Toast.success(m) : Toast.error(m);
  };

  var products = null;   // einmal geladen, gilt fuer die ganze Sitzung
  var loading = false;

  function styles() {
    if (document.getElementById('gl-armd-styles')) return;
    var css =
      '.gl-armd{margin:8px 0 2px}' +
      '.gl-armd-btn{width:100%;box-sizing:border-box;border:1px dashed #cbd5e1;background:#fff;' +
        'border-radius:9px;padding:11px 12px;font-size:12.5px;font-weight:700;color:#0f172a;' +
        'cursor:pointer;font-family:inherit;min-height:44px}' +
      '.gl-armd-pick{display:none;margin-top:8px}' +
      '.gl-armd-pick.open{display:block}' +
      '.gl-armd-sel{width:100%;box-sizing:border-box;padding:11px 12px;font-size:16px;' +
        'border:1px solid #e2e8f0;border-radius:9px;background:#fff;color:#1e293b;' +
        'font-family:inherit;min-height:44px}' +
      '.gl-armd-ok{width:100%;margin-top:8px;border:0;background:#0891B2;color:#fff;' +
        'border-radius:9px;padding:11px;font-size:13px;font-weight:700;cursor:pointer;' +
        'font-family:inherit;min-height:44px}' +
      '.gl-armd-note{font-size:11.5px;color:#94a3b8;margin-top:7px;line-height:1.5}' +
      'body.gl-ar-dark .gl-armd-btn,body.gl-ar-dark .gl-armd-sel{background:#0B1220;' +
        'border-color:#1e2d4d;color:#e2e8f0}';
    var s = document.createElement('style');
    s.id = 'gl-armd-styles';
    s.textContent = css;
    document.head.appendChild(s);
  }

  function options() {
    var h = '<option value="">\u2013 Produkt w\u00e4hlen \u2013</option>';
    (products || []).forEach(function (p) {
      var price = (p.price != null)
        ? ' \u2013 ' + Number(p.price).toFixed(2).replace('.', ',') + '\u00a0' +
          esc(p.currency || 'EUR') + (p.is_subscription ? '/Abo' : '')
        : '';
      h += '<option value="' + esc(p.product_id) + '" data-name="' + esc(p.name) + '">' +
        esc(p.name) + price + '</option>';
    });
    return h;
  }

  function render(box) {
    var pick = box.querySelector('.gl-armd-pick');
    var sel = box.querySelector('.gl-armd-sel');
    if (!pick || !sel) return;
    sel.innerHTML = options();
    pick.classList.add('open');
    box.querySelector('.gl-armd-note').textContent =
      'Der Bestell-Link wird als Button unter dem Text eingesetzt.';
  }

  function load(box) {
    var note = box.querySelector('.gl-armd-note');
    if (products && products.length) { render(box); return; }
    // Schon abgerufen, aber es gab nichts: nicht noch einmal fragen, und
    // vor allem keine leere Auswahl aufklappen.
    if (products) { note.textContent = NONE; return; }
    if (loading) { note.textContent = 'Produkte werden geladen\u2026'; return; }

    loading = true;
    note.textContent = 'Produkte werden geladen\u2026';
    Promise.resolve(API.get(EP))
      .then(function (r) {
        loading = false;
        products = (r && r.products) || [];
        if (!box.isConnected) return;   // Blatt inzwischen geschlossen
        if (!products.length) { note.textContent = NONE; return; }
        render(box);
      })
      .catch(function () {
        loading = false;
        if (!box.isConnected) return;
        // Haeufigster Fall: es ist noch gar kein Zugang hinterlegt. Der
        // Weg dorthin steht dabei, sonst sucht man ihn im ganzen Menue.
        note.textContent = 'Kein Digistore24-Zugang hinterlegt. Du verbindest ihn im ' +
          'Startelement "Kauf \u00fcber Digistore24" einer Kampagne.';
      });
  }

  function apply(set, box) {
    var sel = box.querySelector('.gl-armd-sel');
    var pid = sel ? sel.value : '';
    if (!pid) { toast(false, 'Bitte ein Produkt w\u00e4hlen.'); return; }

    var url = document.getElementById(set.url);
    var txt = document.getElementById(set.text);
    if (!url) return;
    url.value = BUY + pid;
    try { url.dispatchEvent(new Event('input', { bubbles: true })); } catch (e) {}

    // Eine vorhandene Beschriftung bleibt: sie ist meist bewusst gewaehlt.
    if (txt && !txt.value.trim()) {
      var opt = sel.options[sel.selectedIndex];
      var name = opt ? (opt.getAttribute('data-name') || '') : '';
      txt.value = name ? ('Jetzt ansehen: ' + name).slice(0, 100) : 'Jetzt ansehen';
      try { txt.dispatchEvent(new Event('input', { bubbles: true })); } catch (e) {}
    }
    toast(true, 'Produkt-Link eingesetzt.');
  }

  /**
   * Der Kasten sitzt VOR der Zeile mit Adresse und Beschriftung — also
   * direkt unter der Ueberschrift "Button (optional)". Dort erklaert er
   * sich selbst; darunter waere er nur ein Knopf ohne Bezug.
   */
  function attach(set) {
    var url = document.getElementById(set.url);
    if (!url || url.getAttribute('data-glmd') === '1') return;
    var row = url.parentNode;
    if (!row || !row.parentNode) return;
    url.setAttribute('data-glmd', '1');
    styles();

    var box = document.createElement('div');
    box.className = 'gl-armd';
    box.innerHTML =
      '<button type="button" class="gl-armd-btn">\uD83D\uDED2 Eigenes Digistore24-Produkt ' +
        'einsetzen</button>' +
      '<div class="gl-armd-pick">' +
        '<select class="gl-armd-sel"></select>' +
        '<button type="button" class="gl-armd-ok">Link \u00fcbernehmen</button>' +
      '</div>' +
      '<div class="gl-armd-note"></div>';
    row.parentNode.insertBefore(box, row);

    // Die Blaetter horchen auf Klicks im ganzen Fenster und wuerden einen
    // Klick hier sonst als "Schliessen" oder "Uebernehmen" deuten.
    box.addEventListener('click', function (e) {
      e.stopPropagation();
      var el = e.target;
      if (!el.classList) return;
      if (el.classList.contains('gl-armd-btn')) {
        var pick = box.querySelector('.gl-armd-pick');
        if (pick.classList.contains('open')) { pick.classList.remove('open'); return; }
        if (typeof API === 'undefined') return;
        load(box);
        return;
      }
      if (el.classList.contains('gl-armd-ok')) apply(set, box);
    });
  }

  setInterval(function () {
    for (var i = 0; i < SETS.length; i++) attach(SETS[i]);
  }, 800);
})();
