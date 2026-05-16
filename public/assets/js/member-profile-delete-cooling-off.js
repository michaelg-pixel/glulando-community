/**
 * glulando — Member Profile Delete Modal v1.0 (2026-05-16)
 *
 * Ersetzt den nativen confirm()-Dialog auf dem Datenschutz-Button
 * #delete-data durch ein klares Modal, das den 7-Tage-Cooling-Off
 * korrekt kommuniziert (statt der irrefuehrenden "Alle Daten loeschen?"-
 * Sofortmeldung aus member-profile.js).
 *
 * Faengt den Click in der Capture-Phase, baut Modal, sendet Anfrage,
 * zeigt verstaendlichen Erfolgs-/Fehlertext.
 */
(function(){
'use strict';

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
        'Du erh\u00e4ltst sofort eine Best\u00e4tigungs-Email mit einem <strong>Cancel-Link</strong>, falls du deine Meinung \u00e4nderst.' +
      '</p>' +
      '<div style="background:#fef3c7;border-left:3px solid #f59e0b;padding:10px 14px;border-radius:6px;font-size:13px;color:#78350f;margin-bottom:14px;">' +
        '<strong>Was wird gel\u00f6scht:</strong> Posts, Kommentare, Chat-Verl\u00e4ufe, Profil. ' +
        'Steuerlich relevante Daten (Rechnungen) bleiben gem. \u00a7147 AO 10 Jahre erhalten.' +
      '</div>' +
      '<div style="display:flex;gap:8px;justify-content:flex-end;flex-wrap:wrap;">' +
        '<button id="gl-del-cancel" style="padding:10px 18px;border:1px solid #e2e8f0;background:#fff;border-radius:8px;font-weight:600;cursor:pointer;">Abbrechen</button>' +
        '<button id="gl-del-confirm" style="padding:10px 18px;background:#dc2626;color:#fff;border:none;border-radius:8px;font-weight:600;cursor:pointer;">' +
          'Anfrage absenden' +
        '</button>' +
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
        var date = res.scheduled_at ? new Date(res.scheduled_at).toLocaleDateString('de-DE') : '';
        var msg = 'Anfrage eingegangen. Pr\u00fcfe dein E-Mail-Postfach f\u00fcr den Cancel-Link.';
        if (date) msg += ' Geplantes L\u00f6schdatum: ' + date;
        if (typeof Toast !== 'undefined' && Toast.success) Toast.success(msg);
      } else {
        if (typeof Toast !== 'undefined' && Toast.error) Toast.error('Anfrage fehlgeschlagen oder bereits offen.');
      }
    } catch (err) {
      close();
      if (typeof Toast !== 'undefined' && Toast.error) Toast.error('Fehler: ' + (err && err.message ? err.message : 'unbekannt'));
    }
  });
}

document.addEventListener('click', function(e){
  var btn = e.target && e.target.closest && e.target.closest('#delete-data');
  if (!btn) return;
  // Inline-Handler aus member-profile.js stoppen (nativer confirm + alte Toast)
  e.preventDefault();
  e.stopImmediatePropagation();
  openModal();
}, true);

})();
