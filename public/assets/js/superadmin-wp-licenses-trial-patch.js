/**
 * superadmin-wp-licenses-trial-patch.js v1.0 (20.05.2026)
 *
 * Patch: Erweitert die WP-Plugin-Lizenz-Liste um einen
 *        "Trial vergeben"-Button. Vergibt manuell eine 7-Tage Trial-Lizenz
 *        (z.B. fuer Influencer, Tester, Outreach).
 *
 * Endpoint: POST /api/v1/superadmin/wp-plugins/licenses/trial
 *           { plugin_id, email }
 *
 * Beobachtet wann #wppl-toolbar im DOM erscheint und injiziert den Button.
 */

(function () {
  'use strict';

  const BTN_ID = 'wppl-trial-btn';
  const MODAL_ID = 'wppl-trial-modal';
  let plugins = [];

  function injectButton() {
    const toolbar = document.getElementById('wppl-toolbar');
    if (!toolbar || document.getElementById(BTN_ID)) return;

    const btn = document.createElement('button');
    btn.id = BTN_ID;
    btn.className = 'btn btn-secondary';
    btn.style.cssText = 'background:#10b981;color:#fff;border:none;font-size:13px;padding:8px 14px';
    btn.innerHTML = '\u{1F381} Trial vergeben';
    btn.onclick = openModal;
    toolbar.appendChild(btn);
  }

  function ensureModal() {
    if (document.getElementById(MODAL_ID)) return;
    const modal = document.createElement('div');
    modal.id = MODAL_ID;
    modal.className = 'modal-backdrop hidden';
    modal.innerHTML = `
      <div class="modal-content" style="max-width:460px">
        <div class="modal-header">
          <h3 style="margin:0">\u{1F381} 7-Tage Trial-Lizenz vergeben</h3>
          <button class="btn btn-ghost btn-sm" id="wppl-trial-close">\u00d7</button>
        </div>
        <div class="modal-body" style="display:flex;flex-direction:column;gap:12px">
          <div style="background:#fef3c7;border-left:3px solid #f59e0b;padding:10px 12px;border-radius:6px;font-size:13px;color:#92400e">
            User erhaelt automatisch eine Mail mit Lizenz-Key. Trial laeuft nach 7 Tagen ab.
          </div>
          <div class="form-group">
            <label class="form-label">Plugin *</label>
            <select id="wppl-trial-plugin" class="form-input"><option value="">\u2014 Bitte waehlen \u2014</option></select>
          </div>
          <div class="form-group">
            <label class="form-label">Email *</label>
            <input id="wppl-trial-email" type="email" class="form-input" placeholder="user@example.com" autocomplete="off">
          </div>
        </div>
        <div class="modal-footer">
          <button class="btn btn-secondary" id="wppl-trial-cancel">Abbrechen</button>
          <button class="btn btn-primary" id="wppl-trial-save" style="background:#10b981;border-color:#10b981">Trial erstellen &amp; Mail senden</button>
        </div>
      </div>
    `;
    document.body.appendChild(modal);

    document.getElementById('wppl-trial-close').onclick = closeModal;
    document.getElementById('wppl-trial-cancel').onclick = closeModal;
    document.getElementById('wppl-trial-save').onclick = saveTrial;
    modal.onclick = (e) => { if (e.target.id === MODAL_ID) closeModal(); };
  }

  async function openModal() {
    ensureModal();
    document.getElementById('wppl-trial-email').value = '';

    // Plugin-Liste laden (cachen)
    if (plugins.length === 0) {
      try {
        const r = await API.get('/superadmin/wp-plugins');
        plugins = (r && r.plugins) ? r.plugins.filter(p => p.status !== 'disabled') : [];
      } catch (e) { plugins = []; }
    }
    const sel = document.getElementById('wppl-trial-plugin');
    sel.innerHTML = '<option value="">\u2014 Bitte waehlen \u2014</option>' +
      plugins.map(p => `<option value="${p.id}">${H.esc(p.name)} (${H.esc(p.slug)})</option>`).join('');
    sel.value = '';

    document.getElementById(MODAL_ID).classList.remove('hidden');
    setTimeout(() => document.getElementById('wppl-trial-plugin').focus(), 50);
  }

  function closeModal() {
    document.getElementById(MODAL_ID).classList.add('hidden');
  }

  async function saveTrial() {
    const pluginId = parseInt(document.getElementById('wppl-trial-plugin').value, 10);
    const email    = document.getElementById('wppl-trial-email').value.trim();

    if (!pluginId)               { Toast.error('Bitte Plugin waehlen'); return; }
    if (!email)                  { Toast.error('Email erforderlich'); return; }
    if (!/^[^@\s]+@[^@\s]+\.[^@\s]+$/.test(email)) {
      Toast.error('Ung\u00fcltige Email-Adresse'); return;
    }

    const btn = document.getElementById('wppl-trial-save');
    btn.disabled = true; btn.textContent = 'Erstellt...';

    try {
      const r = await API.post('/superadmin/wp-plugins/licenses/trial', {
        plugin_id: pluginId, email: email
      });
      if (r && r.success !== false) {
        Toast.success('Trial vergeben + Mail gesendet \u2713');
        closeModal();
        // Lizenz-Liste neu laden falls aktiv
        const tableWrap = document.getElementById('wppl-table-wrap');
        if (tableWrap && typeof window.dispatchEvent === 'function') {
          // Trigger Refresh via Re-Click auf "alle Status"
          const statusSel = document.getElementById('wppl-status');
          if (statusSel) statusSel.dispatchEvent(new Event('change'));
        }
      }
    } catch (e) {
      console.error('[wppl-trial]', e);
      Toast.error('Trial konnte nicht erstellt werden');
    } finally {
      btn.disabled = false;
      btn.textContent = 'Trial erstellen & Mail senden';
    }
  }

  // ── DOM-Observer: Toolbar erscheint dynamisch nach Tab-Render ─────
  function watch() {
    injectButton();
    const mo = new MutationObserver(() => injectButton());
    mo.observe(document.body, { childList: true, subtree: true });
    // Safety: nach 30s aufhoeren um Performance-Drift zu vermeiden
    setTimeout(() => mo.disconnect(), 30000);
  }

  // Initial + bei jedem Route-Hit
  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', watch);
  } else {
    watch();
  }
  // Bei SPA-Navigation neu observen
  window.addEventListener('popstate', () => setTimeout(watch, 100));
  document.addEventListener('click', (e) => {
    if (e.target.closest && e.target.closest('a[data-link]')) {
      setTimeout(watch, 100);
    }
  }, true);

  console.log('[wppl-trial-patch v1.0] loaded');
})();
