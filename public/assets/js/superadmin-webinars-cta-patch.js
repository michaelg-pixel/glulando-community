/**
 * glulando.de — superadmin-webinars-cta-patch.js v1.0 (28.08.2026)
 *
 * Zwei Ergaenzungen im Webinar-Editor (/superadmin/webinars), rein additiv.
 *
 * 1) "Einblenden nach (Sek)" wird zu Minuten + Sekunden.
 *    Das reine Sekundenfeld war eine Fehlerquelle: wer 52 eintraegt, meint
 *    Minute 52, bekommt aber Sekunde 52. Das Originalfeld bleibt im DOM (nur
 *    versteckt) und wird synchron gehalten — der bestehende Speichern-Handler
 *    liest es unveraendert weiter, hier ist also kein Eingriff noetig.
 *
 * 2) Produktbild fuer den CTA (z. B. Produktbox).
 *    Upload ueber den bestehenden /upload/image-Endpoint, gespeichert ueber
 *    POST /superadmin/webinars/{id}/cta-image. Das Bild wird sofort gesichert,
 *    nicht erst beim Speichern des Formulars — deshalb ist es erst verfuegbar,
 *    wenn das Webinar bereits angelegt ist (wie der Embed-Code).
 *
 * Kein MutationObserver (CPU-Freeze in diesem Codebase) — setInterval + Guard.
 * Die Webinar-ID kommt aus dem Detail-Request, den openEditor() ohnehin macht.
 */
