/**
 * member-composer-ux-patch.js v1.0
 * – Credits-Labels im Composer entfernen (Bild/Video)
 * – Credit-Check vor Upload deaktivieren
 * – Video-Datei-Upload → Video-Link (YouTube/Vimeo/Wistia/HTML)
 * – Foto-Upload-Endpoint für Member korrigieren
 * – UX: Paste-Upload, Drag-Drop, Zeichen-Farbe, Abbrechen-Button
 * Lädt nach: member-wa-input-bar.js
 */
(function () {
'use strict';

/* ── 1. Credit-Check abschalten: uploadAndPost patchen ── */
function patchUploadCreditCheck() {
    // member-wa-input-bar.js schreibt uploadAndPost in den Closure.
    // Wir überschreiben den Attach-Menu-Renderer via showAttach-Override.
    // Der Credit-Check (hasCr) wird durch Monkey-Patch auf API.get umgangen,
    // indem wir beim /credits/balance-Call einen Fake-Wert zurückgeben.
    var _origGet = null;
    if (typeof API !== 'undefined' && API.get) {
        _origGet = API.get;
        API.get = function (path) {
            if (typeof path === 'string' && path.indexOf('/credits/balance') !== -1) {
                return Promise.resolve({ balance: 9999, total: 9999 });
            }
            return _origGet.apply(this, arguments);
        };
    }
}

/* ── 2. Attach-Menu patchen: Credits-Labels entfernen + Video-Link ── */
function patchAttachMenu(foot) {
    var btn = foot.querySelector('#wa-attach');
    if (!btn || btn.dataset.uxPatched) return;
    btn.dataset.uxPatched = '1';

    btn.addEventListener('click', function (e) {
        e.stopPropagation();
        // Altes Menu schliessen
        var old = document.getElementById('wa-am');
        if (old) { old.remove(); return; }

        var m = document.createElement('div');
        m.id = 'wa-am';
        m.className = 'wa-attach-menu';
        m.style.display = 'flex';
        m.innerHTML =
            '<div class="wa-am-item" data-t="image">' +
                '<div class="wa-am-ico" style="background:#7c3aed">' + ICO_IMG + '</div>Foto hochladen</div>' +
            '<div class="wa-am-item" data-t="videolink">' +
                '<div class="wa-am-ico" style="background:#e74c3c">' + ICO_VID + '</div>Video-Link</div>' +
            '<div class="wa-am-item" data-t="document">' +
                '<div class="wa-am-ico" style="background:#3b82f6">' + ICO_FILE + '</div>Dokument</div>';

        foot.appendChild(m);

        m.querySelectorAll('.wa-am-item').forEach(function (it) {
            it.addEventListener('click', function (ev) {
                ev.stopPropagation();
                var t = it.dataset.t;
                m.remove();

                if (t === 'videolink') {
                    showVideoLinkDialog(foot);
                    return;
                }

                var fi = document.getElementById('wa-file-in');
                if (!fi) return;
                fi.accept = t === 'image' ? 'image/*' : '.pdf,.doc,.docx,.txt';
                fi.dataset.ut = t;
                fi.click();
            });
        });

        setTimeout(function () {
            document.addEventListener('click', function rm() {
                m.remove();
                document.removeEventListener('click', rm);
            }, { once: true });
        }, 50);
    }, true); // capture: true → überschreibt alten Handler
}

/* ── 3. Video-Link-Dialog (YouTube / Vimeo / Wistia / HTML) ── */
function showVideoLinkDialog(foot) {
    var old = document.getElementById('wa-vlink-overlay');
    if (old) old.remove();

    var overlay = document.createElement('div');
    overlay.id = 'wa-vlink-overlay';
    overlay.style.cssText = 'position:fixed;inset:0;background:rgba(0,0,0,.45);z-index:9999;display:flex;align-items:flex-end;justify-content:center';

    overlay.innerHTML =
        '<div style="background:var(--bg-card,#fff);border-radius:16px 16px 0 0;padding:20px 18px 28px;width:100%;max-width:520px;box-shadow:0 -4px 24px rgba(0,0,0,.15)">' +
            '<div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:14px">' +
                '<b style="font-size:15px">📹 Video-Link einfügen</b>' +
                '<button id="wa-vlink-close" style="background:none;border:none;font-size:20px;cursor:pointer;line-height:1;color:var(--text-muted)">✕</button>' +
            '</div>' +
            '<div style="font-size:12px;color:var(--text-muted);margin-bottom:10px">YouTube · Vimeo · Wistia · oder direkter HTML-Videolink</div>' +
            '<input id="wa-vlink-url" type="url" placeholder="https://www.youtube.com/watch?v=..." ' +
                'style="width:100%;padding:11px 14px;border:1.5px solid var(--border);border-radius:10px;font-size:14px;box-sizing:border-box;font-family:inherit;color:var(--text);background:var(--bg)">' +
            '<div id="wa-vlink-preview" style="margin-top:10px;display:none">' +
                '<iframe id="wa-vlink-iframe" src="" style="width:100%;height:180px;border-radius:8px;border:none" allowfullscreen></iframe>' +
            '</div>' +
            '<button id="wa-vlink-submit" style="margin-top:14px;width:100%;padding:12px;background:var(--primary,#1a9e7a);color:#fff;border:none;border-radius:10px;font-size:15px;font-weight:600;cursor:pointer">Einfügen</button>' +
        '</div>';

    document.body.appendChild(overlay);

    var urlInput = overlay.querySelector('#wa-vlink-url');
    var previewDiv = overlay.querySelector('#wa-vlink-preview');
    var iframe = overlay.querySelector('#wa-vlink-iframe');

    // Live-Vorschau
    var prevTimer;
    urlInput.addEventListener('input', function () {
        clearTimeout(prevTimer);
        prevTimer = setTimeout(function () {
            var embedUrl = toEmbedUrl(urlInput.value.trim());
            if (embedUrl) {
                iframe.src = embedUrl;
                previewDiv.style.display = 'block';
            } else {
                previewDiv.style.display = 'none';
            }
        }, 600);
    });

    overlay.querySelector('#wa-vlink-close').onclick = function () { overlay.remove(); };
    overlay.addEventListener('click', function (e) { if (e.target === overlay) overlay.remove(); });

    overlay.querySelector('#wa-vlink-submit').onclick = async function () {
        var url = urlInput.value.trim();
        if (!url) { Toast.error('Bitte URL eingeben'); return; }
        overlay.remove();

        // Post mit video_url erstellen
        var body = { content: '', video_url: url, media_url: url, media_type: 'video_link' };
        var res = await API.post('/posts', body);
        if (res) {
            Toast.success('Video-Link gepostet!');
            setTimeout(function () {
                if (typeof WaContent !== 'undefined' && WaContent.reloadCurrent) WaContent.reloadCurrent();
                else if (typeof Router !== 'undefined') Router.navigate('/feed', true);
            }, 400);
        }
    };

    setTimeout(function () { urlInput.focus(); }, 100);
}

function toEmbedUrl(url) {
    if (!url) return null;
    // YouTube
    var yt = url.match(/(?:youtube\.com\/watch\?v=|youtu\.be\/)([a-zA-Z0-9_-]{11})/);
    if (yt) return 'https://www.youtube.com/embed/' + yt[1];
    // Vimeo
    var vi = url.match(/vimeo\.com\/(\d+)/);
    if (vi) return 'https://player.vimeo.com/video/' + vi[1];
    // Wistia
    if (url.indexOf('wistia') !== -1) return url;
    // Direkter mp4-Link
    if (url.match(/\.(mp4|webm|ogg)(\?|$)/i)) return url;
    return null;
}

/* ── 4. Foto-Endpoint für Member korrigieren ── */
function fixMemberImageUpload() {
    // community-feed-cards.js und community-enhance.js nutzen /admin/upload/image
    // für Member → 403. Wir patchen den fetch-Call via MutationObserver.
    var _origFetch = window.fetch;
    window.fetch = function (url, opts) {
        if (typeof url === 'string' && url.indexOf('/admin/upload/image') !== -1) {
            var role = (typeof State !== 'undefined') ? (State.user?.role || '') : '';
            if (role !== 'admin' && role !== 'superadmin') {
                url = url.replace('/admin/upload/image', '/upload/image');
            }
        }
        return _origFetch.apply(this, arguments);
    };
}

/* ── 5. Paste-to-Upload + Drag & Drop ── */
function setupPasteAndDrop() {
    document.addEventListener('paste', async function (e) {
        var items = (e.clipboardData || e.originalEvent?.clipboardData)?.items;
        if (!items) return;
        var imageItem = Array.from(items).find(function (i) { return i.type.indexOf('image') !== -1; });
        if (!imageItem) return;

        // Nur wenn Composer sichtbar ist
        var composerVisible = !!document.querySelector('#cf-composer-full[style*="block"], #post-composer[style*="block"], .wa-composer.open, #wa-ib-css4');
        if (!composerVisible) return;

        var file = imageItem.getAsFile();
        if (!file) return;
        e.preventDefault();

        Toast.info('📋 Bild aus Zwischenablage wird hochgeladen...');
        await uploadImageFile(file);
    });

    // Drag & Drop auf den Feed-Bereich
    var dropZones = ['.cf-wrap', '.wa-ct', '#post-composer'];
    dropZones.forEach(function (sel) {
        var el = document.querySelector(sel);
        if (!el) return;
        el.addEventListener('dragover', function (e) {
            e.preventDefault();
            el.style.outline = '2px dashed var(--primary)';
        });
        el.addEventListener('dragleave', function () {
            el.style.outline = '';
        });
        el.addEventListener('drop', async function (e) {
            e.preventDefault();
            el.style.outline = '';
            var file = e.dataTransfer?.files?.[0];
            if (!file || !file.type.startsWith('image/')) return;
            Toast.info('📁 Bild wird hochgeladen...');
            await uploadImageFile(file);
        });
    });
}

async function uploadImageFile(file) {
    if (file.size > 5 * 1024 * 1024) { Toast.error('Max 5 MB'); return; }
    var role = (typeof State !== 'undefined') ? (State.user?.role || '') : '';
    var isAdmin = role === 'admin' || role === 'superadmin';
    var endpoint = (typeof API !== 'undefined' ? API.base : '') + (isAdmin ? '/admin/upload/image' : '/upload/image');
    var fd = new FormData();
    fd.append('file', file);
    fd.append('purpose', 'post');
    try {
        var res = await fetch(endpoint, {
            method: 'POST',
            headers: { 'Authorization': 'Bearer ' + (typeof State !== 'undefined' ? State.token : '') },
            credentials: 'include',
            body: fd
        });
        var d = await res.json();
        if (res.ok && d.data?.url) {
            // In aktiven Composer einfügen
            injectImagePreview(d.data.url);
            Toast.success('✓ Bild bereit');
        } else {
            Toast.error(d.message || 'Upload fehlgeschlagen');
        }
    } catch (err) {
        Toast.error('Upload-Fehler');
    }
}

function injectImagePreview(url) {
    // CF-Composer
    var cfPrev = document.getElementById('cf-media-prev');
    var cfImg = document.getElementById('cf-prev-img');
    if (cfPrev && cfImg) {
        cfImg.src = url;
        cfPrev.style.display = 'block';
        // mediaUrl in community-feed-cards ist lokal, brauchen hidden input als Bridge
        var bridge = document.getElementById('cf-media-url-bridge');
        if (!bridge) { bridge = document.createElement('input'); bridge.type = 'hidden'; bridge.id = 'cf-media-url-bridge'; cfPrev.parentNode.appendChild(bridge); }
        bridge.value = url;
        return;
    }
    // Enhance-Composer
    var ep = document.getElementById('post-preview-img');
    var em = document.getElementById('post-media-preview');
    if (ep && em) { ep.src = url; em.style.display = 'block'; return; }
}

/* ── 6. Zeichen-Farbe (>4000 = orange, >4800 = rot) ── */
function setupCharColor() {
    var obs = new MutationObserver(function () {
        ['cf-char', 'wa-char', 'post-char-count'].forEach(function (id) {
            var el = document.getElementById(id);
            if (!el || el.dataset.ccPatched) return;
            el.dataset.ccPatched = '1';
            var ta = document.getElementById(id === 'cf-char' ? 'cf-post-ta' : id === 'wa-char' ? 'wa-post-ta' : 'post-content');
            if (!ta) return;
            ta.addEventListener('input', function () {
                var len = ta.value.length;
                el.style.color = len > 4800 ? '#e74c3c' : len > 4000 ? '#f59e0b' : '';
                el.style.fontWeight = len > 4000 ? '600' : '';
            });
        });
    });
    obs.observe(document.body, { childList: true, subtree: true });
}

/* ── Init ── */
function init() {
    patchUploadCreditCheck();
    fixMemberImageUpload();
    setupCharColor();

    // Attach-Menu patchen sobald Foot verfügbar
    var footObs = new MutationObserver(function () {
        var foot = document.querySelector('.wa-ct-foot');
        if (foot) patchAttachMenu(foot);
    });
    footObs.observe(document.body, { childList: true, subtree: true });

    setTimeout(setupPasteAndDrop, 1500);
}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', init);
} else {
    setTimeout(init, 300);
}

var ICO_IMG = '<svg viewBox="0 0 24 24" fill="none" stroke="#fff" stroke-width="2" style="width:20px;height:20px"><rect x="3" y="3" width="18" height="18" rx="2"/><circle cx="8.5" cy="8.5" r="1.5"/><polyline points="21 15 16 10 5 21"/></svg>';
var ICO_VID = '<svg viewBox="0 0 24 24" fill="none" stroke="#fff" stroke-width="2" style="width:20px;height:20px"><polygon points="23 7 16 12 23 17"/><rect x="1" y="5" width="15" height="14" rx="2"/></svg>';
var ICO_FILE = '<svg viewBox="0 0 24 24" fill="none" stroke="#fff" stroke-width="2" style="width:20px;height:20px"><path d="M14 2H6a2 2 0 00-2 2v16a2 2 0 002 2h12a2 2 0 002-2V8z"/><polyline points="14 2 14 8 20 8"/></svg>';

})();
