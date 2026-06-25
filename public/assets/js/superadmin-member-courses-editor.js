/**
 * superadmin-member-courses-editor.js v1.1
 *
 * Komfortabler Inhalts-Editor fuer Mitglieder-Kurse (ersetzt die prompt()-
 * Dialoge aus superadmin-member-courses.js v1.2). Bietet:
 *   - echtes Lektions-Formular (Titel, Beschreibung, Video-URL)
 *   - Bunny-Direkt-Upload (TUS) ueber bestehenden /admin/bunny/create-video
 *   - Drip pro Modul (sofort / Tage nach Kauf / nach vorherigem / festes Datum)
 *   - Drip-Tage + Gratis-Vorschau pro Lektion
 *   - Drag&Drop-Reihenfolge fuer Module UND Lektionen (sort_order-PATCH)
 *
 * v1.1: + KI-Inhaltstext fuer Lektionsbeschreibung (POST /ai-text)
 *       + PDF-Upload pro Lektion (POST /lessons/{id}/pdf, multipart)
 *       + Buttons (Label + URL) pro Lektion -> JSON-Feld buttons
 *
 * Technik: kapert den "Inhalt"-Button im Mitglieder-Kurse-Tab per Event-
 * Delegation (capture) und oeffnet ein eigenes Modal. Die Hauptdatei bleibt
 * unveraendert. Globals: API, Toast, State.
 *
 * API-Basis: /api/v1/superadmin/member-courses/*
 */
