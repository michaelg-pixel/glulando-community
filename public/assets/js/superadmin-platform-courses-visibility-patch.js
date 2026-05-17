/**
 * superadmin-platform-courses-visibility-patch.js v1.1
 *
 * v1.1: Bugfix - 'pc-edit' Selektor war zu generisch und injizierte das
 *       Auge auch auf anderen Admin-Seiten (z.B. Affiliate-Produkte).
 *       Jetzt strikt: URL muss '/superadmin/platform-courses' enthalten
 *       UND Button muss im '#pc-list'-Container liegen.
 * v1.0: Initial
 *
 * Ergaenzt die "Globale Kurse"-Seite um einen "Sichtbarkeit"-Button
 * pro Kurs-Karte + Modal zum Auswaehlen welche Tenants den Kurs sehen.
 */

(function () {
  'use strict';
  if (window.__GL_PC_VIS_PATCH__) return;
  window.__GL_PC_VIS_PATCH__ = true;

  function isOnPlatformCoursesPage() {
    const h = (location.hash + location.pathname).toLowerCase();
    return h.includes('/superadmin/platform-courses');
  }

  function injectStyle() {
    if (document.getElementById('gl-pcv-style')) return;
    const s = document.createElement('style');
    s.id = 'gl-pcv-style';
    s.textContent = `
      .gl-pcv-btn{background:#0ea5e9;color:#fff;border:none;border-radius:6px;
        padding:6px 10px;font-size:12px;font-weight:600;cursor:pointer;white-space:nowrap}
      .gl-pcv-btn:hover{background:#0284c7}
      #gl-pcv-overlay{position:fixed;inset:0;z-index:9999;background:rgba(0,0,0,.5);
        display:none;align-items:center;justify-content:center;padding:16px}
      #gl-pcv-modal{background:#fff;color:#111;border-radius:12px;width:100%;
        max-width:520px;max-height:90vh;display:flex;flex-direction:column;
        box-shadow:0 10px 40px rgba(0,0,0,.25)}
      #gl-pcv-head{padding:16px 20px;border-bottom:1px solid #e5e7eb;
        display:flex;justify-content:space-between;align-items:center;gap:8px}
      #gl-pcv-head h3{margin:0;font-size:17px}
      #gl-pcv-head .gl-pcv-x{background:none;border:none;font-size:24px;cursor:pointer;
        color:#666;padding:0 4px;line-height:1}
      #gl-pcv-body{padding:16px 20px;overflow-y:auto;flex:1}
      .gl-pcv-toggle-row{display:flex;align-items:center;gap:10px;padding:10px;
        background:#f9fafb;border-radius:8px;margin-bottom:12px;cursor:pointer}
      .gl-pcv-toggle-row input{width:18px;height:18px;cursor:pointer}
      .gl-pcv-toggle-row strong{font-size:14px}
      .gl-pcv-toggle-row small{color:#666;font-size:12px;display:block;margin-top:2px}
      #gl-pcv-search{width:100%;padding:8px 10px;border:1px solid #e5e7eb;
        border-radius:6px;font-size:14px;margin-bottom:10px;box-sizing:border-box}
      .gl-pcv-list{display:flex;flex-direction:column;gap:6px;max-height:340px;
        overflow-y:auto;border:1px solid #e5e7eb;border-radius:8px;padding:6px}
      .gl-pcv-item{display:flex;align-items:center;gap:10px;padding:8px 10px;
        border-radius:6px;cursor:pointer;font-size:14px}
      .gl-pcv-item:hover{background:#f3f4f6}
      .gl-pcv-item input{width:16px;height:16px;cursor:pointer;flex-shrink:0}
      .gl-pcv-item .gl-pcv-name{flex:1;min-width:0;overflow:hidden;
        text-overflow:ellipsis;white-space:nowrap}
      .gl-pcv-item .gl-pcv-sub{font-size:11px;color:#888}
      .gl-pcv-disabled{opacity:.5;pointer-events:none}
      #gl-pcv-foot{padding:14px 20px;border-top:1px solid #e5e7eb;
        display:flex;gap:8px;justify-content:flex-end}
      #gl-pcv-foot button{padding:9px 16px;border-radius:8px;border:none;
        font-weight:600;font-size:14px;cursor:pointer}
      .gl-pcv-cancel{background:#eee;color:#333}
      .gl-pcv-save{background:#7c3aed;color:#fff}
      .gl-pcv-save:disabled{opacity:.6;cursor:wait}
      .gl-pcv-count{font-size:12px;color:#666;margin-top:8px}
      @media (max-width:480px){
        #gl-pcv-modal{max-height:95vh}
        #gl-pcv-body{padding:12px 14px}
      }
      @media (prefers-color-scheme: dark){
        #gl-pcv-modal{background:#1f2937;color:#f9fafb}
        .gl-pcv-toggle-row{background:#374151}
        .gl-pcv-list{border-color:#374151}
        .gl-pcv-item:hover{background:#374151}
        #gl-pcv-search{background:#374151;color:#f9fafb;border-color:#4b5563}
        #gl-pcv-head,#gl-pcv-foot{border-color:#374151}
      }
    `;
    document.head.appendChild(s);
  }

  function ensureOverlay() {
    let o = document.getElementById('gl-pcv-overlay');
    if (o) return o;
    o = document.createElement('div');
    o.id = 'gl-pcv-overlay';
    o.innerHTML = `
      <div id="gl-pcv-modal">
        <div id="gl-pcv-head">
          <h3>Sichtbarkeit</h3>
          <button class="gl-pcv-x" type="button">×</button>
        </div>
        <div id="gl-pcv-body"></div>
        <div id="gl-pcv-foot">
          <button class="gl-pcv-cancel" type="button">Abbrechen</button>
          <button class="gl-pcv-save" type="button">Speichern</button>
        </div>
      </div>`;
    o.addEventListener('click', (e) => { if (e.target === o) close(); });
    o.querySelector('.gl-pcv-x').onclick = close;
    o.querySelector('.gl-pcv-cancel').onclick = close;
    document.body.appendChild(o);
    return o;
  }

  function close() {
    const o = document.getElementById('gl-pcv-overlay');
    if (o) o.style.display = 'none';
  }

  let currentCourseId = null;
  let allWebapps = [];
  let visibleMap = {};
  let allTenantsToggle = true;

  async function open(courseId, courseTitle) {
    injectStyle();
    const o = ensureOverlay();
    currentCourseId = courseId;
    o.querySelector('#gl-pcv-head h3').textContent = `Sichtbarkeit: ${courseTitle}`;
    o.querySelector('#gl-pcv-body').innerHTML = '<div style="padding:40px;text-align:center;color:#888">Lädt...</div>';
    o.style.display = 'flex';

    try {
      const [detailRes, webappsRes] = await Promise.all([
        fetch(`/api/v1/superadmin/platform-courses/${courseId}`, { credentials: 'include' }),
        fetch('/api/v1/superadmin/webapps', { credentials: 'include' }),
      ]);
      const detail = await detailRes.json();
      const webapps = await webappsRes.json();
      if (!detail.success || !detail.data?.course) {
        o.querySelector('#gl-pcv-body').innerHTML = '<div style="color:#c00">Fehler beim Laden.</div>';
        return;
      }
      allTenantsToggle = !!detail.data.course.visible_to_all_tenants;
      allWebapps = webapps.data?.webapps || webapps.webapps || [];
      visibleMap = {};
      (detail.data.visibility || []).forEach(v => {
        visibleMap[v.webapp_id] = !!v.enabled;
      });
      renderBody();
    } catch (e) {
      o.querySelector('#gl-pcv-body').innerHTML = '<div style="color:#c00">Netzwerkfehler.</div>';
    }
  }

  function renderBody() {
    const o = document.getElementById('gl-pcv-overlay');
    const body = o.querySelector('#gl-pcv-body');
    const enabledCount = allWebapps.filter(w => visibleMap[w.id]).length;

    body.innerHTML = `
      <label class="gl-pcv-toggle-row">
        <input type="checkbox" id="gl-pcv-all" ${allTenantsToggle ? 'checked' : ''}>
        <div>
          <strong>Für alle Tenants sichtbar</strong>
          <small>Wenn aktiviert, ist der Kurs in ALLEN Communities sichtbar – die untenstehende Auswahl wird ignoriert.</small>
        </div>
      </label>

      <input type="text" id="gl-pcv-search" placeholder="🔍 Tenants durchsuchen...">

      <div class="gl-pcv-list ${allTenantsToggle ? 'gl-pcv-disabled' : ''}" id="gl-pcv-list">
        ${allWebapps.map(w => renderItem(w)).join('')}
      </div>
      <div class="gl-pcv-count" id="gl-pcv-count">
        ${enabledCount} von ${allWebapps.length} Tenants ausgewählt
      </div>
    `;

    body.querySelector('#gl-pcv-all').addEventListener('change', (e) => {
      allTenantsToggle = e.target.checked;
      body.querySelector('#gl-pcv-list').classList.toggle('gl-pcv-disabled', allTenantsToggle);
    });

    body.querySelector('#gl-pcv-search').addEventListener('input', (e) => {
      const q = e.target.value.toLowerCase().trim();
      body.querySelectorAll('.gl-pcv-item').forEach(it => {
        const name = (it.dataset.name || '').toLowerCase();
        const sub = (it.dataset.sub || '').toLowerCase();
        it.style.display = (!q || name.includes(q) || sub.includes(q)) ? '' : 'none';
      });
    });

    body.querySelectorAll('.gl-pcv-item input').forEach(cb => {
      cb.addEventListener('change', () => {
        const id = parseInt(cb.dataset.id, 10);
        visibleMap[id] = cb.checked;
        const cnt = allWebapps.filter(w => visibleMap[w.id]).length;
        body.querySelector('#gl-pcv-count').textContent = `${cnt} von ${allWebapps.length} Tenants ausgewählt`;
      });
    });

    document.querySelector('#gl-pcv-overlay .gl-pcv-save').onclick = save;
  }

  function renderItem(w) {
    const checked = visibleMap[w.id] ? 'checked' : '';
    const name = w.name || w.subdomain || `Tenant ${w.id}`;
    const sub = w.subdomain ? `${w.subdomain}.glulando.de` : '';
    return `
      <label class="gl-pcv-item" data-name="${escAttr(name)}" data-sub="${escAttr(sub)}">
        <input type="checkbox" data-id="${w.id}" ${checked}>
        <div class="gl-pcv-name">
          ${escHtml(name)}
          ${sub ? `<div class="gl-pcv-sub">${escHtml(sub)}</div>` : ''}
        </div>
      </label>`;
  }

  async function save() {
    const btn = document.querySelector('#gl-pcv-overlay .gl-pcv-save');
    btn.disabled = true; btn.textContent = 'Speichert...';
    try {
      await fetch(`/api/v1/superadmin/platform-courses/${currentCourseId}`, {
        method: 'PATCH', credentials: 'include',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ visible_to_all_tenants: allTenantsToggle ? 1 : 0 }),
      });
      if (!allTenantsToggle) {
        const tenants = allWebapps
          .filter(w => visibleMap[w.id])
          .map(w => ({ webapp_id: w.id, enabled: true }));
        await fetch(`/api/v1/superadmin/platform-courses/${currentCourseId}/visibility`, {
          method: 'POST', credentials: 'include',
          headers: { 'Content-Type': 'application/json' },
          body: JSON.stringify({ tenants }),
        });
      }
      if (window.Toast?.success) Toast.success('Sichtbarkeit gespeichert');
      close();
      const reload = document.querySelector('#pc-add');
      if (reload) reload.dispatchEvent(new Event('reload-list', { bubbles: true }));
      window.dispatchEvent(new HashChangeEvent('hashchange'));
    } catch (e) {
      if (window.Toast?.error) Toast.error('Fehler beim Speichern');
      btn.disabled = false; btn.textContent = 'Speichern';
    }
  }

  function escHtml(s) {
    return String(s || '').replace(/[&<>"']/g, c => ({
      '&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'
    }[c]));
  }
  function escAttr(s) { return escHtml(s); }

  /**
   * v1.1: STRIKTER Selektor.
   * 1. URL muss /superadmin/platform-courses enthalten
   * 2. Buttons muessen INNERHALB des #pc-list Containers liegen
   *    (der existiert nur auf der Platform-Courses-Page)
   */
  function injectButtons() {
    if (!isOnPlatformCoursesPage()) return;

    const list = document.getElementById('pc-list');
    if (!list) return;

    list.querySelectorAll('.pc-edit').forEach(editBtn => {
      const card = editBtn.closest('.card');
      if (!card || card.querySelector('.gl-pcv-btn')) return;
      const courseId = editBtn.dataset.id;
      const titleEl = card.querySelector('div[style*="font-weight:600"]');
      const courseTitle = titleEl ? titleEl.textContent.trim() : 'Kurs';

      const btn = document.createElement('button');
      btn.className = 'gl-pcv-btn';
      btn.type = 'button';
      btn.textContent = '👁 Sichtbar';
      btn.title = 'Tenant-Sichtbarkeit konfigurieren';
      btn.onclick = () => open(courseId, courseTitle);
      editBtn.parentNode.insertBefore(btn, editBtn);
    });
  }

  /**
   * Cleanup-Funktion: entfernt Auge-Buttons auf anderen Seiten
   * (falls beim Wechsel zwischen Tabs vergessene Buttons stehen).
   */
  function cleanupIfWrongPage() {
    if (isOnPlatformCoursesPage()) return;
    document.querySelectorAll('.gl-pcv-btn').forEach(b => b.remove());
  }

  function init() {
    injectButtons();
    cleanupIfWrongPage();
    window.addEventListener('hashchange', () => {
      cleanupIfWrongPage();
      setTimeout(injectButtons, 100);
    });
    window.addEventListener('popstate', () => {
      cleanupIfWrongPage();
      setTimeout(injectButtons, 100);
    });
    const mo = new MutationObserver(() => {
      clearTimeout(window.__GL_PCV_T__);
      window.__GL_PCV_T__ = setTimeout(() => {
        cleanupIfWrongPage();
        injectButtons();
      }, 200);
    });
    mo.observe(document.body, { childList: true, subtree: true });
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', init);
  } else {
    init();
  }
})();
