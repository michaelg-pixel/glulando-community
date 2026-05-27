/**
 * admin-spaces-webhook-url-patch.js v1.0 (27.05.2026)
 * Fix: Im "Space bearbeiten"-Modal zeigte die DS24-IPN-URL .../digistore
 *      (ohne "24"). Konsistent mit member/features-Webhooks lautet der
 *      korrekte Endpoint .../digistore24/space. Dieser Patch korrigiert die
 *      angezeigte URL + den Kopieren-Button, ohne die grosse admin-spaces.js
 *      anzufassen. Backend-Alias (.../digistore) bleibt aktiv.
 */
(function(){
  const CORRECT = 'https://glulando.de/api/webhooks/digistore24/space';

  function applyFix(inp){
    if(!inp || inp.dataset.ds24Fixed === '1') return;
    inp.value = CORRECT;
    inp.dataset.ds24Fixed = '1';
    const btn = document.getElementById('sp-webhook-copy');
    if(btn){
      btn.onclick = async () => {
        try {
          await navigator.clipboard.writeText(CORRECT);
          if(window.Toast && Toast.success) Toast.success('Webhook-URL kopiert!');
        } catch {
          inp.select();
          try { document.execCommand('copy'); } catch {}
          if(window.Toast && Toast.success) Toast.success('Webhook-URL kopiert!');
        }
      };
    }
  }

  const obs = new MutationObserver(muts => {
    for(const m of muts){
      for(const n of m.addedNodes){
        if(n.nodeType !== 1) continue;
        if(n.id === 'sp-webhook-url'){ applyFix(n); continue; }
        const inp = n.querySelector && n.querySelector('#sp-webhook-url');
        if(inp) applyFix(inp);
      }
    }
  });

  if(document.body){
    obs.observe(document.body, {childList:true, subtree:true});
  } else {
    document.addEventListener('DOMContentLoaded', () => obs.observe(document.body, {childList:true, subtree:true}));
  }
})();
