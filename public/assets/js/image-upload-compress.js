/**
 * image-upload-compress.js v1.0 (26.07.2026)
 *
 * Handy-Fotos sind oft 3-8 MB -> Upload scheiterte am 2-MB-Limit.
 * Diese Datei verkleinert JEDES Bild im Browser BEVOR es hochgeladen
 * wird (Profilbild, Posts, Kommentare, Branding, Kurs-Cover ...).
 *
 * Funktionsweise: document-Capture-Listener auf 'change'. Faengt das
 * Event ab, bevor der eigentliche Upload-Handler es sieht, ersetzt die
 * FileList per DataTransfer durch die komprimierte Version und feuert
 * 'change' erneut. Kein Eingriff in bestehende Handler noetig.
 *
 * Fallback-sicher: Wenn Decoding/Canvas/DataTransfer nicht geht
 * (z.B. HEIC), laeuft die Originaldatei unveraendert durch.
 */
(function () {
'use strict';
if (typeof window.DataTransfer === 'undefined' || !window.Promise) return;

var TARGET  = 1400 * 1024;  // Zielgroesse (unter dem 2-MB-Serverlimit)
var MAX_DIM = 1600;         // laengste Kante
var MIN_DIM = 800;          // nicht kleiner skalieren als das
var SKIP    = '__glIcSkip';

function isImageInput(el) {
    if (!el || el.tagName !== 'INPUT' || el.type !== 'file') return false;
    return (el.accept || '').toLowerCase().indexOf('image') !== -1;
}

function needsWork(f) {
    if (!f || !f.type || f.type.indexOf('image/') !== 0) return false;
    if (/gif|svg/.test(f.type)) return false;   // Animation / Vektor nicht anfassen
    return f.size > TARGET;
}

function legacyDecode(file) {
    return new Promise(function (res, rej) {
        var url = URL.createObjectURL(file);
        var im  = new Image();
        im.onload  = function () { URL.revokeObjectURL(url); res(im); };
        im.onerror = function () { URL.revokeObjectURL(url); rej(new Error('decode')); };
        im.src = url;
    });
}

function decode(file) {
    if (window.createImageBitmap) {
        try {
            return createImageBitmap(file, { imageOrientation: 'from-image' })
                .catch(function () { return legacyDecode(file); });
        } catch (e) { /* Optionen nicht unterstuetzt -> Fallback */ }
    }
    return legacyDecode(file);
}

function draw(src, scale) {
    var iw = src.width  || src.naturalWidth;
    var ih = src.height || src.naturalHeight;
    var c  = document.createElement('canvas');
    c.width  = Math.max(1, Math.round(iw * scale));
    c.height = Math.max(1, Math.round(ih * scale));
    var ctx = c.getContext('2d');
    ctx.fillStyle = '#ffffff';
    ctx.fillRect(0, 0, c.width, c.height);
    ctx.drawImage(src, 0, 0, c.width, c.height);
    return c;
}

function toBlob(canvas, q) {
    return new Promise(function (res) {
        if (canvas.toBlob) canvas.toBlob(function (b) { res(b); }, 'image/jpeg', q);
        else res(null);
    });
}

function compress(file) {
    return decode(file).then(function (img) {
        var iw = img.width  || img.naturalWidth;
        var ih = img.height || img.naturalHeight;
        if (!iw || !ih) return file;

        var longest = Math.max(iw, ih);
        var scale   = longest > MAX_DIM ? (MAX_DIM / longest) : 1;
        var q       = 0.82;
        var step    = 0;

        function round() {
            return toBlob(draw(img, scale), q).then(function (blob) {
                step++;
                if (!blob) return null;
                if (blob.size <= TARGET || step >= 5) return blob;
                if (q > 0.55) { q -= 0.12; }
                else if (longest * scale * 0.8 >= MIN_DIM) { scale *= 0.8; }
                else return blob;
                return round();
            });
        }

        return round().then(function (blob) {
            if (img.close) { try { img.close(); } catch (e) {} }
            if (!blob || blob.size >= file.size) return file;
            var name = String(file.name || 'foto').replace(/\.[^.]+$/, '') + '.jpg';
            try {
                return new File([blob], name, { type: 'image/jpeg', lastModified: Date.now() });
            } catch (e) { return file; }
        });
    })['catch'](function () { return file; });
}

function toast(msg) {
    try { if (window.Toast && Toast.info) Toast.info(msg); } catch (e) {}
}

document.addEventListener('change', function (e) {
    var inp = e.target;
    if (!isImageInput(inp)) return;
    if (inp[SKIP]) { inp[SKIP] = false; return; }   // eigenes Re-Dispatch

    var files = inp.files ? Array.prototype.slice.call(inp.files) : [];
    if (!files.length) return;

    var hit = false, i;
    for (i = 0; i < files.length; i++) { if (needsWork(files[i])) { hit = true; break; } }
    if (!hit) return;

    e.stopImmediatePropagation();
    toast('\u{1F4F7} Foto wird optimiert ...');

    Promise.all(files.map(function (f) {
        return needsWork(f) ? compress(f) : Promise.resolve(f);
    })).then(function (out) {
        try {
            var dt = new DataTransfer();
            for (var k = 0; k < out.length; k++) {
                if (out[k] instanceof File) dt.items.add(out[k]);
            }
            if (dt.files.length === out.length) inp.files = dt.files;
        } catch (err) { /* Original bleibt drin */ }
        inp[SKIP] = true;
        try {
            inp.dispatchEvent(new Event('change', { bubbles: true }));
        } catch (err2) {
            inp[SKIP] = false;
        }
    });
}, true);

window.__glImageCompress = '1.0';
})();
