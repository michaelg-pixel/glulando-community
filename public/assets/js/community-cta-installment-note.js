/**
 * community-cta-installment-note.js v1.1
 *
 * v1.1: Konkrete Raten statt allgemeinem Hinweis. Ein Betrag, den der Leser
 *       sofort einordnen kann ("4 x 155 EUR"), nimmt die Preishuerde besser
 *       als der blosse Hinweis, dass Raten moeglich sind.
 * v1.0: Initial.
 *
 * Haengt unter den CTA-Button eines Angebots-Posts einen hervorgehobenen
 * Hinweis auf die Ratenzahlung. Rein additiv — community-cta-render.js
 * bleibt unveraendert.
 *
 * WARUM eigener Patch statt neues Feld: der Weg vom wsf_steps-Payload bis
 * zum Button fuehrt durch WsfStepExecutor -> posts.metadata -> PostController
 * (Whitelist) -> Renderer. Ein neues Feld haette drei bestehende Dateien
 * geaendert; der Hinweis haengt aber nur an EINEM Produkt.
 *
 * Trigger: CTA-Link zeigt auf ein DS24-Produkt aus PRODUCTS.
 * Kein Hinweis bei abgelaufenem Angebot (.ccr-expired) — dort gibt es
 * keinen Kauf mehr, ein Ratenhinweis waere irrefuehrend.
 *
 * KEIN MutationObserver auf document.body (CPU-Freeze bei grossen Feeds),
 * stattdessen ein sparsames Intervall mit Guard-Flag pro Wrapper.
 *
 * Raten muessen im DS24-Produkt als Zahlungsplan aktiv sein, sonst zeigt
 * der Hinweis auf eine Option, die im Checkout nicht auftaucht.
 */
(function () {
  'use strict';

  var PRODUCTS = ['528000'];               // Optin Pilot
  var TEXT = 'Auch in Raten: 4 \u00d7 155 \u20ac oder 6 \u00d7 110 \u20ac (netto) \u2014 im Checkout w\u00e4hlbar';

  if (document.getElementById('ccr-inst-css')) return;
  var st = document.createElement('style');
  st.id = 'ccr-inst-css';
  st.textContent =
    '.ccr-inst{display:flex;align-items:center;justify-content:center;gap:7px;' +
    'box-sizing:border-box;width:100%;margin-top:-2px;padding:9px 12px;' +
    'border-radius:10px;border:1px solid rgba(245,158,11,.45);' +
    'background:linear-gradient(135deg,rgba(251,191,36,.16),rgba(249,115,22,.12));' +
    'color:#92400e;font-size:13px;font-weight:700;line-height:1.35;text-align:center}' +
    '.ccr-inst .ccr-inst-i{font-size:15px;line-height:1;flex:0 0 auto}' +
    '@media(prefers-color-scheme:dark){.ccr-inst{color:#fcd34d}}' +
    'body.gl-dark .ccr-inst{color:#fcd34d}' +
    '@media(max-width:640px){.ccr-inst{font-size:12px;padding:8px 10px;gap:6px}}';
  document.head.appendChild(st);

  function isOfferLink(href) {
    var u = String(href || '');
    if (u.indexOf('digistore24.com') < 0 && u.indexOf('checkout-ds24.com') < 0) return false;
    for (var i = 0; i < PRODUCTS.length; i++) {
      if (u.indexOf('/' + PRODUCTS[i]) >= 0) return true;
    }
    return false;
  }

  function apply() {
    var wraps = document.querySelectorAll('.ccr-wrap');
    for (var i = 0; i < wraps.length; i++) {
      var w = wraps[i];
      if (w.querySelector('.ccr-inst')) continue;
      if (w.querySelector('.ccr-expired')) continue;

      var btn = w.querySelector('a.ccr-btn[href]');
      if (!btn || !isOfferLink(btn.getAttribute('href'))) continue;

      var note = document.createElement('div');
      note.className = 'ccr-inst';
      note.setAttribute('role', 'note');
      var ic = document.createElement('span');
      ic.className = 'ccr-inst-i';
      ic.textContent = '\uD83D\uDCB3';
      var tx = document.createElement('span');
      tx.textContent = TEXT;
      note.appendChild(ic);
      note.appendChild(tx);

      if (btn.nextSibling) w.insertBefore(note, btn.nextSibling);
      else w.appendChild(note);
    }
  }

  setInterval(apply, 1200);
  document.addEventListener('DOMContentLoaded', apply);
  setTimeout(apply, 400);
})();
