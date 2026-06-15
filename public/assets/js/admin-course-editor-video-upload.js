/**
 * glulando — Admin Course Editor: Bunny Video-Upload v1.0
 *
 * Ergaenzt das "Neue Lektion / Lektion bearbeiten"-Modal um einen echten
 * Video-Upload-Button. Der Admin muss das Video nicht mehr manuell im
 * Bunny-Dashboard hochladen, sondern waehlt es direkt im Formular.
 *
 * Ablauf (TUS Direct Upload -> Bunny):
 *  1) Admin waehlt Videodatei + klickt "Hochladen".
 *  2) POST /admin/bunny/create-video legt das Bunny-Video an + liefert
 *     TUS-Signatur (API-Key bleibt serverseitig).
 *  3) Datei wird per tus-js-client DIREKT zu Bunny gestreamt (Fortschritt).
 *  4) Fertige Embed-URL wird automatisch ins Video-URL-Feld (#lm-url)
 *     eingetragen -> Admin speichert die Lektion wie gewohnt.
 *
 * Architektur: additiver Patch via MutationObserver. Keine Aenderung an
 * admin-course-editor.js noetig.
 */
(function () {
    'use strict';
    if (window.__gl_bunny_upload_v1) return; window.__gl_bunny_upload_v1 = true;

    var TUS_CDN = 'https://cdn.jsdelivr.net/npm/tus-js-client@3.1.3/dist/tus.min.js';
    var tusLoading = false;

    function loadTus(cb) {
        if (window.tus) { cb(); return; }
        if (tusLoading) {
            var t = setInterval(function () {
                if (window.tus) { clearInterval(t); cb(); }
            }, 200);
            return;
        }
        tusLoading = true;
        var s = document.createElement('script');
        s.src = TUS_CDN;
        s.onload = function () { cb(); };
        s.onerror = function () { if (window.Toast) Toast.error('Upload-Bibliothek konnte nicht geladen werden'); };
        document.head.appendChild(s);
    }

    // Upload-Block direkt nach dem Video-URL-Feld einfuegen
    function injectUploadBlock(urlInput) {
        if (!urlInput || urlInput.__gl_bunny_injected) return;
        urlInput.__gl_bunny_injected = true;

        // Hinweistext (das <p> direkt nach dem Input) finden, um danach einzufuegen
        var anchor = urlInput.nextElementSibling; // der Hinweis-<p>
        var insertAfter = anchor && anchor.tagName === 'P' ? anchor : urlInput;

        var wrap = document.createElement('div');
        wrap.style.cssText = 'margin-top:10px;padding:12px;border:1px dashed var(--border,#d1d5db);border-radius:8px;background:var(--bg-secondary,#f9fafb)';
        wrap.innerHTML =
            '<div style="font-size:13px;font-weight:600;margin-bottom:8px">\u2B06\uFE0F Oder Video direkt hochladen</div>' +
            '<input type="file" id="gl-bunny-file" accept="video/*" style="width:100%;font-size:13px;margin-bottom:8px">' +
            '<button type="button" id="gl-bunny-upload-btn" class="btn btn-secondary" style="width:100%;padding:9px;font-size:13px">\u{1F4E4} Hochladen zu Bunny</button>' +
            '<div id="gl-bunny-progress-wrap" style="display:none;margin-top:10px">' +
                '<div style="height:8px;background:var(--border,#e5e7eb);border-radius:4px;overflow:hidden">' +
                    '<div id="gl-bunny-progress-bar" style="height:100%;width:0%;background:#10b981;transition:width .2s"></div>' +
                '</div>' +
                '<div id="gl-bunny-progress-txt" style="font-size:12px;color:var(--text-muted,#6b7280);margin-top:4px">0 %</div>' +
            '</div>';

        insertAfter.parentNode.insertBefore(wrap, insertAfter.nextSibling);

        var fileInput = wrap.querySelector('#gl-bunny-file');
        var uploadBtn = wrap.querySelector('#gl-bunny-upload-btn');
        var progWrap  = wrap.querySelector('#gl-bunny-progress-wrap');
        var progBar   = wrap.querySelector('#gl-bunny-progress-bar');
        var progTxt   = wrap.querySelector('#gl-bunny-progress-txt');

        uploadBtn.addEventListener('click', function () {
            var f = fileInput.files && fileInput.files[0];
            if (!f) { if (window.Toast) Toast.error('Bitte zuerst eine Videodatei waehlen'); return; }
            if (!/^video\//i.test(f.type) && !/\.(mp4|mov|webm|mkv|avi|m4v)$/i.test(f.name)) {
                if (window.Toast) Toast.error('Nur Videodateien erlaubt'); return;
            }

            // Titel der Lektion als Bunny-Titel mitsenden
            var titleEl = document.getElementById('lm-title');
            var title = titleEl ? titleEl.value.trim() : '';

            uploadBtn.disabled = true;
            uploadBtn.textContent = '\u23F3 Vorbereiten...';

            createBunnyVideo(title).then(function (info) {
                if (!info) {
                    uploadBtn.disabled = false;
                    uploadBtn.textContent = '\u{1F4E4} Hochladen zu Bunny';
                    return;
                }
                loadTus(function () {
                    startTusUpload(f, info, {
                        btn: uploadBtn, progWrap: progWrap, progBar: progBar,
                        progTxt: progTxt, urlInput: urlInput
                    });
                });
            });
        });
    }

    async function createBunnyVideo(title) {
        var base = (typeof API !== 'undefined' && API.base) ? API.base : '/api/v1';
        try {
            var headers = { 'Content-Type': 'application/json' };
            if (typeof State !== 'undefined' && State.token) headers['Authorization'] = 'Bearer ' + State.token;
            var r = await fetch(base + '/admin/bunny/create-video', {
                method: 'POST', headers: headers, credentials: 'include',
                body: JSON.stringify({ title: title || '' })
            });
            var d = await r.json();
            if (!r.ok) {
                if (window.Toast) Toast.error((d && d.message) || 'Bunny nicht konfiguriert');
                return null;
            }
            return d.data || d;
        } catch (e) {
            if (window.Toast) Toast.error('Netzwerkfehler beim Vorbereiten');
            return null;
        }
    }

    function startTusUpload(file, info, ui) {
        ui.progWrap.style.display = 'block';
        ui.btn.textContent = '\u23F3 Laedt hoch...';

        var upload = new window.tus.Upload(file, {
            endpoint: info.tus_endpoint, // https://video.bunnycdn.com/tusupload
            retryDelays: [0, 3000, 5000, 10000, 20000],
            headers: {
                AuthorizationSignature: info.signature,
                AuthorizationExpire: String(info.expiration_time),
                VideoId: info.video_guid,
                LibraryId: String(info.library_id)
            },
            metadata: {
                filetype: file.type,
                title: file.name
            },
            onError: function (err) {
                console.error('[Bunny TUS] error', err);
                if (window.Toast) Toast.error('Upload fehlgeschlagen');
                ui.btn.disabled = false;
                ui.btn.textContent = '\u{1F4E4} Erneut versuchen';
            },
            onProgress: function (bytesUploaded, bytesTotal) {
                var pct = bytesTotal ? Math.round((bytesUploaded / bytesTotal) * 100) : 0;
                ui.progBar.style.width = pct + '%';
                ui.progTxt.textContent = pct + ' %';
            },
            onSuccess: function () {
                ui.progBar.style.width = '100%';
                ui.progTxt.textContent = '\u2705 Fertig \u2014 wird verarbeitet';
                // Embed-URL ins Video-URL-Feld eintragen
                ui.urlInput.value = info.embed_url;
                ui.urlInput.dispatchEvent(new Event('input', { bubbles: true }));
                ui.btn.textContent = '\u2705 Hochgeladen';
                if (window.Toast) Toast.success('Video hochgeladen \u2014 jetzt Lektion speichern');
            }
        });

        // Falls ein abgebrochener Upload existiert, fortsetzen
        upload.findPreviousUploads().then(function (prev) {
            if (prev && prev.length) { upload.resumeFromPreviousUpload(prev[0]); }
            upload.start();
        }).catch(function () { upload.start(); });
    }

    // Modal erscheint dynamisch -> per MutationObserver auf #lm-url reagieren
    var obs = new MutationObserver(function () {
        var urlInput = document.getElementById('lm-url');
        if (urlInput) injectUploadBlock(urlInput);
    });
    obs.observe(document.body, { childList: true, subtree: true });

    // Falls Modal schon offen
    var existing = document.getElementById('lm-url');
    if (existing) injectUploadBlock(existing);

    console.log('[Admin Bunny-Upload v1.0] Loaded');
})();
