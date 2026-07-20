/**
 * member-fridge-space-card.js v1.0 (19.07.2026)
 *
 * Rendert den Kuehlschrank-Check (window.FridgeScan.render) DIREKT im
 * Space-Content, wenn ein Space per Slug als Fridge-Space erkannt wird
 * (Slug enthaelt "kuehlschrank" oder "fridge"). Analog zur "tools-"-Slug-
 * Konvention in member-space-tools.js.
 *
 * Haengt sich NACH member-space-tools.js in WaContent.open ein, damit dieser
 * Wrapper zuerst laeuft und den Fridge-Space vor der Tools-Probe abfaengt.
 *
 * Einrichtung: Admin legt einen Space an (beliebiger Typ), Slug z.B.
 * "kuehlschrank-check". Fertig — kein DB-Config noetig.
 */
(function () {
  'use strict';

  function esc(str) {
    if (str == null) return '';
    var d = document.createElement('div');
    d.textContent = String(str);
    return d.innerHTML;
  }

  function isFridgeSpace(s) {
    if (!s) return false;
    var slug = (s.slug || '').toLowerCase();
    return /kuehlschrank|kuhlschrank|fridge/.test(slug);
  }

  function openFridgeSpace(item) {
    var ct = document.getElementById('wa-ct');
    if (!ct) return;
    var w = document.getElementById('wa-welcome');
    if (w) w.style.display = 'none';

    var s   = item.raw || {};
    var col = s.color || '#10B981';
    var ico = s.icon || '\uD83E\uDD57';

    ct.innerHTML =
      '<div class="wa-ct-head"><button class="wa-back" id="fsp-back">&#8592;</button>' +
      '<div class="wa-ct-head-av" style="border-radius:12px;background:' + col + '18;font-size:22px;display:flex;align-items:center;justify-content:center">' + esc(ico) + '</div>' +
      '<div class="wa-ct-head-info"><div class="wa-ct-head-name">' + esc(s.name || 'K\u00fchlschrank-Check') + '</div>' +
      '<div class="wa-ct-head-sub">' + esc(s.description ? s.description : 'Fotografiere deinen K\u00fchlschrank') + '</div></div></div>' +
      '<div class="wa-ct-body wfc-scroll" id="fsp-body" style="padding:0">' +
      '<div style="text-align:center;padding:40px;opacity:.45">Lade K\u00fchlschrank-Check\u2026</div></div>';

    document.getElementById('fsp-back')?.addEventListener('click', function () {
      document.getElementById('wa-shell')?.classList.remove('wa-show-ct');
    });

    var body = document.getElementById('fsp-body');
    var tries = 0;
    (function mount() {
      if (window.FridgeScan && typeof window.FridgeScan.render === 'function') {
        window.FridgeScan.render(body);
      } else if (tries++ < 25) {
        setTimeout(mount, 120);
      } else if (body) {
        body.innerHTML = '<div style="text-align:center;padding:40px;opacity:.45">K\u00fchlschrank-Check konnte nicht geladen werden.</div>';
      }
    })();
  }

  function waitHook() {
    if (typeof WaContent === 'undefined' || !WaContent.open) {
      return setTimeout(waitHook, 200);
    }
    var _prev = WaContent.open;
    WaContent.open = function (item) {
      var s = item && item.raw ? item.raw : null;
      if (item && item.type === 'space' && isFridgeSpace(s)) {
        openFridgeSpace(item);
        return;
      }
      _prev.call(WaContent, item);
    };
    console.log('[member-fridge-space-card v1.0] hook active');
  }
  waitHook();
})();
