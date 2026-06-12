/**
 * superadmin-wp-plugins-target-patch.js v1.0 (12.06.2026)
 *
 * Erweitert das Plugin-Modal um die Ziel-Community-Auswahl:
 *   - Dropdown: In welche EIGENE Community wird der Kaeufer nach dem Kauf
 *     ueber die DS24-Danke-Seite geleitet?
 *   - Standard "Hauptcommunity" -> app.glulando.de/register (target_webapp_id=null)
 *   - Andere Wahl -> {subdomain}.glulando.de/register
 *   - Lizenz bleibt ueber die Kauf-Email korrekt zugeordnet, egal wo registriert.
 *
 * Nutzt denselben Endpoint wie der Promote-Patch
 * (/superadmin/wp-plugins/promotable-webapps).
 *
 * Strikter API-Hook (gleiches Muster wie space-/promote-patch):
 *   - Nur CRUD-Pfade /superadmin/wp-plugins(/{id})
 *   - Injiziert target_webapp_id
 */

(function () {
  'use strict';

  const SECTION_ID = 'wpp-target-section';
  let webappsCache = null;

  async function loadWebapps() {
    if (webappsCache) return webappsCache;
    try {
      const r = await API.get('/superadmin/wp-plugins/promotable-webapps');
      webappsCache = (r && r.webapps) ? r.webapps : [];
    } catch (e) { webappsCache = []; }
    return webappsCache;
  }

  // Anker: nach DS24-Danke-Seiten-Block, vor den Plaenen. Faellt zurueck
  // auf die Plans-form-group, falls Struktur abweicht.
  function findAnchor() {
    const dankeWrap = document.getElementById('wpp-danke-link-wrap');
    if (dankeWrap) {
      // dankeWrap liegt INNERHALB des Danke-Seiten-Containers (#fafaf7-Box).
      const box = dankeWrap.closest('div[style*="fafaf7"]') || dankeWrap.parentNode;
      if (box) return box;
    }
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
    section.style.cssText = 'margin-top:8px;padding:14px;background:#fff7ed;border:1px solid #fed7aa;border-radius:10px';
    section.innerHTML = `
      <label class="form-label" style="display:flex;align-items:center;gap:6px;font-weight:600;font-size:14px;margin-bottom:6px">
        \u{1F9ED} Ziel-Community nach Kauf
      </label>
      <div class="text-sm" style="color:#9a3412;font-size:12.5px;margin-bottom:10px;line-height:1.5">
        Wohin wird der K\u00e4ufer \u00fcber die Danke-Seite geleitet? Standard ist deine
        Hauptcommunity. Du kannst stattdessen eine themenpassende Community w\u00e4hlen.
      </div>
      <select id="wpp-target-webapp" class="form-input" style="width:100%;font-size:14px">
        <option value="">\u2014 Hauptcommunity (Standard) \u2014</option>
        <option disabled>Lade Communities\u2026</option>
      </select>
      <div id="wpp-target-meta" class="text-sm text-muted" style="margin-top:6px;font-size:12px"></div>
    `;
    anchor.parentNode.insertBefore(section, anchor.nextSibling);

    const sel = document.getElementById('wpp-target-webapp');
    if (sel) sel.onchange = updateMeta;

    await populateOptions();
    return true;
  }

  async function populateOptions(selectedId) {
    const sel = document.getElementById('wpp-target-webapp');
    if (!sel) return;

    const webapps = await loadWebapps();
    const currentVal = selectedId !== undefined ? String(selectedId || '') : sel.value;

    let html = '<option value="">\u2014 Hauptcommunity (Standard) \u2014</option>';
    html += webapps.map(w => {
      const niche = w.niche ? ' \u00b7 ' + w.niche : '';
      const sub = w.subdomain ? ' (' + w.subdomain + ')' : '';
      const isSel = String(w.id) === currentVal ? ' selected' : '';
      return `<option value="${w.id}" data-sub="${H.esc(w.subdomain || '')}"${isSel}>${H.esc(w.name)}${H.esc(sub)}${H.esc(niche)}</option>`;
    }).join('');
    sel.innerHTML = html;
    updateMeta();
  }

  function updateMeta() {
    const sel = document.getElementById('wpp-target-webapp');
    const meta = document.getElementById('wpp-target-meta');
    if (!sel || !meta) return;
    const opt = sel.options[sel.selectedIndex];
    const sub = opt ? (opt.getAttribute('data-sub') || '') : '';
    const host = (sel.value && sub) ? (sub + '.glulando.de') : 'app.glulando.de';
    meta.innerHTML = '\u2192 K\u00e4ufer landet auf: <code style="font-size:11px;color:#c2410c">https://' + H.esc(host) + '/register</code>';
    meta.style.color = '#9a3412';
  }

  // ── Strikter API-Hook ─────────────────────────────────────────────
  function isPluginCrudPath(path) {
    if (typeof path !== 'string') return false;
    return /^\/superadmin\/wp-plugins\/?(\?|$)/.test(path)
        || /^\/superadmin\/wp-plugins\/\d+\/?(\?|$)/.test(path);
  }

  function hookApiCalls() {
    if (!window.API || API.__wppTargetHooked) return;
    API.__wppTargetHooked = true;

    ['post', 'patch'].forEach(method => {
      const orig = API[method].bind(API);
      API[method] = function (path, body) {
        if (isPluginCrudPath(path)
            && body && typeof body === 'object'
            && document.getElementById(SECTION_ID)) {
          const sel = document.getElementById('wpp-target-webapp');
          const val = sel ? parseInt(sel.value, 10) : 0;
          body.target_webapp_id = val > 0 ? val : null;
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
    if (!title) return;

    if (title.textContent.indexOf('bearbeiten') < 0) {
      await populateOptions(null);
      return;
    }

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
    if (!slug) { await populateOptions(null); return; }

    try {
      const r = await API.get('/superadmin/wp-plugins');
      const plugins = (r && r.plugins) ? r.plugins : [];
      const cur = plugins.find(p => p.slug === slug);
      await populateOptions(cur ? cur.target_webapp_id : null);
    } catch (e) {
      await populateOptions(null);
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

  console.log('[wpp-target-patch v1.0] loaded');
})();
