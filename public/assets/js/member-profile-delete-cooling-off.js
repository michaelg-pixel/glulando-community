/**
 * glulando — Member Profile Delete Modal v1.1 (2026-05-16)
 *
 * v1.1: + Pending-Banner auf /profile Datenschutz-Tab mit In-App Cancel.
 *       Beim Laden der Seite wird /privacy/delete-status abgefragt; wenn
 *       ein 'pending' Eintrag existiert, zeigt ein Banner das geplante
 *       L\u00f6schdatum + einen Cancel-Button. Dieser nutzt POST /privacy/delete-cancel
 *       und umgeht damit den Mail-Bug fuer Newsletter-Unsubscribed-Users.
 *
 * v1.0: Ersetzt nativen confirm() durch klares 7-Tage-Cooling-Off Modal.
 */
(function(){
'use strict';

function fmt(date){
  try { return new Date(date).toLocaleDateString('de-DE'); } catch(e) { return date; }
}

function openModal(){
  if (document.getElementById('gl-del-modal')) return;
  var ov = document.createElement('div');
  ov.id = 'gl-del-modal';
  ov.style.cssText = 'position:fixed;inset:0;background:rgba(0,0,0,.55);z-index:9999;display:flex;align-items:center;justify-content:center;padding:16px;';
  ov.innerHTML =
    '<div style="background:#fff;border-radius:14px;max-width:440px;width:100%;padding:28px 24px;box-shadow:0 20px 48px rgba(0,0,0,.2);">' +
      '<h2 style="margin:0 0 8px;font-size:20px;color:#1e293b;display:flex;align-items:center;gap:8px;">' +
        '<span style="font-size:24px;">\uD83D\uDDD1\uFE0F</span> Datenl\u00f6schung beantragen' +
      '</h2>' +
      '<p style="font-size:14px;color:#475569;line-height:1.6;margin:14px 0 12px;">' +
        'Deine Anfrage wird nach <strong>7 Tagen Cooling-Off-Frist</strong> automatisch ausgef\u00fchrt. ' +
        'Du kannst die Anfrage innerhalb dieser Zeit \u00fcber den Cancel-Link in der Best\u00e4tigungs-Email oder hier im Profil stornieren.' +
      '</p>' +
      '<div style="background:#fef3c7;border-left:3px solid #f59e0b;padding:10px 14px;border-radius:6px;font-size:13px;color:#78350f;margin-bottom:14px;">' +
        '<strong>Was wird gel\u00f6scht:</strong> Posts, Kommentare, Chat-Verl\u00e4ufe, Profil. ' +
        'Steuerlich relevante Daten (Rechnungen) bleiben gem. \u00a7147 AO 10 Jahre erhalten.' +
      '</div>' +
      '<div style="display:flex;gap:8px;justify-content:flex-end;flex-wrap:wrap;">' +
        '<button id="gl-del-cancel" style="padding:10px 18px;border:1px solid #e2e8f0;background:#fff;border-radius:8px;font-weight:600;cursor:pointer;">Abbrechen</button>' +
        '<button id="gl-del-confirm" style="padding:10px 18px;background:#dc2626;color:#fff;border:none;border-radius:8px;font-weight:600;cursor:pointer;">Anfrage absenden</button>' +
      '</div>' +
    '</div>';
  document.body.appendChild(ov);

  function close(){ ov.remove(); }
  ov.addEventListener('click', function(e){ if (e.target === ov) close(); });
  document.getElementById('gl-del-cancel').addEventListener('click', close);

  document.getElementById('gl-del-confirm').addEventListener('click', async function(){
    var btn = this;
    btn.disabled = true;
    btn.textContent = 'Wird gesendet...';
    try {
      var res = await API.post('/privacy/delete-request');
      close();
      if (res) {
        var date = res.scheduled_at ? fmt(res.scheduled_at) : '';
        var msg = 'Anfrage eingegangen. Pr\u00fcfe dein E-Mail-Postfach f\u00fcr den Cancel-Link.';
        if (date) msg += ' Geplantes L\u00f6schdatum: ' + date;
        if (typeof Toast !== 'undefined' && Toast.success) Toast.success(msg);
        renderPendingBanner({ scheduled_at: res.scheduled_at });
      } else {
        if (typeof Toast !== 'undefined' && Toast.error) Toast.error('Anfrage fehlgeschlagen oder bereits offen.');
      }
    } catch (err) {
      close();
      if (typeof Toast !== 'undefined' && Toast.error) Toast.error('Fehler: ' + (err && err.message ? err.message : 'unbekannt'));
    }
  });
}

function renderPendingBanner(req){
  var existing = document.getElementById('gl-del-pending');
  if (existing) existing.remove();
  var btn = document.getElementById('delete-data');
  if (!btn) return;
  var host = btn.closest('.card, .settings-card, section, div') || btn.parentNode;
  if (!host) return;
  var date = req && req.scheduled_at ? fmt(req.scheduled_at) : '';
  var bar = document.createElement('div');
  bar.id = 'gl-del-pending';
  bar.style.cssText = 'margin:12px 0;padding:12px 14px;background:#fef3c7;border:1px solid #fcd34d;border-radius:8px;font-size:13px;color:#78350f;display:flex;align-items:center;gap:10px;flex-wrap:wrap;';
  bar.innerHTML =
    '<span style="font-size:18px;">\u23F3</span>' +
    '<div style="flex:1;min-width:200px;">L\u00f6schanfrage offen. ' +
      (date ? 'Auto-L\u00f6schung am <strong>' + date + '</strong>.' : '') +
    '</div>' +
    '<button id="gl-del-undo" style="padding:8px 14px;background:#16a34a;color:#fff;border:none;border-radius:6px;font-weight:600;cursor:pointer;font-size:13px;">Stornieren</button>';
  host.insertBefore(bar, btn);
  btn.style.display = 'none';

  document.getElementById('gl-del-undo').addEventListener('click', async function(){
    var b = this;
    b.disabled = true;
    b.textContent = 'Wird storniert...';
    try {
      var res = await API.post('/privacy/delete-cancel');
      if (typeof Toast !== 'undefined' && Toast.success) {
        Toast.success(res && res.message ? res.message : 'Anfrage storniert.');
      }
      bar.remove();
      btn.style.display = '';
    } catch (err) {
      b.disabled = false;
      b.textContent = 'Stornieren';
      if (typeof Toast !== 'undefined' && Toast.error) {
        Toast.error('Storno fehlgeschlagen: ' + (err && err.message ? err.message : 'unbekannt'));
      }
    }
  });
}

async function checkPendingOnLoad(){
  try {
    if (typeof API === 'undefined' || !API.get) return;
    var res = await API.get('/privacy/delete-status');
    if (!res || !Array.isArray(res.requests)) return;
    var pending = res.requests.find(function(r){ return r.status === 'pending'; });
    if (pending) renderPendingBanner(pending);
  } catch(e) {}
}

// Click-Handler fuer "Daten loeschen"-Button
document.addEventListener('click', function(e){
  var btn = e.target && e.target.closest && e.target.closest('#delete-data');
  if (!btn) return;
  e.preventDefault();
  e.stopImmediatePropagation();
  openModal();
}, true);

// Pending-Check beim Laden + bei Tab-Wechsel
function init(){
  if (document.getElementById('delete-data')) checkPendingOnLoad();
}
if (document.readyState === 'loading') {
  document.addEventListener('DOMContentLoaded', init);
} else {
  init();
}
// Bei SPA-Navigation neu pruefen
var lastUrl = location.href;
setInterval(function(){
  if (location.href !== lastUrl) {
    lastUrl = location.href;
    setTimeout(init, 300);
  }
}, 500);

})();
