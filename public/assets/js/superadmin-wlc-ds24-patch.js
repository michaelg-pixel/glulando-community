/**
 * glulando.de — superadmin-wlc-ds24-patch.js v1.0 (03.09.2026)
 *
 * DS24-Kauf-Verknuepfung im Lead-Mail-Editor (Sheet aus
 * superadmin-wlc-leadmail.js). Fuegt eine Karte mit drei Feldern ein:
 *   - DS24-Produkt-ID  (Kauf stoppt die Kampagne fuer den Empfaenger)
 *   - Folgekampagne    (Kaeufer wird dort automatisch eingereiht)
 *   - Verzoegerung     (Stunden bis zur ersten Mail der Folgekampagne)
 *
 * BEWUSST ADDITIV: Das Basis-Script wird nicht angefasst. Der Save-Request
 * (POST .../leadmail) wird per fetch-Wrapper um die drei Felder ergaenzt —
 * Import (POST .../leadmail/import) und Status (PATCH /leadmail/{cid})
 * bleiben unberuehrt. Werte kommen aus einem eigenen GET auf denselben
 * Endpoint (liefert campaign + campaigns-Liste, WlcAdminController v1.5).
 * Produkt-IDs werden fail-silent als <datalist> aus
 * /admin/settings/digistore/products-list vorgeschlagen; ohne API-Key
 * bleibt es ein normales Eingabefeld.
 *
 * setInterval-Scan (kein MutationObserver auf body — CPU-Freeze-Learning),
 * gl-Prefix, Touch-Ziele >= 44px, fail-silent.
 */
