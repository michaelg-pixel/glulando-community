/**
 * superadmin-wp-plugins-zip-patch.js v1.2 (21.05.2026)
 *
 * v1.2: UX-Fix. Der gruene "Datei vorhanden"-Badge zeigt nur die BEREITS
 *       gespeicherte Datei. Nutzer dachten faelschlich, damit sei schon
 *       etwas zum Hochladen gewaehlt, klickten "Hochladen" ohne neue Datei
 *       -> Backend meldete korrekt "Keine Datei empfangen".
 *       Loesung: "Hochladen" ist deaktiviert bis eine neue .zip gewaehlt
 *       wird; gewaehlter Dateiname wird angezeigt; Button-Text passt sich an
 *       (Ersetzen vs. Hochladen).
 * v1.1: Limit auf 90 MB (Headroom unter Cloudflares 100-MB-Cap).
 *
 * Ergaenzt den WP-Plugin-Manager um den Upload der eigentlichen Plugin-.zip.
 * Entkoppelt vom Haupt-File: haengt einen "Datei (.zip)"-Button an jede
 * Plugin-Karte und oeffnet ein eigenstaendiges, mobil-optimiertes Modal.
 *
 * Backend:
 *   POST /superadmin/wp-plugins/{id}/upload-zip   (multipart "file")
 *   GET  /superadmin/wp-plugins/{id}/download-zip (Test-Download)
 *   GET  /wp-plugin/download/{id}?k=KEY           (Kaeufer-Download, public)
 */
