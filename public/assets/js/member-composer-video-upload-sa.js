/**
 * glulando — Composer Video-Upload (SuperAdmin only) v1.1
 *
 * Erlaubt AUSSCHLIESSLICH dem Plattform-Inhaber, Videos direkt im Community-
 * Composer hochzuladen (auch vom Handy, auch lange Videos).
 *
 * Ablauf (identisch zum Kurs-Editor, TUS Direct Upload -> Bunny):
 *  1) POST /admin/bunny/create-video  -> Video-GUID + TUS-Signatur
 *  2) Datei geht per tus-js-client DIREKT zu Bunny (kein PHP-Limit, GB-faehig,
 *     resumable bei Verbindungsabbruch -> mobil wichtig)
 *  3) Embed-URL wird beim naechsten "Posten" als media_url/bunny_video angehaengt
 *
 * v1.1: + renderMedia-Patch — bunny_video/video_link wurden ausserhalb des
 *       Haupt-Feeds (Space-Feed, Post-Detail, Gruppen-Feed) gar nicht gerendert.
 *
 * Additiver Patch. Keine Aenderung an bestehenden Dateien.
 */
(function () {
    'use strict';
    if (window.__gl_composer_video_sa) return;
    window.__gl_composer_video_sa = true;

    var OWNER_EMAIL = 'kontakt@michael-gluska.de';
    var TUS_CDN = 'https://cdn.jsdelivr.net/npm/tus-js-client@3.1.3/dist/tus.min.js';
    var _embedUrl = null;
    var _busy = false;
    var _tusLoading = false;

    function isOwner() {
        try {
            var u = (typeof State !== 'undefined') ? State.user : null;
            if (!u) return false;
            return String(u.email || '').trim().toLowerCase() === OWNER_EMAIL;
        } catch (e) { return false; }
    }

    function toast(type, msg) {
        if (window.Toast && Toast[type]) Toast[type](msg);
    }

    /* ── CSS (nutzt die Composer-Tokens aus member-wa-composer-extras.js) ── */
    function injectCSS() {
        if (document.getElementById('glv-css')) return;
        var s = document.createElement('style');
        s.id = 'glv-css';
        s.textContent =
            '.glv-btn{background:var(--wce-chip-bg,#f3f4f6);color:var(--wce-chip-text,#374151);' +
            'border:none;border-radius:8px;padding:6px 12px;cursor:pointer;font-size:13px;' +
            'display:inline-flex;align-items:center;gap:6px;font-family:inherit;font-weight:500;' +
            'line-height:1;height:32px;white-space:nowrap;transition:background .15s}' +
            '.glv-btn:hover{background:var(--wce-chip-hover,#e5e7eb)}' +
            '.glv-btn.glv-on{background:var(--wce-active-bg,#d1fae5);color:var(--wce-active-text,#065f46)}' +
            '.glv-btn:disabled{opacity:.6;cursor:default}' +
            '.glv-bar{position:fixed;left:0;right:0;bottom:0;z-index:99998;padding:12px 16px 18px;' +
            'background:var(--wce-sheet-bg,#fff);color:var(--wce-sheet-text,#111b21);' +
            'box-shadow:0 -4px 18px rgba(0,0,0,.18);font-size:13px}' +
            '.glv-bar .glv-track{height:8px;border-radius:4px;overflow:hidden;margin-top:8px;' +
            'background:var(--wce-sheet-border,#e5e7eb)}' +
            '.glv-bar .glv-fill{height:100%;width:0;background:#00a884;transition:width .2s}' +
            '.glv-bar .glv-row{display:flex;justify-content:space-between;align-items:center;gap:12px}' +
            '.glv-cancel{background:none;border:none;color:var(--wce-sheet-muted,#54656f);' +
            'font-size:13px;cursor:pointer;padding:4px 6px}';
        document.head.appendChild(s);
    }

    /* ── Fortschritts-Leiste (mobil: fix am unteren Rand) ── */
    var _ui = null;
    function showBar(label) {
        hideBar();
        var d = document.createElement('div');
        d.className = 'glv-bar';
        d.id = 'glv-bar';
        d.innerHTML =
            '<div class="glv-row"><span id="glv-label"></span>' +
            '<button type="button" class="glv-cancel" id="glv-cancel">Abbrechen</button></div>' +
            '<div class="glv-track"><div class="glv-fill" id="glv-fill"></div></div>';
        document.body.appendChild(d);
        d.querySelector('#glv-label').textContent = label;
        _ui = { box: d, label: d.querySelector('#glv-label'), fill: d.querySelector('#glv-fill') };
        return _ui;
    }
    function hideBar() {
        var old = document.getElementById('glv-bar');
        if (old) old.remove();
        _ui = null;
    }

    function loadTus(cb) {
        if (window.tus) { cb(); return; }
        if (_tusLoading) {
            var t = setInterval(function () { if (window.tus) { clearInterval(t); cb(); } }, 200);
            setTimeout(function () { clearInterval(t); }, 20000);
            return;
        }
        _tusLoading = true;
        var s = document.createElement('script');
        s.src = TUS_CDN;
        s.onload = function () { cb(); };
        s.onerror = function () { _tusLoading = false; toast('error', 'Upload-Bibliothek nicht ladbar'); reset(); };
        document.head.appendChild(s);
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
            if (!r.ok) { toast('error', (d && d.message) || 'Bunny nicht konfiguriert'); return null; }
            return d.data || d;
        } catch (e) {
            toast('error', 'Netzwerkfehler beim Vorbereiten');
            return null;
        }
    }

    function reset() {
        _busy = false;
        hideBar();
        setBtnState();
    }

    function startUpload(file) {
        if (_busy) { toast('error', 'Es laeuft bereits ein Upload'); return; }
        _busy = true;
        setBtnState();
        var ui = showBar('Video wird vorbereitet ...');
        var cancelBtn = document.getElementById('glv-cancel');
        if (cancelBtn) cancelBtn.onclick = function () { reset(); };

        createBunnyVideo(file.name).then(function (info) {
            if (!info) { reset(); return; }
            loadTus(function () {
                if (!_ui) return; /* abgebrochen */
                _ui.label.textContent = 'Video wird hochgeladen ... 0 %';
                var upload = new window.tus.Upload(file, {
                    endpoint: info.tus_endpoint,
                    retryDelays: [0, 3000, 5000, 10000, 20000, 30000],
                    chunkSize: 8 * 1024 * 1024,
                    headers: {
                        AuthorizationSignature: info.signature,
                        AuthorizationExpire: String(info.expiration_time),
                        VideoId: info.video_guid,
                        LibraryId: String(info.library_id)
                    },
                    metadata: { filetype: file.type, title: file.name },
                    onError: function (err) {
                        console.error('[glv] TUS error', err);
                        toast('error', 'Upload fehlgeschlagen');
                        reset();
                    },
                    onProgress: function (done, total) {
                        if (!_ui) return;
                        var pct = total ? Math.round((done / total) * 100) : 0;
                        _ui.fill.style.width = pct + '%';
                        _ui.label.textContent = 'Video wird hochgeladen ... ' + pct + ' %';
                    },
                    onSuccess: function () {
                        _embedUrl = info.embed_url;
                        _busy = false;
                        hideBar();
                        setBtnState();
                        toast('success', 'Video bereit \u2014 jetzt "Posten" druecken');
                    }
                });
                if (cancelBtn) {
                    cancelBtn.onclick = function () {
                        try { upload.abort(); } catch (e) {}
                        reset();
                    };
                }
                upload.findPreviousUploads().then(function (prev) {
                    if (prev && prev.length) upload.resumeFromPreviousUpload(prev[0]);
                    upload.start();
                }).catch(function () { upload.start(); });
            });
        });
    }

    /* ── Datei-Auswahl (Handy: Galerie oder Kamera) ── */
    function pickFile() {
        var inp = document.getElementById('glv-file');
        if (!inp) {
            inp = document.createElement('input');
            inp.type = 'file';
            inp.id = 'glv-file';
            inp.accept = 'video/*';
            inp.style.display = 'none';
            inp.addEventListener('change', function () {
                var f = inp.files && inp.files[0];
                inp.value = '';
                if (!f) return;
                if (!/^video\//i.test(f.type) && !/\.(mp4|mov|webm|mkv|avi|m4v)$/i.test(f.name)) {
                    toast('error', 'Nur Videodateien erlaubt'); return;
                }
                startUpload(f);
            });
            document.body.appendChild(inp);
        }
        inp.click();
    }

    /* ── Button-Injektion in den Composer ── */
    function inForeignModal(el) {
        return !!(el && el.closest && el.closest('#cg-modal-wrap, #cg-modal'));
    }

    function anchorEl() {
        var v = document.querySelector('.wce-vlink-btn');
        if (v && v.offsetParent && !inForeignModal(v)) return v;
        var inputs = document.querySelectorAll('input[type="file"]');
        for (var i = 0; i < inputs.length; i++) {
            var inp = inputs[i];
            if ((inp.accept || '').toLowerCase().indexOf('image') < 0) continue;
            if (inForeignModal(inp)) continue;
            var w = inp.closest('label') || inp.closest('button') || inp.parentElement;
            if (w && w.offsetParent) return w;
        }
        return null;
    }

    function setBtnState() {
        document.querySelectorAll('.glv-btn').forEach(function (b) {
            b.disabled = _busy;
            b.classList.toggle('glv-on', !!_embedUrl);
            var l = b.querySelector('.glv-lbl');
            if (l) l.textContent = _busy ? 'Laedt ...' : (_embedUrl ? 'Video bereit' : 'Video');
        });
    }

    function inject() {
        if (!isOwner()) return;
        injectCSS();
        var existing = document.querySelector('.glv-btn');
        if (existing && existing.offsetParent) return;
        if (existing) existing.remove();
        var a = anchorEl();
        if (!a || !a.parentNode) return;
        var b = document.createElement('button');
        b.type = 'button';
        b.className = 'glv-btn';
        b.title = 'Video direkt hochladen (nur Inhaber)';
        b.innerHTML = '<span style="font-size:15px;line-height:1">\uD83C\uDFAC</span><span class="glv-lbl">Video</span>';
        b.onclick = function (e) { e.preventDefault(); e.stopPropagation(); pickFile(); };
        a.parentNode.insertBefore(b, a.nextSibling);
        setBtnState();
    }

    /* ── API-Hook: Embed-URL an den naechsten Post haengen ── */
    (function hookAPI() {
        if (typeof API === 'undefined' || !API.post) { setTimeout(hookAPI, 200); return; }
        if (API._glvHooked) return;
        API._glvHooked = true;
        var orig = API.post.bind(API);
        API.post = function (path, body, opts) {
            var isPost = (path === '/posts' || path === 'posts');
            if (isPost && _embedUrl && body && !body.media_url) {
                body.media_url = _embedUrl;
                body.media_type = 'bunny_video';
            }
            var p = orig(path, body, opts);
            if (isPost && _embedUrl) {
                Promise.resolve(p).finally(function () {
                    _embedUrl = null;
                    setBtnState();
                });
            }
            return p;
        };
    })();

    /* ── renderMedia-Patch: bunny_video / video_link ueberall rendern ──
       community-helpers.js:renderMedia() kennt nur image + media_type='video'.
       Der Space-Feed, die Post-Detailansicht und der Gruppen-Feed rufen genau
       diese Funktion auf -> Bunny-Videos blieben unsichtbar (nur der Haupt-Feed
       in member-wa-feed-cards-patch.js hat einen eigenen bunny_video-Zweig).
       Hier additiv umschliessen statt community-helpers.js anzufassen. */
    (function patchRenderMedia() {
        if (typeof window.renderMedia !== 'function') { setTimeout(patchRenderMedia, 300); return; }
        if (window.renderMedia.__glvPatched) return;
        var orig = window.renderMedia;
        function esc(s) { return (typeof H !== 'undefined' && H.esc) ? H.esc(s) : String(s || ''); }
        var patched = function (p) {
            var t = p && p.media_type;
            if (p && p.media_url && (t === 'bunny_video' || t === 'video_link')) {
                var u = String(p.media_url);
                if (/\.(mp4|webm|ogg)(\?|$)/i.test(u)) {
                    return '<div style="margin:12px 0"><video src="' + esc(u) + '" controls playsinline ' +
                        'preload="metadata" style="width:100%;max-height:400px;border-radius:8px;' +
                        'object-fit:contain;background:#000"></video></div>';
                }
                if (u.indexOf('mediadelivery.net') !== -1 && u.indexOf('?') === -1) {
                    u += '?autoplay=false&preload=false';
                }
                return '<div style="margin:12px 0;position:relative;width:100%;padding-top:56.25%;' +
                    'border-radius:8px;overflow:hidden;background:#000">' +
                    '<iframe src="' + esc(u) + '" style="position:absolute;top:0;left:0;width:100%;' +
                    'height:100%;border:none" loading="lazy" ' +
                    'allow="encrypted-media;picture-in-picture;fullscreen" allowfullscreen></iframe></div>';
            }
            return orig(p);
        };
        patched.__glvPatched = true;
        window.renderMedia = patched;
        console.log('[glv] renderMedia patched (bunny_video)');
    })();

    var _t = null;
    var obs = new MutationObserver(function () {
        if (_t) return;
        _t = setTimeout(function () { _t = null; inject(); }, 250);
    });
    obs.observe(document.body, { childList: true, subtree: true });
    setTimeout(inject, 800);
    setTimeout(inject, 2000);
    setInterval(inject, 3000);

    console.log('[glv] Composer Video-Upload v1.1 ready');
})();
