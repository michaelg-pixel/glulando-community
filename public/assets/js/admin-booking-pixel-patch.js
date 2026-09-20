/**
 * admin-booking-pixel-patch.js v1.0
 * Additive Karte "Meta-Pixel" auf /admin/booking (unterhalb der Tab-Inhalte).
 * Speichert Pixel-ID, Conversion-Event, Wert und Waehrung pro Community.
 * Kein Eingriff in admin-booking.js. Mobil-optimiert.
 */
(function () {
'use strict';
if (window.__glBkPixelAdmin) return;
window.__glBkPixelAdmin = true;

var EVENTS = [
  ['Schedule', 'Schedule (Termin gebucht)'],
  ['Lead', 'Lead'],
  ['Contact', 'Contact'],
  ['CompleteRegistration', 'CompleteRegistration'],
  ['SubmitApplication', 'SubmitApplication']
];
var CURR = ['EUR', 'CHF', 'USD'];

function cardHtml() {
  return '<div class="card" id="gl-bkpx" style="margin-top:18px"><div class="card-body" style="padding:14px">' +
    '<b style="font-size:14.5px">\uD83D\uDCCA Meta-Pixel (Facebook)</b>' +
    '<div style="font-size:12px;color:var(--text-muted);margin-top:3px;line-height:1.5">' +
      'Feuert auf der Buchungsseite ein PageView und auf der Best\u00e4tigungsseite dein Conversion-Event.</div>' +
    '<label class="form-label" style="margin-top:12px">Pixel-ID</label>' +
    '<input class="form-input" id="glpx-id" inputmode="numeric" autocomplete="off" placeholder="z.B. 1234567890123456">' +
    '<div style="display:grid;grid-template-columns:1fr 1fr;gap:10px;margin-top:10px">' +
      '<div><label class="form-label">Event</label><select class="form-select" id="glpx-ev">' +
        EVENTS.map(function (e) { return '<option value="' + e[0] + '">' + e[1] + '</option>'; }).join('') +
      '</select></div>' +
      '<div><label class="form-label">Wert (optional)</label>' +
        '<input class="form-input" id="glpx-val" type="number" min="0" step="0.01" inputmode="decimal" placeholder="0"></div>' +
    '</div>' +
    '<label class="form-label" style="margin-top:10px">W\u00e4hrung</label>' +
    '<select class="form-select" id="glpx-cur">' + CURR.map(function (c) { return '<option>' + c + '</option>'; }).join('') + '</select>' +
    '<button class="btn btn-primary btn-sm" id="glpx-save" style="width:100%;margin-top:14px">\uD83D\uDCBE Pixel speichern</button>' +
    '<div style="font-size:11.5px;color:var(--text-muted);margin-top:8px;line-height:1.55">' +
      'Feld leer lassen = kein Tracking. Bei aktivem Pixel wird die Datenschutzseite der Buchung automatisch angepasst.</div>' +
    '</div></div>';
}

async function load() {
  var r = null;
  try { r = await API.get('/admin/booking/pixel'); } catch (e) { r = null; }
  var p = (r && (r.pixel || (r.data && r.data.pixel))) || null;
  if (!p) return;
  var id = document.getElementById('glpx-id');
  if (!id) return;
  id.value = p.id || '';
  var ev = document.getElementById('glpx-ev');
  if (ev && p.event) ev.value = p.event;
  var val = document.getElementById('glpx-val');
  if (val) val.value = Number(p.value) > 0 ? p.value : '';
  var cur = document.getElementById('glpx-cur');
  if (cur && p.currency) cur.value = p.currency;
}

async function save(btn) {
  var idEl = document.getElementById('glpx-id');
  var raw = (idEl.value || '').replace(/\D/g, '');
  if (raw !== '' && (raw.length < 10 || raw.length > 20)) {
    Toast.error('Pixel-ID muss 10\u201320 Ziffern haben.');
    return;
  }
  btn.disabled = true;
  try {
    var res = await API.post('/admin/booking/pixel', {
      id: raw,
      event: document.getElementById('glpx-ev').value,
      value: parseFloat(document.getElementById('glpx-val').value) || 0,
      currency: document.getElementById('glpx-cur').value
    });
    if (res) {
      idEl.value = raw;
      Toast.success(raw ? 'Pixel gespeichert!' : 'Pixel deaktiviert.');
    } else {
      Toast.error('Speichern fehlgeschlagen.');
    }
  } catch (e) {
    Toast.error('Speichern fehlgeschlagen.');
  } finally {
    btn.disabled = false;
  }
}

function mount() {
  var wrap = document.querySelector('.gl-bkadm');
  var body = document.getElementById('bka-body');
  if (!wrap || !body) return;
  if (document.getElementById('gl-bkpx')) return;
  var host = document.createElement('div');
  host.innerHTML = cardHtml();
  var card = host.firstChild;
  body.parentNode.insertBefore(card, body.nextSibling);
  document.getElementById('glpx-save').onclick = function () { save(this); };
  load();
}

setInterval(function () {
  if (location.pathname.indexOf('/admin/booking') !== 0) return;
  if (typeof API === 'undefined' || typeof Toast === 'undefined') return;
  mount();
}, 800);
})();
