/**
 * superadmin-wp-licenses-trial-patch.js v1.2 (21.05.2026)
 *
 * v1.2: Ehrlicher Mail-Status. Backend (WpPluginLicenseService v1.8) liefert
 *       jetzt data.email_sent. Statt pauschalem "Mail gesendet ✓" zeigt der
 *       Toast:
 *         email_sent === false -> Fehler-Toast "Versand fehlgeschlagen, Mailjet pruefen"
 *         email_sent === true  -> Erfolg + Hinweis "ggf. Spam pruefen"
 *         undefined            -> neutral "Trial vergeben ✓"
 *
 * v1.1 Bugfixes:
 *   - BUG #1: MutationObserver mit subtree:true auf body war Performance-Killer.
 *             Ersetzt durch gezieltes Polling (max 5s) + Tab-Click-Listener.
 *   - BUG #2: Server-Fehler-Messages wurden geschluckt. Jetzt: direkter fetch
 *             mit Body-Parse, zeigt z.B. "Trial bereits vergeben" exakt an.
 *
 * Patch: Erweitert die WP-Plugin-Lizenz-Liste um einen
 *        "Trial vergeben"-Button (vergibt manuell 7-Tage Trial-Lizenz).
 *
 * Endpoint: POST /api/v1/superadmin/wp-plugins/licenses/trial
 *           { plugin_id, email }
 */

(function () {
  'use strict';

  const BTN_ID    = 'wppl-trial-btn';
  const MODAL_ID  = 'wppl-trial-modal';
  const SELF_PATH = '/superadmin/wp-plugin-licenses';
  let plugins = [];

  function injectButton() {
    const toolbar = document.getElementById('wppl-toolbar');
    if (!toolbar) return false;
    if (document.getElementById(BTN_ID)) return true;

    const btn = document.createElement('button');
    btn.id = BTN_ID;
    btn.type = 'button';
    btn.className = 'btn btn-primary';
    btn.style.cssText = 'background:#10b981;border-color:#10b981;color:#fff;font-size:13px;padding:8px 14px';
    btn.innerHTML = '\u{1F381} Trial vergeben';
    btn.onclick = openModal;
    toolbar.appendChild(btn);
    return true;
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
            User erh\u00e4lt automatisch eine Mail mit Lizenz-Key. Trial l\u00e4uft nach 7 Tagen ab.
          </div>
          <div class="form-group">
            <label class="form-label">Plugin *</label>
            <select id="wppl-trial-plugin" class="form-input"><option value="">\u2014 Bitte w\u00e4hlen \u2014</option></select>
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

    if (plugins.length === 0) {
      try {
        const r = await API.get('/superadmin/wp-plugins');
        plugins = (r && r.plugins) ? r.plugins.filter(p => p.status !== 'disabled') : [];
      } catch (e) { plugins = []; }
    }
    const sel = document.getElementById('wppl-trial-plugin');
    sel.innerHTML = '<option value="">\u2014 Bitte w\u00e4hlen \u2014</option>' +
      plugins.map(p => `<option value="${p.id}">${H.esc(p.name)} (${H.esc(p.slug)})</option>`).join('');
    sel.value = '';

    document.getElementById(MODAL_ID).classList.remove('hidden');
    setTimeout(() => document.getElementById('wppl-trial-plugin').focus(), 50);
  }

  function closeModal() {
    document.getElementById(MODAL_ID).classList.add('hidden');
  }

  /**
   * BUG #2 Fix: Direkter fetch mit Body-Parse, damit Server-Fehler
   * (z.B. "Trial bereits vergeben") exakt angezeigt werden.
   * v1.2: zeigt zusaetzlich den echten Mail-Versand-Status (email_sent).
   */
  async function saveTrial() {
    const pluginId = parseInt(document.getElementById('wppl-trial-plugin').value, 10);
    const email    = document.getElementById('wppl-trial-email').value.trim();

    if (!pluginId)               { Toast.error('Bitte Plugin w\u00e4hlen'); return; }
    if (!email)                  { Toast.error('Email erforderlich'); return; }
    if (!/^[^@\s]+@[^@\s]+\.[^@\s]+$/.test(email)) {
      Toast.error('Ung\u00fcltige Email-Adresse'); return;
    }

    const btn = document.getElementById('wppl-trial-save');
    btn.disabled = true; btn.textContent = 'Erstellt...';

    try {
      const token = (typeof State !== 'undefined' && State.token) ? State.token : '';
      const base  = (typeof API !== 'undefined' && API.base) ? API.base : '/api/v1';
      const headers = { 'Content-Type': 'application/json', 'Accept': 'application/json' };
      if (token) headers['Authorization'] = 'Bearer ' + token;

      const res = await fetch(base + '/superadmin/wp-plugins/licenses/trial', {
        method: 'POST', headers, credentials: 'include',
        body: JSON.stringify({ plugin_id: pluginId, email: email }),
      });

      let body = null;
      try { body = await res.json(); } catch (e) {}

      if (!res.ok) {
        const msg = (body && (body.message || body.error)) || 'Trial konnte nicht erstellt werden';
        Toast.error(msg);
        return;
      }

      // v1.2: ehrlicher Mail-Status statt pauschalem "Mail gesendet"
      const data = (body && body.data) ? body.data : (body || {});
      if (data.email_sent === false) {
        Toast.error('Trial-Lizenz erstellt \u2014 ABER E-Mail-Versand fehlgeschlagen. Bitte Mailjet-Absender (kontakt@glulando.de) & API-Key pr\u00fcfen.');
      } else if (data.email_sent === true) {
        Toast.success('Trial vergeben + Mail gesendet \u2713 (nicht im Posteingang? Spam-Ordner pr\u00fcfen)');
      } else {
        Toast.success('Trial vergeben \u2713');
      }
      closeModal();

      // Lizenz-Liste refresh: Status-Dropdown auf "all" triggert reloadLicenseTable
      const statusSel = document.getElementById('wppl-status');
      if (statusSel) statusSel.dispatchEvent(new Event('change'));
    } catch (e) {
      console.error('[wppl-trial]', e);
      Toast.error('Netzwerk-Fehler: ' + (e.message || 'unbekannt'));
    } finally {
      btn.disabled = false;
      btn.textContent = 'Trial erstellen & Mail senden';
    }
  }

  /**
   * BUG #1 Fix: Statt MutationObserver auf body → gezieltes Polling.
   * Toolbar ist meistens binnen <500ms da. Max 5s, dann aufhoeren.
   */
  function tryInjectWithPolling(maxAttempts) {
    maxAttempts = maxAttempts || 25; // 25 * 200ms = 5s
    if (location.pathname !== SELF_PATH) return;
    let attempts = 0;
    const tick = () => {
      if (injectButton()) return;
      if (++attempts < maxAttempts) setTimeout(tick, 200);
    };
    tick();
  }

  // Initial-Versuch
  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', () => tryInjectWithPolling());
  } else {
    tryInjectWithPolling();
  }

  // SPA-Navigation: bei popstate und bei Sidebar-Click neu versuchen
  window.addEventListener('popstate', () => setTimeout(() => tryInjectWithPolling(), 100));
  document.addEventListener('click', (e) => {
    if (e.target.closest && e.target.closest('a[data-link]')) {
      setTimeout(() => tryInjectWithPolling(), 100);
    }
    // Tab-Wechsel innerhalb der Lizenz-Page: Toolbar wird neu gerendert
    if (e.target.classList && e.target.classList.contains('wppl-tab')) {
      setTimeout(() => tryInjectWithPolling(15), 50);
    }
  }, true);

  console.log('[wppl-trial-patch v1.2] loaded');
})();
