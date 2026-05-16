/**
 * glulando — Member Profile Export Fix v1.0 (2026-05-16)
 *
 * Fixt drei Probleme im DSGVO-Daten-Export auf /profile:
 *   1. a.click() ohne document.body.appendChild → Chrome blockt silent
 *   2. Kein Loading-Feedback waehrend des API-Calls (kann 2-5s dauern)
 *   3. Kein Error-Handling bei null-Response
 *
 * Operiert ueber Event-Delegation am document — bleibt auch wirksam, wenn
 * /profile mehrfach gerendert wird oder member-profile-tabs-patch.js die
 * Card aus-/einblendet. Markiert den Button mit data-gl-export-fixed, damit
 * der alte Inline-Handler aus member-profile.js neutralisiert wird.
 */
(function(){
'use strict';

function shortDate(){
  var d = new Date();
  return d.getFullYear() + '-' +
    String(d.getMonth()+1).padStart(2,'0') + '-' +
    String(d.getDate()).padStart(2,'0');
}

function downloadJson(data){
  var json = JSON.stringify(data, null, 2);
  var blob = new Blob([json], { type: 'application/json;charset=utf-8' });
  var url  = URL.createObjectURL(blob);
  var a = document.createElement('a');
  a.href = url;
  a.download = 'meine-daten-' + shortDate() + '.json';
  a.style.display = 'none';
  // Wichtig: Anchor MUSS im DOM sein, sonst blockt Chromium den Download.
  document.body.appendChild(a);
  a.click();
  setTimeout(function(){
    try { document.body.removeChild(a); } catch(e){}
    try { URL.revokeObjectURL(url); } catch(e){}
  }, 100);
}

async function handleExport(btn){
  if (btn._glBusy) return;
  btn._glBusy = true;
  var originalText = btn.innerHTML;
  btn.disabled = true;
  btn.innerHTML = '\u23F3 Daten werden gesammelt...';

  try {
    if (typeof Toast !== 'undefined' && Toast.info) {
      Toast.info('Sammle deine Daten...');
    }
    var res = await API.get('/privacy/my-data');
    if (!res) {
      if (typeof Toast !== 'undefined' && Toast.error) {
        Toast.error('Export fehlgeschlagen. Bitte erneut versuchen.');
      }
      return;
    }
    // API.get liefert das data-Feld der Response::success() direkt zurueck.
    downloadJson(res);
    if (typeof Toast !== 'undefined' && Toast.success) {
      Toast.success('Download gestartet (JSON-Datei).');
    }
  } catch (err) {
    console.error('[export-fix]', err);
    if (typeof Toast !== 'undefined' && Toast.error) {
      Toast.error('Fehler beim Export: ' + (err && err.message ? err.message : 'unbekannt'));
    }
  } finally {
    btn.disabled = false;
    btn.innerHTML = originalText;
    btn._glBusy = false;
  }
}

// Capture-Phase, damit wir vor dem alten Inline-Handler greifen.
document.addEventListener('click', function(e){
  var btn = e.target && e.target.closest && e.target.closest('#export-data');
  if (!btn) return;
  if (!btn.dataset.glExportFixed) {
    // Bei erstem Klick: Inline-Handler unschaedlich machen (clone-Trick).
    var clone = btn.cloneNode(true);
    clone.dataset.glExportFixed = '1';
    btn.parentNode.replaceChild(clone, btn);
    btn = clone;
    // Aktuellen Klick neu auf Clone routen
    e.preventDefault();
    e.stopImmediatePropagation();
    handleExport(btn);
    return;
  }
  e.preventDefault();
  e.stopImmediatePropagation();
  handleExport(btn);
}, true);

})();