(function () {
  'use strict';
  if (window.__gl_mc_editor_v1) return; window.__gl_mc_editor_v1 = true;

  var TUS_CDN = 'https://cdn.jsdelivr.net/npm/tus-js-client@3.1.3/dist/tus.min.js';
  var tusLoading = false;
  function loadTus(cb) {
    if (window.tus) { cb(); return; }
    if (tusLoading) { var t = setInterval(function () { if (window.tus) { clearInterval(t); cb(); } }, 200); return; }
    tusLoading = true;
    var s = document.createElement('script');
    s.src = TUS_CDN;
    s.onload = function () { cb(); };
    s.onerror = function () { if (window.Toast) Toast.error('Upload-Bibliothek konnte nicht geladen werden'); };
    document.head.appendChild(s);
  }

  function esc(s) {
    return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
      return ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[c];
    });
  }

  var courseId = null;

  // ── Modal-Gerüst (einmalig in DOM) ─────────────────────────
  function ensureModal() {
    if (document.getElementById('mce-modal')) return;
    var d = document.createElement('div');
    d.id = 'mce-modal';
    d.className = 'modal-backdrop hidden';
    d.innerHTML =
      '<div class="modal-content" style="max-width:680px">' +
        '<div class="modal-header">' +
          '<h3 id="mce-title">Kursinhalt</h3>' +
          '<button class="btn btn-ghost btn-sm" id="mce-close">\u00D7</button>' +
        '</div>' +
        '<div class="modal-body" id="mce-body" style="max-height:72vh;overflow-y:auto"></div>' +
        '<div class="modal-footer"><button class="btn btn-secondary" id="mce-done">Fertig</button></div>' +
      '</div>';
    document.body.appendChild(d);
    d.querySelector('#mce-close').onclick = close;
    d.querySelector('#mce-done').onclick = close;
    d.onclick = function (e) { if (e.target.id === 'mce-modal') close(); };
  }

  function close() {
    var m = document.getElementById('mce-modal');
    if (m) m.classList.add('hidden');
  }

  function open(id, title) {
    courseId = id;
    ensureModal();
    document.getElementById('mce-title').textContent = 'Inhalt: ' + title;
    document.getElementById('mce-modal').classList.remove('hidden');
    render();
  }

  // ── Inhalt rendern ─────────────────────────────────────────
  async function render() {
    var body = document.getElementById('mce-body');
    body.innerHTML = '<div class="skeleton" style="height:120px;border-radius:8px"></div>';
    var r = await API.get('/superadmin/member-courses/' + courseId + '/detail');
    if (!r) { body.innerHTML = '<div class="text-sm text-muted">Fehler beim Laden.</div>'; return; }
    var modules = r.modules || [];
    var html = '<div id="mce-mods">';
    modules.forEach(function (m) {
      html += moduleCard(m);
    });
    html += '</div><button class="btn btn-primary btn-sm" id="mce-mod-add" style="margin-top:6px">+ Modul</button>';
    body.innerHTML = html;

    body.querySelector('#mce-mod-add').onclick = function () { editModule(null); };
    wireModuleEvents(body);
    enableDragModules(body.querySelector('#mce-mods'));
  }

  function dripLabel(t) {
    return ({
      immediate: 'sofort',
      days_after_enrollment: 'Tage nach Kauf',
      days_after_previous: 'Tage nach vorigem',
      fixed_date: 'festes Datum'
    })[t] || 'sofort';
  }

  function moduleCard(m) {
    var lessons = m.lessons || [];
    var drip = m.drip_type && m.drip_type !== 'immediate'
      ? '<span class="badge" style="font-size:11px">\u23F1 ' + esc(dripLabel(m.drip_type)) +
        (m.drip_type === 'fixed_date' ? '' : ' (' + (parseInt(m.drip_days) || 0) + 'T)') + '</span>'
      : '';
    var ls = lessons.map(function (l) {
      var btnCount = (l.buttons && l.buttons.length) ? l.buttons.length : 0;
      return '<div class="mce-les" draggable="true" data-id="' + l.id + '" ' +
        'style="display:flex;justify-content:space-between;align-items:center;gap:8px;padding:7px 10px;background:var(--bg-soft,#f8fafc);border-radius:6px;font-size:13px;cursor:grab">' +
        '<span style="flex:1;min-width:0">' + (l.is_free_preview ? '\u{1F513} ' : '\u25B6\uFE0F ') + esc(l.title) +
        (parseInt(l.drip_days) > 0 ? ' <span class="badge" style="font-size:10px">+' + parseInt(l.drip_days) + 'T</span>' : '') +
        (l.pdf_url ? ' <span class="badge" style="font-size:10px">\u{1F4C4} PDF</span>' : '') +
        (btnCount > 0 ? ' <span class="badge" style="font-size:10px">\u{1F517} ' + btnCount + '</span>' : '') +
        (l.video_url ? '' : ' <span class="badge badge-danger" style="font-size:10px">kein Video</span>') + '</span>' +
        '<span style="display:flex;gap:4px">' +
          '<button class="btn btn-ghost btn-sm mce-les-edit" data-id="' + l.id + '" data-mod="' + m.id + '">\u270E</button>' +
          '<button class="btn btn-ghost btn-sm mce-les-del" data-id="' + l.id + '">\u{1F5D1}</button>' +
        '</span></div>';
    }).join('') || '<div class="text-sm text-muted" style="padding:4px 10px">Noch keine Lektionen.</div>';

    return '<div class="mce-mod card" draggable="true" data-id="' + m.id + '" style="padding:12px;margin-bottom:10px;cursor:grab">' +
      '<div style="display:flex;justify-content:space-between;align-items:center;gap:8px;flex-wrap:wrap">' +
        '<strong style="flex:1;min-width:0">\u2630 \u{1F4E6} ' + esc(m.title) + ' ' + drip + '</strong>' +
        '<span style="display:flex;gap:6px">' +
          '<button class="btn btn-ghost btn-sm mce-mod-edit" data-id="' + m.id + '">\u270E</button>' +
          '<button class="btn btn-ghost btn-sm mce-mod-del" data-id="' + m.id + '">\u{1F5D1}</button>' +
        '</span></div>' +
      '<div class="mce-lessons" data-mod="' + m.id + '" style="margin-top:8px;display:flex;flex-direction:column;gap:6px">' + ls + '</div>' +
      '<button class="btn btn-secondary btn-sm mce-les-add" data-mod="' + m.id + '" style="margin-top:8px">+ Lektion</button>' +
    '</div>';
  }

  function wireModuleEvents(scope) {
    scope.querySelectorAll('.mce-mod-edit').forEach(function (b) {
      b.onclick = function (e) { e.stopPropagation(); editModule(parseInt(b.dataset.id)); };
    });
    scope.querySelectorAll('.mce-mod-del').forEach(function (b) {
      b.onclick = async function (e) {
        e.stopPropagation();
        if (!confirm('Modul wirklich l\u00F6schen? Lektionen darin gehen verloren.')) return;
        var r = await API.del('/superadmin/member-courses/modules/' + b.dataset.id);
        if (r) { Toast.success('Gel\u00F6scht'); render(); }
      };
    });
    scope.querySelectorAll('.mce-les-add').forEach(function (b) {
      b.onclick = function (e) { e.stopPropagation(); editLesson(null, parseInt(b.dataset.mod)); };
    });
    scope.querySelectorAll('.mce-les-edit').forEach(function (b) {
      b.onclick = function (e) { e.stopPropagation(); editLesson(parseInt(b.dataset.id), parseInt(b.dataset.mod)); };
    });
    scope.querySelectorAll('.mce-les-del').forEach(function (b) {
      b.onclick = async function (e) {
        e.stopPropagation();
        if (!confirm('Lektion l\u00F6schen?')) return;
        var r = await API.del('/superadmin/member-courses/lessons/' + b.dataset.id);
        if (r) { Toast.success('Gel\u00F6scht'); render(); }
      };
    });
    scope.querySelectorAll('.mce-lessons').forEach(enableDragLessons);
  }

  // ── Modul anlegen/bearbeiten ───────────────────────────────
  function editModule(id) {
    var body = document.getElementById('mce-body');
    var overlay = document.createElement('div');
    overlay.className = 'card';
    overlay.style.cssText = 'padding:14px;margin-bottom:12px;border:2px solid var(--primary,#4f46e5)';
    overlay.innerHTML =
      '<div style="font-weight:600;margin-bottom:10px">' + (id ? 'Modul bearbeiten' : 'Neues Modul') + '</div>' +
      '<div class="form-group"><label class="form-label">Titel *</label>' +
        '<input class="form-input" id="mce-m-title" type="text" placeholder="z.B. Modul 1: Grundlagen"></div>' +
      '<div class="form-group"><label class="form-label">Freischaltung (Drip)</label>' +
        '<select class="form-input" id="mce-m-drip">' +
          '<option value="immediate">Sofort verf\u00FCgbar</option>' +
          '<option value="days_after_enrollment">X Tage nach Kauf</option>' +
          '<option value="days_after_previous">X Tage nach vorigem Modul</option>' +
          '<option value="fixed_date">An festem Datum</option>' +
        '</select></div>' +
      '<div class="form-group" id="mce-m-days-wrap" style="display:none"><label class="form-label">Tage</label>' +
        '<input class="form-input" id="mce-m-days" type="number" min="0" value="0"></div>' +
      '<div class="form-group" id="mce-m-date-wrap" style="display:none"><label class="form-label">Datum</label>' +
        '<input class="form-input" id="mce-m-date" type="datetime-local"></div>' +
      '<div style="display:flex;gap:8px;margin-top:6px">' +
        '<button class="btn btn-primary btn-sm" id="mce-m-save">Speichern</button>' +
        '<button class="btn btn-secondary btn-sm" id="mce-m-cancel">Abbrechen</button>' +
      '</div>';
    body.insertBefore(overlay, body.firstChild);

    var dripSel = overlay.querySelector('#mce-m-drip');
    var daysWrap = overlay.querySelector('#mce-m-days-wrap');
    var dateWrap = overlay.querySelector('#mce-m-date-wrap');
    function syncDrip() {
      var v = dripSel.value;
      daysWrap.style.display = (v === 'days_after_enrollment' || v === 'days_after_previous') ? 'block' : 'none';
      dateWrap.style.display = (v === 'fixed_date') ? 'block' : 'none';
    }
    dripSel.onchange = syncDrip;

    if (id) {
      API.get('/superadmin/member-courses/' + courseId + '/detail').then(function (r) {
        var m = (r && r.modules || []).find(function (x) { return parseInt(x.id) === id; });
        if (!m) return;
        overlay.querySelector('#mce-m-title').value = m.title || '';
        dripSel.value = m.drip_type || 'immediate';
        overlay.querySelector('#mce-m-days').value = parseInt(m.drip_days) || 0;
        if (m.fixed_unlock_date) {
          overlay.querySelector('#mce-m-date').value = String(m.fixed_unlock_date).replace(' ', 'T').slice(0, 16);
        }
        syncDrip();
      });
    }

    overlay.querySelector('#mce-m-cancel').onclick = function () { overlay.remove(); };
    overlay.querySelector('#mce-m-save').onclick = async function () {
      var title = overlay.querySelector('#mce-m-title').value.trim();
      if (!title) { Toast.error('Titel erforderlich'); return; }
      var payload = {
        title: title,
        drip_type: dripSel.value,
        drip_days: parseInt(overlay.querySelector('#mce-m-days').value) || 0
      };
      if (dripSel.value === 'fixed_date') {
        payload.fixed_unlock_date = overlay.querySelector('#mce-m-date').value || '';
      }
      var r = id
        ? await API.patch('/superadmin/member-courses/modules/' + id, payload)
        : await API.post('/superadmin/member-courses/' + courseId + '/modules', payload);
      if (r) { Toast.success(id ? 'Aktualisiert' : 'Modul angelegt'); render(); }
    };
    overlay.scrollIntoView({ behavior: 'smooth', block: 'start' });
  }

  // ── Buttons-Repeater (Label + URL) ─────────────────────────
  function buttonRow(label, url) {
    var row = document.createElement('div');
    row.className = 'mce-btn-row';
    row.style.cssText = 'display:flex;gap:6px;margin-bottom:6px;align-items:center';
    row.innerHTML =
      '<input class="form-input mce-btn-label" type="text" placeholder="Button-Text" style="flex:1;min-width:0" value="' + esc(label || '') + '">' +
      '<input class="form-input mce-btn-url" type="url" placeholder="https://..." style="flex:2;min-width:0" value="' + esc(url || '') + '">' +
      '<button type="button" class="btn btn-ghost btn-sm mce-btn-del">\u{1F5D1}</button>';
    row.querySelector('.mce-btn-del').onclick = function () { row.remove(); };
    return row;
  }

  function collectButtons(overlay) {
    var out = [];
    overlay.querySelectorAll('.mce-btn-row').forEach(function (row) {
      var label = row.querySelector('.mce-btn-label').value.trim();
      var url = row.querySelector('.mce-btn-url').value.trim();
      if (label && url) out.push({ label: label, url: url });
    });
    return out;
  }

  // ── Lektion anlegen/bearbeiten (Bunny-Upload + PDF + Buttons + KI) ──
  function editLesson(id, moduleId) {
    var body = document.getElementById('mce-body');
    var overlay = document.createElement('div');
    overlay.className = 'card';
    overlay.style.cssText = 'padding:14px;margin-bottom:12px;border:2px solid var(--primary,#4f46e5)';
    overlay.innerHTML =
      '<div style="font-weight:600;margin-bottom:10px">' + (id ? 'Lektion bearbeiten' : 'Neue Lektion') + '</div>' +
      '<div class="form-group"><label class="form-label">Titel *</label>' +
        '<input class="form-input" id="mce-l-title" type="text" placeholder="z.B. Lektion 1"></div>' +
      '<div class="form-group"><label class="form-label" style="display:flex;justify-content:space-between;align-items:center">' +
        '<span>Beschreibung / Inhaltstext</span>' +
        '<button type="button" class="btn btn-ghost btn-sm" id="mce-l-ai" style="font-size:12px">\u2728 KI-Text</button></label>' +
        '<textarea class="form-input" id="mce-l-desc" rows="3"></textarea></div>' +
      '<div class="form-group"><label class="form-label">Video-URL (Bunny/YouTube/Vimeo)</label>' +
        '<input class="form-input" id="mce-l-url" type="url" placeholder="https://..."></div>' +
      '<div style="margin:0 0 12px;padding:12px;border:1px dashed var(--border,#d1d5db);border-radius:8px;background:var(--bg-soft,#f9fafb)">' +
        '<div style="font-size:13px;font-weight:600;margin-bottom:8px">\u2B06\uFE0F Oder Video direkt hochladen</div>' +
        '<input type="file" id="mce-l-file" accept="video/*" style="width:100%;font-size:13px;margin-bottom:8px">' +
        '<button type="button" class="btn btn-secondary btn-sm" id="mce-l-upload" style="width:100%">\u{1F4E4} Hochladen zu Bunny</button>' +
        '<div id="mce-l-prog-wrap" style="display:none;margin-top:10px">' +
          '<div style="height:8px;background:var(--border,#e5e7eb);border-radius:4px;overflow:hidden">' +
            '<div id="mce-l-prog-bar" style="height:100%;width:0%;background:#10b981;transition:width .2s"></div></div>' +
          '<div id="mce-l-prog-txt" style="font-size:12px;color:var(--text-muted,#6b7280);margin-top:4px">0 %</div>' +
        '</div>' +
      '</div>' +
      '<div style="margin:0 0 12px;padding:12px;border:1px dashed var(--border,#d1d5db);border-radius:8px;background:var(--bg-soft,#f9fafb)">' +
        '<div style="font-size:13px;font-weight:600;margin-bottom:8px">\u{1F4C4} PDF / Datei zur Lektion</div>' +
        '<div id="mce-l-pdf-cur" style="font-size:12px;margin-bottom:8px"></div>' +
        '<input type="file" id="mce-l-pdf-file" accept="application/pdf" style="width:100%;font-size:13px;margin-bottom:8px">' +
        '<button type="button" class="btn btn-secondary btn-sm" id="mce-l-pdf-upload" style="width:100%">\u{1F4E4} PDF hochladen</button>' +
        '<div style="font-size:11px;color:var(--text-muted,#6b7280);margin-top:6px">PDF, max. 20 MB. Wird beim Hochladen sofort gespeichert.</div>' +
      '</div>' +
      '<div style="margin:0 0 12px;padding:12px;border:1px dashed var(--border,#d1d5db);border-radius:8px;background:var(--bg-soft,#f9fafb)">' +
        '<div style="font-size:13px;font-weight:600;margin-bottom:8px">\u{1F517} Buttons (Label + Link)</div>' +
        '<div id="mce-l-btns"></div>' +
        '<button type="button" class="btn btn-secondary btn-sm" id="mce-l-btn-add">+ Button</button>' +
      '</div>' +
      '<div style="display:flex;gap:12px;flex-wrap:wrap">' +
        '<label style="display:flex;align-items:center;gap:6px;font-size:14px;cursor:pointer">' +
          '<input type="checkbox" id="mce-l-free"> Gratis-Vorschau</label>' +
        '<div class="form-group" style="max-width:160px;margin:0"><label class="form-label" style="font-size:12px">Drip (Tage nach Modul)</label>' +
          '<input class="form-input" id="mce-l-drip" type="number" min="0" value="0"></div>' +
      '</div>' +
      '<div style="display:flex;gap:8px;margin-top:12px">' +
        '<button class="btn btn-primary btn-sm" id="mce-l-save">Speichern</button>' +
        '<button class="btn btn-secondary btn-sm" id="mce-l-cancel">Abbrechen</button>' +
      '</div>';
    body.insertBefore(overlay, body.firstChild);

    var btnsWrap = overlay.querySelector('#mce-l-btns');
    overlay.querySelector('#mce-l-btn-add').onclick = function () { btnsWrap.appendChild(buttonRow('', '')); };

    function renderPdfCur(url) {
      var box = overlay.querySelector('#mce-l-pdf-cur');
      box.innerHTML = url
        ? '\u2705 <a href="' + esc(url) + '" target="_blank" rel="noopener">Aktuelles PDF ansehen</a>'
        : '<span style="color:var(--text-muted,#6b7280)">Noch kein PDF</span>';
    }
    renderPdfCur('');

    if (id) {
      API.get('/superadmin/member-courses/' + courseId + '/detail').then(function (r) {
        var l = null;
        (r && r.modules || []).forEach(function (m) {
          (m.lessons || []).forEach(function (x) { if (parseInt(x.id) === id) l = x; });
        });
        if (!l) return;
        overlay.querySelector('#mce-l-title').value = l.title || '';
        overlay.querySelector('#mce-l-desc').value = l.description || '';
        overlay.querySelector('#mce-l-url').value = l.video_url || '';
        overlay.querySelector('#mce-l-free').checked = !!parseInt(l.is_free_preview);
        overlay.querySelector('#mce-l-drip').value = parseInt(l.drip_days) || 0;
        renderPdfCur(l.pdf_url || '');
        (l.buttons || []).forEach(function (b) { btnsWrap.appendChild(buttonRow(b.label, b.url)); });
      });
    }

    // KI-Text fuer Lektionsbeschreibung
    overlay.querySelector('#mce-l-ai').onclick = async function () {
      var title = overlay.querySelector('#mce-l-title').value.trim();
      if (!title) { Toast.error('Bitte zuerst einen Lektions-Titel eingeben'); return; }
      var aiBtn = this; var orig = aiBtn.textContent;
      aiBtn.disabled = true; aiBtn.textContent = '\u23F3 KI schreibt...';
      try {
        var r = await API.post('/superadmin/member-courses/ai-text', { field: 'lesson', title: title });
        if (r && r.text) { overlay.querySelector('#mce-l-desc').value = r.text; Toast.success('KI-Text eingefuegt'); }
      } catch (e) { Toast.error('KI-Text fehlgeschlagen'); }
      aiBtn.disabled = false; aiBtn.textContent = orig;
    };

    // Video-Upload (Bunny)
    overlay.querySelector('#mce-l-upload').onclick = function () {
      var f = overlay.querySelector('#mce-l-file').files[0];
      if (!f) { Toast.error('Bitte zuerst eine Videodatei w\u00E4hlen'); return; }
      var btn = overlay.querySelector('#mce-l-upload');
      btn.disabled = true; btn.textContent = '\u23F3 Vorbereiten...';
      createBunny(overlay.querySelector('#mce-l-title').value.trim()).then(function (info) {
        if (!info) { btn.disabled = false; btn.textContent = '\u{1F4E4} Hochladen zu Bunny'; return; }
        loadTus(function () { startTus(f, info, overlay, btn); });
      });
    };

    // PDF-Upload (benoetigt gespeicherte Lektion -> id)
    overlay.querySelector('#mce-l-pdf-upload').onclick = function () {
      if (!id) { Toast.error('Bitte zuerst die Lektion speichern, dann PDF hochladen'); return; }
      var f = overlay.querySelector('#mce-l-pdf-file').files[0];
      if (!f) { Toast.error('Bitte zuerst eine PDF w\u00E4hlen'); return; }
      uploadPdf(f, id, overlay, renderPdfCur);
    };

    overlay.querySelector('#mce-l-cancel').onclick = function () { overlay.remove(); };
    overlay.querySelector('#mce-l-save').onclick = async function () {
      var title = overlay.querySelector('#mce-l-title').value.trim();
      if (!title) { Toast.error('Titel erforderlich'); return; }
      var payload = {
        title: title,
        description: overlay.querySelector('#mce-l-desc').value.trim(),
        video_url: overlay.querySelector('#mce-l-url').value.trim(),
        is_free_preview: overlay.querySelector('#mce-l-free').checked ? 1 : 0,
        drip_days: parseInt(overlay.querySelector('#mce-l-drip').value) || 0,
        buttons: collectButtons(overlay)
      };
      var r = id
        ? await API.patch('/superadmin/member-courses/lessons/' + id, payload)
        : await API.post('/superadmin/member-courses/modules/' + moduleId + '/lessons', payload);
      if (r) { Toast.success(id ? 'Aktualisiert' : 'Lektion angelegt'); render(); }
    };
    overlay.scrollIntoView({ behavior: 'smooth', block: 'start' });
  }

  async function uploadPdf(file, lessonId, overlay, renderPdfCur) {
    if (file.size > 20 * 1024 * 1024) { Toast.error('PDF zu gross (max. 20 MB)'); return; }
    var btn = overlay.querySelector('#mce-l-pdf-upload');
    var orig = btn.textContent;
    btn.disabled = true; btn.textContent = '\u23F3 L\u00E4dt hoch...';
    var base = (typeof API !== 'undefined' && API.base) ? API.base : '/api/v1';
    var fd = new FormData();
    fd.append('file', file);
    try {
      var headers = {};
      if (typeof State !== 'undefined' && State.token) headers['Authorization'] = 'Bearer ' + State.token;
      var res = await fetch(base + '/superadmin/member-courses/lessons/' + lessonId + '/pdf', {
        method: 'POST', headers: headers, credentials: 'include', body: fd
      });
      var d = await res.json();
      if (!res.ok) { Toast.error((d && d.message) || 'Upload fehlgeschlagen'); }
      else {
        var url = (d.data && d.data.pdf_url) || d.pdf_url;
        renderPdfCur(url || '');
        Toast.success('PDF hochgeladen');
      }
    } catch (e) { Toast.error('Netzwerkfehler beim PDF-Upload'); }
    btn.disabled = false; btn.textContent = orig;
  }

  async function createBunny(title) {
    var base = (typeof API !== 'undefined' && API.base) ? API.base : '/api/v1';
    try {
      var headers = { 'Content-Type': 'application/json' };
      if (typeof State !== 'undefined' && State.token) headers['Authorization'] = 'Bearer ' + State.token;
      var r = await fetch(base + '/admin/bunny/create-video', {
        method: 'POST', headers: headers, credentials: 'include',
        body: JSON.stringify({ title: title || '' })
      });
      var d = await r.json();
      if (!r.ok) { Toast.error((d && d.message) || 'Bunny nicht konfiguriert'); return null; }
      return d.data || d;
    } catch (e) { Toast.error('Netzwerkfehler beim Vorbereiten'); return null; }
  }

  function startTus(file, info, overlay, btn) {
    var wrap = overlay.querySelector('#mce-l-prog-wrap');
    var bar = overlay.querySelector('#mce-l-prog-bar');
    var txt = overlay.querySelector('#mce-l-prog-txt');
    wrap.style.display = 'block';
    btn.textContent = '\u23F3 L\u00E4dt hoch...';
    var upload = new window.tus.Upload(file, {
      endpoint: info.tus_endpoint,
      retryDelays: [0, 3000, 5000, 10000, 20000],
      headers: {
        AuthorizationSignature: info.signature,
        AuthorizationExpire: String(info.expiration_time),
        VideoId: info.video_guid,
        LibraryId: String(info.library_id)
      },
      metadata: { filetype: file.type, title: file.name },
      onError: function () { Toast.error('Upload fehlgeschlagen'); btn.disabled = false; btn.textContent = '\u{1F4E4} Erneut versuchen'; },
      onProgress: function (up, total) {
        var pct = total ? Math.round((up / total) * 100) : 0;
        bar.style.width = pct + '%'; txt.textContent = pct + ' %';
      },
      onSuccess: function () {
        bar.style.width = '100%'; txt.textContent = '\u2705 Fertig \u2014 wird verarbeitet';
        overlay.querySelector('#mce-l-url').value = info.embed_url;
        btn.textContent = '\u2705 Hochgeladen';
        Toast.success('Video hochgeladen \u2014 jetzt Lektion speichern');
      }
    });
    upload.findPreviousUploads().then(function (prev) {
      if (prev && prev.length) upload.resumeFromPreviousUpload(prev[0]);
      upload.start();
    }).catch(function () { upload.start(); });
  }

  // ── Drag & Drop: Reihenfolge ───────────────────────────────
  function enableDragModules(container) {
    if (!container) return;
    var dragEl = null;
    container.querySelectorAll('.mce-mod').forEach(function (el) {
      el.addEventListener('dragstart', function (e) { dragEl = el; e.stopPropagation(); el.style.opacity = '0.5'; });
      el.addEventListener('dragend', function () { if (dragEl) dragEl.style.opacity = ''; dragEl = null; });
    });
    container.addEventListener('dragover', function (e) {
      e.preventDefault();
      if (!dragEl || !dragEl.classList.contains('mce-mod')) return;
      var after = afterElement(container, '.mce-mod', e.clientY);
      if (after == null) container.appendChild(dragEl);
      else container.insertBefore(dragEl, after);
    });
    container.addEventListener('drop', function (e) {
      e.preventDefault();
      if (!dragEl || !dragEl.classList.contains('mce-mod')) return;
      persistOrder(container, '.mce-mod', 'modules');
    });
  }

  function enableDragLessons(list) {
    var dragEl = null;
    list.querySelectorAll('.mce-les').forEach(function (el) {
      el.addEventListener('dragstart', function (e) { dragEl = el; e.stopPropagation(); el.style.opacity = '0.5'; });
      el.addEventListener('dragend', function () { if (dragEl) dragEl.style.opacity = ''; dragEl = null; });
    });
    list.addEventListener('dragover', function (e) {
      e.preventDefault(); e.stopPropagation();
      if (!dragEl || !dragEl.classList.contains('mce-les')) return;
      var after = afterElement(list, '.mce-les', e.clientY);
      if (after == null) list.appendChild(dragEl);
      else list.insertBefore(dragEl, after);
    });
    list.addEventListener('drop', function (e) {
      e.preventDefault(); e.stopPropagation();
      if (!dragEl || !dragEl.classList.contains('mce-les')) return;
      persistOrder(list, '.mce-les', 'lessons');
    });
  }

  function afterElement(container, sel, y) {
    var els = Array.prototype.slice.call(container.querySelectorAll(sel + ':not([style*="opacity: 0.5"])'));
    var closest = { offset: -Infinity, el: null };
    els.forEach(function (child) {
      var box = child.getBoundingClientRect();
      var offset = y - box.top - box.height / 2;
      if (offset < 0 && offset > closest.offset) closest = { offset: offset, el: child };
    });
    return closest.el;
  }

  async function persistOrder(container, sel, kind) {
    var ids = Array.prototype.slice.call(container.querySelectorAll(sel)).map(function (el) { return parseInt(el.dataset.id); });
    for (var i = 0; i < ids.length; i++) {
      var path = kind === 'modules'
        ? '/superadmin/member-courses/modules/' + ids[i]
        : '/superadmin/member-courses/lessons/' + ids[i];
      await API.patch(path, { sort_order: i });
    }
    Toast.success('Reihenfolge gespeichert');
  }

  // ── Button kapern (Event-Delegation, capture) ──────────────
  document.addEventListener('click', function (e) {
    var btn = e.target.closest && e.target.closest('.mc-content-btn');
    if (!btn) return;
    if (!document.getElementById('mc-list')) return;
    e.preventDefault();
    e.stopImmediatePropagation();
    open(parseInt(btn.dataset.id), btn.dataset.title || 'Kurs');
  }, true);

  console.log('[MemberCourse Editor v1.1] Loaded');
})();
