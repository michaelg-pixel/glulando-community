/**
 * member-ar-flows-delete-patch.js v1.0 (26.08.2026)
 *
 * Kampagnen loeschen. In der Liste fehlte der Weg dafuer komplett — den
 * Endpunkt gab es, nur keinen Knopf.
 *
 * WEG UEBER POST: DELETE kommt nicht durch jeden Proxy, und nicht jede
 * Fassung des API-Clients hat API.delete (dann ist der Aufruf undefined
 * und scheitert lautlos). Deshalb POST /flows/{id}/delete — derselbe
 * Controller, anderer Weg. Dieselbe Ueberlegung wie beim Status-Schalter
 * in member-ar-flows-post-patch.js.
 *
 * ADDITIV: setzt den Knopf per Waechter in jede Karte, statt
 * member-ar-flows.js anzufassen. Kein MutationObserver.
 */
(function () {
  'use strict';

  var ok  = function (m) { if (typeof Toast !== 'undefined') Toast.success(m); };
  var err = function (m) { if (typeof Toast !== 'undefined') Toast.error(m); };

  function styles() {
    if (document.getElementById('gl-arfd-styles')) return;
    var css =
      '.gl-arfd{flex-shrink:0;width:34px;height:34px;border-radius:9px;border:1px solid ' +
        'var(--border,#e2e8f0);background:none;color:#94a3b8;font-size:15px;line-height:1;' +
        'cursor:pointer;font-family:inherit;padding:0;display:flex;align-items:center;' +
        'justify-content:center;margin-top:-2px}' +
      '.gl-arfd:hover{border-color:#dc2626;color:#dc2626}' +
      '.gl-arfd:disabled{opacity:.5;cursor:default}' +
      'body.gl-ar-dark .gl-arfd{border-color:#1e2d4d;color:#64748b}';
    var s = document.createElement('style');
    s.id = 'gl-arfd-styles';
    s.textContent = css;
    document.head.appendChild(s);
  }

  async function remove(btn) {
    var id = btn.getAttribute('data-delflow');
    if (!id) return;
    var card = btn.closest ? btn.closest('.gl-arf-c') : null;
    var nameEl = card ? card.querySelector('.gl-arf-n') : null;
    var name = nameEl ? nameEl.textContent : 'diese Kampagne';

    // Laufende Kontakte verlieren dabei ihren Platz im Ablauf. Das steht
    // in der Frage, sonst wirkt es wie ein reines Aufraeumen.
    if (!confirm('\u201e' + name + '\u201c wirklich l\u00f6schen? ' +
        'Laufende Kontakte werden aus dem Ablauf genommen. ' +
        'Das l\u00e4sst sich nicht r\u00fcckg\u00e4ngig machen.')) return;

    btn.disabled = true;
    var res = null, msg = '';
    try {
      res = await API.post('/member/autoresponder/flows/' + id + '/delete', {});
    } catch (e) {
      res = null;
      msg = (e && e.message) ? e.message : '';
    }
    btn.disabled = false;

    if (!res) { err(msg || 'Kampagne konnte nicht gel\u00f6scht werden'); return; }
    ok('Kampagne gel\u00f6scht');

    // Karte entfernen statt die ganze Liste neu zu bauen — der Nutzer
    // haette sonst kurz eine leere Flaeche vor sich.
    if (card) card.remove();
  }

  /** Waechter: die Liste wird bei jeder Aenderung neu aufgebaut. */
  function watch() {
    var cards = document.querySelectorAll('.gl-arf-c');
    if (!cards.length) return;
    styles();
    for (var i = 0; i < cards.length; i++) {
      var c = cards[i];
      if (c.getAttribute('data-gldel') === '1') continue;
      var id = c.getAttribute('data-id');
      if (!id) continue;
      c.setAttribute('data-gldel', '1');

      var b = document.createElement('button');
      b.type = 'button';
      b.className = 'gl-arfd';
      b.setAttribute('data-delflow', id);
      b.setAttribute('aria-label', 'Kampagne l\u00f6schen');
      b.textContent = '\uD83D\uDDD1';
      c.appendChild(b);
    }
  }

  // Abfangphase: der Klick-Handler der Liste liegt auf dem Container
  // darueber und wuerde sonst zusaetzlich die Buehne oeffnen.
  document.addEventListener('click', function (e) {
    var t = e.target.closest ? e.target.closest('[data-delflow]') : null;
    if (!t) return;
    e.stopPropagation();
    e.preventDefault();
    remove(t);
  }, true);

  setInterval(watch, 900);
})();
