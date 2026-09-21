/**
 * booking-pixel.js v1.1 — Meta-Pixel Conversion auf der Buchungsseite /termin/{slug}
 * Die Seiten-Shell liefert die Konfiguration (window.GL_BK_PIXEL). Das Meta-Snippet
 * selbst laedt erst nach Einwilligung; bis dahin existiert window.fbq nicht.
 * Diese Datei feuert das Conversion-Event, sobald die Buchungsbestaetigung (.bk-ok)
 * sichtbar ist UND der Pixel geladen wurde. Ohne Einwilligung wird nichts gesendet.
 * v1.1: bricht nicht mehr beim Laden ab, wenn fbq fehlt (Einwilligung kommt spaeter).
 * Kein MutationObserver — setInterval mit Guard, Auto-Stop nach 30 Min.
 */
(function () {
  'use strict';
  var p = window.GL_BK_PIXEL;
  if (!p || !p.id) return;
  if (window.__glBkPixelFired) return;

  var STD = ['Schedule', 'Lead', 'Contact', 'CompleteRegistration', 'SubmitApplication'];
  var started = Date.now();

  var iv = setInterval(function () {
    if (Date.now() - started > 1800000) { clearInterval(iv); return; }
    if (!document.querySelector('#bk-app .bk-ok')) return;
    // Ohne Einwilligung ist fbq nicht geladen: nichts senden, weiter warten
    if (typeof window.fbq !== 'function') return;
    clearInterval(iv);
    if (window.__glBkPixelFired) return;
    window.__glBkPixelFired = true;

    var data = {};
    if (p.value && Number(p.value) > 0) {
      data.value = Number(p.value);
      data.currency = p.currency || 'EUR';
    }
    try {
      if (STD.indexOf(p.event) > -1) window.fbq('track', p.event, data);
      else window.fbq('trackCustom', p.event, data);
    } catch (e) { /* fail-silent */ }
  }, 600);
})();
