/**
 * member-ar-flows-post-patch.js v1.1 (27.08.2026)
 *
 * v1.1: BUGFIX Fremdzugriff. v1.0 fing JEDEN Klick auf ein Element mit
 *       [data-tog] ab — auch den Schalter in der SEQUENZEN-Liste, der
 *       dasselbe Attribut benutzt. Ein Klick dort schickte eine
 *       Sequenz-Id an /flows/{id}/status und brachte "Kampagne nicht
 *       gefunden." + "Nicht geaendert"; der eigentliche Sequenz-Handler
 *       kam wegen stopPropagation() nie zum Zug. Jetzt wird zusaetzlich
 *       auf die Schalter-Klasse .gl-arf-sw geprueft, die es nur in der
 *       Kampagnenliste gibt (Sequenzen: .gl-ars-sw).
 * v1.0: Der Schalter in der Kampagnenliste schaltete den Status per PATCH.
 *       Das ist aus zwei Gruenden unzuverlaessig: nicht jede Fassung des
 *       API-Clients hat API.patch (dann ist der Aufruf undefined und
 *       scheitert lautlos), und PATCH kommt nicht durch jeden Proxy.
 *       Dieselbe Stelle laeuft jetzt ueber POST /flows/{id}/status —
 *       denselben Controller, anderer Weg.
 *
 * ADDITIV: haengt sich als Klick-Abfang VOR die Liste, statt
 * member-ar-flows.js anzufassen. Muss in scripts.json NACH member-ar-flows.js
 * stehen. Kein MutationObserver.
 */
(function () {
  'use strict';

  var ok  = function (m) { if (typeof Toast !== 'undefined') Toast.success(m); };
  var err = function (m) { if (typeof Toast !== 'undefined') Toast.error(m); };

  async function toggle(btn) {
    var id = btn.getAttribute('data-tog');
    var on = btn.getAttribute('data-on') === '1';
    if (!id) return;

    btn.disabled = true;
    var res = null, msg = '';
    try {
      res = await API.post('/member/autoresponder/flows/' + id + '/status',
        { status: on ? 'paused' : 'active' });
    } catch (e) {
      res = null;
      msg = (e && e.message) ? e.message : '';
    }
    btn.disabled = false;

    // Das Backend lehnt unfertige Kampagnen mit Klartext ab. Den zeigt der
    // API-Client bereits als Toast — hier nur der Notnagel.
    if (!res) { err(msg || 'Nicht ge\u00e4ndert'); return; }
    ok(on ? 'Kampagne pausiert' : 'Kampagne gestartet');

    // Ansicht auffrischen, ohne die Liste neu zu bauen: der Schalter kennt
    // seinen neuen Zustand selbst.
    btn.setAttribute('data-on', on ? '0' : '1');
    btn.classList.toggle('on', !on);
    var card = btn.closest ? btn.closest('.gl-arf-c') : null;
    var badge = card ? card.querySelector('.gl-arf-badge') : null;
    if (badge) {
      badge.textContent = on ? 'Pausiert' : 'Aktiv';
      badge.classList.toggle('on', !on);
      badge.classList.toggle('pa', on);
    }
  }

  // Capture-Phase: der Handler der Liste liegt auf demselben Container und
  // wuerde sonst zusaetzlich seinen PATCH-Weg gehen.
  //
  // WICHTIG: nur Kampagnen-Schalter. [data-tog] allein reicht als Merkmal
  // NICHT — Sequenzen benutzen dasselbe Attribut. Die Klasse .gl-arf-sw
  // gibt es ausschliesslich in member-ar-flows.js.
  document.addEventListener('click', function (e) {
    var t = e.target.closest ? e.target.closest('[data-tog]') : null;
    if (!t) return;
    if (!t.classList || !t.classList.contains('gl-arf-sw')) return;
    e.stopPropagation();
    e.preventDefault();
    toggle(t);
  }, true);
})();
