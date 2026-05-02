/**
 * admin-home-vision.js v1.1 (Lite)
 * v1.1: FIX — kein renderMarkdown / parseAndRenderActions mehr
 *       (umgeht buggy Wrapper "_origRenderMarkdown is not a function").
 *       Antworten werden als escaped HTML mit <br> gerendert — crash-sicher.
 * v1.0: Bild-Upload fuer /admin/home Chat. Kein Voice, kein Credits.
 * Endpoint: POST /api/v1/bubble/message-with-image (LiteChatController::messageWithImage)
 */
(function () {
    if (document.getElementById('ahv-lite-css')) return;

    /* ── CSS ─────────────────────────────────────────────── */
    var css = document.createElement('style');
    css.id = 'ahv-lite-css';
    css.textContent =
        '#ah-img-btn{width:34px;height:34px;border-radius:50%;border:none;cursor:pointer;' +
        'font-size:15px;display:flex;align-items:center;justify-content:center;flex-shrink:0;' +
        'transition:all .2s;touch-action:manipulation;}' +
        '.dark #ah-img-btn{background:rgba(255,255,255,.08);color:#a5b4fc;}' +
        'body:not(.dark) #ah-img-btn{background:#f1f5f9;color:#6366f1;border:1px solid #e2e8f0;}' +
        '#ah-img-btn:hover{transform:scale(1.08);}' +
        '#ah-img-btn:disabled{opacity:.5;cursor:not-allowed;transform:none;}' +
        '#ah-img-preview{position:relative;display:inline-block;margin:8px 16px;}' +
        '#ah-img-preview img{max-width:160px;max-height:110px;border-radius:8px;display:block;}' +
        '#ah-img-preview button{position:absolute;top:-6px;right:-6px;width:22px;height:22px;' +
        'border-radius:50%;background:#ef4444;border:none;color:#fff;cursor:pointer;' +
        'font-size:12px;line-height:1;display:flex;align-items:center;justify-content:center;}' +
        '@media (max-width: 480px){#ah-img-preview img{max-width:120px;max-height:90px;}}';
    document.head.appendChild(css);

    var _pendingImg = null;
    var ALLOWED = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];
    var MAX_BYTES = 5 * 1024 * 1024;

    /* Eigener, autarker HTML-Escaper — unabhaengig von H/renderMarkdown */
    function escHtml(s) {
        return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
        });
    }
    /* Plain-Text -> HTML mit <br> — minimal Markdown (Bold **x**) optional */
    function renderSafe(text) {
        var out = escHtml(text);
        // einfache **bold**-Konvertierung, sonst plain
        out = out.replace(/\*\*([^*]+)\*\*/g, '<strong>$1</strong>');
        out = out.replace(/\n/g, '<br>');
        return out;
    }

    function injectImageBtn() {
        if (location.pathname !== '/admin/home') return;
        var bottom = document.getElementById('ah-bottom');
        var send   = document.getElementById('ah-send');
        if (!bottom || !send || document.getElementById('ah-img-btn')) return;

        var btn = document.createElement('button');
        btn.id = 'ah-img-btn';
        btn.title = 'Bild zur Analyse hochladen';
        btn.setAttribute('aria-label', 'Bild hochladen');
        btn.innerHTML = '&#128247;';

        var fileInput = document.createElement('input');
        fileInput.type = 'file';
        fileInput.accept = ALLOWED.join(',');
        fileInput.style.display = 'none';
        document.body.appendChild(fileInput);

        btn.addEventListener('click', function () { fileInput.click(); });
        fileInput.addEventListener('change', handleImageSelect);

        bottom.insertBefore(btn, send);
    }

    function handleImageSelect(e) {
        var file = e.target.files[0];
        e.target.value = '';
        if (!file) return;

        if (ALLOWED.indexOf(file.type) === -1) {
            if (typeof Toast !== 'undefined') Toast.error('Nur JPG, PNG, GIF oder WEBP');
            return;
        }
        if (file.size > MAX_BYTES) {
            if (typeof Toast !== 'undefined') Toast.error('Bild zu gross (max. 5 MB)');
            return;
        }

        var reader = new FileReader();
        reader.onload = function (ev) {
            var dataUrl = ev.target.result;
            _pendingImg = {
                base64:  dataUrl.split(',')[1],
                type:    file.type,
                preview: dataUrl
            };
            renderPreview(dataUrl);
        };
        reader.onerror = function () {
            if (typeof Toast !== 'undefined') Toast.error('Bild konnte nicht gelesen werden');
        };
        reader.readAsDataURL(file);
    }

    function renderPreview(dataUrl) {
        var bottom = document.getElementById('ah-bottom');
        if (!bottom) return;
        var old = document.getElementById('ah-img-preview');
        if (old) old.remove();

        var wrap = document.createElement('div');
        wrap.id = 'ah-img-preview';
        wrap.innerHTML = '<img src="' + dataUrl + '" alt="Vorschau"><button title="Entfernen" aria-label="Bild entfernen">&#10005;</button>';
        bottom.parentNode.insertBefore(wrap, bottom);
        wrap.querySelector('button').onclick = function () {
            _pendingImg = null;
            wrap.remove();
            var inp = document.getElementById('ah-input');
            if (inp) inp.placeholder = 'Nachricht oder Sprachbefehl...';
        };

        var inp = document.getElementById('ah-input');
        if (inp) inp.placeholder = 'Frage zum Bild stellen oder Enter...';
    }

    function hookSendForImage() {
        var sendBtn = document.getElementById('ah-send');
        var input   = document.getElementById('ah-input');
        if (!sendBtn || sendBtn._imgHooked) return;
        sendBtn._imgHooked = true;

        sendBtn.addEventListener('click', function (e) {
            if (_pendingImg) { e.stopImmediatePropagation(); sendImageMessage(); }
        }, true);

        if (input) {
            input.addEventListener('keydown', function (e) {
                if (e.key === 'Enter' && !e.shiftKey && _pendingImg) {
                    e.stopImmediatePropagation();
                    e.preventDefault();
                    sendImageMessage();
                }
            }, true);
        }
    }

    async function sendImageMessage() {
        if (!_pendingImg) return;
        var input = document.getElementById('ah-input');
        var text  = (input ? input.value.trim() : '') || 'Analysiere dieses Bild.';
        if (input) input.value = '';

        var msgs = document.getElementById('ah-msgs');
        if (msgs) {
            msgs.innerHTML +=
                '<div class="ah-msg ah-msg-u"><div class="ah-bub">&#128247; ' + escHtml(text) + '</div></div>' +
                '<div class="ah-msg ah-msg-ai" id="ah-typ"><div class="ah-dot"></div><div class="ah-bub">' +
                '<span class="ah-typing"><span></span><span></span><span></span></span></div></div>';
            msgs.scrollTop = msgs.scrollHeight;
        }

        var prev = document.getElementById('ah-img-preview');
        if (prev) prev.remove();

        var imgData = _pendingImg;
        _pendingImg = null;
        if (input) input.placeholder = 'Nachricht oder Sprachbefehl...';

        var btn = document.getElementById('ah-img-btn');
        if (btn) btn.disabled = true;

        try {
            var res = await API.post('/bubble/message-with-image', {
                message:      text,
                image_base64: imgData.base64,
                media_type:   imgData.type,
                context: {
                    type:         'admin_dashboard',
                    page:         '/admin/home',
                    page_title:   'KI-Home',
                    page_content: ''
                }
            });

            var typ = document.getElementById('ah-typ');
            if (typ) typ.remove();

            if (res && res.message && msgs) {
                var html;
                try { html = renderSafe(res.message); }
                catch (_) { html = escHtml(res.message); }
                var d = document.createElement('div');
                d.className = 'ah-msg ah-msg-ai';
                d.innerHTML = '<div class="ah-dot"></div><div class="ah-bub">' + html + '</div>';
                msgs.appendChild(d);
                msgs.scrollTop = msgs.scrollHeight;
            }
        } catch (e) {
            var typ2 = document.getElementById('ah-typ');
            if (typ2) typ2.remove();
            var errMsg = (e && e.data && e.data.error) || (e && e.message) || 'Bild-Analyse fehlgeschlagen.';
            if (msgs) {
                var d2 = document.createElement('div');
                d2.className = 'ah-msg ah-msg-ai';
                d2.innerHTML = '<div class="ah-dot"></div><div class="ah-bub" style="color:#fca5a5">&#9888; ' + escHtml(errMsg) + '</div>';
                msgs.appendChild(d2);
                msgs.scrollTop = msgs.scrollHeight;
            }
        } finally {
            if (btn) btn.disabled = false;
        }
    }

    /* ── MutationObserver — robust gegen SPA-Routing ────── */
    var _obs = new MutationObserver(function () {
        if (location.pathname === '/admin/home') {
            injectImageBtn();
            hookSendForImage();
        }
    });
    _obs.observe(document.body, { childList: true, subtree: true });

    /* ── Reset bei Pfadwechsel ────────────────────────── */
    var _lastPath = '';
    setInterval(function () {
        var cur = location.pathname;
        if (cur === _lastPath) return;
        _lastPath = cur;
        _pendingImg = null;
        var prev = document.getElementById('ah-img-preview');
        if (prev) prev.remove();
    }, 400);
})();
