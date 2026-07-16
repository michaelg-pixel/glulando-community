/**
 * superadmin-webinars.js — v1.5
 * SuperAdmin-Tab "Webinare": Liste, Anlegen/Bearbeiten, Splittest-Stats.
 * v1.5 16.07.2026: + only_noshow pro Follow-up-Mail (Checkbox "nur an
 *   Nicht-Teilnehmer"). Wird mitgespeichert; der WebinarSequenceService filtert
 *   dann auf attended=0. Sinnvoll v.a. bei Anker "Webinar-Termin"
 *   (Replay/Letzte-Chance-Mails).
 * v1.4 16.07.2026: + Follow-up-Mail-Sequenz nach DOI/Termin. Beliebig viele
 *   Mails: Anker (DOI/Termin), Zeitversatz (Min/Std/Tage), Betreff, Text, aktiv.
 *   Wird als followup_sequence gespeichert. Vorbelegt aus
 *   followup_sequence_effective (eigene oder globale Default-Mails).
 * v1.3 26.06.2026: Editor schließt nach dem Speichern automatisch (statt neu
 *   zu laden). Beim erstmaligen Anlegen wird er für den Embed-Code geöffnet
 *   gehalten.
 * v1.2 26.06.2026: Einlassfenster (join_grace_minutes) — ab wann nach Start
 *   kein Eintritt mehr; Sperrseite zeigt nächsten Termin. 0 = immer offen.
 * v1.1 25.06.2026: Pro-Tag-Zeitpicker (eigene Slots je Wochentag, type=time),
 *   "Tage im Voraus"-Feld (show_days_ahead), Wartemusik entfernt, Embed-Code
 *   immer sichtbar (auch beim Bearbeiten).
 * Uploads via /api/v1/upload/image. Registriert Route /superadmin/webinars.
 */
