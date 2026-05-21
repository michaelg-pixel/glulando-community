/**
 * superadmin-wp-plugins-release-patch v1.1 (20.05.2026)
 *
 * v1.1 Komplett-Rewrite nach echtem Modal-Pattern (#wpp-modal):
 *   - Modal ist #wpp-modal mit .hidden-Toggle (kein data-plugin-id!)
 *   - Plugin-ID via Slug -> /superadmin/wp-plugins Lookup (wie space-patch)
 *   - Button in .modal-footer, nur im Edit-Modus (Slug vorhanden + Titel "bearbeiten")
 *   - Bundles ausgeschlossen
 *
 * Endpoint: POST /api/v1/superadmin/wp-plugins/{id}/release
 *   Body { version, changelog } -> Push an Lizenz-Inhaber + Feed-Post.
 */
(function () {
  'use strict';

  const BTN_ID = 'wpp-release-btn';

  function esc(s) {
    return String(s || '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'})[c]);
  }

  // Edit-Modus erkennen: Titel enthaelt "bearbeiten" + Slug ist gefuellt
  function isEditMode() {
    const title = document.getElementById('wpp-modal-title');
    const slug  = document.getElementById('wpp-slug');
    return title && slug && title.textContent.indexOf('bearbeiten') >= 0 && slug.value.trim() !== '';
  }

  async function resolvePluginId(slug) {
    try {
      const r = await API.get('/superadmin/wp-plugins');
      const plugins = (r && r.plugins) ? r.plugins : [];
      return plugins.find(p => p.slug === slug) || null;
    } catch (e) { return null; }
  }

  async function injectButton() {
    const footer = document.querySelector('#wpp-modal .modal-footer');
    if (!footer) return;
    if (document.getElementById(BTN_ID)) return;
    if (!isEditMode()) return;

    const slug = document.getElementById('wpp-slug').value.trim();
    const plugin = await resolvePluginId(slug);
    if (!plugin) return;
    if (plugin.is_bundle) return; // Bundles haben keine eigene Version

    // Re-Check: Modal koennte zwischenzeitlich geschlossen worden sein
    if (document.getElementById('wpp-modal').classList.contains('hidden')) return;
    if (document.getElementById(BTN_ID)) return;

    const btn = document.createElement('button');
    btn.id = BTN_ID;
    btn.type = 'button';
    btn.className = 'btn btn-sm';
    btn.style.cssText = 'background:#10b981;color:#fff;margin-right:auto';
    btn.innerHTML = '\u{1F680} Release';
    btn.onclick = () => openReleaseModal(plugin);

    // Ganz links im Footer (margin-right:auto schiebt Rest nach rechts)
    footer.insertBefore(btn, footer.firstChild);
  }

  function bumpPatch(version) {
    const m = String(version || '').match(/^(\d+)\.(\d+)(?:\.(\d+))?(.*)$/);
    if (!m) return '1.0.1';
    return `${m[1]}.${m[2]}.${parseInt(m[3] || '0', 10) + 1}`;
  }

  function openReleaseModal(plugin) {
    const currentVersion = (document.getElementById('wpp-version')?.value || plugin.current_version || '1.0.0').trim();

    const overlay = document.createElement('div');
    overlay.id = 'wpp-release-overlay';
    overlay.style.cssText = 'position:fixed;inset:0;background:rgba(0,0,0,.55);z-index:10050;display:flex;align-items:center;justify-content:center;padding:16px';
    overlay.innerHTML = `
      <div style="background:#fff;border-radius:12px;max-width:520px;width:100%;max-height:90vh;overflow:auto;padding:22px">
        <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:16px">
          <h3 style="margin:0;font-size:17px;color:#1e293b">\u{1F680} Release: ${esc(plugin.name)}</h3>
          <button class="rls-close" style="background:transparent;border:0;font-size:24px;cursor:pointer;color:#94a3b8;line-height:1">\u00D7</button>
        </div>
        <div style="background:#eff6ff;border-left:3px solid #1E40AF;padding:10px 13px;border-radius:4px;font-size:12.5px;color:#1e3a8a;margin-bottom:16px;line-height:1.5">
          \u{1F4E2} Push an alle aktiven Lizenz-Inhaber + Auto-Feed-Post im Q&amp;A-Space.
        </div>
        <div style="margin-bottom:13px">
          <label style="display:block;font-size:13px;font-weight:600;color:#475569;margin-bottom:5px">Neue Version</label>
          <input id="rls-version" type="text" value="${esc(bumpPatch(currentVersion))}" placeholder="1.2.0"
            style="width:100%;padding:10px 12px;border:1px solid #cbd5e1;border-radius:6px;font-size:14px;box-sizing:border-box">
          <div style="font-size:12px;color:#94a3b8;margin-top:4px">Aktuell: <code>${esc(currentVersion)}</code></div>
        </div>
        <div style="margin-bottom:13px">
          <label style="display:block;font-size:13px;font-weight:600;color:#475569;margin-bottom:5px">Changelog (optional)</label>
          <textarea id="rls-changelog" rows="7" placeholder="\u2022 Neu: ...\n\u2022 Bugfix: ...\n\u2022 Verbesserung: ..."
            style="width:100%;padding:10px 12px;border:1px solid #cbd5e1;border-radius:6px;font-size:13.5px;box-sizing:border-box;resize:vertical;line-height:1.5"></textarea>
        </div>
        <div id="rls-error" style="display:none;background:#fee2e2;border-left:3px solid #dc2626;padding:9px 13px;border-radius:4px;font-size:12.5px;color:#991b1b;margin-bottom:12px"></div>
        <div id="rls-ok" style="display:none;background:#dcfce7;border-left:3px solid #16a34a;padding:9px 13px;border-radius:4px;font-size:12.5px;color:#14532d;margin-bottom:12px;line-height:1.5"></div>
        <div style="display:flex;gap:10px;justify-content:flex-end">
          <button class="rls-close" style="background:#e2e8f0;color:#475569;border:0;border-radius:6px;padding:10px 18px;font-size:13px;font-weight:600;cursor:pointer">Abbrechen</button>
          <button id="rls-submit" style="background:#10b981;color:#fff;border:0;border-radius:6px;padding:10px 18px;font-size:13px;font-weight:600;cursor:pointer">\u{1F680} Release ausl\u00f6sen</button>
        </div>
      </div>
    `;
    document.body.appendChild(overlay);

    overlay.querySelectorAll('.rls-close').forEach(b => b.onclick = () => overlay.remove());
    overlay.addEventListener('click', (e) => { if (e.target === overlay) overlay.remove(); });

    const vIn = document.getElementById('rls-version');
    vIn.focus(); vIn.select();

    document.getElementById('rls-submit').onclick = () => submitRelease(plugin.id, overlay);
  }

  async function submitRelease(pluginId, overlay) {
    const version   = document.getElementById('rls-version').value.trim();
    const changelog = document.getElementById('rls-changelog').value.trim();
    const errBox = document.getElementById('rls-error');
    const okBox  = document.getElementById('rls-ok');
    const btn    = document.getElementById('rls-submit');

    errBox.style.display = 'none';
    okBox.style.display = 'none';

    if (!version) { errBox.textContent = 'Version erforderlich'; errBox.style.display = 'block'; return; }
    if (!/^\d+\.\d+(\.\d+)?(-[a-zA-Z0-9.]+)?$/.test(version)) {
      errBox.textContent = 'Version-Format ung\u00fcltig (z.B. 1.2.0)';
      errBox.style.display = 'block';
      return;
    }

    btn.disabled = true;
    btn.textContent = 'Released\u2026';

    try {
      const r = await API.post('/superadmin/wp-plugins/' + pluginId + '/release', { version, changelog });
      const data = r && r.data ? r.data : r;

      okBox.innerHTML = `\u2713 <strong>v${esc(data.version || version)}</strong> released.<br>`
        + `Push: ${data.push_sent ?? 0}/${data.push_total ?? 0} \u2022 `
        + `Feed-Post: ${data.post_id ? '#' + data.post_id : 'keiner (kein Q&A-Space)'}`;
      okBox.style.display = 'block';

      // Version im Parent-Modal aktualisieren
      const cv = document.getElementById('wpp-version');
      if (cv) cv.value = data.version || version;

      btn.textContent = '\u2713 Fertig';
      if (typeof Toast !== 'undefined') Toast.success('Release v' + (data.version || version) + ' ausgel\u00f6st');
      setTimeout(() => overlay.remove(), 2500);
    } catch (e) {
      errBox.textContent = (e && e.message) || 'Release fehlgeschlagen';
      errBox.style.display = 'block';
      btn.disabled = false;
      btn.innerHTML = '\u{1F680} Release ausl\u00f6sen';
    }
  }

  // ── Modal-Open beobachten (#wpp-modal .hidden-Toggle) ────────────
  function watchModal() {
    const modal = document.getElementById('wpp-modal');
    if (!modal) return false;

    new MutationObserver(() => {
      if (modal.classList.contains('hidden')) return;
      // Slug-Input braucht evtl. Moment bis gefuellt (openEdit ist async)
      setTimeout(injectButton, 250);
    }).observe(modal, { attributes: true, attributeFilter: ['class'] });
    return true;
  }

  function init() {
    if (watchModal()) return;
    let tries = 0;
    const t = setInterval(() => {
      if (watchModal() || ++tries > 50) clearInterval(t);
    }, 200);
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', init);
  } else {
    init();
  }
  // SPA-Navigation: bei Klick auf Links neu prüfen
  document.addEventListener('click', (e) => {
    if (e.target.closest && e.target.closest('a[data-link]')) setTimeout(init, 300);
  }, true);

  console.log('[wp-plugins-release-patch v1.1] loaded');
})();
