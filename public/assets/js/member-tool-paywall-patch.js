/**
 * member-tool-paywall-patch.js v1.1
 * v1.1: openPaywall + openIframe zusaetzlich global unter window.GlToolPaywall
 *       exponiert, damit andere Module (z.B. der Kursplayer / Orderbump-Banner)
 *       die bestehende DS24-Checkout-Paywall wiederverwenden koennen, statt sie
 *       zu duplizieren. Verhalten der Capture-Klicks unveraendert.
 *
 * Kostenpflichtige Tools (generated_tools.is_paid) fuer Member:
 * - Capture-Click auf .wast-card (vor member-space-tools.js Handler)
 * - GET /tools/{id}/access: erlaubt -> Tool-Overlay mit Token-URL
 *   nicht erlaubt -> Premium-Paywall mit Preis + DS24-Checkout-Button
 * - Kauf: POST /tools/{id}/checkout -> DS24 in neuem Tab
 * Additiv, keine Aenderung an member-space-tools.js.
 */
(function () {
'use strict';

function esc(s) {
  if (s == null) return '';
  var d = document.createElement('div');
  d.textContent = String(s);
  return d.innerHTML;
}

function openIframe(url) {
  var ov = document.createElement('div');
  ov.id = 'gl-tpw-frame';
  ov.style.cssText = 'position:fixed;inset:0;background:rgba(0,0,0,.55);z-index:10000;display:flex;flex-direction:column;padding:0';
  ov.innerHTML =
    '<div style="background:#fff;flex:1;display:flex;flex-direction:column;max-width:640px;width:100%;margin:auto;border-radius:16px;overflow:hidden;max-height:94vh">' +
    '<div style="display:flex;justify-content:flex-end;padding:8px 12px;border-bottom:1px solid #eee">' +
    '<button class="gl-tpw-x" style="background:none;border:none;font-size:1.4rem;cursor:pointer;line-height:1;padding:2px 6px">&#10005;</button></div>' +
    '<iframe src="' + esc(url) + '" style="flex:1;border:none;width:100%"></iframe></div>';
  document.body.appendChild(ov);
  var close = function () { ov.remove(); };
  ov.querySelector('.gl-tpw-x').addEventListener('click', close);
  ov.addEventListener('click', function (e) { if (e.target === ov) close(); });
}

function openPaywall(id, info) {
  info = info || {};
  var price = info.price_eur ? Number(info.price_eur).toFixed(2).replace('.', ',') + ' \u20AC' : '';
  var ov = document.createElement('div');
  ov.id = 'gl-tpw-pay';
  ov.style.cssText = 'position:fixed;inset:0;background:rgba(15,23,42,.75);z-index:10001;display:flex;align-items:center;justify-content:center;padding:1rem;backdrop-filter:blur(3px)';
  ov.innerHTML =
    '<div style="background:linear-gradient(135deg,#0f172a,#1e1b4b);border:1px solid rgba(255,255,255,.14);color:#fff;border-radius:20px;max-width:400px;width:100%;padding:1.6rem 1.3rem;text-align:center;box-shadow:0 20px 60px rgba(0,0,0,.5)">' +
    '<div style="font-size:2.6rem">\uD83D\uDD13</div>' +
    '<h3 style="margin:.5rem 0 .3rem;font-size:1.1rem;color:#fff">Premium-Tool freischalten</h3>' +
    '<p style="margin:0 0 1rem;font-size:.85rem;color:#cbd5e1;line-height:1.5">Einmal kaufen \u2014 unbegrenzt nutzen. Sofortiger Zugriff nach dem Kauf.</p>' +
    (price ? '<div style="font-size:1.7rem;font-weight:800;background:linear-gradient(90deg,#a78bfa,#60a5fa);-webkit-background-clip:text;background-clip:text;color:transparent;margin-bottom:1rem">' + price + '</div>' : '') +
    '<button class="gl-tpw-buy" style="width:100%;padding:.8rem;border:none;border-radius:12px;background:linear-gradient(90deg,#059669,#10b981);color:#fff;font-weight:700;font-size:.95rem;cursor:pointer;min-height:44px;box-shadow:0 6px 18px rgba(16,185,129,.4)">Jetzt freischalten \u2192</button>' +
    '<button class="gl-tpw-refresh" style="width:100%;margin-top:.5rem;padding:.6rem;border:1px solid rgba(255,255,255,.2);border-radius:12px;background:transparent;color:#cbd5e1;font-size:.82rem;cursor:pointer;min-height:44px">Ich habe bereits gekauft \u2014 pr\u00fcfen</button>' +
    '<button class="gl-tpw-x" style="width:100%;margin-top:.35rem;padding:.45rem;border:none;background:none;color:#64748b;font-size:.8rem;cursor:pointer">Schlie\u00dfen</button>' +
    '</div>';
  document.body.appendChild(ov);
  var close = function () { ov.remove(); };
  ov.querySelector('.gl-tpw-x').addEventListener('click', close);
  ov.addEventListener('click', function (e) { if (e.target === ov) close(); });

  ov.querySelector('.gl-tpw-buy').addEventListener('click', function () {
    var b = this; b.disabled = true; b.textContent = '\u23F3 \u00d6ffne Checkout...';
    API.post('/tools/' + id + '/checkout', {}).then(function (r) {
      if (r && r.checkout_url) { window.open(r.checkout_url, '_blank'); b.disabled = false; b.textContent = 'Jetzt freischalten \u2192'; }
      else { b.textContent = r && r.message ? esc(r.message) : 'Fehler'; setTimeout(function(){ b.disabled = false; b.textContent = 'Jetzt freischalten \u2192'; }, 2200); }
    }).catch(function () { b.disabled = false; b.textContent = 'Fehler \u2014 nochmal versuchen'; });
  });

  ov.querySelector('.gl-tpw-refresh').addEventListener('click', function () {
    var b = this; b.textContent = '\u23F3 Pr\u00fcfe...';
    API.get('/tools/' + id + '/access').then(function (r) {
      if (r && r.allowed && r.url) { close(); openIframe(location.origin + r.url); }
      else { b.textContent = 'Noch kein Kauf gefunden \u2014 sp\u00e4ter erneut pr\u00fcfen'; setTimeout(function(){ b.textContent = 'Ich habe bereits gekauft \u2014 pr\u00fcfen'; }, 2500); }
    }).catch(function () { b.textContent = 'Ich habe bereits gekauft \u2014 pr\u00fcfen'; });
  });
}

// v1.1: fuer Wiederverwendung durch andere Module (Kursplayer-Orderbump) global
// bereitstellen. Kein Verhaltenswechsel fuer die bestehenden Card-Klicks.
window.GlToolPaywall = { openPaywall: openPaywall, openIframe: openIframe };

// Capture-Phase: faengt Klicks VOR den Card-Listenern aus member-space-tools.js ab
document.addEventListener('click', function (e) {
  var card = e.target && e.target.closest ? e.target.closest('.wast-card') : null;
  if (!card || !card.dataset.id) return;
  e.stopImmediatePropagation();
  e.preventDefault();
  var id = card.dataset.id;
  API.get('/tools/' + id + '/access').then(function (r) {
    if (r && r.allowed && r.url) openIframe(location.origin + r.url);
    else if (r && r.is_paid) openPaywall(id, r);
    else openIframe(location.origin + '/tool/' + id);
  }).catch(function () {
    openIframe(location.origin + '/tool/' + id);
  });
}, true);

})();
