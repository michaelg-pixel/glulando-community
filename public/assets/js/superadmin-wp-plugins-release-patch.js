/**
 * superadmin-wp-plugins-release-patch v1.0 (20.05.2026)
 *
 * Erweitert das Plugin-Edit-Modal um einen "Release"-Button.
 * Klick oeffnet kleines Sub-Modal mit Version + Changelog-Form.
 * POST /api/v1/superadmin/wp-plugins/{id}/release.
 *
 * Versendet Push an alle aktiven Lizenz-Inhaber + Auto-Feed-Post.
 */
(function () {
  'use strict';

  function injectReleaseButton(modal) {
    if (!modal || modal.dataset.__wppReleasePatched === '1') return;
    modal.dataset.__wppReleasePatched = '1';

    // Plugin-ID auslesen — Edit-Modal speichert sie meist in data-id oder hidden input
    const pluginId = modal.dataset.pluginId ||
                     modal.querySelector('input[name="plugin_id"]')?.value ||
                     modal.querySelector('[data-plugin-id]')?.dataset.pluginId;

    if (!pluginId) return; // Create-Modal (kein Plugin yet) -> kein Button

    // Bundle-Check: Bundle-Plugins haben keine eigene Version
    const isBundle = modal.querySelector('input[name="is_bundle"]')?.checked;
    if (isBundle) return;

    // Footer-Bereich finden (verschiedene Patterns)
    const footer = modal.querySelector('.modal-footer, [data-modal-footer], .modal-actions') ||
                   modal.querySelector('button[type="submit"]')?.parentElement;
    if (!footer) return;

    const btn = document.createElement('button');
    btn.type = 'button';
    btn.className = 'wpp-release-btn';
    btn.innerHTML = '\u{1F680} Release';
    btn.style.cssText = 'background:#10b981;color:#fff;border:0;border-radius:6px;padding:8px 16px;font-size:13px;font-weight:600;cursor:pointer;margin-right:8px';
    btn.onclick = (e) => {
      e.preventDefault();
      openReleaseModal(parseInt(pluginId, 10), modal);
    };

    footer.insertBefore(btn, footer.firstChild);
  }

  function openReleaseModal(pluginId, parentModal) {
    // Aktuelle Version aus Parent-Modal
    const currentVersionInput = parentModal.querySelector('input[name="current_version"]');
    const currentVersion = (currentVersionInput?.value || '1.0.0').trim();
    const pluginName = parentModal.querySelector('input[name="name"]')?.value || 'Plugin';

    const overlay = document.createElement('div');
    overlay.style.cssText = 'position:fixed;inset:0;background:rgba(0,0,0,.5);z-index:10000;display:flex;align-items:center;justify-content:center;padding:16px';
    overlay.innerHTML = `
      <div style="background:#fff;border-radius:12px;max-width:520px;width:100%;max-height:90vh;overflow:auto;padding:24px">
        <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:18px">
          <h2 style="margin:0;font-size:18px;color:#1e293b">\u{1F680} Release: ${esc(pluginName)}</h2>
          <button class="rls-close" style="background:transparent;border:0;font-size:22px;cursor:pointer;color:#94a3b8">\u00D7</button>
        </div>
        <div style="background:#eff6ff;border-left:3px solid #1E40AF;padding:10px 14px;border-radius:4px;font-size:13px;color:#1e3a8a;margin-bottom:16px;line-height:1.5">
          \u{1F4E2} <strong>Trigger:</strong> Push an alle aktiven Lizenz-Inhaber + Auto-Feed-Post im Q&amp;A-Space.
        </div>
        <div style="margin-bottom:14px">
          <label style="display:block;font-size:13px;font-weight:600;color:#475569;margin-bottom:6px">Neue Version</label>
          <input id="rls-version" type="text" value="" placeholder="z.B. 1.2.0"
            style="width:100%;padding:10px 12px;border:1px solid #cbd5e1;border-radius:6px;font-size:14px;box-sizing:border-box">
          <div style="font-size:12px;color:#94a3b8;margin-top:4px">Aktuell: <code>${esc(currentVersion)}</code></div>
        </div>
        <div style="margin-bottom:14px">
          <label style="display:block;font-size:13px;font-weight:600;color:#475569;margin-bottom:6px">Changelog (optional, max 5000 Zeichen)</label>
          <textarea id="rls-changelog" rows="8" placeholder="\u2022 Bugfix: ...\n\u2022 Neu: ...\n\u2022 Verbesserung: ..."
            style="width:100%;padding:10px 12px;border:1px solid #cbd5e1;border-radius:6px;font-size:14px;box-sizing:border-box;font-family:monospace;resize:vertical"></textarea>
        </div>
        <div id="rls-error" style="display:none;background:#fee2e2;border-left:3px solid #dc2626;padding:10px 14px;border-radius:4px;font-size:13px;color:#991b1b;margin-bottom:14px"></div>
        <div id="rls-result" style="display:none;background:#dcfce7;border-left:3px solid #16a34a;padding:10px 14px;border-radius:4px;font-size:13px;color:#14532d;margin-bottom:14px"></div>
        <div style="display:flex;gap:10px;justify-content:flex-end">
          <button class="rls-close" style="background:#e2e8f0;color:#475569;border:0;border-radius:6px;padding:10px 18px;font-size:13px;font-weight:600;cursor:pointer">Abbrechen</button>
          <button id="rls-submit" style="background:#10b981;color:#fff;border:0;border-radius:6px;padding:10px 18px;font-size:13px;font-weight:600;cursor:pointer">\u{1F680} Release ausl\u00f6sen</button>
        </div>
      </div>
    `;
    document.body.appendChild(overlay);

    overlay.querySelectorAll('.rls-close').forEach(b => {
      b.onclick = () => overlay.remove();
    });
    overlay.addEventListener('click', (e) => {
      if (e.target === overlay) overlay.remove();
    });

    const versionInput = document.getElementById('rls-version');
    versionInput.value = bumpPatch(currentVersion);
    versionInput.focus();
    versionInput.select();

    document.getElementById('rls-submit').onclick = async () => {
      await submitRelease(pluginId, overlay, parentModal);
    };
  }

  function bumpPatch(version) {
    const m = version.match(/^(\d+)\.(\d+)(?:\.(\d+))?(.*)$/);
    if (!m) return version;
    const major = m[1], minor = m[2], patch = parseInt(m[3] || '0', 10) + 1;
    return `${major}.${minor}.${patch}`;
  }

  async function submitRelease(pluginId, overlay, parentModal) {
    const version   = document.getElementById('rls-version').value.trim();
    const changelog = document.getElementById('rls-changelog').value.trim();
    const errBox    = document.getElementById('rls-error');
    const okBox     = document.getElementById('rls-result');
    const btn       = document.getElementById('rls-submit');

    errBox.style.display = 'none';
    okBox.style.display = 'none';

    if (!version) { showErr(errBox, 'Version ist erforderlich'); return; }
    if (!/^\d+\.\d+(\.\d+)?(-[a-zA-Z0-9.]+)?$/.test(version)) {
      showErr(errBox, 'Version-Format ung\u00fcltig (z.B. 1.2.0)');
      return;
    }

    btn.disabled = true;
    btn.innerHTML = 'Released\u2026';

    try {
      const token = (window.State && State.token) || localStorage.getItem('token') || '';
      const r = await fetch('/api/v1/superadmin/wp-plugins/' + pluginId + '/release', {
        method: 'POST',
        headers: {
          'Content-Type': 'application/json',
          'Authorization': 'Bearer ' + token,
        },
        body: JSON.stringify({ version, changelog }),
      });
      const body = await r.json().catch(() => null);

      if (!r.ok) {
        showErr(errBox, (body && (body.message || body.error)) || 'Release fehlgeschlagen');
        btn.disabled = false;
        btn.innerHTML = '\u{1F680} Release ausl\u00f6sen';
        return;
      }

      const data = body.data || body;
      okBox.innerHTML = `\u2713 <strong>v${esc(data.version)}</strong> released.<br>
        Push: ${data.push_sent}/${data.push_total} versendet \u2022
        Feed-Post: ${data.post_id ? '#' + data.post_id : 'keiner (kein Q&A-Space)'}`;
      okBox.style.display = 'block';

      // Parent-Modal: aktuelle Version aktualisieren
      const cvInput = parentModal.querySelector('input[name="current_version"]');
      if (cvInput) cvInput.value = data.version;

      btn.innerHTML = '\u2713 Fertig';
      setTimeout(() => overlay.remove(), 2500);

      // Plugin-Liste neu laden falls Tabelle offen
      if (typeof window.reloadPluginsTable === 'function') {
        try { window.reloadPluginsTable(); } catch (e) {}
      }
    } catch (e) {
      showErr(errBox, 'Netzwerkfehler: ' + e.message);
      btn.disabled = false;
      btn.innerHTML = '\u{1F680} Release ausl\u00f6sen';
    }
  }

  function showErr(el, msg) {
    el.textContent = msg;
    el.style.display = 'block';
  }

  function esc(s) {
    return String(s || '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'})[c]);
  }

  // ── Modal-Detection ─────────────────────────────────────────────
  const observer = new MutationObserver(() => {
    // Sucht nach Plugin-Edit-Modals (verschiedene Patterns)
    document.querySelectorAll('.wp-plugin-modal, [data-modal="wp-plugin"], .modal.wp-plugin-edit').forEach(m => {
      if (m.classList.contains('hidden') || m.style.display === 'none') return;
      injectReleaseButton(m);
    });
  });
  observer.observe(document.body, { childList: true, subtree: true, attributeFilter: ['class', 'style'] });

  console.log('[wp-plugins-release-patch v1.0] loaded');
})();
