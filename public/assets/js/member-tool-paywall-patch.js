/**
 * member-tool-paywall-patch.js v1.2
 * v1.2: + PUNKTE-EINLOESUNG. Wenn das Tool einen points_price hat, zeigt die
 *       Paywall zusaetzlich einen "Mit X Punkten freischalten"-Button. Klick ->
 *       POST /tools/{id}/redeem-points -> bei Erfolg oeffnet direkt das Tool.
 *       Button ist deaktiviert + zeigt den Fehlbetrag, wenn der Punktestand
 *       nicht reicht. Reines Punkte-Tool (kein is_paid): Paywall zeigt nur den
 *       Punkte-Button, kein DS24-Kauf.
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
  var isPaid = Number(info.is_paid) === 1;
  var ptsPrice = info.points_price ? Number(info.points_price) : 0;
  var ptsBal = info.points_balance != null ? Number(info.points_balance) : null;
  var canPts = !!info.can_redeem_points;

  // Buy-Button (DS24) nur bei echtem kostenpflichtigem Tool.
  var buyHtml = isPaid
    ? '<button class="gl-tpw-buy" style="width:100%;padding:.8rem;border:none;border-radius:12px;background:linear-gradient(90deg,#059669,#10b981);color:#fff;font-weight:700;font-size:.95rem;cursor:pointer;min-height:44px;box-shadow:0 6px 18px rgba(16,185,129,.4)">Jetzt freischalten \u2192</button>'
    : '';

  // Punkte-Button, wenn ein Punkte-Preis gesetzt ist.
  var ptsHtml = '';
  if (ptsPrice > 0) {
    var ptsLabel = canPts
      ? ('\u2B50 Mit ' + ptsPrice + ' Punkten freischalten')
      : ('\u2B50 ' + ptsPrice + ' Punkte n\u00f6tig' + (ptsBal != null ? ' (du hast ' + ptsBal + ')' : ''));
    ptsHtml =
      '<button class="gl-tpw-pts" ' + (canPts ? '' : 'disabled') + ' style="width:100%;margin-top:' + (isPaid ? '.5rem' : '0') + ';padding:.8rem;border:none;border-radius:12px;background:' +
      (canPts ? 'linear-gradient(90deg,#7c3aed,#a855f7)' : 'rgba(255,255,255,.1)') +
      ';color:' + (canPts ? '#fff' : '#94a3b8') + ';font-weight:700;font-size:.95rem;cursor:' + (canPts ? 'pointer' : 'not-allowed') +
      ';min-height:44px;' + (canPts ? 'box-shadow:0 6px 18px rgba(168,85,247,.4)' : '') + '">' + ptsLabel + '</button>';
  }

  var ov = document.createElement('div');
  ov.id = 'gl-tpw-pay';
  ov.style.cssText = 'position:fixed;inset:0;background:rgba(15,23,42,.75);z-index:10001;display:flex;align-items:center;justify-content:center;padding:1rem;backdrop-filter:blur(3px)';
  ov.innerHTML =
    '<div style="background:linear-gradient(135deg,#0f172a,#1e1b4b);border:1px solid rgba(255,255,255,.14);color:#fff;border-radius:20px;max-width:400px;width:100%;padding:1.6rem 1.3rem;text-align:center;box-shadow:0 20px 60px rgba(0,0,0,.5)">' +
    '<div style="font-size:2.6rem">\uD83D\uDD13</div>' +
    '<h3 style="margin:.5rem 0 .3rem;font-size:1.1rem;color:#fff">Premium-Tool freischalten</h3>' +
    '<p style="margin:0 0 1rem;font-size:.85rem;color:#cbd5e1;line-height:1.5">Einmal freischalten \u2014 unbegrenzt nutzen. Sofortiger Zugriff.</p>' +
    (isPaid && price ? '<div style="font-size:1.7rem;font-weight:800;background:linear-gradient(90deg,#a78bfa,#60a5fa);-webkit-background-clip:text;background-clip:text;color:transparent;margin-bottom:1rem">' + price + '</div>' : '') +
    buyHtml +
    ptsHtml +
    (isPaid ? '<button class="gl-tpw-refresh" style="width:100%;margin-top:.5rem;padding:.6rem;border:1px solid rgba(255,255,255,.2);border-radius:12px;background:transparent;color:#cbd5e1;font-size:.82rem;cursor:pointer;min-height:44px">Ich habe bereits gekauft \u2014 pr\u00fcfen</button>' : '') +
    '<button class="gl-tpw-x" style="width:100%;margin-top:.35rem;padding:.45rem;border:none;background:none;color:#64748b;font-size:.8rem;cursor:pointer">Schlie\u00dfen</button>' +
    '</div>';
  document.body.appendChild(ov);
  var close = function () { ov.remove(); };
  ov.querySelector('.gl-tpw-x').addEventListener('click', close);
  ov.addEventListener('click', function (e) { if (e.target === ov) close(); });

  var buyBtn = ov.querySelector('.gl-tpw-buy');
  if (buyBtn) buyBtn.addEventListener('click', function () {
    var b = this; b.disabled = true; b.textContent = '\u23F3 \u00d6ffne Checkout...';
    API.post('/tools/' + id + '/checkout', {}).then(function (r) {
      if (r && r.checkout_url) { window.open(r.checkout_url, '_blank'); b.disabled = false; b.textContent = 'Jetzt freischalten \u2192'; }
      else { b.textContent = r && r.message ? esc(r.message) : 'Fehler'; setTimeout(function(){ b.disabled = false; b.textContent = 'Jetzt freischalten \u2192'; }, 2200); }
    }).catch(function () { b.disabled = false; b.textContent = 'Fehler \u2014 nochmal versuchen'; });
  });

  // v1.2: Punkte-Einloesung.
  var ptsBtn = ov.querySelector('.gl-tpw-pts');
  if (ptsBtn && canPts) ptsBtn.addEventListener('click', function () {
    var b = this; b.disabled = true; b.textContent = '\u23F3 L\u00f6se ein...';
    API.post('/tools/' + id + '/redeem-points', {}).then(function (r) {
      if (r && r.url) {
        close();
        if (window.showToast) window.showToast(r.message || 'Tool freigeschaltet!', 'success');
        // Punkte-Anzeige aktualisieren, falls vorhanden.
        if (window.MemberPoints && MemberPoints.refresh) { try { MemberPoints.refresh(); } catch (e) {} }
        openIframe(location.origin + r.url);
      } else {
        b.disabled = false; b.textContent = '\u2B50 Mit ' + ptsPrice + ' Punkten freischalten';
        if (window.showToast) window.showToast((r && r.message) || 'Einl\u00f6sung fehlgeschlagen.', 'error');
      }
    }).catch(function (e) {
      b.disabled = false; b.textContent = '\u2B50 Mit ' + ptsPrice + ' Punkten freischalten';
      var msg = (e && e.data && e.data.message) || (e && e.message) || 'Einl\u00f6sung fehlgeschlagen.';
      if (window.showToast) window.showToast(msg, 'error');
    });
  });

  var refreshBtn = ov.querySelector('.gl-tpw-refresh');
  if (refreshBtn) refreshBtn.addEventListener('click', function () {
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
    else if (r && (r.is_paid || r.points_price)) openPaywall(id, r);
    else openIframe(location.origin + '/tool/' + id);
  }).catch(function () {
    openIframe(location.origin + '/tool/' + id);
  });
}, true);

})();
