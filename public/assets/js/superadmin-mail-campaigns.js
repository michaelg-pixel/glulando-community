/**
 * superadmin-mail-campaigns.js — v3.0 (Stufe 3)
 *
 * SuperAdmin-Seite: Mailjet-Kontaktlisten + Kontakte + Glulando-Filter.
 * v3.0: + Filter-Dropdown (not_in_community / in_community / plugin_buyers).
 * v2.0: Listen + Kontakte anzeigen.
 *
 * Echte Router-Seite (Muster wie superadmin-seo.js) -> reload-fest.
 * Route: /superadmin/mail-campaigns
 */
async function PageSuperAdminMailCampaigns(_, el) {
  Layout.setTitle('Mailjet-Kampagnen');
  el.innerHTML = `
  <h1 class="page-title" style="margin:0 0 4px">📨 Mailjet-Kampagnen</h1>
  <p class="text-sm text-muted mb-6">Leads aus deinen Mailjet-Listen anzeigen — mit Glulando-Filtern, die Mailjet selbst nicht kann. Versand folgt in Stufe 4.</p>

  <div class="card mb-6"><div class="card-body">
    <div class="flex justify-between items-center mb-3 flex-wrap gap-2">
      <h3 class="font-semibold" style="margin:0">Liste &amp; Filter</h3>
      <button class="btn btn-secondary btn-sm" id="mjc-reload">↻ Listen neu laden</button>
    </div>
    <div class="flex gap-3 flex-wrap" style="align-items:flex-end">
      <div class="form-group" style="margin:0;flex:1;min-width:220px">
        <label class="form-label">Mailjet-Liste</label>
        <select class="form-input" id="mjc-list">
          <option value="0">— Liste wählen —</option>
        </select>
      </div>
      <div class="form-group" style="margin:0;min-width:220px">
        <label class="form-label">Glulando-Filter</label>
        <select class="form-input" id="mjc-filter">
          <option value="none">Alle Kontakte</option>
          <option value="not_in_community">Nur NICHT in Community</option>
          <option value="in_community">Nur IN Community</option>
          <option value="plugin_buyers">Nur Plugin-Käufer</option>
        </select>
      </div>
    </div>
    <p class="text-sm text-muted mt-2" id="mjc-filter-hint"></p>
  </div></div>

  <div class="card"><div class="card-body">
    <div class="flex justify-between items-center mb-3 flex-wrap gap-2">
      <h3 class="font-semibold" style="margin:0">Kontakte <span id="mjc-count" class="text-sm text-muted"></span></h3>
    </div>
    <div id="mjc-list-box"><p class="text-sm text-muted">Wähle oben eine Liste, um die Kontakte zu sehen.</p></div>
  </div></div>
  `;

  const FILTER_HINTS = {
    none: '',
    not_in_community: 'Leads, die gekauft/eingetragen sind, aber noch KEIN Community-Konto haben — deine heißesten Conversion-Kandidaten.',
    in_community: 'Kontakte, die bereits ein Community-Konto haben.',
    plugin_buyers: 'Kontakte, die ein WP-Plugin gekauft haben (Abgleich über Kauf-E-Mail).'
  };

  function currentFilter() {
    const f = document.getElementById('mjc-filter');
    return f ? f.value : 'none';
  }
  function currentList() {
    const l = document.getElementById('mjc-list');
    return l ? (parseInt(l.value, 10) || 0) : 0;
  }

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

  async function loadContacts() {
    const listId = currentList();
    const filter = currentFilter();
    const box = document.getElementById('mjc-list-box');
    const countEl = document.getElementById('mjc-count');

    if (listId <= 0) {
      box.innerHTML = '<p class="text-sm text-muted">Wähle oben eine Liste, um die Kontakte zu sehen.</p>';
      countEl.textContent = '';
      return;
    }

    box.innerHTML = '<div class="skeleton" style="height:200px;border-radius:12px"></div>';
    countEl.textContent = '';

    const d = await API.get('/superadmin/mailjet-campaigns/contacts?list_id=' +
      encodeURIComponent(listId) + '&offset=0&filter=' + encodeURIComponent(filter));
    if (!d) { box.innerHTML = '<p class="text-sm text-muted">Kontakte konnten nicht geladen werden.</p>'; return; }

    const contacts = d.contacts || [];
    const total = d.total || 0;
    const rawCount = d.returned_raw || 0;

    if (filter !== 'none') {
      countEl.textContent = `· ${contacts.length} gefiltert (aus ${rawCount} geladen)`;
    } else {
      countEl.textContent = `· ${contacts.length} von ${total}`;
    }

    if (!contacts.length) {
      const msg = filter !== 'none'
        ? 'Keine Kontakte entsprechen diesem Filter (auf der geladenen Seite).'
        : 'Keine Kontakte in dieser Liste.';
      box.innerHTML = `<p class="text-sm text-muted">${msg}</p>`;
      return;
    }

    const rows = contacts.map(c => `
      <tr style="border-bottom:1px solid var(--border,#e5e7eb)">
        <td style="padding:8px 10px;font-size:13px">${H.esc(c.email)}</td>
        <td style="padding:8px 10px;font-size:13px;color:var(--mute,#888)">${H.esc(c.name || '—')}</td>
      </tr>`).join('');

    const moreNote = d.has_more
      ? `<p class="text-sm text-muted mt-2">Es sind mehr Kontakte vorhanden (${total} gesamt). Vollständige Pagination + Versand folgen in Stufe 4.</p>`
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

  function updateFilterHint() {
    document.getElementById('mjc-filter-hint').textContent = FILTER_HINTS[currentFilter()] || '';
  }

  document.getElementById('mjc-list').onchange = loadContacts;
  document.getElementById('mjc-filter').onchange = function () { updateFilterHint(); loadContacts(); };
  document.getElementById('mjc-reload').onclick = loadLists;

  updateFilterHint();
  loadLists();
}

Router.add('/superadmin/mail-campaigns', PageSuperAdminMailCampaigns, { auth: true, superadmin: true });
