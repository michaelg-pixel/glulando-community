/**
 * member-ar-flows-top-mobile-patch.js v1.0 (27.08.2026)
 *
 * Nur CSS, kein Verhalten.
 *
 * PROBLEM: .gl-arf-top ist eine einzige Flex-Zeile. Darin sitzen der
 * Zaehler ("1 Kampagne"), zwei nachtraeglich eingehaengte Knoepfe
 * (KI-Funnel aus member-ar-ai-funnel.js, Dauer-Kampagne aus
 * member-ar-year-funnel.js) und "+ Neue Kampagne". Auf dem Handy passt
 * das nicht nebeneinander: der Zaehler bricht auf zwei Zeilen um und der
 * letzte Knopf laeuft aus dem Bild.
 *
 * LOESUNG: unter 640px bekommt der Zaehler eine eigene Zeile, die Knoepfe
 * teilen sich die naechste. Kein Ueberschreiben fremder Funktionen —
 * dadurch bleibt der Waechter in year-funnel.js unberuehrt.
 *
 * Zusaetzlich Luft unter den Formularkarten: der feste Dashboard-Knopf
 * und die Hermes-Blase liegen ueber dem unteren Bildrand und verdeckten
 * sonst die letzten Felder.
 */
(function () {
  'use strict';

  if (document.getElementById('gl-arftm-styles')) return;

  var css =
    '@media(max-width:640px){' +
      '.gl-arf-top{flex-wrap:wrap;align-items:stretch;gap:8px}' +
      '.gl-arf-top>.gl-ar-note{flex:1 0 100%;order:-1;margin:0}' +
      '.gl-arf-top button{flex:1 1 calc(50% - 4px);min-width:0;margin-right:0;' +
        'white-space:nowrap;overflow:hidden;text-overflow:ellipsis;' +
        'padding:10px 8px;font-size:12.5px}' +
      '.gl-aryf-box,.gl-arf-form{margin-bottom:96px}' +
    '}';

  var s = document.createElement('style');
  s.id = 'gl-arftm-styles';
  s.textContent = css;
  (document.head || document.documentElement).appendChild(s);
})();
