/**
 * glulando.de — Popup Button Enhancement v1.1
 * fix: YouTube nocookie embed + URL-Normalisierung
 */
(function() {
    var E = window.LPBuilderElements;
    var S = window.LPBuilderSettings;
    if (!E || !S) return;

    function esc(s) { var d = document.createElement('div'); d.textContent = s; return d.innerHTML; }

    /** Normalize YouTube/Vimeo URLs to embeddable format */
    function normalizeVideoUrl(url) {
        if (!url) return '';
        var m;
        // youtube.com/watch?v=ID or youtu.be/ID
        m = url.match(/(?:youtube\.com\/watch\?v=|youtu\.be\/|youtube\.com\/embed\/|youtube-nocookie\.com\/embed\/)([a-zA-Z0-9_-]{11})/);
        if (m) return 'https://www.youtube-nocookie.com/embed/' + m[1] + '?rel=0&autoplay=1';
        // vimeo.com/ID or player.vimeo.com/video/ID
        m = url.match(/(?:vimeo\.com\/|player\.vimeo\.com\/video\/)(\d+)/);
        if (m) return 'https://player.vimeo.com/video/' + m[1] + '?autoplay=1';
        // already an embed or other URL — return as-is
        return url;
    }

    /* ── Override Renderer ── */
    var _render = E.render;
    E.render = function(el) {
        if (el.type === 'popup_button') return renderPopupBtn(el.content || {}, el.styles || {});
        return _render(el);
    };

    function renderPopupBtn(c, s) {
        var bg = s.bgColor || 'var(--primary,#8b5cf6)';
        var color = s.color || '#fff';
        var pad = s.padding || '14px 32px';
        var radius = s.borderRadius || '12px';
        var size = s.fontSize || '18px';
        var align = s.textAlign || 'center';
        var w = s.btnWidth === '100%' ? 'display:block;width:100%' : 'display:inline-block';
        var outline = (bg === 'transparent') ? ';border:2px solid ' + (color || '#8b5cf6') : '';
        var uid = 'ppb_' + Math.random().toString(36).substr(2, 5);
        var icon = '';
        var pt = c.popup_type || 'video';
        if (pt === 'video') icon = '<i class="fas fa-play" style="margin-right:6px;font-size:13px"></i>';
        else if (pt === 'form') icon = '<i class="fas fa-envelope" style="margin-right:6px;font-size:13px"></i>';
        else if (pt === 'text') icon = '<i class="fas fa-info-circle" style="margin-right:6px;font-size:13px"></i>';
        else if (pt === 'checkout') icon = '<i class="fas fa-shopping-cart" style="margin-right:6px;font-size:13px"></i>';

        return '<div style="text-align:' + align + '">'
            + '<span id="' + uid + '" style="' + w + ';background:' + bg + ';color:' + color + ';padding:' + pad + ';border-radius:' + radius + ';font-size:' + size + ';font-weight:700;cursor:pointer;text-align:center;transition:all .2s' + outline + '" onclick="LPBuilderPopupBtn.open(\'' + uid + '\')" data-popup-type="' + esc(pt) + '" data-popup-content="' + esc(c.popup_content || '') + '" data-popup-headline="' + esc(c.popup_headline || '') + '" data-popup-text="' + esc(c.popup_text || '') + '">'
            + icon + esc(c.text || 'Button') + '</span>'
            + '<div style="font-size:11px;color:#94a3b8;margin-top:4px"><i class="fas fa-expand"></i> Klick = Popup (' + esc(pt) + ')</div>'
            + '</div>';
    }

    /* ── Popup Modal ── */
    function openPopup(uid) {
        var btn = document.getElementById(uid);
        if (!btn) return;
        var type = btn.dataset.popupType || 'video';
        var content = btn.dataset.popupContent || '';
        var headline = btn.dataset.popupHeadline || '';
        var text = btn.dataset.popupText || '';

        closePopup();

        var overlay = document.createElement('div');
        overlay.id = 'gl-popup-overlay';
        overlay.style.cssText = 'position:fixed;inset:0;z-index:9999;background:rgba(0,0,0,.65);display:flex;align-items:center;justify-content:center;padding:20px;backdrop-filter:blur(4px);animation:glPopFadeIn .25s ease';
        overlay.onclick = function(e) { if (e.target === overlay) closePopup(); };

        var modal = document.createElement('div');
        modal.style.cssText = 'background:#fff;border-radius:16px;width:100%;max-width:640px;max-height:85vh;overflow-y:auto;position:relative;box-shadow:0 25px 60px rgba(0,0,0,.3);animation:glPopSlideUp .3s ease';

        var closeBtn = '<button onclick="LPBuilderPopupBtn.close()" style="position:absolute;top:12px;right:12px;z-index:10;width:36px;height:36px;border-radius:50%;border:none;background:rgba(0,0,0,.08);color:#64748b;font-size:18px;cursor:pointer;display:flex;align-items:center;justify-content:center;transition:all .15s" onmouseover="this.style.background=\'rgba(0,0,0,.15)\'" onmouseout="this.style.background=\'rgba(0,0,0,.08)\'"><i class="fas fa-times"></i></button>';

        var inner = '';
        if (type === 'video') {
            var src = normalizeVideoUrl(content);
            if (src) {
                inner = closeBtn + '<div style="padding:0"><div style="position:relative;padding-bottom:56.25%;border-radius:16px;overflow:hidden;background:#000"><iframe src="' + esc(src) + '" style="position:absolute;inset:0;width:100%;height:100%" frameborder="0" allow="accelerometer;autoplay;clipboard-write;encrypted-media;gyroscope;picture-in-picture" allowfullscreen></iframe></div></div>';
            } else {
                inner = closeBtn + '<div style="padding:48px;text-align:center"><i class="fas fa-play-circle" style="font-size:48px;color:#cbd5e1;margin-bottom:12px"></i><p style="color:#94a3b8;font-size:14px">Keine Video-URL eingetragen</p></div>';
            }
        } else if (type === 'text') {
            inner = closeBtn + '<div style="padding:32px 28px">'
                + (headline ? '<h2 style="font-size:24px;font-weight:800;margin:0 0 12px;color:#1f2937;padding-right:32px">' + esc(headline) + '</h2>' : '')
                + '<div style="font-size:15px;color:#475569;line-height:1.7">' + (text || '<span style="color:#94a3b8">Kein Text eingetragen</span>') + '</div></div>';
        } else if (type === 'form') {
            if (content) {
                try { inner = closeBtn + '<div style="padding:24px">' + atob(content) + '</div>'; } catch(e) { inner = closeBtn + '<div style="padding:24px">' + content + '</div>'; }
            } else {
                inner = closeBtn + '<div style="padding:48px;text-align:center"><i class="fas fa-envelope" style="font-size:48px;color:#cbd5e1;margin-bottom:12px"></i><p style="color:#94a3b8;font-size:14px">Kein Formular eingetragen</p></div>';
            }
        } else if (type === 'checkout') {
            inner = closeBtn + '<div style="padding:48px;text-align:center"><i class="fas fa-shopping-cart" style="font-size:48px;color:#8b5cf6;margin-bottom:12px"></i><p style="color:#475569;font-size:14px;font-weight:600">Checkout Weiterleitung</p><p style="color:#94a3b8;font-size:13px;margin-top:4px">' + (content ? esc(content) : 'Keine URL') + '</p></div>';
        }

        modal.innerHTML = inner;
        overlay.appendChild(modal);
        document.body.appendChild(overlay);

        if (!document.getElementById('gl-popup-css')) {
            var style = document.createElement('style');
            style.id = 'gl-popup-css';
            style.textContent = '@keyframes glPopFadeIn{from{opacity:0}to{opacity:1}}@keyframes glPopSlideUp{from{opacity:0;transform:translateY(20px) scale(.97)}to{opacity:1;transform:translateY(0) scale(1)}}';
            document.head.appendChild(style);
        }
    }

    function closePopup() {
        var o = document.getElementById('gl-popup-overlay');
        if (o) o.remove();
    }

    /* ── Override Settings Panel ── */
    var _showEl = S.showElement;
    S.showElement = function(el, si, ci, ei) {
        if (el.type !== 'popup_button') return _showEl(el, si, ci, ei);
        _showEl(el, si, ci, ei);
        S._cur = { si: si, ci: ci, ei: ei, el: el };
        var panel = document.querySelector('#builder-settings .b-set-body');
        if (!panel) return;
        panel.innerHTML = popupBtnSettings(el.content || {}, el.styles || {});
    };

    function popupBtnSettings(c, s) {
        var h = '';
        h += grp('Button-Text', '<input type="text" value="' + esc(c.text || '') + '" onchange="LPBuilderSettings.updateEl(\'content\',\'text\',this.value)">');
        h += grp('Popup-Typ', '<select onchange="LPBuilderSettings.updateAndRefresh(\'content\',\'popup_type\',this.value)">'
            + opt('video', 'Video', c.popup_type) + opt('text', 'Text / Info', c.popup_type)
            + opt('form', 'Formular (HTML)', c.popup_type) + opt('checkout', 'Checkout / Link', c.popup_type)
            + '</select>');
        var pt = c.popup_type || 'video';
        if (pt === 'video') {
            h += grp('Video URL', '<input type="text" value="' + esc(c.popup_content || '') + '" placeholder="https://www.youtube.com/watch?v=... oder Embed-URL" onchange="LPBuilderSettings.updateEl(\'content\',\'popup_content\',this.value)">'
                + '<p class="b-set-hint">YouTube, Vimeo, Loom — wird automatisch konvertiert</p>');
        } else if (pt === 'text') {
            h += grp('Popup Headline', '<input type="text" value="' + esc(c.popup_headline || '') + '" onchange="LPBuilderSettings.updateEl(\'content\',\'popup_headline\',this.value)">');
            h += grp('Popup Text', '<textarea rows="4" onchange="LPBuilderSettings.updateEl(\'content\',\'popup_text\',this.value)">' + esc(c.popup_text || '') + '</textarea>');
        } else if (pt === 'form') {
            var raw = ''; try { raw = c.popup_content ? atob(c.popup_content) : ''; } catch(e) { raw = c.popup_content || ''; }
            h += grp('<i class="fas fa-code" style="margin-right:4px;color:#8b5cf6"></i> Formular HTML',
                '<textarea rows="5" style="font-family:monospace;font-size:11px" placeholder="HTML/Formular einfuegen" onchange="LPBuilderSettings.updateEl(\'content\',\'popup_content\',btoa(unescape(encodeURIComponent(this.value))))">' + esc(raw) + '</textarea>'
                + '<p class="b-set-hint">Base64-codiert (Cloudflare-sicher)</p>');
        } else if (pt === 'checkout') {
            h += grp('Checkout URL', '<input type="text" value="' + esc(c.popup_content || '') + '" placeholder="https://..." onchange="LPBuilderSettings.updateEl(\'content\',\'popup_content\',this.value)">');
        }
        h += '<hr style="border:none;border-top:1px solid #e2e8f0;margin:16px 0">';
        h += '<div style="font-weight:700;font-size:12px;color:#8b5cf6;margin-bottom:8px;text-transform:uppercase;letter-spacing:1px">Button Design</div>';
        h += colorGrp('Button-Farbe', s.bgColor || '#8b5cf6', 'bgColor');
        h += colorGrp('Textfarbe', s.color || '#ffffff', 'color');
        h += slider('Schriftgroesse', parseInt(s.fontSize) || 18, 12, 32, 'px', 'fontSize');
        h += slider('Rundung', parseInt(s.borderRadius) || 12, 0, 50, 'px', 'borderRadius');
        h += grp('Breite', '<select onchange="LPBuilderSettings.updateAndRefresh(\'styles\',\'btnWidth\',this.value)">'
            + opt('auto', 'Auto', s.btnWidth) + opt('100%', 'Volle Breite', s.btnWidth) + '</select>');
        var aligns = [['left','fa-align-left'],['center','fa-align-center'],['right','fa-align-right']];
        var cur = s.textAlign || 'center';
        h += grp('Ausrichtung', '<div class="b-set-align">' + aligns.map(function(a) {
            return '<button class="' + (a[0] === cur ? 'active' : '') + '" onclick="LPBuilderSettings.updateAndRefresh(\'styles\',\'textAlign\',\'' + a[0] + '\')"><i class="fas ' + a[1] + '"></i></button>';
        }).join('') + '</div>');
        return h;
    }

    function grp(label, inner) { return '<div class="b-set-group"><label>' + label + '</label>' + inner + '</div>'; }
    function opt(val, text, cur) { return '<option value="' + val + '"' + (val === cur ? ' selected' : '') + '>' + text + '</option>'; }
    function colorGrp(label, val, key) {
        var cv = (val || '#8b5cf6'); if (cv.length === 9 && cv[0] === '#') cv = cv.substring(0, 7);
        return grp(label, '<div style="display:flex;gap:6px;align-items:center"><input type="color" value="' + cv + '" style="width:44px;height:36px;flex-shrink:0" onchange="LPBuilderSettings.updateEl(\'styles\',\'' + key + '\',this.value)"><input type="text" value="' + esc(val) + '" style="flex:1" onchange="LPBuilderSettings.updateEl(\'styles\',\'' + key + '\',this.value)"></div>');
    }
    function slider(label, val, min, max, unit, key) {
        var uid = 'ppsl-' + key;
        return grp(label + ': <strong id="' + uid + '">' + val + unit + '</strong>',
            '<input type="range" min="' + min + '" max="' + max + '" value="' + val + '" class="b-slider" oninput="document.getElementById(\'' + uid + '\').textContent=this.value+\'' + unit + '\';LPBuilderSettings.updateEl(\'styles\',\'' + key + '\',this.value+\'' + unit + '\')">');
    }

    window.LPBuilderPopupBtn = {
        open: openPopup,
        close: closePopup
    };
})();