(function () {
  'use strict';
  if (window.__wppZipPatch) return;
  window.__wppZipPatch = true;

  var MAX_MB = 90;
  var apiBase = function () { return (typeof API !== 'undefined' && API.base) ? API.base : '/api/v1'; };
  var token = function () { return (typeof State !== 'undefined' && State.token) ? State.token : ''; };
  var esc = function (s) {
    if (typeof H !== 'undefined' && H.esc) return H.esc(s);
    return String(s == null ? '' : s).replace(/[&<>"]/g, function (c) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c];
    });
  };
  var toastOk = function (m) { if (typeof Toast !== 'undefined') Toast.success(m); };
  var toastErr = function (m) { if (typeof Toast !== 'undefined') Toast.error(m); else alert(m); };
  var fmtSize = function (b) {
    if (!b) return '\u2013';
    var u = ['B', 'KB', 'MB'], i = 0, n = b;
    while (n >= 1024 && i < u.length - 1) { n /= 1024; i++; }
    return n.toFixed(i ? 1 : 0) + ' ' + u[i];
  };

  var curId = null;
  var hasExisting = false; // ob bereits eine Datei gespeichert ist

  function uploadBtn() { return document.getElementById('wpp-zip-upload'); }

  // Button-Status + Text je nach Auswahl/Bestand setzen
  function syncUploadState() {
    var btn = uploadBtn();
    var fileInput = document.getElementById('wpp-zip-file');
    var sel = document.getElementById('wpp-zip-selected');
    if (!btn || !fileInput) return;
    var file = fileInput.files && fileInput.files[0];

    if (file) {
      btn.disabled = false;
      btn.textContent = hasExisting ? 'Ersetzen' : 'Hochladen';
      if (sel) {
        sel.style.display = 'block';
        sel.innerHTML = '\u2705 Gew\u00e4hlt: <strong>' + esc(file.name) + '</strong> \u00b7 ' + fmtSize(file.size);
      }
    } else {
      btn.disabled = true;
      btn.textContent = hasExisting ? 'Ersetzen' : 'Hochladen';
      if (sel) {
        sel.style.display = 'block';
        sel.innerHTML = hasExisting
          ? '<span class="text-muted">W\u00e4hle eine neue .zip, um die vorhandene zu <strong>ersetzen</strong>.</span>'
          : '<span class="text-muted">Bitte eine .zip-Datei ausw\u00e4hlen.</span>';
      }
    }
  }

  function ensureModal() {
    if (document.getElementById('wpp-zip-modal')) return;
    var m = document.createElement('div');
    m.id = 'wpp-zip-modal';
    m.className = 'modal-backdrop hidden';
    m.innerHTML =
      '<div class="modal-content" style="max-width:520px">' +
        '<div class="modal-header">' +
          '<h3>\uD83D\uDCE6 Plugin-Datei (.zip)</h3>' +
          '<button class="btn btn-ghost btn-sm" id="wpp-zip-close">\u00d7</button>' +
        '</div>' +
        '<div class="modal-body" style="display:flex;flex-direction:column;gap:14px">' +
          '<div id="wpp-zip-status" class="text-sm text-muted">Status wird geladen\u2026</div>' +
          '<div class="form-group" style="margin:0">' +
            '<label class="form-label">.zip-Datei ausw\u00e4hlen (max. ' + MAX_MB + ' MB)</label>' +
            '<input type="file" id="wpp-zip-file" accept=".zip,application/zip" class="form-input" style="padding:8px;width:100%;box-sizing:border-box">' +
            '<div id="wpp-zip-selected" class="text-sm" style="font-size:12px;margin-top:8px;display:none"></div>' +
          '</div>' +
          '<div id="wpp-zip-links" style="display:none;flex-direction:column;gap:10px"></div>' +
        '</div>' +
        '<div class="modal-footer">' +
          '<button class="btn btn-secondary" id="wpp-zip-cancel">Schlie\u00dfen</button>' +
          '<button class="btn btn-primary" id="wpp-zip-upload" disabled>Hochladen</button>' +
        '</div>' +
      '</div>';
    document.body.appendChild(m);

    var close = function () { m.classList.add('hidden'); };
    document.getElementById('wpp-zip-close').onclick = close;
    document.getElementById('wpp-zip-cancel').onclick = close;
    m.onclick = function (e) { if (e.target === m) close(); };
    document.getElementById('wpp-zip-upload').onclick = doUpload;
    document.getElementById('wpp-zip-file').addEventListener('change', syncUploadState);
  }

  function renderLinks(id) {
    var wrap = document.getElementById('wpp-zip-links');
    var buyer = 'https://community.glulando.de/api/v1/wp-plugin/download/' + id + '?k=LIZENZSCHLUESSEL';
    wrap.style.display = 'flex';
    wrap.innerHTML =
      '<div style="background:#eef2ff;border:1px solid #c7d2fe;border-radius:10px;padding:12px 14px">' +
        '<div style="font-weight:600;font-size:13px;color:#3730a3;margin-bottom:6px">K\u00e4ufer-Download-Link (Community + E-Mail)</div>' +
        '<div style="display:flex;gap:6px;align-items:center">' +
          '<input type="text" readonly class="form-input" value="' + esc(buyer) + '" style="font-size:11.5px;flex:1">' +
          '<button class="btn btn-secondary btn-sm" id="wpp-zip-copy">\uD83D\uDCCB</button>' +
        '</div>' +
        '<div class="text-sm text-muted" style="font-size:11px;margin-top:6px;line-height:1.4">' +
          '<code>LIZENZSCHLUESSEL</code> durch den Lizenz-Key des K\u00e4ufers ersetzen. Der Link l\u00e4dt nur bei aktiver Lizenz. (Wird automatisch in die Kauf-Mail eingesetzt.)' +
        '</div>' +
      '</div>' +
      '<button class="btn btn-ghost btn-sm" id="wpp-zip-test" style="align-self:flex-start">\u2B07 Eigener Test-Download</button>';

    var inp = wrap.querySelector('input');
    document.getElementById('wpp-zip-copy').onclick = function () {
      navigator.clipboard.writeText(inp.value).then(function () { toastOk('Link kopiert'); })
        .catch(function () { inp.select(); document.execCommand('copy'); toastOk('Link kopiert'); });
    };
    document.getElementById('wpp-zip-test').onclick = function () { adminTestDownload(id); };
  }

  function setStatus(p) {
    var s = document.getElementById('wpp-zip-status');
    var links = document.getElementById('wpp-zip-links');
    hasExisting = !!(p && p.has_zip);
    if (p && p.has_zip) {
      s.innerHTML = '<span class="badge badge-success">\u2713 Datei vorhanden</span> ' +
        esc(p.zip_filename || '') + ' \u00b7 ' + fmtSize(p.zip_size) +
        (p.zip_uploaded_at ? ' \u00b7 ' + esc(String(p.zip_uploaded_at).substring(0, 16)) : '');
      renderLinks(p.id);
    } else {
      s.innerHTML = '<span class="badge badge-neutral">Noch keine Datei</span> Lade die Plugin-.zip hoch.';
      if (links) { links.style.display = 'none'; links.innerHTML = ''; }
    }
    syncUploadState();
  }

  async function open(id) {
    curId = id;
    hasExisting = false;
    ensureModal();
    document.getElementById('wpp-zip-file').value = '';
    document.getElementById('wpp-zip-status').textContent = 'Status wird geladen\u2026';
    var links = document.getElementById('wpp-zip-links');
    if (links) { links.style.display = 'none'; links.innerHTML = ''; }
    syncUploadState();
    document.getElementById('wpp-zip-modal').classList.remove('hidden');
    try {
      var r = await API.get('/superadmin/wp-plugins/' + id);
      setStatus(r && r.plugin ? r.plugin : { id: id, has_zip: false });
    } catch (e) {
      setStatus({ id: id, has_zip: false });
    }
  }

  async function doUpload() {
    if (!curId) return;
    var fileInput = document.getElementById('wpp-zip-file');
    var file = fileInput.files && fileInput.files[0];
    if (!file) { toastErr('Bitte zuerst eine .zip-Datei ausw\u00e4hlen'); return; }
    if (!/\.zip$/i.test(file.name)) { toastErr('Nur .zip-Dateien erlaubt'); return; }
    if (file.size > MAX_MB * 1024 * 1024) { toastErr('Datei zu gro\u00df (max. ' + MAX_MB + ' MB)'); return; }

    var btn = uploadBtn();
    btn.disabled = true; btn.textContent = 'L\u00e4dt hoch\u2026';

    var fd = new FormData();
    fd.append('file', file);
    var headers = { 'Accept': 'application/json' };
    var t = token(); if (t) headers['Authorization'] = 'Bearer ' + t;

    try {
      var res = await fetch(apiBase() + '/superadmin/wp-plugins/' + curId + '/upload-zip', {
        method: 'POST', headers: headers, credentials: 'include', body: fd
      });
      var data = null; try { data = await res.json(); } catch (e) {}
      if (!res.ok) {
        var msg = (data && (data.message || data.error)) || ('Upload fehlgeschlagen (HTTP ' + res.status + ')');
        if (res.status === 413) msg = 'Datei zu gro\u00df \u2014 Cloudflare/Server blockiert ab ca. 100 MB.';
        toastErr(msg);
        return;
      }
      toastOk('Plugin-Datei hochgeladen \u2713');
      var p = (data && data.data) ? data.data : data;
      fileInput.value = '';
      setStatus({ id: curId, has_zip: true, zip_filename: p.zip_filename, zip_size: p.zip_size, zip_uploaded_at: p.zip_uploaded_at });
    } catch (e) {
      toastErr('Upload-Fehler: ' + e.message);
    } finally {
      var b2 = uploadBtn();
      if (b2) { b2.textContent = hasExisting ? 'Ersetzen' : 'Hochladen'; }
      syncUploadState();
    }
  }

  async function adminTestDownload(id) {
    var headers = { 'Accept': 'application/zip' };
    var t = token(); if (t) headers['Authorization'] = 'Bearer ' + t;
    try {
      var res = await fetch(apiBase() + '/superadmin/wp-plugins/' + id + '/download-zip', {
        method: 'GET', headers: headers, credentials: 'include'
      });
      if (!res.ok) { toastErr('Download fehlgeschlagen (HTTP ' + res.status + ')'); return; }
      var blob = await res.blob();
      var dispo = res.headers.get('Content-Disposition') || '';
      var match = dispo.match(/filename="?([^"]+)"?/);
      var name = match ? match[1] : ('plugin-' + id + '.zip');
      var url = URL.createObjectURL(blob);
      var a = document.createElement('a');
      a.href = url; a.download = name; document.body.appendChild(a); a.click();
      setTimeout(function () { URL.revokeObjectURL(url); a.remove(); }, 1500);
    } catch (e) {
      toastErr('Download-Fehler: ' + e.message);
    }
  }

  // ── Buttons an Plugin-Karten anhaengen ────────────────────────────
  function injectButtons() {
    var editBtns = document.querySelectorAll('#wpp-list .wpp-edit');
    editBtns.forEach(function (btn) {
      var holder = btn.parentNode;
      if (!holder || holder.querySelector('.wpp-zip-btn')) return;
      var id = btn.getAttribute('data-id');
      if (!id) return;
      var b = document.createElement('button');
      b.className = 'btn btn-secondary btn-sm wpp-zip-btn';
      b.setAttribute('data-id', id);
      b.innerHTML = '\uD83D\uDCE6 .zip';
      b.onclick = function () { open(parseInt(id, 10)); };
      holder.insertBefore(b, btn);
    });
  }

  var mo = new MutationObserver(injectButtons);
  mo.observe(document.body, { childList: true, subtree: true });
  injectButtons();

  console.log('[sa-wp-plugins-zip v1.2] ready');
})();
