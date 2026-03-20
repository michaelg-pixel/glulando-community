/**
 * admin-funnel-push-api-fix.js v1.0
 * FIX: Push-Panel API-Pfade korrigieren
 * GlPush.stats() + GlPush.testPush() statt API.get('/push/stats')
 * Wird NACH admin-funnel-panels-v2.js geladen.
 */
(function(){
'use strict';
if(!window.GlPush) return; // push-notifications.js nicht geladen

// Monkey-patch: Stats im Push-Panel aktualisieren wenn Panel oeffnet
const origClick = document.onclick;
document.addEventListener('click', function patchPushStats(e){
  const node = e.target.closest('.fc2-node');
  if(!node || node.dataset.stype !== 'push') return;
  // Warte bis Panel gerendert
  setTimeout(()=>{
    const el = document.querySelector('#pv2-sub-count');
    if(!el || el.textContent !== '...') return;
    // Stats via GlPush laden (korrekte Admin-Route)
    GlPush.stats().then(r => {
      if(el) el.textContent = r?.subscribers ?? 0;
    }).catch(()=> { if(el) el.textContent = '?'; });
  }, 300);
});

// Override: Test-Push Button mit GlPush.testPush
document.addEventListener('click', function patchPushTest(e){
  if(!e.target.matches('#pv2-push-test')) return;
  e.stopImmediatePropagation();
  e.preventDefault();

  const btn = e.target;
  if(btn.disabled) return;
  const orig = btn.textContent;
  btn.textContent = '\u23F3 Sende...';
  btn.disabled = true;

  const title = document.querySelector('#pv2-pushtitle')?.value || 'Test Push';
  const body  = document.querySelector('#pv2-pushbody')?.value || 'Push-Test vom Funnel Builder';
  const url   = document.querySelector('#pv2-pushurl')?.value || '/';
  const image = document.querySelector('#pv2-pushimage')?.value || '';
  const payload = { title, body, url };
  if(image) payload.image = image;

  GlPush.testPush(payload).then(r => {
    const sent = r?.sent ?? 0;
    if(window.Toast) Toast.success('\u2705 Test-Push gesendet (' + sent + ' Geraet' + (sent!==1?'e':'') + ').');
  }).catch(err => {
    if(window.Toast) Toast.error('Push-Test fehlgeschlagen: ' + (err.message || 'Fehler'));
  }).finally(() => {
    btn.textContent = orig;
    btn.disabled = false;
  });
}, true); // capture phase to override panels-v2

})();
