/**
 * glulando.de — Admin Integrations: Shared-from-other-Community Display v1.0
 *
 * Markiert Integrationen, die aus einer anderen Community des selben Owners
 * "geteilt" wurden, mit einem Badge + Hinweis. Edit/Test/Delete werden
 * ausgeblendet — die Quelle ist die einzige bearbeitbare Stelle.
 *
 * Backend liefert pro Card:
 *   is_shared_from_other: true
 *   shared_from: { webapp_id, name, subdomain }
 *
 * UX:
 *   - Subtiler Hinweis-Streifen mit Quell-Community
 *   - "Bearbeiten in <Name>" Button switcht Kontext + navigiert
 */
(function () {
  'use strict';

  const PATCHED = 'data-shared-other-patched';

  function injectStyles() {
    if (document.getElementById('int-shared-other-styles')) return;
    const s = document.createElement('style');
    s.id = 'int-shared-other-styles';
    s.textContent = `
      .int-shared-from{display:flex;align-items:center;gap:8px;margin-top:10px;padding:8px 10px;
        background:rgba(99,102,241,.08);border:1px dashed rgba(99,102,241,.35);
        border-radius:8px;font-size:12px;color:var(--text);line-height:1.4;}
      .int-shared-from .int-shared-icon{flex-shrink:0;font-size:14px;}
      .int-shared-from .int-shared-text{flex:1;min-width:0;}
      .int-shared-from .int-shared-text strong{display:block;font-weight:600;color:var(--text);}
      .int-shared-from .int-shared-text span{color:var(--text-muted);font-size:11px;}
      .int-shared-from .int-shared-go{flex-shrink:0;background:#6366f1;color:#fff;border:none;
        padding:6px 10px;border-radius:6px;font-size:11px;font-weight:600;cursor:pointer;
        white-space:nowrap;transition:background .15s;}
      .int-shared-from .int-shared-go:hover{background:#4f46e5;}
      .int-shared-from .int-shared-go:disabled{opacity:.5;cursor:wait;}
      .card.int-card-shared{opacity:.92;}
      .card.int-card-shared .edit-int,
      .card.int-card-shared .test-int,
      .card.int-card-shared .del-int,
      .card.int-card-shared .int-share-row{display:none !important;}
      @media(max-width:480px){
        .int-shared-from{flex-wrap:wrap;}
        .int-shared-from .int-shared-go{width:100%;margin-top:4px;}
      }
    `;
    document.head.appendChild(s);
  }

  let cachedData = null;
  let cacheTime = 0;
  let inflight = null;

  async function getData() {
    const now = Date.now();
    if (cachedData && (now - cacheTime) <= 5000) return cachedData;
    if (inflight) return inflight;
    inflight = (async () => {
      try {
        const res = await API.get('/admin/integrations');
        cachedData = res?.integrations || [];
        cacheTime = Date.now();
        return cachedData;
      } catch (e) { return cachedData || []; }
      finally { inflight = null; }
    })();
    return inflight;
  }

  function findId(card) {
    const btn = card.querySelector('[data-id].edit-int, [data-id].test-int, [data-id].del-int');
    return btn ? parseInt(btn.dataset.id, 10) : null;
  }

  async function patchCard(card) {
    if (card.hasAttribute(PATCHED)) return;
    const id = findId(card);
    if (!id) return;
    card.setAttribute(PATCHED, '1');

    const items = await getData();
    const item = items.find(x => x.id === id);
    if (!item || !item.is_shared_from_other || !item.shared_from) return;

    card.classList.add('int-card-shared');

    const body = card.querySelector('.card-body');
    if (!body) return;
    if (body.querySelector('.int-shared-from')) return;

    const src = item.shared_from;
    const row = document.createElement('div');
    row.className = 'int-shared-from';
    row.innerHTML = `
      <span class="int-shared-icon">\ud83d\udd17</span>
      <div class="int-shared-text">
        <strong>Geteilt aus "${escapeHtml(src.name || 'andere Community')}"</strong>
        <span>Aktiv in dieser Community. Bearbeiten nur in der Quell-Community moeglich.</span>
      </div>
      <button class="int-shared-go" type="button">Verwalten \u2192</button>
    `;
    body.appendChild(row);

    row.querySelector('.int-shared-go').addEventListener('click', async (ev) => {
      const btn = ev.currentTarget;
      btn.disabled = true;
      try {
        await API.post('/admin/switch-context', { webapp_id: src.webapp_id });
        if (typeof Toast !== 'undefined') Toast.success('Wechsel zu "' + src.name + '"...');
        setTimeout(() => {
          if (typeof Router !== 'undefined') Router.navigate('/admin/integrations');
          else location.hash = '#/admin/integrations';
          location.reload();
        }, 300);
      } catch (e) {
        btn.disabled = false;
        if (typeof Toast !== 'undefined') Toast.error('Wechsel fehlgeschlagen.');
      }
    });
  }

  function escapeHtml(s) {
    return String(s || '').replace(/[&<>"']/g, (c) => ({
      '&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'
    }[c]));
  }

  function isOnPage() {
    const h = location.hash || '';
    const p = location.pathname || '';
    return h.includes('/admin/integrations') || p.includes('/admin/integrations');
  }

  function scan() {
    if (!isOnPage()) return;
    document.querySelectorAll('#int-tab-content .card').forEach((c) => {
      if (!c.querySelector('.edit-int, .test-int')) return;
      patchCard(c);
    });
  }

  let scanTimer = null;
  function scheduleScan() {
    if (scanTimer) return;
    scanTimer = setTimeout(() => { scanTimer = null; scan(); }, 100);
  }

  function init() {
    injectStyles();
    scan();
    const obs = new MutationObserver(scheduleScan);
    obs.observe(document.body, { childList: true, subtree: true });
    window.addEventListener('hashchange', () => { cachedData = null; setTimeout(scan, 200); });
    window.addEventListener('popstate', () => { cachedData = null; setTimeout(scan, 200); });
  }

  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init);
  else init();
})();
