/**
 * glulando — Admin Course Editor: Lektions-Thumbnail-Upload v1.0
 *
 * Ergaenzt das "Neue Lektion / Lektion bearbeiten"-Modal um einen echten
 * Bild-Upload fuer das Lektions-Thumbnail. Bisher konnte nur eine fremde
 * URL eingetragen werden (#lm-thumb).
 *
 * Ablauf:
 *  1) Admin klickt "Thumbnail hochladen" -> Dateiauswahl (image/*).
 *  2) Upload per POST /admin/upload/image (purpose=thumbnail) —
 *     derselbe Endpoint wie beim Branding-Logo.
 *  3) Zurueckgelieferte URL wird in #lm-thumb geschrieben + Vorschau gezeigt.
 *  4) Admin speichert die Lektion wie gewohnt (thumbnail_url).
 *
 * Anzeige: member-course-player.js rendert l.thumbnail_url bereits in der
 * Lektionsliste (lessonThumb) — kein Player-Change noetig.
 *
 * Architektur: additiver Patch via MutationObserver. Keine Aenderung an
 * admin-course-editor.js. Mobile-optimiert.
 */
(function () {
    'use strict';
    if (window.__glLessonThumbUpload) return;
    window.__glLessonThumbUpload = true;

    var MAX_BYTES = 5 * 1024 * 1024;

    function toastErr(msg) { if (window.Toast && Toast.error) Toast.error(msg); }
    function toastOk(msg) { if (window.Toast && Toast.success) Toast.success(msg); }
    function escAttr(s) { return String(s || '').replace(/"/g, '&quot;'); }

    function inject(input) {
        if (!input || input.__glThumbUi) return;
        input.__glThumbUi = true;

        var wrap = document.createElement('div');
        wrap.style.cssText = 'display:flex;align-items:center;gap:10px;margin-top:8px;flex-wrap:wrap';
        wrap.innerHTML =
            '<div class="gl-thumb-prev" style="width:80px;height:48px;border-radius:6px;background:var(--bg-secondary,#f3f4f6);border:1px solid var(--border,#e5e7eb);flex-shrink:0;display:flex;align-items:center;justify-content:center;font-size:18px;overflow:hidden">\u{1F5BC}\uFE0F</div>' +
            '<button type="button" class="btn btn-ghost gl-thumb-btn" style="flex:1;min-width:150px;padding:9px 12px;font-size:13px">\u{1F5BC}\uFE0F Thumbnail hochladen</button>' +
            '<button type="button" class="btn btn-ghost gl-thumb-clear" style="padding:9px 12px;font-size:13px;display:none">Entfernen</button>' +
            '<input type="file" class="gl-thumb-file" accept="image/*" style="display:none">';

        var hint = document.createElement('p');
        hint.className = 'text-xs text-muted';
        hint.style.cssText = 'margin:6px 0 0';
        hint.textContent = 'JPG/PNG/WebP, max. 5 MB \u2014 wird in der Lektions\u00fcbersicht des Kurses angezeigt.';

        var parent = input.parentNode;
        if (!parent) return;
        parent.insertBefore(wrap, input.nextSibling);
        parent.insertBefore(hint, wrap.nextSibling);

        var prev = wrap.querySelector('.gl-thumb-prev');
        var btn = wrap.querySelector('.gl-thumb-btn');
        var clr = wrap.querySelector('.gl-thumb-clear');
        var file = wrap.querySelector('.gl-thumb-file');

        function paint() {
            var u = (input.value || '').trim();
            if (u) {
                prev.innerHTML = '<img src="' + escAttr(u) + '" alt="" style="width:100%;height:100%;object-fit:cover;display:block">';
                clr.style.display = '';
            } else {
                prev.textContent = '\u{1F5BC}\uFE0F';
                clr.style.display = 'none';
            }
        }
        paint();
        input.addEventListener('input', paint);

        clr.addEventListener('click', function () {
            input.value = '';
            input.dispatchEvent(new Event('input', { bubbles: true }));
        });

        btn.addEventListener('click', function () { file.value = ''; file.click(); });

        file.addEventListener('change', function () {
            var f = file.files && file.files[0];
            if (f) upload(f, { input: input, btn: btn, paint: paint });
        });
    }

    async function upload(f, ui) {
        if (!/^image\//i.test(f.type) && !/\.(jpe?g|png|webp|gif)$/i.test(f.name)) {
            toastErr('Nur Bilddateien erlaubt'); return;
        }
        if (f.size > MAX_BYTES) { toastErr('Bild zu gro\u00df (max. 5 MB)'); return; }

        var base = (typeof API !== 'undefined' && API.base) ? API.base : '/api/v1';
        var label = ui.btn.innerHTML;
        ui.btn.disabled = true;
        ui.btn.innerHTML = '\u23F3 L\u00e4dt hoch\u2026';

        try {
            var fd = new FormData();
            fd.append('file', f);
            fd.append('purpose', 'thumbnail');
            var headers = {};
            if (typeof State !== 'undefined' && State.token) headers['Authorization'] = 'Bearer ' + State.token;

            // KEIN Content-Type setzen — Browser setzt multipart-boundary selbst
            var r = await fetch(base + '/admin/upload/image', {
                method: 'POST', headers: headers, body: fd
            });
            var d = {};
            try { d = await r.json(); } catch (_) { d = {}; }
            var url = (d && d.data && d.data.url) || (d && d.url) || '';

            if (r.ok && url) {
                ui.input.value = url;
                ui.input.dispatchEvent(new Event('input', { bubbles: true }));
                ui.paint();
                toastOk('Thumbnail hochgeladen');
            } else {
                toastErr((d && d.message) || 'Upload fehlgeschlagen');
            }
        } catch (e) {
            toastErr('Netzwerkfehler beim Upload');
        }

        ui.btn.disabled = false;
        ui.btn.innerHTML = label;
    }

    function scan() {
        var el = document.getElementById('lm-thumb');
        if (el) inject(el);
    }

    var obs = new MutationObserver(scan);
    obs.observe(document.body, { childList: true, subtree: true });
    scan();

    console.log('[Admin Lektions-Thumbnail-Upload v1.0] Loaded');
})();
