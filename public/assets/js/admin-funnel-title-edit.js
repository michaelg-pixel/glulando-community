/**
 * admin-funnel-title-edit.js v1.0 — Inline-Edit für Funnel-Name
 * Klick auf Titel/Stift-Icon → Input-Feld, Enter/Blur speichert
 */
(function(){
  const orig = Router._routes?.find(r => r.path === '/admin/funnels/:id');
  if (!orig) return;

  // MutationObserver wartet auf fc2-title Element
  let bound = false;
  const obs = new MutationObserver(() => {
    const el = document.getElementById('fc2-title');
    if (!el || bound) return;
    if (el.dataset.editBound) return;
    el.dataset.editBound = '1';
    bound = true;
    setupTitleEdit(el);
  });
  obs.observe(document.body, { childList: true, subtree: true });

  // Cleanup wenn Canvas geschlossen wird
  const origClose = window._fc2TitleObs;
  window._fc2TitleObs = obs;

  function setupTitleEdit(el) {
    el.style.cursor = 'pointer';
    el.title = 'Klicken zum Umbenennen';

    el.addEventListener('click', function(e) {
      e.stopPropagation();
      const currentText = el.textContent.replace(/^✏️\s*/, '').trim();
      startEdit(el, currentText);
    });
  }

  function startEdit(el, currentText) {
    const parent = el.parentElement;
    if (!parent) return;
    
    // Bestehende Styles vom h2 übernehmen
    const cs = getComputedStyle(el);
    
    const input = document.createElement('input');
    input.type = 'text';
    input.value = currentText;
    input.id = 'fc2-title-input';
    input.style.cssText = `
      font-size: 14px;
      font-weight: 600;
      font-family: inherit;
      color: ${cs.color};
      background: transparent;
      border: none;
      border-bottom: 2px solid #6c63ff;
      outline: none;
      padding: 2px 4px;
      min-width: 120px;
      max-width: 300px;
      flex: 1;
    `;

    el.style.display = 'none';
    parent.insertBefore(input, el.nextSibling);
    input.focus();
    input.select();

    let saved = false;

    async function save() {
      if (saved) return;
      saved = true;
      const newTitle = input.value.trim();
      input.remove();
      el.style.display = '';

      if (!newTitle || newTitle === currentText) {
        el.textContent = '✏️ ' + currentText;
        return;
      }

      // Funnel-ID aus URL extrahieren
      const m = location.hash.match(/\/admin\/funnels\/(\d+)/);
      const funnelId = m ? m[1] : null;
      if (!funnelId) {
        el.textContent = '✏️ ' + currentText;
        return;
      }

      try {
        await API.patch('/admin/funnels/' + funnelId, { title: newTitle });
        el.textContent = '✏️ ' + newTitle;
        Toast.success('Funnel umbenannt.');
      } catch (err) {
        el.textContent = '✏️ ' + currentText;
        Toast.error('Umbenennen fehlgeschlagen.');
      }
    }

    input.addEventListener('keydown', function(e) {
      if (e.key === 'Enter') { e.preventDefault(); save(); }
      if (e.key === 'Escape') { saved = true; input.remove(); el.style.display = ''; el.textContent = '✏️ ' + currentText; }
    });
    input.addEventListener('blur', save);
  }

  // Cleanup bei Route-Wechsel
  document.addEventListener('routeChange', () => { bound = false; });
})();
