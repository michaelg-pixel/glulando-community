/**
 * glulando.de — Builder Patches v1.1
 * Fix 1: before_after Bild-Upload statt nur URL-Felder
 * Fix 2: Contenteditable click fix - prevent re-render when editing text
 */
(function() {
    // ─── Fix 2: Contenteditable Inline-Editing ───
    // Capture-Phase: runs BEFORE element click handler
    // If element is already selected, clicking contenteditable should NOT re-render
    document.addEventListener('click', function(e) {
        var ce = e.target.closest && e.target.closest('[contenteditable="true"]');
        if (!ce) return;
        var bel = ce.closest('.b-element');
        if (!bel) return;
        if (bel.classList.contains('b-el-selected')) {
            e.stopPropagation();
        }
    }, true);

    // Also prevent mousedown propagation for contenteditable in selected elements
    document.addEventListener('mousedown', function(e) {
        var ce = e.target.closest && e.target.closest('[contenteditable="true"]');
        if (!ce) return;
        var bel = ce.closest('.b-element');
        if (bel && bel.classList.contains('b-el-selected')) {
            e.stopPropagation();
        }
    }, true);

    // ─── Fix 1: before_after Settings-Panel mit Upload-Buttons ───
    var S = window.LPBuilderSettings;
    if (!S) return;
    var _show = S.showElement;
    S.showElement = function(el, si, ci, ei) {
        if (el.type !== 'before_after') return _show(el, si, ci, ei);
        S._cur = { si:si, ci:ci, ei:ei, el:el };
        var panel = document.querySelector('#builder-settings .b-set-body');
        var h = document.querySelector('#builder-settings .b-set-header');
        if (h) h.innerHTML = '<i class="fas fa-edit"></i> Vorher/Nachher <button onclick="document.getElementById(\'builder-settings\').classList.remove(\'open\')"><i class="fas fa-times"></i></button>';
        if (!panel) return;
        var c = el.content || {};
        panel.innerHTML = imgUploadField('Vorher-Bild', c.before_src||'', 'before_src')
            + imgUploadField('Nachher-Bild', c.after_src||'', 'after_src')
            + '<div class="b-set-group"><label>Vorher-Label</label><input type="text" value="' + esc(c.before_label||'Vorher') + '" onchange="LPBuilderSettings.updateEl(\'content\',\'before_label\',this.value)"></div>'
            + '<div class="b-set-group"><label>Nachher-Label</label><input type="text" value="' + esc(c.after_label||'Nachher') + '" onchange="LPBuilderSettings.updateEl(\'content\',\'after_label\',this.value)"></div>';
    };

    function imgUploadField(label, val, key) {
        var preview = val ? '<img src="'+esc(val)+'" style="max-width:100%;max-height:120px;border-radius:8px;margin-bottom:8px;display:block">' : '';
        return '<div class="b-set-group"><label>'+label+'</label>'
            + preview
            + '<div style="display:flex;gap:6px;margin-bottom:6px">'
            + '<input type="text" value="'+esc(val)+'" placeholder="URL oder hochladen" style="flex:1" id="ba-url-'+key+'" onchange="LPBuilderSettings.updateEl(\'content\',\''+key+'\',this.value)">'
            + '</div>'
            + '<label style="display:inline-flex;align-items:center;gap:6px;padding:8px 14px;background:#f0f9ff;border:1px solid #93c5fd;border-radius:8px;cursor:pointer;font-size:13px;font-weight:600;color:#1d4ed8;transition:all .15s" onmouseover="this.style.background=\'#dbeafe\'" onmouseout="this.style.background=\'#f0f9ff\'">'
            + '<i class="fas fa-cloud-upload-alt"></i> Bild hochladen'
            + '<input type="file" accept="image/*" style="display:none" onchange="LPBuilderPatches.uploadImg(this,\''+key+'\')">'
            + '</label></div>';
    }

    function esc(s) { return String(s||'').replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;'); }

    window.LPBuilderPatches = {
        uploadImg: function(input, key) {
            var file = input.files && input.files[0];
            if (!file) return;
            if (file.size > 5*1024*1024) { Toast.error('Max 5 MB'); return; }
            if (!file.type.startsWith('image/')) { Toast.error('Nur Bilder'); return; }
            var fd = new FormData();
            fd.append('image', file);
            var btn = input.parentElement;
            btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Wird hochgeladen...';
            fetch('/api/v1/admin/lp-builder/upload', {
                method: 'POST',
                headers: { 'Authorization': 'Bearer ' + (localStorage.getItem('gl_token')||'') },
                body: fd
            })
            .then(function(r) { return r.json(); })
            .then(function(r) {
                if (r.success && r.data && r.data.url) {
                    LPBuilderSettings.updateEl('content', key, r.data.url);
                    Toast.success('Bild hochgeladen');
                    var cur = S._cur;
                    if (cur) S.showElement(cur.el, cur.si, cur.ci, cur.ei);
                } else {
                    Toast.error(r.message || 'Upload fehlgeschlagen');
                    var cur2 = S._cur;
                    if (cur2) S.showElement(cur2.el, cur2.si, cur2.ci, cur2.ei);
                }
            })
            .catch(function(e) {
                console.error('Upload error:', e);
                Toast.error('Upload fehlgeschlagen');
                var cur3 = S._cur;
                if (cur3) S.showElement(cur3.el, cur3.si, cur3.ci, cur3.ei);
            });
        }
    };
})();
