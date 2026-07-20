/**
 * member-diary-space-card.js v1.0 (20.07.2026)
 * Rendert das Erfolgs-Tagebuch (window.GlDiary.render) DIREKT im
 * Space-Content, wenn ein Space per Slug als Tagebuch-Space erkannt wird
 * (Slug enthaelt "tagebuch", "diary" oder "erfolgs"). Analog zu
 * member-fridge-space-card.js.
 *
 * Einrichtung: Admin legt einen Space an, Slug z.B. "erfolgs-tagebuch".
 * Fertig — keine DB-Config noetig.
 */
(function () {
  'use strict';

  function esc(str) {
    if (str == null) return '';
    var d = document.createElement('div');
    d.textContent = String(str);
    return d.innerHTML;
  }

  function isDiarySpace(s) {
    if (!s) return false;
    var slug = (s.slug || '').toLowerCase();
    return /tagebuch|diary|erfolgs/.test(slug);
  }

  function openDiarySpace(item) {
    var ct = document.getElementById('wa-ct');
    if (!ct) return;
    var w = document.getElementById('wa-welcome');
    if (w) w.style.display = 'none';

    var s   = item.raw || {};
    var col = s.color || '#00a884';
    var ico = s.icon || '\uD83D\uDCD3';

    ct.innerHTML =
      '<div class="wa-ct-head"><button class="wa-back" id="gl-dysp-back">&#8592;</button>' +
      '<div class="wa-ct-head-av" style="border-radius:12px;background:' + col + '18;font-size:22px;display:flex;align-items:center;justify-content:center">' + esc(ico) + '</div>' +
      '<div class="wa-ct-head-info"><div class="wa-ct-head-name">' + esc(s.name || 'Erfolgs-Tagebuch') + '</div>' +
      '<div class="wa-ct-head-sub">' + esc(s.description ? s.description : 'T\u00e4glich reflektieren, Muster erkennen') + '</div></div></div>' +
      '<div class="wa-ct-body wfc-scroll" id="gl-dysp-body" style="padding:0">' +
      '<div style="text-align:center;padding:40px;opacity:.45">Lade Tagebuch\u2026</div></div>';

    var back = document.getElementById('gl-dysp-back');
    if (back) back.addEventListener('click', function () {
      var shell = document.getElementById('wa-shell');
      if (shell) shell.classList.remove('wa-show-ct');
    });

    var body = document.getElementById('gl-dysp-body');
    var tries = 0;
    (function mount() {
      if (window.GlDiary && typeof window.GlDiary.render === 'function') {
        window.GlDiary.render(body);
      } else if (tries++ < 25) {
        setTimeout(mount, 120);
      } else if (body) {
        body.innerHTML = '<div style="text-align:center;padding:40px;opacity:.45">Tagebuch konnte nicht geladen werden.</div>';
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
      if (item && item.type === 'space' && isDiarySpace(s)) {
        openDiarySpace(item);
        return;
      }
      _prev.call(WaContent, item);
    };
    console.log('[member-diary-space-card v1.0] hook active');
  }
  waitHook();
})();
