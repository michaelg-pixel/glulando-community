/**
 * admin-home-vision-voice.js v1.0
 * 1. Bild-Upload im Admin/Home Chat — Kamera/Galerie-Button neben Wave
 * 2. Voice-Button im Bubble-Panel (alle anderen Admin-Seiten)
 * 3. Ad-Memory Proaktiv-Hinweis im Chat
 */
(function () {

    /* ── CSS ─────────────────────────────────────────────── */
    var css = document.createElement('style');
    css.id = 'ahvv-css';
    css.textContent =
        /* Bild-Upload Button */
        '#ah-img-btn{width:34px;height:34px;border-radius:50%;border:none;cursor:pointer;' +
        'font-size:15px;display:flex;align-items:center;justify-content:center;flex-shrink:0;' +
        'transition:all .2s;touch-action:manipulation;}' +
        '.dark #ah-img-btn{background:rgba(255,255,255,.08);color:#a5b4fc;}' +
        'body:not(.dark) #ah-img-btn{background:#f1f5f9;color:#6366f1;border:1px solid #e2e8f0;}' +
        '#ah-img-btn:hover{transform:scale(1.08);}' +
        '#ah-img-preview{position:relative;display:inline-block;margin:8px 0;}' +
        '#ah-img-preview img{max-width:180px;max-height:120px;border-radius:8px;display:block;}' +
        '#ah-img-preview button{position:absolute;top:-6px;right:-6px;width:20px;height:20px;' +
        'border-radius:50%;background:#ef4444;border:none;color:#fff;cursor:pointer;' +
        'font-size:11px;line-height:1;display:flex;align-items:center;justify-content:center;}' +
        '.ah-img-cost{font-size:11px;color:#94a3b8;margin-top:2px;}' +
        /* Panel Voice Button */
        '#ba-panel-mic{background:none;border:none;cursor:pointer;font-size:18px;' +
        'padding:4px 6px;border-radius:6px;transition:all .15s;flex-shrink:0;line-height:1;}' +
        '.dark #ba-panel-mic{color:#a5b4fc;}' +
        'body:not(.dark) #ba-panel-mic{color:#6366f1;}' +
        '#ba-panel-mic.recording{color:#ef4444;animation:ahRecP 1s ease-in-out infinite;}' +
        '@keyframes ahRecP{0%,100%{opacity:1}50%{opacity:.4}}';
    document.head.appendChild(css);

    /* ══════════════════════════════════════════════════════
       1. BILD-UPLOAD — Admin/Home (#ah-bottom)
    ══════════════════════════════════════════════════════ */
    var _pendingImg = null; // { base64, type, preview }

    function injectImageBtn() {
        if (!location.pathname.startsWith('/admin/home') && location.pathname !== '/admin/home') return;
        var wave = document.getElementById('ah-wave');
        if (!wave || document.getElementById('ah-img-btn')) return;

        var btn = document.createElement('button');
        btn.id    = 'ah-img-btn';
        btn.title = 'Bild zur Analyse hochladen (3 Credits)';
        btn.innerHTML = '&#128247;';

        var fileInput = document.createElement('input');
        fileInput.type = 'file';
        fileInput.accept = 'image/jpeg,image/png,image/gif,image/webp';
        fileInput.style.display = 'none';
        document.body.appendChild(fileInput);

        btn.addEventListener('click', function () { fileInput.click(); });
        fileInput.addEventListener('change', handleImageSelect);

        // Nach Wave einfügen
        wave.parentNode.insertBefore(btn, wave.nextSibling);
    }

    function handleImageSelect(e) {
        var file = e.target.files[0];
        if (!file) return;
        if (file.size > 5 * 1024 * 1024) { if (typeof Toast !== 'undefined') Toast.error('Max 5 MB'); return; }

        var reader = new FileReader();
        reader.onload = function (ev) {
            var dataUrl  = ev.target.result;
            var base64   = dataUrl.split(',')[1];
            var mimeType = file.type;

            _pendingImg = { base64: base64, type: mimeType, preview: dataUrl };

            // Vorschau anzeigen (über dem Input)
            var bottom = document.getElementById('ah-bottom');
            if (!bottom) return;
            var old = document.getElementById('ah-img-preview');
            if (old) old.remove();

            var wrap = document.createElement('div');
            wrap.id = 'ah-img-preview';
            wrap.innerHTML =
                '<img src="' + dataUrl + '" alt="Vorschau">' +
                '<button title="Entfernen">&#10005;</button>' +
                '<div class="ah-img-cost">&#128142; 3 Credits für Bild-Analyse</div>';
            bottom.parentNode.insertBefore(wrap, bottom);

            wrap.querySelector('button').onclick = function () {
                _pendingImg = null;
                wrap.remove();
            };

            // Placeholder anpassen
            var inp = document.getElementById('ah-input');
            if (inp) inp.placeholder = 'Frage zum Bild stellen oder Enter drücken...';
        };
        reader.readAsDataURL(file);
        e.target.value = '';
    }

    // Hook: ah-send abfangen wenn Bild angehängt
    function hookSendForImage() {
        var sendBtn = document.getElementById('ah-send');
        var input   = document.getElementById('ah-input');
        if (!sendBtn || sendBtn._imgHooked) return;
        sendBtn._imgHooked = true;

        var origClick = sendBtn.onclick;
        sendBtn.addEventListener('click', function (e) {
            if (_pendingImg) { e.stopImmediatePropagation(); sendImageMessage(); }
        }, true);

        if (input) {
            input.addEventListener('keydown', function (e) {
                if (e.key === 'Enter' && _pendingImg) {
                    e.stopImmediatePropagation();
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
                '<div class="ah-msg ah-msg-u"><div class="ah-bub">&#128247; ' + H.esc(text) + '</div></div>' +
                '<div class="ah-msg ah-msg-ai" id="ah-typ"><div class="ah-dot"></div>' +
                '<div class="ah-bub"><span class="ah-typing"><span></span><span></span><span></span></span></div></div>';
            msgs.scrollTop = msgs.scrollHeight;
        }

        // Vorschau entfernen
        document.getElementById('ah-img-preview')?.remove();
        var imgData = _pendingImg;
        _pendingImg = null;
        if (input) input.placeholder = 'Was soll ich tun?';

        try {
            var res = await API.post('/bubble/message-with-image', {
                message:       text,
                image_base64:  imgData.base64,
                media_type:    imgData.type,
                context: { type: 'admin_dashboard', page: '/admin/home', page_title: 'KI-Home', page_content: '' },
            });
            document.getElementById('ah-typ')?.remove();
            if (res?.message && msgs) {
                var html = typeof renderMarkdown === 'function' ? renderMarkdown(res.message) : H.esc(res.message);
                if (typeof window.parseAndRenderActions === 'function') html = window.parseAndRenderActions(html);
                var d = document.createElement('div');
                d.className = 'ah-msg ah-msg-ai';
                d.innerHTML = '<div class="ah-dot"></div><div class="ah-bub">' + html + '</div>';
                msgs.appendChild(d);
                if (res.credits?.used > 0) {
                    var c = document.createElement('div');
                    c.className = 'ba-credit-cost';
                    c.innerHTML = '-' + res.credits.used + ' &#128142;';
                    d.querySelector('.ah-bub')?.appendChild(c);
                }
                msgs.scrollTop = msgs.scrollHeight;
            }
        } catch (e) {
            document.getElementById('ah-typ')?.remove();
            if (e?.status === 402 && msgs) {
                msgs.innerHTML += '<div class="ah-msg ah-msg-ai"><div class="ah-dot"></div><div class="ah-bub" style="color:#fca5a5">&#9888; Nicht genug Credits für Bild-Analyse (3 Credits).</div></div>';
                msgs.scrollTop = msgs.scrollHeight;
            }
        }
    }

    /* ══════════════════════════════════════════════════════
       2. VOICE — Bubble Panel (.ba-panel-input)
    ══════════════════════════════════════════════════════ */
    var _panelRec = null;

    function injectPanelVoice() {
        var panelInput = document.querySelector('.ba-panel-input');
        if (!panelInput || document.getElementById('ba-panel-mic')) return;
        var sendBtn = panelInput.querySelector('.ba-send, #ba-feat-send');
        if (!sendBtn) return;

        var mic = document.createElement('button');
        mic.id = 'ba-panel-mic';
        mic.innerHTML = '&#127908;';
        mic.title = 'Spracheingabe';
        panelInput.insertBefore(mic, sendBtn);

        mic.addEventListener('click', togglePanelVoice);
    }

    function togglePanelVoice() {
        // Bevorzuge BubbleVoice falls vorhanden
        if (typeof BubbleVoice !== 'undefined' && BubbleVoice.toggle) {
            BubbleVoice.toggle();
            syncPanelMic();
            return;
        }
        // Fallback: native SpeechRecognition
        var SR = window.SpeechRecognition || window.webkitSpeechRecognition;
        if (!SR) { if (typeof Toast !== 'undefined') Toast.error('Sprache nicht verfügbar'); return; }
        var input = document.getElementById('ba-feat-input');
        if (!input) return;

        if (_panelRec) { try { _panelRec.abort(); } catch (_) {} _panelRec = null; syncPanelMic(); return; }

        _panelRec = new SR();
        _panelRec.lang = 'de-DE';
        _panelRec.continuous = false;
        _panelRec.interimResults = true;
        var final = '';
        syncPanelMic();

        _panelRec.onresult = function (e) {
            var last = e.results[e.results.length - 1];
            if (last.isFinal) final += last[0].transcript + ' ';
            input.value = (final + (last.isFinal ? '' : last[0].transcript)).trim();
        };
        _panelRec.onend = function () {
            _panelRec = null; syncPanelMic();
            var text = (final || input.value).trim();
            if (text) { input.value = text; document.getElementById('ba-feat-send')?.click(); }
        };
        _panelRec.onerror = function () { _panelRec = null; syncPanelMic(); };
        try { _panelRec.start(); } catch (_) { _panelRec = null; syncPanelMic(); }
    }

    function syncPanelMic() {
        var mic = document.getElementById('ba-panel-mic');
        if (!mic) return;
        var rec = !!_panelRec || (typeof BubbleVoice !== 'undefined' && BubbleVoice.isRecording);
        mic.classList.toggle('recording', rec);
        mic.innerHTML = rec ? '&#9899;' : '&#127908;';
    }

    /* ══════════════════════════════════════════════════════
       3. MutationObserver — alles on-demand binden
    ══════════════════════════════════════════════════════ */
    var _obs = new MutationObserver(function () {
        if (location.pathname === '/admin/home' || location.pathname.startsWith('/admin/home')) {
            injectImageBtn();
            hookSendForImage();
        }
        if (location.pathname.startsWith('/admin/') && location.pathname !== '/admin/home') {
            injectPanelVoice();
        }
    });
    _obs.observe(document.body, { childList: true, subtree: true });

    // Seitenwechsel
    var _lastPath = '';
    setInterval(function () {
        var cur = location.pathname;
        if (cur === _lastPath) return;
        _lastPath = cur;
        _pendingImg = null;
        document.getElementById('ah-img-preview')?.remove();
    }, 400);

    console.log('[VisionVoice] v1.0 — Bild-Upload + Panel-Voice');
})();
