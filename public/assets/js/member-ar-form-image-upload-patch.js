/**
 * member-ar-form-image-upload-patch.js v1.0 (27.08.2026)
 *
 * Echter Bild-Upload fuer den Baustein "Bild" im Formular-Editor.
 *
 * DAS PROBLEM: der Baustein fragte nur nach einer Bildadresse. Wer keine
 * eigene Webseite hat — und das ist der Normalfall bei Coaches, die genau
 * deshalb hier ein Formular bauen — hat keine Adresse und laesst den
 * Baustein leer. Ein Element, das faktisch niemand benutzen kann.
 *
 * ENDPUNKT ist der vorhandene POST /upload/image (UploadController):
 * hoechstens 5 MB, JPG/PNG/WebP/GIF/SVG, Ablage unter /uploads/{webapp}/.
 * Kein neuer Weg, keine neue Rechtepruefung.
 *
 * ABSOLUTE ADRESSE: der Server antwortet mit einem Pfad (/uploads/…). Das
 * Formular steht spaeter auf einer FREMDEN Seite — ein Pfad zeigte dort
 * ins Leere. Ausserdem verwirft ArFormService jede Adresse, die keine
 * vollstaendige URL ist (FILTER_VALIDATE_URL); ein Pfad waere beim
 * Speichern still verschwunden.
 *
 * DER KNOPF WIRD NACH JEDEM NEUZEICHNEN DES BLATTS WIEDER EINGEHAENGT:
 * member-ar-form-props.js baut seinen Inhalt bei jeder Aenderung neu auf.
 * Abgleich per setInterval mit Waechter-Abfrage — KEIN MutationObserver
 * (CPU-Freeze).
 *
 * Die Uebernahme laeuft ueber ein 'input'-Ereignis auf dem vorhandenen
 * Feld: so greift die bestehende Logik des Blatts, und der Wert landet an
 * genau der Stelle, an der er auch beim Tippen landet.
 */
(function () {
  'use strict';

  var MAX = 5 * 1024 * 1024;
  var BTN = 'gl-fiu-btn';

  function ok(m) { if (window.Toast && Toast.success) Toast.success(m); }
  function err(m) { if (window.Toast && Toast.error) Toast.error(m); }

  function styles() {
    if (document.getElementById('gl-fiu-styles')) return;
    var css =
      '#' + BTN + '{width:100%;margin-top:8px;background:transparent;color:#0E7490;' +
        'border:1px solid var(--border,#e2e8f0);border-radius:10px;padding:11px;font-size:13px;' +
        'font-weight:700;font-family:inherit;cursor:pointer}' +
      '#' + BTN + ':disabled{opacity:.5;cursor:default}' +
      '.gl-fiu-prev{margin-top:8px;width:100%;max-height:130px;object-fit:contain;' +
        'border-radius:9px;display:block;background:#F1F5F9}' +
      'body.gl-ar-dark #' + BTN + '{border-color:#1e2d4d;color:#67E8F9}' +
      'body.gl-ar-dark .gl-fiu-prev{background:#0B1220}';
    var s = document.createElement('style');
    s.id = 'gl-fiu-styles';
    s.textContent = css;
    document.head.appendChild(s);
  }

  function field() {
    var sh = document.getElementById('gl-fp');
    if (!sh) return null;
    return sh.querySelector('input[data-sc="e"][data-k="url"]');
  }

  function preview(input, url) {
    var box = input.parentNode;
    if (!box) return;
    var img = box.querySelector('.gl-fiu-prev');
    if (!url) { if (img) img.remove(); return; }
    if (!img) {
      img = document.createElement('img');
      img.className = 'gl-fiu-prev';
      img.alt = '';
      box.appendChild(img);
    }
    img.src = url;
  }

  async function upload(f, input, btn) {
    if (!/^image\//i.test(f.type)) { err('Nur Bilddateien.'); return; }
    if (f.size > MAX) { err('Bild zu gro\u00df (max. 5 MB).'); return; }

    var base = (typeof API !== 'undefined' && API.base) ? API.base : '/api/v1';
    var label = btn.textContent;
    btn.disabled = true;
    btn.textContent = 'L\u00e4dt hoch\u2026';

    try {
      var fd = new FormData();
      fd.append('file', f);
      fd.append('type', 'image');

      var h = {};
      // KEIN Content-Type setzen — die Grenze setzt der Browser selbst.
      if (typeof State !== 'undefined' && State.token) h['Authorization'] = 'Bearer ' + State.token;

      var r = await fetch(base + '/upload/image', { method: 'POST', headers: h, body: fd });
      var d = {};
      try { d = await r.json(); } catch (x) { d = {}; }
      var url = (d && d.data && d.data.url) || (d && d.url) || '';

      if (r.ok && url) {
        if (url.charAt(0) === '/') url = location.origin + url;
        input.value = url;
        input.dispatchEvent(new Event('input', { bubbles: true }));
        preview(input, url);
        ok('Bild hochgeladen.');
      } else {
        err((d && d.message) || 'Upload fehlgeschlagen.');
      }
    } catch (e) {
      err('Netzwerkfehler beim Upload.');
    }

    btn.disabled = false;
    btn.textContent = label;
  }

  function sync() {
    var input = field();
    if (!input) return;
    if (document.getElementById(BTN)) return;

    styles();

    var btn = document.createElement('button');
    btn.id = BTN;
    btn.type = 'button';
    btn.textContent = 'Bild hochladen';

    var file = document.createElement('input');
    file.type = 'file';
    file.accept = 'image/*';
    file.style.display = 'none';

    btn.addEventListener('click', function () { file.value = ''; file.click(); });
    file.addEventListener('change', function () {
      var f = file.files && file.files[0];
      if (f) upload(f, input, btn);
    });

    var box = input.parentNode;
    if (!box) return;
    box.appendChild(btn);
    box.appendChild(file);

    if ((input.value || '').trim()) preview(input, input.value.trim());
  }

  setInterval(sync, 500);
  sync();
})();
