/**
 * admin-booking-sameday-patch.js v1.0
 * Checkbox "Keine Buchungen fuer den aktuellen Tag" im Termin-Typ-Modal
 * (Feld no_same_day, BookingController v1.4). Additiv: haengt sich an
 * API.post/API.patch fuer /admin/booking/event-types und ergaenzt das Feld.
 * Kein Eingriff in admin-booking.js. Kein MutationObserver.
 */
(function () {
'use strict';
if (window.__glBkSameDay) return;
window.__glBkSameDay = true;

var editId = null;
var PATH = '/admin/booking/event-types';

function isTypePath(p) { return typeof p === 'string' && p.indexOf(PATH) === 0; }

function wrapApi() {
  if (typeof API === 'undefined' || API.__glBkSd) return;
  if (typeof API.post !== 'function' || typeof API.patch !== 'function') return;
  API.__glBkSd = true;
  var oPost = API.post, oPatch = API.patch;
  function inject(path, body) {
    if (!isTypePath(path) || !body || typeof body !== 'object' || !('availability' in body)) return;
    var cb = document.getElementById('gl-bkm-nsd');
    if (cb && !cb.disabled) body.no_same_day = cb.checked ? 1 : 0;
  }
  API.post = function (path, body) { inject(path, body); return oPost.apply(API, arguments); };
  API.patch = function (path, body) { inject(path, body); return oPatch.apply(API, arguments); };
}

// Merken, welcher Termin-Typ bearbeitet wird (Capture, vor dem Modal-Open)
document.addEventListener('click', function (e) {
  var t = e.target;
  if (!t || !t.closest || !t.closest('.gl-bkadm')) return;
  var ed = t.closest('[data-edit]');
  if (ed) { editId = ed.getAttribute('data-edit'); return; }
  if (t.closest('#bka-new')) editId = null;
}, true);

async function loadState(cb, id) {
  cb.disabled = true;
  var r = null;
  try { r = await API.get(PATH); } catch (e) { r = null; }
  var list = (r && (r.event_types || (r.data && r.data.event_types))) || [];
  var et = list.find(function (x) { return String(x.id) === String(id); });
  if (!document.body.contains(cb)) return; // Modal inzwischen geschlossen
  cb.checked = !!(et && Number(et.no_same_day) === 1);
  cb.disabled = false;
}

function inject() {
  var rng = document.getElementById('bkm-rng');
  if (!rng || document.getElementById('gl-bkm-nsd')) return;
  var grid = rng.parentNode && rng.parentNode.parentNode;
  if (!grid || !grid.parentNode) return;
  var lbl = document.createElement('label');
  lbl.id = 'gl-bkm-nsd-wrap';
  lbl.style.cssText = 'display:flex;align-items:flex-start;gap:9px;margin-top:12px;font-size:13.5px;line-height:1.45;cursor:pointer';
  lbl.innerHTML = '<input type="checkbox" id="gl-bkm-nsd" style="width:18px;height:18px;flex-shrink:0;margin-top:1px">' +
    '<span>Keine Buchungen f\u00fcr den aktuellen Tag' +
    '<span style="display:block;font-size:11.5px;color:var(--text-muted)">Neue Termine sind fr\u00fchestens ab dem n\u00e4chsten Tag buchbar. ' +
    'Bestehende Buchungen bleiben unber\u00fchrt.</span></span>';
  grid.parentNode.insertBefore(lbl, grid.nextSibling);
  var cb = document.getElementById('gl-bkm-nsd');
  // Titel "bearbeiten" = Edit-Modus; sonst Neuanlage (Standard: aus)
  var isEdit = !!editId && /bearbeiten/i.test((document.getElementById('bka-modal') || {}).textContent || '');
  if (isEdit) loadState(cb, editId);
}

setInterval(function () {
  if (location.pathname.indexOf('/admin/booking') !== 0) return;
  wrapApi();
  inject();
}, 400);
})();
