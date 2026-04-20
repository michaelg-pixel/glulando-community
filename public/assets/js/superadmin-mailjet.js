/**
 * glulando SuperAdmin - Mailjet-Einstellungen v1.0
 * 
 * Plattform-weite System-Mail-Keys (fuer alle Tenants).
 * Endpoint: /api/v1/superadmin/mailjet
 * Route:    /superadmin/mailjet
 */
(function () {
  async function PageSAMailjet(_, el) {
    if (typeof Layout !== 'undefined' && Layout.setTitle) Layout.setTitle('System-Mails');
    el.innerHTML = '<h1 class="page-title">📬 System-Mail (Mailjet)</h1><div id="sa-mj-wrap"><div class="skeleton" style="height:400px"></div></div>';

    const data = await API.get('/superadmin/mailjet');
    const m = data?.mailjet || {};
    const wrap = document.getElementById('sa-mj-wrap');

    wrap.innerHTML = `
      <style>
        .mj-grid{display:grid;grid-template-columns:1fr 1fr;gap:12px}
        @media(max-width:600px){.mj-grid{grid-template-columns:1fr}}
        .mj-btns{display:flex;gap:10px;flex-wrap:wrap;margin-top:16px}
        .mj-btns .btn{flex:1;min-width:140px;text-align:center}
        @media(max-width:600px){.mj-btns .btn{flex:unset;width:100%}}
      </style>

      <div class="card mb-4"><div class="card-body">
        <div style="display:flex;align-items:center;gap:12px;margin-bottom:16px;flex-wrap:wrap">
          <span style="font-size:28px">⚙️</span>
          <div style="flex:1;min-width:160px">
            <div class="font-semibold text-lg">Plattform-weite System-Mails</div>
            <div class="text-sm text-muted">Passwort-Reset · Willkommen · Zugangsdaten · Double-Opt-in · Partner-Bestaetigung</div>
          </div>
          <span class="badge badge-${m.configured ? 'success' : 'warning'}">${m.configured ? '✓ Verbunden' : '⚠ Nicht konfiguriert'}</span>
        </div>

        <div class="alert mb-4" style="background:rgba(59,130,246,0.08);border:1px solid rgba(59,130,246,0.2);border-radius:8px;padding:12px 16px;font-size:13px;line-height:1.5">
          💡 Diese Keys gelten fuer <strong>alle Tenants</strong> auf der Plattform. Sie werden verschluesselt in der Datenbank gespeichert.
          Admins sehen hier nichts - nur SuperAdmin. Fuer ihre eigenen Newsletter-Anbieter haben Admins den Autoresponder-Tab.
        </div>

        <div class="mj-grid mb-3">
          <div class="form-group">
            <label class="form-label">Mailjet API-Key</label>
            <input type="password" class="form-input" id="mj-key" placeholder="${m.api_key_mask || 'z.B. abc123...'}">
            ${m.api_key_mask ? `<div class="form-hint">Aktuell: <code>${m.api_key_mask}</code></div>` : ''}
          </div>
          <div class="form-group">
            <label class="form-label">Mailjet Secret</label>
            <input type="password" class="form-input" id="mj-secret" placeholder="${m.secret_mask || 'z.B. def456...'}">
            ${m.secret_mask ? `<div class="form-hint">Aktuell: <code>${m.secret_mask}</code></div>` : ''}
          </div>
        </div>

        <div class="text-xs text-muted mb-2">
          🔒 Verschluesselt gespeichert · Keys holen:
          <a href="https://app.mailjet.com/account/api_keys" target="_blank" class="text-primary">app.mailjet.com/account/api_keys</a>
        </div>
        <div class="text-xs text-muted mb-2">
          📧 Absender: <code>${m.sender_email || '-'}</code> · Partner-Liste: <code>${m.contact_list_id || '-'}</code>
        </div>

        <div class="mj-btns">
          <button class="btn btn-primary" id="mj-save">💾 Speichern</button>
          <button class="btn btn-secondary" id="mj-test" ${m.configured ? '' : 'disabled'}>🧪 Test-Mail</button>
        </div>
      </div></div>
    `;

    document.getElementById('mj-save').addEventListener('click', async () => {
      const key    = document.getElementById('mj-key').value.trim();
      const secret = document.getElementById('mj-secret').value.trim();
      if (!key && !secret) { Toast.error('Key und/oder Secret eingeben.'); return; }
      const btn = document.getElementById('mj-save');
      btn.disabled = true; btn.textContent = 'Speichert...';
      const res = await API.patch('/superadmin/mailjet', { api_key: key, secret_key: secret });
      btn.disabled = false; btn.innerHTML = '💾 Speichern';
      if (res) { Toast.success('Gespeichert!'); PageSAMailjet(null, el); }
    });

    document.getElementById('mj-test').addEventListener('click', async () => {
      const btn = document.getElementById('mj-test');
      btn.disabled = true; btn.textContent = 'Sendet...';
      try {
        const res = await API.post('/superadmin/mailjet/test', {});
        if (res?.success) Toast.success(res.message || 'Test-Mail gesendet!');
        else Toast.error('Fehler beim Versand.');
      } catch (e) { Toast.error('Fehler: ' + (e?.message || 'Unbekannt')); }
      btn.disabled = false; btn.innerHTML = '🧪 Test-Mail';
    });
  }

  if (typeof Router !== 'undefined' && Router.add) {
    Router.add('/superadmin/mailjet', PageSAMailjet, { auth: true, superadmin: true });
  }
})();