(function () {
  'use strict';
  if (window.__glWlcDs24Patch) return;
  window.__glWlcDs24Patch = true;

  var BASE = '/api/v1/superadmin/webinars';
  var IN = 'width:100%;padding:11px;border:1px solid #d1d5db;border-radius:9px;font-size:15px;box-sizing:border-box;min-height:44px';
  var LB = 'display:block;font-size:12px;font-weight:700;color:#374151;margin:0 0 5px';

  var loadedFor = 0;      // webinarId, fuer den die Karte bereits gefuellt ist
  var products = null;    // DS24-Produktliste (einmal je Sheet-Session)

  function token() {
    try { if (typeof State !== 'undefined' && State && State.token) return State.token; } catch (e) {}
    try { if (window.Auth && window.Auth.token) return window.Auth.token; } catch (e) {}
    return '';
  }

  function get(path) {
    var h = { 'Accept': 'application/json' };
    var t = token();
    if (t) h['Authorization'] = 'Bearer ' + t;
    return fetch(path, { headers: h, credentials: 'include' })
      .then(function (r) { return r.json(); }).catch(function () { return null; });
  }

  function esc(s) {
    var d = document.createElement('span');
    d.textContent = s == null ? '' : String(s);
    return d.innerHTML.replace(/"/g, '&quot;').replace(/'/g, '&#39;');
  }

  // ── Save-Request ergaenzen ────────────────────────────────────────
  var origFetch = window.fetch;
  window.fetch = function (input, init) {
    try {
      var url = typeof input === 'string' ? input : (input && input.url) || '';
      var method = ((init && init.method) || (input && input.method) || 'GET').toUpperCase();
      if (method === 'POST' && /\/superadmin\/webinars\/\d+\/leadmail$/.test(url)
          && init && typeof init.body === 'string' && document.getElementById('glWlcDs24Prod')) {
        var body = JSON.parse(init.body);
        body.ds24_product_id = (document.getElementById('glWlcDs24Prod').value || '').trim();
        var sel = document.getElementById('glWlcDs24Next');
        body.next_campaign_id = sel ? (parseInt(sel.value, 10) || 0) : 0;
        var dl = document.getElementById('glWlcDs24Delay');
        body.next_campaign_delay_hours = dl ? Math.max(0, parseInt(dl.value, 10) || 0) : 0;
        init.body = JSON.stringify(body);
      }
    } catch (e) { /* fail-silent: Original-Request unveraendert */ }
    return origFetch.apply(this, arguments);
  };

  // ── Karte einbauen ────────────────────────────────────────────────
  function inject() {
    var sheet = document.getElementById('wlcSheet');
    if (!sheet) { loadedFor = 0; return; }

    var landing = document.getElementById('wlcLanding');
    if (!landing) return;

    var pick = document.getElementById('wlcPick');
    var wid = pick ? parseInt(pick.value, 10) : 0;
    if (!wid) return;

    var cardEl = document.getElementById('glWlcDs24Card');
    if (cardEl && loadedFor === wid) return; // schon da und aktuell

    if (!cardEl) {
      cardEl = document.createElement('div');
      cardEl.id = 'glWlcDs24Card';
      cardEl.style.cssText = 'background:#fff;border:1px solid #e5e7eb;border-radius:12px;padding:14px;margin-bottom:12px';
      cardEl.innerHTML =
        '<strong style="display:block;font-size:14px;color:#111827;margin-bottom:10px">' +
        '\uD83D\uDED2 Nach Kauf (Digistore24)</strong>' +
        '<label style="' + LB + '">DS24-Produkt-ID</label>' +
        '<input id="glWlcDs24Prod" list="glWlcDs24List" inputmode="text" autocapitalize="off" ' +
        'spellcheck="false" placeholder="z.\u202FB. 567890" style="' + IN + ';margin-bottom:10px">' +
        '<datalist id="glWlcDs24List"></datalist>' +
        '<label style="' + LB + '">Folgekampagne nach dem Kauf</label>' +
        '<select id="glWlcDs24Next" style="' + IN + ';background:#fff;margin-bottom:10px">' +
        '<option value="0">\u2014 keine \u2014</option></select>' +
        '<label style="' + LB + '">Erste Mail der Folgekampagne nach (Stunden)</label>' +
        '<input id="glWlcDs24Delay" type="number" min="0" max="2160" value="0" style="' + IN + '">' +
        '<p style="font-size:12px;color:#6b7280;line-height:1.5;margin:9px 0 0">' +
        'Kauft ein Empf\u00e4nger dieses Produkt, stoppt seine Sequenz automatisch. ' +
        'Ist eine Folgekampagne gew\u00e4hlt, wird er dort eingereiht \u2014 ' +
        '<strong>0&nbsp;=&nbsp;sofort</strong> (Versandfenster gilt weiterhin), 24&nbsp;=&nbsp;n\u00e4chster Tag. ' +
        'Wird mit \u201eTexte &amp; Einstellungen speichern\u201c mitgespeichert.</p>';

      var landCard = landing.parentElement; // card()-Wrapper des Link-Blocks
      if (landCard && landCard.parentElement) {
        landCard.parentElement.insertBefore(cardEl, landCard.nextSibling);
      } else {
        return;
      }
    }

    loadedFor = wid;
    fillValues(wid);
    fillProducts();
  }

  /** Gespeicherte Werte + Kampagnenliste vom Backend holen. */
  function fillValues(wid) {
    get(BASE + '/' + wid + '/leadmail').then(function (res) {
      if (!res || res.success === false || !res.data) return;
      var d = res.data, c = d.campaign;
      var prod = document.getElementById('glWlcDs24Prod');
      var sel = document.getElementById('glWlcDs24Next');
      var dl = document.getElementById('glWlcDs24Delay');
      if (!prod || !sel || !dl) return;

      var ownId = c ? c.id : 0;
      var opts = '<option value="0">\u2014 keine \u2014</option>';
      (d.campaigns || []).forEach(function (k) {
        if (k.id === ownId) return; // eigene Kampagne nicht anbieten
        var label = (k.name || ('Kampagne ' + k.id)) + (k.webinar ? ' \u00b7 ' + k.webinar : '');
        opts += '<option value="' + k.id + '">' + esc(label) + '</option>';
      });
      sel.innerHTML = opts;

      prod.value = (c && c.ds24_product_id) || '';
      sel.value = String((c && c.next_campaign_id) || 0);
      if (!sel.value) sel.value = '0'; // Ziel geloescht -> sauber auf "keine"
      dl.value = (c && c.next_campaign_delay_hours) || 0;
    });
  }

  /** Produkt-Vorschlaege (fail-silent — ohne API-Key bleibt das Feld manuell). */
  function fillProducts() {
    var list = document.getElementById('glWlcDs24List');
    if (!list) return;
    if (products) { paintProducts(list); return; }
    get('/api/v1/admin/settings/digistore/products-list').then(function (res) {
      if (!res || res.success === false || !res.data || !res.data.products) return;
      products = res.data.products;
      paintProducts(list);
    });
  }

  function paintProducts(list) {
    var html = '';
    (products || []).forEach(function (p) {
      html += '<option value="' + esc(p.product_id) + '">' + esc(p.name || '') + '</option>';
    });
    list.innerHTML = html;
  }

  setInterval(inject, 900);
})();
