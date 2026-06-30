/**
 * superadmin-mail-campaigns.js — v2.0 (Stufe 2)
 *
 * SuperAdmin-Seite: Mailjet-Kontaktlisten + Kontakte anzeigen. Grundlage fuer
 * spaeteren Versand (Stufe 4) und Glulando-Filter (Stufe 3).
 *
 * Echte Router-Seite (Muster wie superadmin-seo.js) -> reload-fest.
 * Endpoints:
 *   GET /superadmin/mailjet-campaigns/lists
 *   GET /superadmin/mailjet-campaigns/contacts?list_id=X&offset=0
 *
 * Route: /superadmin/mail-campaigns
 */
async function PageSuperAdminMailCampaigns(_, el) {
  Layout.setTitle('Mailjet-Kampagnen');
  el.innerHTML = `
  <h1 class="page-title" style="margin:0 0 4px">📨 Mailjet-Kampagnen</h1>
  <p class="text-sm text-muted mb-6">Leads direkt aus deinen Mailjet-Listen anzeigen. Versand &amp; Glulando-Filter (z.B. „nicht in Community") folgen in den nächsten Stufen.</p>

  <div class="card mb-6"><div class="card-body">
    <div class="flex justify-between items-center mb-3 flex-wrap gap-2">
      <h3 class="font-semibold" style="margin:0">Mailjet-Liste wählen</h3>
      <button class="btn btn-secondary btn-sm" id="mjc-reload">↻ Listen neu laden</button>
    </div>
    <div class="form-group" style="margin:0">
      <select class="form-input" id="mjc-list" style="max-width:420px">
        <option value="0">— Liste wählen —</option>
      </select>
    </div>
  </div></div>

  <div class="card"><div class="card-body">
    <div class="flex justify-between items-center mb-3 flex-wrap gap-2">
      <h3 class="font-semibold" style="margin:0">Kontakte <span id="mjc-count" class="text-sm text-muted"></span></h3>
    </div>
    <div id="mjc-list-box"><p class="text-sm text-muted">Wähle oben eine Liste, um die Kontakte zu sehen.</p></div>
  </div></div>
  `;

  async function loadLists() {
    const sel = document.getElementById('mjc-list');
    const d = await API.get('/superadmin/mailjet-campaigns/lists');
    const lists = d?.lists || [];
    if (!lists.length) {
      sel.innerHTML = '<option value="0">Keine Listen gefunden</option>';
      return;
    }
    sel.innerHTML = '<option value="0">— Liste wählen —</option>' +
      lists.map(l => `<option value="${l.id}">${H.esc(l.name)} (${l.subscriber_count || 0})</option>`).join('');
  }

  async function loadContacts(listId) {
    const box = document.getElementById('mjc-list-box');
    const countEl = document.getElementById('mjc-count');
    box.innerHTML = '<div class="skeleton" style="height:200px;border-radius:12px"></div>';
    countEl.textContent = '';

    const d = await API.get('/superadmin/mailjet-campaigns/contacts?list_id=' + encodeURIComponent(listId) + '&offset=0');
    if (!d) { box.innerHTML = '<p class="text-sm text-muted">Kontakte konnten nicht geladen werden.</p>'; return; }

    const contacts = d.contacts || [];
    const total = d.total || contacts.length;
    countEl.textContent = `· ${contacts.length} von ${total}`;

    if (!contacts.length) {
      box.innerHTML = '<p class="text-sm text-muted">Keine Kontakte in dieser Liste.</p>';
      return;
    }

    const rows = contacts.map(c => `
      <tr style="border-bottom:1px solid var(--border,#e5e7eb)">
        <td style="padding:8px 10px;font-size:13px">${H.esc(c.email)}</td>
        <td style="padding:8px 10px;font-size:13px;color:var(--mute,#888)">${H.esc(c.name || '—')}</td>
      </tr>`).join('');

    const moreNote = d.has_more
      ? `<p class="text-sm text-muted mt-2">Erste ${contacts.length} angezeigt. Vollständige Pagination + Versand folgen in Stufe 4.</p>`
      : '';

    box.innerHTML = `
      <div style="overflow-x:auto">
        <table style="width:100%;border-collapse:collapse">
          <thead><tr style="border-bottom:2px solid var(--border,#e5e7eb)">
            <th style="padding:8px 10px;text-align:left;font-size:11px;text-transform:uppercase;color:var(--mute,#888)">E-Mail</th>
            <th style="padding:8px 10px;text-align:left;font-size:11px;text-transform:uppercase;color:var(--mute,#888)">Name</th>
          </tr></thead>
          <tbody>${rows}</tbody>
        </table>
      </div>${moreNote}`;
  }

  document.getElementById('mjc-list').onchange = function () {
    const id = parseInt(this.value, 10) || 0;
    if (id > 0) loadContacts(id);
    else {
      document.getElementById('mjc-list-box').innerHTML = '<p class="text-sm text-muted">Wähle oben eine Liste, um die Kontakte zu sehen.</p>';
      document.getElementById('mjc-count').textContent = '';
    }
  };
  document.getElementById('mjc-reload').onclick = loadLists;

  loadLists();
}

Router.add('/superadmin/mail-campaigns', PageSuperAdminMailCampaigns, { auth: true, superadmin: true });
