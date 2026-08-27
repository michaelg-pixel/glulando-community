/**
 * member-ar-contact-delete-patch.js v1.0 (27.08.2026)
 *
 * Loeschen eines einzelnen Kontakts im Detail-Sheet.
 *
 * WARUM ALS PATCH: member-autoresponder-detail.js bleibt unveraendert.
 * Statt in die Datei zu schreiben, wird open() umhuellt — die Nummer des
 * Kontakts steht dort ohnehin im Aufruf, sie muss nicht aus dem DOM
 * geraten werden.
 *
 * WARUM UNTEN UND UNAUFFAELLIG: Loeschen ist endgueltig. Es steht nicht
 * neben den Statusknoepfen, damit es niemand im Vorbeitippen trifft.
 * Abmelden bleibt der Normalfall, Loeschen ist die Ausnahme fuer eine
 * Auskunfts- oder Loeschanfrage nach Art. 17 DSGVO.
 *
 * Backend: POST /member/autoresponder/contacts/{id}/delete
 */
(function () {
  'use strict';

  var wrapped = false;

  function styles() {
    if (document.getElementById('gl-ardx-styles')) return;
    var s = document.createElement('style');
    s.id = 'gl-ardx-styles';
    s.textContent =
      '.gl-ardx{margin-top:22px;padding-top:14px;border-top:1px solid var(--border,#e5e7eb)}' +
      '.gl-ardx button{width:100%;padding:11px;border-radius:9px;background:none;' +
        'border:1px solid #fecaca;color:#dc2626;font-size:12.5px;font-weight:600;' +
        'cursor:pointer;font-family:inherit}' +
      '.gl-ardx button[disabled]{opacity:.55;cursor:default}' +
      '.gl-ardx p{margin:8px 0 0;font-size:11px;line-height:1.5;color:var(--text-muted,#94a3b8)}';
    document.head.appendChild(s);
  }

  function inject(id, onChange) {
    var bodies = document.querySelectorAll('.gl-ard-bg .gl-ard-b');
    var body = bodies.length ? bodies[bodies.length - 1] : null;
    if (!body || body.querySelector('.gl-ardx')) return;
    styles();

    var box = document.createElement('div');
    box.className = 'gl-ardx';
    box.innerHTML = '<button type="button">Kontakt endg\u00fcltig l\u00f6schen</button>' +
      '<p>Entfernt den Kontakt mitsamt Merkmalen und laufenden Automationen. ' +
      'Zum reinen Beenden des Versands reicht <b>Abgemeldet</b>.</p>';
    body.appendChild(box);

    var btn = box.querySelector('button');
    btn.onclick = async function () {
      if (!confirm('Diesen Kontakt endg\u00fcltig l\u00f6schen? Das l\u00e4sst sich nicht ' +
                   'r\u00fcckg\u00e4ngig machen.')) return;
      btn.disabled = true;
      btn.textContent = 'Wird gel\u00f6scht\u2026';
      var r = null;
      try { r = await API.post('/member/autoresponder/contacts/' + id + '/delete', {}); }
      catch (e) { r = null; }
      if (!r) {
        btn.disabled = false;
        btn.textContent = 'Kontakt endg\u00fcltig l\u00f6schen';
        if (typeof Toast !== 'undefined') Toast.error('Kontakt konnte nicht gel\u00f6scht werden.');
        return;
      }
      if (typeof Toast !== 'undefined') Toast.success('Kontakt gel\u00f6scht.');
      var bg = box.closest('.gl-ard-bg');
      if (bg) bg.remove();
      if (typeof onChange === 'function') onChange();
    };
  }

  function wrap() {
    if (wrapped) return;
    var D = window.GLAutoresponderDetail;
    if (!D || typeof D.open !== 'function') return;
    wrapped = true;

    var orig = D.open;
    D.open = function (id, onChange) {
      var p = orig(id, onChange);
      // open() zeichnet das Sheet erst nach dem Laden — deshalb an das
      // Versprechen haengen und zusaetzlich einmal nachfassen, falls eine
      // aeltere Fassung nichts zurueckgibt.
      if (p && typeof p.then === 'function') {
        p.then(function () { inject(id, onChange); });
      }
      setTimeout(function () { inject(id, onChange); }, 700);
      return p;
    };
  }

  var t = setInterval(function () { wrap(); if (wrapped) clearInterval(t); }, 400);
  wrap();
})();