(function () {
  'use strict';

  var curId = null;      // aktuell im Editor geoeffnetes Webinar
  var curImg = '';       // dessen cta_image_url
  var POLL = 800;

  function esc(s) {
    if (typeof H !== 'undefined' && H.esc) return H.esc(s);
    var p = document.createElement('span'); p.textContent = s == null ? '' : s; return p.innerHTML;
  }
  function toast(ok, msg) {
    if (typeof Toast === 'undefined') return;
    if (ok && Toast.success) Toast.success(msg); else if (Toast.error) Toast.error(msg);
  }

  // ── API.get anzapfen: liefert ID + vorhandenes Bild ohne Extra-Request ──
  function wrapApi() {
    if (typeof API === 'undefined' || !API.get || API.__glCtaWrapped) return false;
    var orig = API.get.bind(API);
    API.get = function (url) {
      var p = orig.apply(null, arguments);
      var m = /^\/superadmin\/webinars\/(\d+)$/.exec(String(url || ''));
      if (!m || !p || typeof p.then !== 'function') return p;
      return p.then(function (d) {
        curId = parseInt(m[1], 10) || null;
        curImg = (d && d.webinar && d.webinar.cta_image_url) || '';
        return d;
      });
    };
    API.__glCtaWrapped = true;
    return true;
  }

  // "Neues Webinar" -> keine ID, Bild-Upload noch nicht moeglich
  document.addEventListener('click', function (ev) {
    var t = ev.target && ev.target.closest ? ev.target.closest('#wb-new') : null;
    if (t) { curId = null; curImg = ''; }
  }, true);

  // ── 1) Minuten/Sekunden statt reiner Sekunden ──────────────────
  function patchTime(sec) {
    var group = sec.closest('.form-group');
    if (!group) return;
    var total = parseInt(sec.value, 10) || 0;
    sec.style.display = 'none';

    var lbl = group.querySelector('.form-label');
    if (lbl) lbl.textContent = 'Einblenden nach';

    var row = document.createElement('div');
    row.style.cssText = 'display:flex;gap:6px;align-items:center';
    row.innerHTML =
      '<input class="form-input gl-cta-min" type="number" min="0" style="width:72px" value="' + Math.floor(total / 60) + '">' +
      '<span class="text-sm text-muted">Min</span>' +
      '<input class="form-input gl-cta-sec" type="number" min="0" max="59" style="width:72px" value="' + (total % 60) + '">' +
      '<span class="text-sm text-muted">Sek</span>';
    group.appendChild(row);

    var mi = row.querySelector('.gl-cta-min');
    var si = row.querySelector('.gl-cta-sec');
    function sync() {
      var m = Math.max(0, parseInt(mi.value, 10) || 0);
      var s = Math.max(0, Math.min(59, parseInt(si.value, 10) || 0));
      si.value = s;
      sec.value = String(m * 60 + s);
    }
    mi.addEventListener('input', sync);
    si.addEventListener('input', sync);
    sync();
  }

  // ── 2) Produktbild-Upload ──────────────────────────────────────
  function uploadImage(file) {
    return new Promise(function (resolve) {
      if (!file) { resolve(''); return; }
      var fd = new FormData(); fd.append('file', file);
      var xhr = new XMLHttpRequest();
      xhr.open('POST', API.base + '/upload/image');
      var tok = (typeof State !== 'undefined' && State.token) ? State.token : null;
      if (tok) xhr.setRequestHeader('Authorization', 'Bearer ' + tok);
      xhr.withCredentials = true;
      xhr.addEventListener('load', function () {
        try {
          var d = JSON.parse(xhr.responseText || '{}');
          var data = d.data || d;
          resolve((data && data.url) || '');
        } catch (e) { resolve(''); }
      });
      xhr.addEventListener('error', function () { resolve(''); });
      xhr.send(fd);
    });
  }

  function renderPreview(box) {
    box.innerHTML = curImg
      ? '<img src="' + esc(curImg) + '" style="height:64px;border-radius:8px;border:1px solid #e5e7eb;vertical-align:middle">' +
        ' <button class="btn btn-secondary btn-sm gl-cta-img-del" style="margin-left:8px">Entfernen</button>'
      : '';
    var del = box.querySelector('.gl-cta-img-del');
    if (del) del.onclick = function () { save('', box); };
  }

  function save(url, box) {
    if (!curId) { toast(false, 'Webinar zuerst speichern'); return; }
    API.post('/superadmin/webinars/' + curId + '/cta-image', { cta_image_url: url })
      .then(function (r) {
        if (!r) { toast(false, 'Bild konnte nicht gespeichert werden'); return; }
        curImg = url;
        renderPreview(box);
        toast(true, url ? 'Bild gespeichert' : 'Bild entfernt');
      })
      .catch(function () { toast(false, 'Bild konnte nicht gespeichert werden'); });
  }

  function patchImage(urlInput) {
    var row = urlInput.closest('.flex');
    if (!row || !row.parentNode) return;

    var g = document.createElement('div');
    g.className = 'form-group';
    g.id = 'gl-cta-img-group';
    g.innerHTML =
      '<label class="form-label">Produktbild im CTA <span class="text-muted">— optional, z. B. Produktbox</span></label>' +
      (curId
        ? '<input type="file" accept="image/*" class="form-input gl-cta-img-file">'
        : '<p class="text-sm text-muted" style="margin:0">Webinar zuerst anlegen — danach kann das Bild hochgeladen werden.</p>') +
      '<div class="gl-cta-img-prev" style="margin-top:8px"></div>';
    row.parentNode.insertBefore(g, row.nextSibling);

    var prev = g.querySelector('.gl-cta-img-prev');
    renderPreview(prev);

    var file = g.querySelector('.gl-cta-img-file');
    if (file) file.onchange = function (e) {
      var f = e.target.files && e.target.files[0];
      if (!f) return;
      file.disabled = true;
      uploadImage(f).then(function (url) {
        file.disabled = false;
        file.value = '';
        if (!url) { toast(false, 'Bild-Upload fehlgeschlagen'); return; }
        save(url, prev);
      });
    };
  }

  // ── Poll: Editor sichtbar? ─────────────────────────────────────
  function scan() {
    if (!wrapApi()) { if (typeof API === 'undefined') return; }
    var sec = document.getElementById('wb-cta-sec');
    if (!sec) return;
    if (sec.dataset.glCtaPatch === '1') return;
    sec.dataset.glCtaPatch = '1';
    try { patchTime(sec); } catch (e) {}
    var urlInput = document.getElementById('wb-cta-url');
    if (urlInput && !document.getElementById('gl-cta-img-group')) {
      try { patchImage(urlInput); } catch (e) {}
    }
  }

  setInterval(scan, POLL);
})();