async function PageSuperAdminWebinars(_, el) {
  Layout.setTitle('Webinare');
  el.innerHTML = `
  <h1 class="page-title" style="margin:0 0 4px">Webinare</h1>
  <p class="text-sm text-muted mb-6">Evergreen-Webinare verwalten: Video, Termine je Wochentag, Warteraum (Moderator-Bild, Slideshow), Anmelde-Embed & Splittest.</p>

  <div class="flex gap-2 mb-4 flex-wrap">
    <button class="btn btn-primary" id="wb-new">${icon('plus')} Neues Webinar</button>
  </div>

  <div id="wb-list"><div class="skeleton" style="height:160px;border-radius:12px"></div></div>

  <div id="wb-editor"></div>
  `;

  const DAYS = [['mon','Montag'],['tue','Dienstag'],['wed','Mittwoch'],['thu','Donnerstag'],['fri','Freitag'],['sat','Samstag'],['sun','Sonntag']];
  const val = id => (document.getElementById(id)?.value || '').trim();
  const checked = id => !!document.getElementById(id)?.checked;

  function embedSnippet(slug) {
    return `<div id="gl-webinar" data-webinar="${slug}" data-variant="A"></div>\n<script src="https://community.glulando.de/assets/js/webinar-embed.js" defer><\/script>`;
  }

  // ── Zeitversatz-Umrechnung Minuten <-> {wert, einheit} ──────────
  function offsetToUnit(min) {
    min = Math.max(0, parseInt(min) || 0);
    if (min && min % 1440 === 0) return { value: min / 1440, unit: 'd' };
    if (min && min % 60 === 0) return { value: min / 60, unit: 'h' };
    return { value: min, unit: 'm' };
  }
  function unitToOffset(value, unit) {
    const v = Math.max(0, parseInt(value) || 0);
    if (unit === 'd') return v * 1440;
    if (unit === 'h') return v * 60;
    return v;
  }

  // ── Liste ──────────────────────────────────────────────────────
  async function loadList() {
    const d = await API.get('/superadmin/webinars');
    const list = document.getElementById('wb-list');
    const items = d?.webinars || [];
    if (!items.length) {
      list.innerHTML = '<div class="card"><div class="card-body text-sm text-muted">Noch keine Webinare. Lege oben dein erstes an.</div></div>';
      return;
    }
    list.innerHTML = items.map(w => `
      <div class="card" style="margin-bottom:8px"><div class="card-body" style="display:flex;align-items:center;gap:12px;padding:14px 16px">
        <div style="flex:1;min-width:0">
          <div class="font-semibold truncate">${H.esc(w.title)}</div>
          <div class="text-sm text-muted truncate">
            /${H.esc(w.slug)} · ${w.duration_minutes || 60} Min ·
            📧 ${w.reg_email || 0} Anm. · 📱 ${w.reg_wa || 0} WA-Klicks
          </div>
        </div>
        <button class="btn btn-secondary btn-sm wb-stats" data-id="${w.id}" title="Splittest">📊</button>
        <a class="btn btn-secondary btn-sm" href="https://community.glulando.de/webinarraum/${H.esc(w.slug)}/live" target="_blank" rel="noopener" title="Raum öffnen">↗</a>
        <button class="btn btn-secondary btn-sm wb-edit" data-id="${w.id}">Bearbeiten</button>
        <button class="btn btn-danger btn-sm wb-del" data-id="${w.id}">${icon('close')}</button>
      </div></div>`).join('');
    list.querySelectorAll('.wb-edit').forEach(b => b.onclick = () => openEditor(b.dataset.id));
    list.querySelectorAll('.wb-stats').forEach(b => b.onclick = () => openStats(b.dataset.id));
    list.querySelectorAll('.wb-del').forEach(b => b.onclick = async () => {
      if (confirm('Webinar wirklich entfernen?')) { await API.del('/superadmin/webinars/' + b.dataset.id); loadList(); document.getElementById('wb-editor').innerHTML = ''; }
    });
  }

  // ── Pro-Tag-Slots: aus Schedule lesen (slots{} oder alt days+times) ──
  function readSlots(sched) {
    const out = {};
    DAYS.forEach(([k]) => out[k] = []);
    if (sched && sched.slots && typeof sched.slots === 'object') {
      DAYS.forEach(([k]) => { if (Array.isArray(sched.slots[k])) out[k] = sched.slots[k].slice(); });
      return out;
    }
    // Fallback altes Format: days[] + times[] global
    if (sched && Array.isArray(sched.days) && Array.isArray(sched.times)) {
      sched.days.forEach(k => { if (out[k]) out[k] = sched.times.slice(); });
    }
    return out;
  }

  // ── Editor (Anlegen/Bearbeiten) ────────────────────────────────
  async function openEditor(id) {
    let w = {};
    if (id) {
      const d = await API.get('/superadmin/webinars/' + id);
      w = d?.webinar || {};
    }
    let sched = {};
    try { sched = w.evergreen_schedule ? JSON.parse(w.evergreen_schedule) : {}; } catch (e) { sched = {}; }
    let slides = [];
    try { slides = w.waiting_slides ? JSON.parse(w.waiting_slides) : []; } catch (e) { slides = []; }

    // Follow-up-Sequenz: effektive Liste (eigene oder Default) vom Server.
    let seqState = [];
    if (Array.isArray(w.followup_sequence_effective)) {
      seqState = w.followup_sequence_effective.map(m => ({
        anchor: m.anchor === 'webinar' ? 'webinar' : 'doi',
        offset_minutes: Math.max(0, parseInt(m.offset_minutes) || 0),
        only_noshow: m.only_noshow === true,
        enabled: m.enabled !== false,
        subject: m.subject || '',
        body_html: m.body_html || '',
      }));
    }

    const slotState = readSlots(sched);
    const jitOn = !!(sched.jit && sched.jit.enabled);
    const jitInt = (sched.jit && sched.jit.interval) || 15;
    const daysAhead = (sched.show_days_ahead != null) ? sched.show_days_ahead : 2;
    const grace = (sched.join_grace_minutes != null) ? sched.join_grace_minutes : 0;

    const ed = document.getElementById('wb-editor');
    ed.innerHTML = `
    <div class="card mt-4" id="wb-form-card"><div class="card-body">
      <h3 class="font-semibold mb-3">${id ? '✏️ Webinar bearbeiten' : '➕ Neues Webinar'}</h3>

      <div class="form-group"><label class="form-label">Titel *</label>
        <input class="form-input" id="wb-title" value="${H.esc(w.title || '')}" placeholder="z.B. KI-Community in 60 Minuten"></div>

      <div class="form-group"><label class="form-label">Beschreibung</label>
        <textarea class="form-input" id="wb-desc" rows="2" placeholder="Kurzer Untertitel fürs Anmeldeformular">${H.esc(w.description || '')}</textarea></div>

      <div class="flex gap-3 flex-wrap">
        <div class="form-group" style="flex:2;min-width:240px"><label class="form-label">Video-URL (YouTube / Bunny / Vimeo / MP4)</label>
          <input class="form-input" id="wb-video" value="${H.esc(w.video_url || '')}" placeholder="https://youtu.be/…"></div>
        <div class="form-group" style="max-width:140px"><label class="form-label">Dauer (Min)</label>
          <input class="form-input" id="wb-dur" type="number" min="1" value="${w.duration_minutes || 60}"></div>
      </div>

      <hr style="border:0;border-top:1px solid var(--border,#e5e7eb);margin:18px 0">
      <h4 class="font-semibold mb-1 text-sm">📅 Termine — pro Wochentag eigene Uhrzeiten</h4>
      <p class="text-sm text-muted mb-3">Hake einen Tag an und füge beliebig viele Uhrzeiten hinzu. Die Zeiten gelten in der lokalen Zeit des Besuchers (DACH).</p>
      <div id="wb-days"></div>

      <div class="flex gap-3 flex-wrap mt-3" style="align-items:flex-end">
        <div class="form-group" style="max-width:230px;margin:0"><label class="form-label">Termine im Voraus zeigen</label>
          <select class="form-input" id="wb-ahead">
            <option value="0">Nur heute</option>
            <option value="1">Heute + morgen</option>
            <option value="2">Heute + 2 Tage</option>
            <option value="3">Heute + 3 Tage</option>
            <option value="7">Ganze Woche</option>
          </select>
        </div>
        <div class="form-group" style="max-width:160px;margin:0"><label class="form-label">JIT-Intervall (Min)</label>
          <input class="form-input" id="wb-jitint" type="number" min="5" value="${jitInt}"></div>
        <label style="display:inline-flex;align-items:center;gap:6px;cursor:pointer;padding-bottom:10px">
          <input type="checkbox" id="wb-jit" ${jitOn ? 'checked' : ''}> <span class="text-sm">„Jetzt gleich" anbieten (JIT)</span></label>
      </div>

      <div class="form-group mt-3" style="max-width:300px">
        <label class="form-label">⏰ Einlass schließen nach Start</label>
        <select class="form-input" id="wb-grace">
          <option value="0">Immer offen (kein Einlass-Stopp)</option>
          <option value="3">Nach 3 Min</option>
          <option value="5">Nach 5 Min</option>
          <option value="10">Nach 10 Min</option>
          <option value="15">Nach 15 Min</option>
          <option value="20">Nach 20 Min</option>
          <option value="30">Nach 30 Min</option>
        </select>
        <p class="text-sm text-muted" style="margin:4px 0 0">Wer später kommt, sieht statt des Raums den nächsten freien Termin. Bei JIT ist ein kurzer Wert (3–5 Min) sinnvoll.</p>
      </div>

      <hr style="border:0;border-top:1px solid var(--border,#e5e7eb);margin:18px 0">
      <h4 class="font-semibold mb-1 text-sm">✉️ Follow-up-Mails nach der Anmeldung</h4>
      <p class="text-sm text-muted mb-2">Automatische Mails nach der Anmeldung oder nach dem Webinar-Termin. Platzhalter: <code>{{name}}</code> <code>{{webinar_title}}</code> <code>{{webinar_url}}</code> <code>{{replay_url}}</code></p>
      <div id="wb-seq"></div>
      <button class="btn btn-secondary btn-sm mt-2" id="wb-seq-add">+ Mail hinzufügen</button>

      <hr style="border:0;border-top:1px solid var(--border,#e5e7eb);margin:18px 0">
      <h4 class="font-semibold mb-2 text-sm">🎬 Warteraum</h4>
      <div class="flex gap-3 flex-wrap">
        <div class="form-group" style="flex:1;min-width:200px"><label class="form-label">Moderator-Name</label>
          <input class="form-input" id="wb-modname" value="${H.esc(w.moderator_name || '')}" placeholder="z.B. Michael"></div>
        <div class="form-group" style="flex:1;min-width:200px"><label class="form-label">Moderator-Bild</label>
          <input type="file" accept="image/*" id="wb-modimg-file" class="form-input">
          <input type="hidden" id="wb-modimg" value="${H.esc(w.moderator_image_url || '')}">
          <div id="wb-modimg-prev" class="text-sm mt-1">${w.moderator_image_url ? '<img src="' + H.esc(w.moderator_image_url) + '" style="height:40px;border-radius:50%;border:2px solid #10b981">' : ''}</div>
        </div>
      </div>
      <div class="form-group"><label class="form-label">Warteraum-Slideshow (Bilder)</label>
        <input type="file" accept="image/*" id="wb-slide-file" class="form-input" multiple>
        <div id="wb-slides" class="flex gap-2 flex-wrap mt-2"></div>
      </div>

      <hr style="border:0;border-top:1px solid var(--border,#e5e7eb);margin:18px 0">
      <h4 class="font-semibold mb-2 text-sm">💬 Chat & Teilnehmer</h4>
      <div class="flex gap-3 flex-wrap">
        <label style="display:inline-flex;align-items:center;gap:6px;cursor:pointer;padding-top:24px">
          <input type="checkbox" id="wb-chat" ${(w.chat_enabled == 1 || w.chat_enabled === undefined) ? 'checked' : ''}> <span class="text-sm">Chat aktiviert</span></label>
        <div class="form-group" style="max-width:160px"><label class="form-label">Fake-Zuschauer (Start)</label>
          <input class="form-input" id="wb-viewers" type="number" min="0" value="${w.fake_viewer_count || 0}"></div>
      </div>

      <hr style="border:0;border-top:1px solid var(--border,#e5e7eb);margin:18px 0">
      <h4 class="font-semibold mb-2 text-sm">📱 WhatsApp-Anmeldung (DMChamp)</h4>
      <div class="form-group"><label class="form-label">WhatsApp-Optin-Link <span class="text-muted">— leer = Button versteckt</span></label>
        <input class="form-input" id="wb-wa" value="${H.esc(w.whatsapp_optin_url || '')}" placeholder="https://wa.me/49…"></div>

      <hr style="border:0;border-top:1px solid var(--border,#e5e7eb);margin:18px 0">
      <h4 class="font-semibold mb-2 text-sm">🎯 CTA (Angebot im Webinar)</h4>
      <div class="flex gap-3 flex-wrap">
        <div class="form-group" style="flex:2;min-width:220px"><label class="form-label">CTA-Text</label>
          <input class="form-input" id="wb-cta-text" value="${H.esc(w.cta_text || '')}" placeholder="Sichere dir jetzt …"></div>
        <div class="form-group" style="max-width:160px"><label class="form-label">Einblenden nach (Sek)</label>
          <input class="form-input" id="wb-cta-sec" type="number" min="0" value="${w.cta_timestamp || 0}"></div>
      </div>
      <div class="flex gap-3 flex-wrap">
        <div class="form-group" style="flex:1;min-width:200px"><label class="form-label">Button-Text</label>
          <input class="form-input" id="wb-cta-btn" value="${H.esc(w.cta_button_text || 'Jetzt sichern')}"></div>
        <div class="form-group" style="flex:2;min-width:220px"><label class="form-label">Button-URL</label>
          <input class="form-input" id="wb-cta-url" value="${H.esc(w.cta_url || '')}" placeholder="https://www.digistore24.com/product/…"></div>
      </div>
      <div class="flex gap-3 flex-wrap">
        <div class="form-group" style="flex:1;min-width:200px"><label class="form-label">Dringlichkeits-Text</label>
          <input class="form-input" id="wb-cta-urg" value="${H.esc(w.cta_urgency_text || '')}" placeholder="Nur für Teilnehmer"></div>
        <div class="form-group" style="max-width:180px"><label class="form-label">Angebot endet nach (Sek)</label>
          <input class="form-input" id="wb-cta-exp" type="number" min="0" value="${w.cta_expires_after || 0}"></div>
      </div>

      ${id ? `
      <hr style="border:0;border-top:1px solid var(--border,#e5e7eb);margin:18px 0">
      <h4 class="font-semibold mb-2 text-sm">🔗 Embed-Code für deine Anmeldeseite</h4>
      <p class="text-sm text-muted mb-2">Auf der Landeseite einbauen. <code>data-variant</code> (A/B) für Splittests ändern.</p>
      <textarea class="form-input" rows="3" readonly id="wb-embed" style="font-family:monospace;font-size:12px">${H.esc(embedSnippet(w.slug || ''))}</textarea>
      <button class="btn btn-secondary btn-sm mt-2" id="wb-copy">Code kopieren</button>
      ` : ''}

      <div class="flex gap-2 mt-4">
        <button class="btn btn-primary" id="wb-save">${id ? 'Speichern' : 'Anlegen'}</button>
        <button class="btn btn-secondary" id="wb-cancel">Abbrechen</button>
      </div>
    </div></div>
    `;

    // "Tage im Voraus" vorbelegen
    const aheadSel = document.getElementById('wb-ahead');
    if (aheadSel) {
      const opt = Array.from(aheadSel.options).find(o => +o.value === +daysAhead);
      aheadSel.value = opt ? String(daysAhead) : '2';
    }
    // Einlassfenster vorbelegen
    const graceSel = document.getElementById('wb-grace');
    if (graceSel) {
      const opt = Array.from(graceSel.options).find(o => +o.value === +grace);
      graceSel.value = opt ? String(grace) : '0';
    }

    // Embed-Code kopieren (nur im Edit-Modus vorhanden)
    const copyBtn = document.getElementById('wb-copy');
    if (copyBtn) copyBtn.onclick = () => {
      navigator.clipboard.writeText(document.getElementById('wb-embed').value).then(() => Toast.success('Kopiert'));
    };

    // ── Follow-up-Sequenz-Editor ──
    function collectSeqFromDom() {
      // Aktuelle Feldwerte aus dem DOM zurück in seqState schreiben (vor Re-Render).
      document.querySelectorAll('#wb-seq .wb-seq-row').forEach(row => {
        const i = +row.dataset.i;
        if (!seqState[i]) return;
        seqState[i].anchor = row.querySelector('.wb-seq-anchor')?.value === 'webinar' ? 'webinar' : 'doi';
        seqState[i].offset_minutes = unitToOffset(row.querySelector('.wb-seq-val')?.value, row.querySelector('.wb-seq-unit')?.value);
        seqState[i].only_noshow = !!row.querySelector('.wb-seq-noshow')?.checked;
        seqState[i].subject = (row.querySelector('.wb-seq-subject')?.value || '').trim();
        seqState[i].body_html = (row.querySelector('.wb-seq-body')?.value || '').trim();
        seqState[i].enabled = !!row.querySelector('.wb-seq-on')?.checked;
      });
    }
    function renderSeq() {
      const box = document.getElementById('wb-seq');
      if (!seqState.length) {
        box.innerHTML = '<p class="text-sm text-muted" style="padding:6px 0">Keine Follow-up-Mails. Füge unten eine hinzu.</p>';
        return;
      }
      box.innerHTML = seqState.map((m, i) => {
        const u = offsetToUnit(m.offset_minutes);
        return `<div class="wb-seq-row" data-i="${i}" style="border:1px solid var(--border,#e5e7eb);border-radius:10px;padding:12px;margin-bottom:10px;background:var(--surface,#fafafa)">
          <div class="flex gap-2 flex-wrap" style="align-items:center;margin-bottom:8px">
            <label style="display:inline-flex;align-items:center;gap:6px;cursor:pointer">
              <input type="checkbox" class="wb-seq-on" ${m.enabled ? 'checked' : ''}> <span class="text-sm font-semibold">Mail ${i + 1}</span></label>
            <span class="text-sm text-muted">senden</span>
            <input class="form-input wb-seq-val" type="number" min="0" value="${u.value}" style="width:70px">
            <select class="form-input wb-seq-unit" style="width:auto">
              <option value="m" ${u.unit === 'm' ? 'selected' : ''}>Minuten</option>
              <option value="h" ${u.unit === 'h' ? 'selected' : ''}>Stunden</option>
              <option value="d" ${u.unit === 'd' ? 'selected' : ''}>Tage</option>
            </select>
            <span class="text-sm text-muted">nach</span>
            <select class="form-input wb-seq-anchor" style="width:auto">
              <option value="doi" ${m.anchor === 'doi' ? 'selected' : ''}>Anmeldung</option>
              <option value="webinar" ${m.anchor === 'webinar' ? 'selected' : ''}>Webinar-Termin</option>
            </select>
            <button class="btn btn-danger btn-sm wb-seq-del" data-i="${i}" style="margin-left:auto">Entfernen</button>
          </div>
          <label style="display:inline-flex;align-items:center;gap:6px;cursor:pointer;margin-bottom:8px">
            <input type="checkbox" class="wb-seq-noshow" ${m.only_noshow ? 'checked' : ''}>
            <span class="text-sm">Nur an Nicht-Teilnehmer (No-Show)</span></label>
          <input class="form-input wb-seq-subject" placeholder="Betreff" value="${H.esc(m.subject || '')}" style="margin-bottom:6px">
          <textarea class="form-input wb-seq-body" rows="4" placeholder="Text der Mail (HTML erlaubt)">${H.esc(m.body_html || '')}</textarea>
        </div>`;
      }).join('');
      box.querySelectorAll('.wb-seq-del').forEach(b => b.onclick = () => {
        collectSeqFromDom();
        seqState.splice(+b.dataset.i, 1);
        renderSeq();
      });
    }
    renderSeq();
    document.getElementById('wb-seq-add').onclick = () => {
      collectSeqFromDom();
      seqState.push({ anchor: 'doi', offset_minutes: 1440, only_noshow: false, enabled: true, subject: '', body_html: '' });
      renderSeq();
    };

    // ── Pro-Tag-Slot-Picker rendern ──
    function renderDays() {
      const box = document.getElementById('wb-days');
      box.innerHTML = DAYS.map(([k, lbl]) => {
        const on = (slotState[k] && slotState[k].length > 0);
        const chips = (slotState[k] || []).map((t, i) =>
          `<span class="wb-slot" style="display:inline-flex;align-items:center;gap:4px;background:#ecfdf5;border:1px solid #a7f3d0;border-radius:8px;padding:3px 6px;margin:2px">
             <input type="time" class="wb-slot-time" data-day="${k}" data-i="${i}" value="${H.esc(t)}" style="border:0;background:transparent;font-size:13px;width:78px">
             <button class="wb-slot-del" data-day="${k}" data-i="${i}" style="background:#dc2626;color:#fff;border:0;border-radius:50%;width:16px;height:16px;cursor:pointer;font-size:11px;line-height:1">×</button>
           </span>`).join('');
        return `<div class="wb-dayrow" style="display:flex;align-items:flex-start;gap:10px;padding:8px 0;border-bottom:1px solid var(--border,#f0f0f0);flex-wrap:wrap">
          <label style="display:inline-flex;align-items:center;gap:6px;min-width:120px;cursor:pointer;padding-top:5px">
            <input type="checkbox" class="wb-dayon" data-day="${k}" ${on ? 'checked' : ''}> <span class="text-sm font-semibold">${lbl}</span>
          </label>
          <div style="flex:1;min-width:200px;display:flex;align-items:center;flex-wrap:wrap;gap:2px">
            ${chips || '<span class="text-sm text-muted" style="padding:4px 0">Keine Uhrzeit</span>'}
            <button class="btn btn-secondary btn-sm wb-slot-add" data-day="${k}" style="margin-left:4px">+ Uhrzeit</button>
          </div>
        </div>`;
      }).join('');

      // Events
      box.querySelectorAll('.wb-slot-add').forEach(b => b.onclick = () => {
        const k = b.dataset.day;
        if (!slotState[k]) slotState[k] = [];
        slotState[k].push('18:00');
        renderDays();
      });
      box.querySelectorAll('.wb-slot-del').forEach(b => b.onclick = () => {
        const k = b.dataset.day; slotState[k].splice(+b.dataset.i, 1); renderDays();
      });
      box.querySelectorAll('.wb-slot-time').forEach(inp => inp.onchange = () => {
        const k = inp.dataset.day; slotState[k][+inp.dataset.i] = inp.value;
      });
      box.querySelectorAll('.wb-dayon').forEach(c => c.onchange = () => {
        const k = c.dataset.day;
        if (c.checked) { if (!slotState[k] || !slotState[k].length) slotState[k] = ['18:00']; }
        else { slotState[k] = []; }
        renderDays();
      });
    }
    renderDays();

    // Slides-State
    let slideUrls = Array.isArray(slides) ? slides.slice() : [];
    function renderSlides() {
      const box = document.getElementById('wb-slides');
      box.innerHTML = slideUrls.map((u, i) =>
        `<div style="position:relative"><img src="${H.esc(u)}" style="height:54px;width:96px;object-fit:cover;border-radius:8px;border:1px solid #e5e7eb">
         <button class="wb-slide-del" data-i="${i}" style="position:absolute;top:-6px;right:-6px;background:#dc2626;color:#fff;border:0;border-radius:50%;width:20px;height:20px;cursor:pointer;font-size:12px;line-height:1">×</button></div>`
      ).join('');
      box.querySelectorAll('.wb-slide-del').forEach(b => b.onclick = () => { slideUrls.splice(+b.dataset.i, 1); renderSlides(); });
    }
    renderSlides();

    // Uploads
    document.getElementById('wb-modimg-file').onchange = async (e) => {
      const url = await uploadImage(e.target.files[0]); if (!url) return;
      document.getElementById('wb-modimg').value = url;
      document.getElementById('wb-modimg-prev').innerHTML = '<img src="' + H.esc(url) + '" style="height:40px;border-radius:50%;border:2px solid #10b981">';
    };
    document.getElementById('wb-slide-file').onchange = async (e) => {
      for (const f of Array.from(e.target.files)) { const url = await uploadImage(f); if (url) slideUrls.push(url); }
      renderSlides();
    };

    document.getElementById('wb-cancel').onclick = () => { ed.innerHTML = ''; };
    document.getElementById('wb-save').onclick = async (e) => {
      const title = val('wb-title');
      if (!title) { Toast.error('Titel fehlt'); return; }
      // Slots aufbauen (nur Tage mit Zeiten)
      const slotsOut = {};
      DAYS.forEach(([k]) => {
        const list = (slotState[k] || []).filter(Boolean);
        if (list.length) slotsOut[k] = list;
      });
      // Sequenz aus DOM einsammeln + nur Mails mit Betreff ODER Text behalten
      collectSeqFromDom();
      const seqOut = seqState
        .filter(m => (m.subject && m.subject.trim()) || (m.body_html && m.body_html.trim()))
        .map(m => ({
          anchor: m.anchor === 'webinar' ? 'webinar' : 'doi',
          offset_minutes: Math.max(0, parseInt(m.offset_minutes) || 0),
          only_noshow: !!m.only_noshow,
          enabled: !!m.enabled,
          subject: (m.subject || '').trim(),
          body_html: (m.body_html || '').trim(),
        }));
      const body = {
        title, description: val('wb-desc'), video_url: val('wb-video'),
        duration_minutes: parseInt(val('wb-dur')) || 60,
        schedule_slots: slotsOut,
        show_days_ahead: parseInt(val('wb-ahead')),
        jit_enabled: checked('wb-jit'), jit_interval: parseInt(val('wb-jitint')) || 15,
        join_grace_minutes: parseInt(val('wb-grace')) || 0,
        followup_sequence: seqOut,
        moderator_name: val('wb-modname'), moderator_image_url: val('wb-modimg'),
        slides: slideUrls,
        chat_enabled: checked('wb-chat'), fake_viewer_count: parseInt(val('wb-viewers')) || 0,
        whatsapp_optin_url: val('wb-wa'),
        cta_text: val('wb-cta-text'), cta_timestamp: parseInt(val('wb-cta-sec')) || 0,
        cta_button_text: val('wb-cta-btn'), cta_url: val('wb-cta-url'),
        cta_urgency_text: val('wb-cta-urg'), cta_expires_after: parseInt(val('wb-cta-exp')) || 0,
        replay_available: 1, registration_required: 0,
      };
      e.target.disabled = true;
      const r = id ? await API.patch('/superadmin/webinars/' + id, body) : await API.post('/superadmin/webinars', body);
      e.target.disabled = false;
      if (r) {
        Toast.success(id ? 'Gespeichert' : 'Webinar angelegt');
        loadList();
        if (id) {
          // Bearbeiten: Editor schließen
          ed.innerHTML = '';
        } else {
          // Neu angelegt: Editor öffnen, damit Embed-Code sichtbar wird
          const newId = r && r.id;
          if (newId) openEditor(newId);
        }
      }
    };

    document.getElementById('wb-form-card').scrollIntoView({ behavior: 'smooth', block: 'start' });
  }

  // ── Splittest-Stats ────────────────────────────────────────────
  async function openStats(id) {
    const d = await API.get('/superadmin/webinars/' + id + '/stats');
    if (!d) return;
    const ed = document.getElementById('wb-editor');
    const t = d.totals || {};
    const rows = (d.variants || []).map(v => `
      <tr>
        <td style="padding:8px 10px;font-weight:600">${H.esc(v.variant)}</td>
        <td style="padding:8px 10px;text-align:center">${v.registrations}</td>
        <td style="padding:8px 10px;text-align:center">${v.attended}</td>
        <td style="padding:8px 10px;text-align:center">${v.show_up_rate}%</td>
        <td style="padding:8px 10px;text-align:center">${v.wa_clicks}</td>
      </tr>`).join('');
    ed.innerHTML = `<div class="card mt-4"><div class="card-body">
      <h3 class="font-semibold mb-1">📊 Splittest — ${H.esc(d.title)}</h3>
      <div class="flex gap-4 flex-wrap mb-3 text-sm">
        <span>📧 <strong>${t.registrations || 0}</strong> Anmeldungen</span>
        <span>✅ <strong>${t.attended || 0}</strong> Teilnahmen</span>
        <span>📱 <strong>${t.wa_clicks || 0}</strong> WA-Klicks</span>
        <span>📬 <strong>${t.newsletter || 0}</strong> Newsletter-Optins</span>
      </div>
      <div style="overflow-x:auto"><table style="width:100%;border-collapse:collapse;font-size:13px">
        <thead><tr style="background:var(--surface,#f9fafb);text-align:left">
          <th style="padding:8px 10px">Variante</th>
          <th style="padding:8px 10px;text-align:center">Anmeld.</th>
          <th style="padding:8px 10px;text-align:center">Teilnahm.</th>
          <th style="padding:8px 10px;text-align:center">Show-up</th>
          <th style="padding:8px 10px;text-align:center">WA-Klicks</th>
        </tr></thead>
        <tbody>${rows || '<tr><td colspan="5" style="padding:12px;text-align:center;color:#888">Noch keine Daten</td></tr>'}</tbody>
      </table></div>
      <button class="btn btn-secondary btn-sm mt-3" id="wb-stats-close">Schließen</button>
    </div></div>`;
    document.getElementById('wb-stats-close').onclick = () => { ed.innerHTML = ''; };
    document.querySelector('#wb-editor .card').scrollIntoView({ behavior: 'smooth', block: 'start' });
  }

  // ── Upload-Helfer (XHR an bestehende Endpoints, Auth-Header) ───
  function uploadFile(endpoint, file) {
    return new Promise((resolve) => {
      if (!file) { resolve(''); return; }
      const fd = new FormData(); fd.append('file', file);
      const xhr = new XMLHttpRequest();
      xhr.open('POST', API.base + endpoint);
      const tok = (typeof State !== 'undefined' && State.token) ? State.token : null;
      if (tok) xhr.setRequestHeader('Authorization', 'Bearer ' + tok);
      xhr.withCredentials = true;
      xhr.addEventListener('load', () => {
        try {
          const d = JSON.parse(xhr.responseText || '{}');
          const data = d.data || d;
          resolve((data && data.url) || '');
        } catch (e) { resolve(''); }
      });
      xhr.addEventListener('error', () => { Toast.error('Upload fehlgeschlagen'); resolve(''); });
      xhr.send(fd);
    });
  }
  async function uploadImage(file) {
    if (!file) return '';
    const url = await uploadFile('/upload/image', file);
    if (!url) Toast.error('Bild-Upload fehlgeschlagen');
    return url;
  }

  document.getElementById('wb-new').onclick = () => openEditor(null);
  loadList();
}

Router.add('/superadmin/webinars', PageSuperAdminWebinars, { auth: true, superadmin: true });
