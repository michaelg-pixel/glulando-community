/**
 * superadmin-wp-plugins-bundle-patch.js v1.0 (20.05.2026)
 *
 * Erweitert das Plugin-Anlegen-Modal um Bundle-Konfiguration:
 *   - Toggle "Ist Bundle"
 *   - Multi-Select aller Plugins (nur Nicht-Bundles, nicht das aktuelle)
 *   - Bundle-Items werden als JSON-Array in payload.bundled_plugin_ids gesendet
 *
 * Funktioniert via DOM-Patch nach Modal-Open. Mobile-optimiert.
 */

(function () {
  'use strict';

  const SECTION_ID = 'wpp-bundle-section';
  let allPlugins = [];

  async function loadPluginsCache() {
    if (allPlugins.length > 0) return allPlugins;
    try {
      const r = await API.get('/superadmin/wp-plugins');
      allPlugins = (r && r.plugins) ? r.plugins : [];
    } catch (e) { allPlugins = []; }
    return allPlugins;
  }

  function injectSection() {
    const plansGroup = document.querySelector('#wpp-modal #wpp-plans-list');
    if (!plansGroup) return false;
    const formGroup = plansGroup.closest('.form-group');
    if (!formGroup || document.getElementById(SECTION_ID)) return false;

    const section = document.createElement('div');
    section.id = SECTION_ID;
    section.style.cssText = 'margin-top:8px;padding:14px;background:#f5f3ff;border:1px solid #ddd6fe;border-radius:10px';
    section.innerHTML = `
      <label style="display:flex;align-items:center;gap:8px;font-weight:600;font-size:14px;cursor:pointer;margin-bottom:8px">
        <input type="checkbox" id="wpp-is-bundle" style="width:16px;height:16px;cursor:pointer">
        \u{1F389} Dies ist ein Bundle (mehrere Plugins zusammen)
      </label>
      <div id="wpp-bundle-body" style="display:none;margin-top:10px">
        <div class="text-sm" style="color:#6d28d9;font-size:12.5px;margin-bottom:8px;line-height:1.5">
          Bundle = 1 DS24-Produkt verkauft mehrere Plugin-Lizenzen gleichzeitig.
          K\u00e4ufer erh\u00e4lt 1 Mail mit allen Keys.
        </div>
        <label class="form-label" style="font-size:13px">Enthaltene Plugins (Mehrfachauswahl)</label>
        <div id="wpp-bundle-items" style="display:flex;flex-direction:column;gap:6px;max-height:240px;overflow-y:auto;padding:8px;background:#fff;border:1px solid #e2e8f0;border-radius:8px">
          <div class="text-sm text-muted">Lade Plugins\u2026</div>
        </div>
        <div id="wpp-bundle-count" class="text-sm text-muted" style="margin-top:6px;font-size:12px">0 ausgew\u00e4hlt</div>
      </div>
    `;
    formGroup.parentNode.insertBefore(section, formGroup.nextSibling);

    document.getElementById('wpp-is-bundle').onchange = (e) => {
      const body = document.getElementById('wpp-bundle-body');
      body.style.display = e.target.checked ? 'block' : 'none';
      if (e.target.checked) renderBundleItems();
    };

    return true;
  }

  async function renderBundleItems(currentEditId, preselectedIds) {
    preselectedIds = preselectedIds || [];
    const wrap = document.getElementById('wpp-bundle-items');
    if (!wrap) return;

    const plugins = await loadPluginsCache();
    // Bundles + aktuelles Plugin ausfiltern
    const items = plugins.filter(p => !p.is_bundle && p.id !== currentEditId);

    if (items.length === 0) {
      wrap.innerHTML = '<div class="text-sm text-muted">Keine Einzel-Plugins verf\u00fcgbar zum B\u00fcndeln.</div>';
      return;
    }

    wrap.innerHTML = items.map(p => {
      const checked = preselectedIds.includes(p.id) ? 'checked' : '';
      const statusBadge = p.status === 'active'
        ? '<span style="background:#d1fae5;color:#065f46;font-size:10px;padding:1px 6px;border-radius:3px">Aktiv</span>'
        : p.status === 'beta'
        ? '<span style="background:#fef3c7;color:#92400e;font-size:10px;padding:1px 6px;border-radius:3px">Beta</span>'
        : '<span style="background:#e5e7eb;color:#374151;font-size:10px;padding:1px 6px;border-radius:3px">Disabled</span>';
      return `
        <label style="display:flex;align-items:center;gap:8px;padding:6px 8px;cursor:pointer;border-radius:6px;transition:background .15s" onmouseover="this.style.background='#faf5ff'" onmouseout="this.style.background='transparent'">
          <input type="checkbox" class="wpp-bundle-item-cb" value="${p.id}" ${checked} style="width:16px;height:16px;cursor:pointer;flex-shrink:0">
          <div style="flex:1;min-width:0">
            <div style="font-size:13px;font-weight:500;color:#1e293b">${H.esc(p.name)}</div>
            <div style="font-size:11px;color:#94a3b8">/${H.esc(p.slug)}</div>
          </div>
          ${statusBadge}
        </label>`;
    }).join('');

    wrap.querySelectorAll('.wpp-bundle-item-cb').forEach(cb => {
      cb.onchange = updateCount;
    });
    updateCount();
  }

  function updateCount() {
    const sel = document.querySelectorAll('#wpp-bundle-items .wpp-bundle-item-cb:checked').length;
    const el = document.getElementById('wpp-bundle-count');
    if (el) {
      el.textContent = `${sel} ausgew\u00e4hlt`;
      el.style.color = sel > 0 ? '#10b981' : '#94a3b8';
    }
  }

  function getSelectedBundleIds() {
    return Array.from(document.querySelectorAll('#wpp-bundle-items .wpp-bundle-item-cb:checked'))
      .map(cb => parseInt(cb.value, 10))
      .filter(id => id > 0);
  }

  // ── API.post / API.patch um Bundle-Felder erweitern ──────────────
  function hookApiCalls() {
    if (!window.API || API.__wppBundleHooked) return;
    API.__wppBundleHooked = true;

    ['post', 'patch'].forEach(method => {
      const orig = API[method].bind(API);
      API[method] = function (path, body) {
        // Nur fuer wp-plugins-CRUD: Bundle-Felder anhaengen
        if (typeof path === 'string'
            && /^\/superadmin\/wp-plugins(\/\d+)?(\?|$)/.test(path)
            && body && typeof body === 'object'
            && document.getElementById(SECTION_ID)) {
          const isBundle = document.getElementById('wpp-is-bundle')?.checked || false;
          body.is_bundle = isBundle;
          body.bundled_plugin_ids = isBundle ? getSelectedBundleIds() : null;
        }
        return orig(path, body);
      };
    });
  }

  // ── Modal-Open-Hook: nach Open Section injizieren + befuellen ─────
  function watchModalOpen() {
    const modal = document.getElementById('wpp-modal');
    if (!modal) return;

    new MutationObserver(() => {
      const isOpen = !modal.classList.contains('hidden');
      if (!isOpen) return;
      if (injectSection()) {
        // Nach Open: pruefen ob editingId existiert -> Plugin laden + preselect
        prefillFromCurrentEdit();
      }
    }).observe(modal, { attributes: true, attributeFilter: ['class'] });
  }

  async function prefillFromCurrentEdit() {
    // Heuristik: Title "Plugin bearbeiten" -> wir sind im Edit-Modus
    const title = document.getElementById('wpp-modal-title');
    if (!title) return;

    const checkbox = document.getElementById('wpp-is-bundle');
    const body = document.getElementById('wpp-bundle-body');
    if (!checkbox || !body) return;

    // Default: reset
    checkbox.checked = false;
    body.style.display = 'none';

    if (title.textContent.indexOf('bearbeiten') < 0) {
      // Anlegen-Modus: nichts vorzubelegen
      await renderBundleItems(null, []);
      return;
    }

    // Edit-Modus: aus URL keine ID -> aus DOM-State.
    // Wir warten kurz bis das Modal seine Werte gefuellt hat, dann holen
    // wir das Plugin via Slug (das ist im Modal-Input).
    setTimeout(async () => {
      const slug = document.getElementById('wpp-slug')?.value?.trim();
      if (!slug) return;
      const plugins = await loadPluginsCache();
      const cur = plugins.find(p => p.slug === slug);
      if (!cur) return;
      if (cur.is_bundle) {
        checkbox.checked = true;
        body.style.display = 'block';
      }
      await renderBundleItems(cur.id, cur.bundled_plugin_ids || []);
    }, 150);
  }

  // ── Init ──────────────────────────────────────────────────────────
  function init() {
    hookApiCalls();
    watchModalOpen();
    // Falls Modal noch nicht existiert: polling bis Plugin-Page geladen
    if (!document.getElementById('wpp-modal')) {
      let tries = 0;
      const t = setInterval(() => {
        if (document.getElementById('wpp-modal')) {
          watchModalOpen();
          clearInterval(t);
        }
        if (++tries > 50) clearInterval(t); // max 10s
      }, 200);
    }
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', init);
  } else {
    init();
  }
  // SPA-Nav: nach Route-Wechsel neu hooken
  document.addEventListener('click', (e) => {
    if (e.target.closest && e.target.closest('a[data-link]')) {
      setTimeout(init, 300);
    }
  }, true);

  console.log('[wpp-bundle-patch v1.0] loaded');
})();
