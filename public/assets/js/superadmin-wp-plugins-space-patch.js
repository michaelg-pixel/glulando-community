/**
 * superadmin-wp-plugins-space-patch.js v1.0 (20.05.2026)
 *
 * Erweitert das Plugin-Anlege-Modal um Support-Space-Auswahl:
 *   - Dropdown mit allen aktiven Q&A-Spaces der Plattform-Community (webapp_id=1)
 *   - Q&A-Typ-Spaces werden zuerst gezeigt (ORDER BY space_type='qa' DESC)
 *   - Bei Plugin-Kauf: Lizenz-Mail enthaelt Link zum verknuepften Space
 *
 * Strikter API-Hook (gleicher Pattern wie bundle-patch):
 *   - Nur CRUD-Pfade /superadmin/wp-plugins(/{id})
 *   - NICHT /licenses/trial, /spaces-available, /courses-available,
 *     /generate-cover oder weitere Sub-Resources
 */

(function () {
  'use strict';

  const SECTION_ID = 'wpp-space-section';
  let spacesCache = null;

  async function loadSpaces() {
    if (spacesCache) return spacesCache;
    try {
      const r = await API.get('/superadmin/wp-plugins/spaces-available');
      spacesCache = (r && r.spaces) ? r.spaces : [];
    } catch (e) { spacesCache = []; }
    return spacesCache;
  }

  function findAnchor() {
    // Bevorzugt: nach Bundle-Section (wenn bundle-patch geladen ist)
    const bundle = document.getElementById('wpp-bundle-section');
    if (bundle) return { node: bundle, after: true };
    // Fallback: nach Plans-formGroup (gleicher Anker wie bundle-patch)
    const plansGroup = document.querySelector('#wpp-modal #wpp-plans-list');
    if (plansGroup) {
      const formGroup = plansGroup.closest('.form-group');
      if (formGroup) return { node: formGroup, after: true };
    }
    return null;
  }

  async function injectSection() {
    const anchor = findAnchor();
    if (!anchor) return false;
    if (document.getElementById(SECTION_ID)) return false;

    const section = document.createElement('div');
    section.id = SECTION_ID;
    section.style.cssText = 'margin-top:8px;padding:14px;background:#eef2ff;border:1px solid #c7d2fe;border-radius:10px';
    section.innerHTML = `
      <label class="form-label" style="display:flex;align-items:center;gap:6px;font-weight:600;font-size:14px;margin-bottom:6px">
        \u{1F4AC} Support-Space (Q&amp;A f\u00fcr K\u00e4ufer)
      </label>
      <div class="text-sm" style="color:#3730a3;font-size:12.5px;margin-bottom:10px;line-height:1.5">
        K\u00e4ufer bekommen in der Lizenz-Mail einen Direkt-Link zu diesem Space.
        KI-Coach beantwortet dort Plugin-Fragen.
      </div>
      <select id="wpp-support-space" class="form-input" style="width:100%;font-size:14px">
        <option value="">\u2014 Kein Support-Space \u2014</option>
        <option disabled>Lade Spaces\u2026</option>
      </select>
      <div id="wpp-space-meta" class="text-sm text-muted" style="margin-top:6px;font-size:12px"></div>
    `;
    anchor.node.parentNode.insertBefore(section, anchor.node.nextSibling);

    const sel = document.getElementById('wpp-support-space');
    sel.onchange = updateMeta;

    await populateOptions();
    return true;
  }

  async function populateOptions(selectedId) {
    const sel = document.getElementById('wpp-support-space');
    if (!sel) return;

    const spaces = await loadSpaces();
    const currentVal = selectedId !== undefined ? String(selectedId || '') : sel.value;

    if (spaces.length === 0) {
      sel.innerHTML = '<option value="">\u2014 Keine Spaces in community.glulando.de \u2014</option>';
      updateMeta();
      return;
    }

    // Gruppieren: Q&A zuerst, dann Rest
    const qa = spaces.filter(s => s.space_type === 'qa');
    const rest = spaces.filter(s => s.space_type !== 'qa');

    const optHtml = (s) => {
      const icon = s.icon && s.icon !== '?' ? s.icon + ' ' : '';
      const typeBadge = s.space_type === 'qa' ? ' [Q&A]' : ' [' + s.space_type + ']';
      const sel2 = String(s.id) === currentVal ? ' selected' : '';
      return `<option value="${s.id}"${sel2}>${icon}${H.esc(s.name)}${typeBadge}</option>`;
    };

    let html = '<option value="">\u2014 Kein Support-Space \u2014</option>';
    if (qa.length > 0) {
      html += '<optgroup label="Q&amp;A-Spaces (empfohlen)">' + qa.map(optHtml).join('') + '</optgroup>';
    }
    if (rest.length > 0) {
      html += '<optgroup label="Andere Spaces">' + rest.map(optHtml).join('') + '</optgroup>';
    }
    sel.innerHTML = html;
    updateMeta();
  }

  function updateMeta() {
    const sel = document.getElementById('wpp-support-space');
    const meta = document.getElementById('wpp-space-meta');
    if (!sel || !meta) return;
    const val = parseInt(sel.value, 10);
    if (!val) {
      meta.textContent = '';
      meta.style.color = '#94a3b8';
      return;
    }
    const url = 'https://community.glulando.de/spaces/' + val;
    meta.innerHTML = '\u2192 K\u00e4ufer-Link: <code style="font-size:11px;color:#4f46e5">' + H.esc(url) + '</code>';
    meta.style.color = '#3730a3';
  }

  // ── Strikter API-Hook (Pattern aus bundle-patch) ──────────────────
  function isPluginCrudPath(path) {
    if (typeof path !== 'string') return false;
    return /^\/superadmin\/wp-plugins\/?(\?|$)/.test(path)
        || /^\/superadmin\/wp-plugins\/\d+\/?(\?|$)/.test(path);
  }

  function hookApiCalls() {
    if (!window.API || API.__wppSpaceHooked) return;
    API.__wppSpaceHooked = true;

    ['post', 'patch'].forEach(method => {
      const orig = API[method].bind(API);
      API[method] = function (path, body) {
        if (isPluginCrudPath(path)
            && body && typeof body === 'object'
            && document.getElementById(SECTION_ID)) {
          const sel = document.getElementById('wpp-support-space');
          const val = sel ? parseInt(sel.value, 10) : 0;
          body.support_space_id = val > 0 ? val : null;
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
      const isOpen = !modal.classList.contains('hidden');
      if (!isOpen) return;
      if (await injectSection()) {
        await prefillFromCurrentEdit();
      }
    }).observe(modal, { attributes: true, attributeFilter: ['class'] });
  }

  async function prefillFromCurrentEdit() {
    const title = document.getElementById('wpp-modal-title');
    if (!title) return;

    if (title.textContent.indexOf('bearbeiten') < 0) {
      // Anlegen-Modus: nichts vorzubelegen
      await populateOptions(null);
      return;
    }

    // Edit-Modus: warte bis Slug-Input gefuellt ist (max. 3s)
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
    if (!slug) {
      await populateOptions(null);
      return;
    }

    // Plugin laden fuer support_space_id
    try {
      const r = await API.get('/superadmin/wp-plugins');
      const plugins = (r && r.plugins) ? r.plugins : [];
      const cur = plugins.find(p => p.slug === slug);
      await populateOptions(cur ? cur.support_space_id : null);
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
        if (document.getElementById('wpp-modal')) {
          watchModalOpen();
          clearInterval(t);
        }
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

  console.log('[wpp-space-patch v1.0] loaded');
})();
