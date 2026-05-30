/**
 * superadmin-wp-plugins-promote-patch.js v1.0 (30.05.2026)
 *
 * Erweitert das Plugin-Modal um die Promote-Steuerung:
 *   - An/Aus: sollen KI-Experten dieses Plugin bewerben?
 *   - Startdatum: ab wann (leer = sofort)
 *   - Community-Auswahl: NUR eigene Communities (Plattform-Tenant)
 *
 * Der Cron (run.php daily -> runWpPluginPromote) legt dann DRAFTS in den
 * gewaehlten Communities an. Du gibst sie frei. Default: alles aus.
 *
 * Strikter API-Hook (gleiches Muster wie space-patch):
 *   - Nur CRUD-Pfade /superadmin/wp-plugins(/{id})
 *   - Injiziert promote_enabled, promote_start_at, promote_webapp_ids
 */

(function () {
  'use strict';

  const SECTION_ID = 'wpp-promote-section';
  let webappsCache = null;

  async function loadWebapps() {
    if (webappsCache) return webappsCache;
    try {
      const r = await API.get('/superadmin/wp-plugins/promotable-webapps');
      webappsCache = (r && r.webapps) ? r.webapps : [];
    } catch (e) { webappsCache = []; }
    return webappsCache;
  }

  function findAnchor() {
    // Nach Support-Space-Section (wenn space-patch geladen)
    const space = document.getElementById('wpp-space-section');
    if (space) return space;
    // Fallback: nach Bundle-Section
    const bundle = document.getElementById('wpp-bundle-section');
    if (bundle) return bundle;
    // Fallback: nach Plans-formGroup
    const plansList = document.querySelector('#wpp-modal #wpp-plans-list');
    if (plansList) {
      const fg = plansList.closest('.form-group');
      if (fg) return fg;
    }
    return null;
  }

  async function injectSection() {
    const anchor = findAnchor();
    if (!anchor) return false;
    if (document.getElementById(SECTION_ID)) return false;

    const section = document.createElement('div');
    section.id = SECTION_ID;
    section.style.cssText = 'margin-top:8px;padding:14px;background:#f0fdf4;border:1px solid #bbf7d0;border-radius:10px';
    section.innerHTML = `
      <label style="display:flex;align-items:center;gap:8px;font-weight:600;font-size:14px;margin-bottom:6px;cursor:pointer">
        <input type="checkbox" id="wpp-promote-enabled" style="width:16px;height:16px">
        \u{1F916} KI-Experten d\u00fcrfen dieses Plugin bewerben
      </label>
      <div style="color:#166534;font-size:12.5px;margin-bottom:12px;line-height:1.5">
        Wenn aktiv, erstellen KI-Experten in den gew\u00e4hlten Communities organische
        Posts als <strong>Entwurf</strong> \u2014 du gibst sie frei. Max. 1 Lauf pro Plugin/Woche.
      </div>
      <div id="wpp-promote-body" style="display:none">
        <label class="form-label" style="font-weight:600;font-size:13px;display:block;margin-bottom:4px">
          Ab wann bewerben? <span style="font-weight:400;color:#64748b">(leer = sofort)</span>
        </label>
        <input type="datetime-local" id="wpp-promote-start" class="form-input"
               style="width:100%;font-size:14px;margin-bottom:12px">
        <label class="form-label" style="font-weight:600;font-size:13px;display:block;margin-bottom:6px">
          In welchen Communities?
        </label>
        <div id="wpp-promote-webapps" style="display:flex;flex-direction:column;gap:6px;max-height:200px;overflow-y:auto">
          <div style="color:#64748b;font-size:13px">Lade Communities\u2026</div>
        </div>
        <div id="wpp-promote-hint" style="color:#b45309;font-size:12px;margin-top:8px"></div>
      </div>
    `;
    anchor.parentNode.insertBefore(section, anchor.nextSibling);

    const chk = document.getElementById('wpp-promote-enabled');
    chk.onchange = () => {
      document.getElementById('wpp-promote-body').style.display = chk.checked ? 'block' : 'none';
      updateHint();
    };

    await populateWebapps();
    return true;
  }

  async function populateWebapps(selectedIds) {
    const box = document.getElementById('wpp-promote-webapps');
    if (!box) return;
    const sel = Array.isArray(selectedIds) ? selectedIds.map(Number) : [];
    const webapps = await loadWebapps();

    if (webapps.length === 0) {
      box.innerHTML = '<div style="color:#64748b;font-size:13px">Keine eigenen Communities gefunden.</div>';
      return;
    }

    box.innerHTML = webapps.map(w => {
      const checked = sel.indexOf(Number(w.id)) >= 0 ? ' checked' : '';
      const niche = w.niche ? ' \u00b7 ' + H.esc(w.niche) : '';
      return `<label style="display:flex;align-items:center;gap:8px;font-size:13.5px;cursor:pointer">
        <input type="checkbox" class="wpp-promote-wid" value="${w.id}"${checked} style="width:15px;height:15px">
        <span>${H.esc(w.name)}<span style="color:#64748b">${niche}</span></span>
      </label>`;
    }).join('');

    box.querySelectorAll('.wpp-promote-wid').forEach(cb => { cb.onchange = updateHint; });
    updateHint();
  }

  function getSelectedWids() {
    return Array.from(document.querySelectorAll('.wpp-promote-wid:checked'))
      .map(cb => parseInt(cb.value, 10)).filter(v => v > 0);
  }

  function updateHint() {
    const hint = document.getElementById('wpp-promote-hint');
    const chk = document.getElementById('wpp-promote-enabled');
    if (!hint || !chk) return;
    if (chk.checked && getSelectedWids().length === 0) {
      hint.textContent = '\u26a0\ufe0f Aktiv, aber keine Community gew\u00e4hlt \u2014 es passiert nichts.';
    } else {
      hint.textContent = '';
    }
  }

  // datetime-local braucht "YYYY-MM-DDTHH:MM"; DB liefert "YYYY-MM-DD HH:MM:SS"
  function toLocalInput(dbVal) {
    if (!dbVal) return '';
    const s = String(dbVal).replace(' ', 'T');
    return s.length >= 16 ? s.substring(0, 16) : s;
  }
  function fromLocalInput(val) {
    if (!val) return null;
    return val.replace('T', ' ') + ':00';
  }

  // ── Strikter API-Hook ─────────────────────────────────────────────
  function isPluginCrudPath(path) {
    if (typeof path !== 'string') return false;
    return /^\/superadmin\/wp-plugins\/?(\?|$)/.test(path)
        || /^\/superadmin\/wp-plugins\/\d+\/?(\?|$)/.test(path);
  }

  function hookApiCalls() {
    if (!window.API || API.__wppPromoteHooked) return;
    API.__wppPromoteHooked = true;

    ['post', 'patch'].forEach(method => {
      const orig = API[method].bind(API);
      API[method] = function (path, body) {
        if (isPluginCrudPath(path)
            && body && typeof body === 'object'
            && document.getElementById(SECTION_ID)) {
          const chk = document.getElementById('wpp-promote-enabled');
          const start = document.getElementById('wpp-promote-start');
          body.promote_enabled = chk && chk.checked ? 1 : 0;
          body.promote_start_at = (chk && chk.checked && start) ? fromLocalInput(start.value) : null;
          body.promote_webapp_ids = (chk && chk.checked) ? getSelectedWids() : [];
        }
        return orig(path, body);
      };
    });
  }

  // ── Modal-Open-Hook ───────────────────────────────────────────────
  function watchModalOpen() {
    const modal = document.getElementById('wpp-modal');
    if (!modal) return;
    new MutationObserver(async () => {
      if (modal.classList.contains('hidden')) return;
      if (await injectSection()) {
        await prefillFromCurrentEdit();
      }
    }).observe(modal, { attributes: true, attributeFilter: ['class'] });
  }

  async function prefillFromCurrentEdit() {
    const title = document.getElementById('wpp-modal-title');
    const chk = document.getElementById('wpp-promote-enabled');
    const start = document.getElementById('wpp-promote-start');
    const body = document.getElementById('wpp-promote-body');
    if (!title || !chk) return;

    if (title.textContent.indexOf('bearbeiten') < 0) {
      chk.checked = false;
      if (body) body.style.display = 'none';
      if (start) start.value = '';
      await populateWebapps([]);
      return;
    }

    // Edit: warte auf Slug
    let attempts = 0;
    const waitForSlug = () => new Promise((resolve) => {
      const tick = () => {
        const slug = document.getElementById('wpp-slug')?.value?.trim();
        if (slug) return resolve(slug);
        if (++attempts > 30) return resolve(null);
        setTimeout(tick, 100);
      };
      tick();
    });

    const slug = await waitForSlug();
    if (!slug) { await populateWebapps([]); return; }

    try {
      const r = await API.get('/superadmin/wp-plugins');
      const plugins = (r && r.plugins) ? r.plugins : [];
      const cur = plugins.find(p => p.slug === slug);
      if (cur && cur.promote_enabled) {
        chk.checked = true;
        if (body) body.style.display = 'block';
        if (start) start.value = toLocalInput(cur.promote_start_at);
        await populateWebapps(cur.promote_webapp_ids || []);
      } else {
        chk.checked = false;
        if (body) body.style.display = 'none';
        if (start) start.value = '';
        await populateWebapps([]);
      }
    } catch (e) {
      await populateWebapps([]);
    }
  }

  function init() {
    hookApiCalls();
    watchModalOpen();
    if (!document.getElementById('wpp-modal')) {
      let tries = 0;
      const t = setInterval(() => {
        if (document.getElementById('wpp-modal')) { watchModalOpen(); clearInterval(t); }
        if (++tries > 50) clearInterval(t);
      }, 200);
    }
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', init);
  } else {
    init();
  }
  document.addEventListener('click', (e) => {
    if (e.target.closest && e.target.closest('a[data-link]')) {
      setTimeout(init, 300);
    }
  }, true);

  console.log('[wpp-promote-patch v1.0] loaded');
})();
