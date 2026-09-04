/**
 * member-ar-mail-ds24-cta-patch.js v1.0 (04.09.2026)
 *
 * Eigene Digistore24-Produkte MITTEN im Funnel bewerben.
 *
 * BISHER: das Produkt liess sich nur am Anfang einer Kampagne angeben —
 * als Ausloeser ("Kauf ueber Digistore24"). Wer sein Produkt in einer Mail
 * anbieten wollte, musste den Bestell-Link von Hand aus Digistore24 holen
 * und abtippen. Jetzt steht die Produktliste des eigenen Kontos direkt im
 * Mail-Element und setzt Link und Beschriftung.
 *
 * WARUM EIN WAECHTER UND KEINE HUELLE UM DEN EDITOR: member-ar-node-editor.js
 * traegt alle Knotentypen in einer Datei. Eine Huelle um open() muesste das
 * ganze Mail-Blatt nachbauen, um ein Feld zu ergaenzen. Der Waechter wartet
 * stattdessen auf ein offenes Blatt mit dem Feld #f-cta_url und haengt sich
 * daran — der Editor selbst bleibt unberuehrt.
 *
 * WAS GESPEICHERT WIRD: nichts Eigenes. Der Link landet in config.cta_url,
 * genau wie eine von Hand eingetippte Adresse. Damit aendert sich am
 * Speicherformat und am Versand nichts.
 *
 * Backend: GET /member/autoresponder/ds24-own/products
 * Kein MutationObserver — Intervall mit Wachflagge.
 */
(function () {
  'use strict';

  var EP = '/member/autoresponder/ds24-own/products';
  var BUY = 'https://www.digistore24.com/product/';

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
        'font-family:inherit}' +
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

  function load(box) {
    var note = box.querySelector('.gl-armd-note');
    if (products) { render(box); return; }
    if (loading) return;
    loading = true;
    note.textContent = 'Produkte werden geladen\u2026';
    Promise.resolve(API.get(EP))
      .then(function (r) {
        loading = false;
        products = (r && r.products) || [];
        if (!products.length) {
          note.textContent = 'Keine Produkte gefunden. Pr\u00fcfe den API-Schl\u00fcssel ' +
            'im Startelement "Kauf \u00fcber Digistore24".';
          return;
        }
        render(box);
      })
      .catch(function () {
        loading = false;
        // Haeufigster Fall: es ist noch gar kein Zugang hinterlegt. Der
        // Weg dorthin steht dabei, sonst sucht man ihn im ganzen Menue.
        note.textContent = 'Kein Digistore24-Zugang hinterlegt. Du verbindest ihn im ' +
          'Startelement "Kauf \u00fcber Digistore24".';
      });
  }

  function render(box) {
    var pick = box.querySelector('.gl-armd-pick');
    var sel = box.querySelector('.gl-armd-sel');
    sel.innerHTML = options();
    pick.classList.add('open');
    box.querySelector('.gl-armd-note').textContent =
      'Der Bestell-Link wird als Button unter dem Text eingesetzt.';
  }

  function apply(bg, box) {
    var sel = box.querySelector('.gl-armd-sel');
    var pid = sel ? sel.value : '';
    if (!pid) { toast(false, 'Bitte ein Produkt w\u00e4hlen.'); return; }

    var url = bg.querySelector('#f-cta_url');
    var txt = bg.querySelector('#f-cta_text');
    if (!url) return;
    url.value = BUY + pid;
    // Eine vorhandene Beschriftung bleibt: sie ist meist bewusst gewaehlt.
    if (txt && !txt.value.trim()) {
      var opt = sel.options[sel.selectedIndex];
      var name = opt ? (opt.getAttribute('data-name') || '') : '';
      txt.value = name ? ('Jetzt ansehen: ' + name).slice(0, 100) : 'Jetzt ansehen';
    }
    toast(true, 'Produkt-Link eingesetzt.');
  }

  function inject(bg) {
    var url = bg.querySelector('#f-cta_url');
    if (!url) return;                         // kein Mail-Blatt
    if (bg.querySelector('.gl-armd')) return; // schon da
    var row = url.closest ? url.closest('.gl-arne-two') : null;
    if (!row || !row.parentNode) return;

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

    box.addEventListener('click', function (e) {
      var el = e.target;
      if (el.classList.contains('gl-armd-btn')) {
        var pick = box.querySelector('.gl-armd-pick');
        if (pick.classList.contains('open')) { pick.classList.remove('open'); return; }
        load(box);
        return;
      }
      if (el.classList.contains('gl-armd-ok')) apply(bg, box);
    });
  }

  setInterval(function () {
    if (typeof API === 'undefined') return;
    var sheets = document.querySelectorAll('.gl-arne-bg');
    for (var i = 0; i < sheets.length; i++) inject(sheets[i]);
  }, 800);
})();
