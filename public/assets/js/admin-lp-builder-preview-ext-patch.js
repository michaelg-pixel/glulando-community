/**
 * glulando.de — Preview Ext Patch v2.1
 * Fixes: uses textContent instead of innerHTML for [type] matching
 * Replaces placeholder [type] divs in preview iframe with real renderers
 * Must load AFTER preview-v2.js and preview-extended.js
 */
(function() {
if (typeof LPBuilder === 'undefined') return;
var _orig = LPBuilder.openPreview;
if (!_orig) return;

LPBuilder.openPreview = function() {
    _orig.call(LPBuilder);

    setTimeout(function() {
        var frame = document.getElementById('builder-preview-frame');
        if (!frame) return;
        var doc = frame.contentDocument || frame.contentWindow.document;
        if (!doc) return;
        var ext = window.__lpPreviewExt;
        if (!ext) return;

        var data = LPBuilder.getData();
        var gs = data.globalStyles || {};
        var primary = gs.primaryColor || '#8b5cf6';

        /* Collect all elements in flat DOM order */
        var allEls = [];
        (data.sections || []).forEach(function(sec) {
            (sec.columns || []).forEach(function(col) {
                (col.elements || []).forEach(function(el) {
                    allEls.push(el);
                });
            });
        });

        /* Match .ew wrappers 1:1 with element data — use textContent! */
        var wrappers = doc.querySelectorAll('.ew');
        allEls.forEach(function(el, i) {
            if (i >= wrappers.length) return;
            var type = el.type;
            if (!ext[type]) return;
            var w = wrappers[i];
            var txt = w.textContent.trim();
            if (txt === '[' + type + ']') {
                w.innerHTML = ext[type](el.content || {}, primary);
            }
        });

        /* Inject scripts for interactive elements */
        _injectIfNeeded(doc, '[data-et-h]', function() {
            doc.querySelectorAll('[data-et-h]').forEach(function(w) {
                var h = parseInt(w.dataset.etH) || 0;
                var m = parseInt(w.dataset.etM) || 0;
                var d = h * 3600 + m * 60;
                var k = 'gl_et_' + w.id;
                var s = sessionStorage.getItem(k);
                if (!s) { s = Date.now() + d * 1000; sessionStorage.setItem(k, s); }
                s = parseInt(s);
                var el = w.querySelector('.et-display');
                function u() {
                    var r = Math.max(0, Math.floor((s - Date.now()) / 1000));
                    var hh = Math.floor(r / 3600), mm = Math.floor((r % 3600) / 60), ss = r % 60;
                    if (el) el.textContent = String(hh).padStart(2, '0') + ':' + String(mm).padStart(2, '0') + ':' + String(ss).padStart(2, '0');
                    if (r <= 0) {
                        clearInterval(iv);
                        var a = w.dataset.etAction || 'hide';
                        if (a === 'hide') w.style.display = 'none';
                        else if (el) el.textContent = w.dataset.etText || 'Abgelaufen';
                    }
                }
                var iv = setInterval(u, 1000); u();
            });
        });
    }, 300);
};

function _injectIfNeeded(doc, sel, fn) {
    if (doc.querySelector(sel)) {
        var s = doc.createElement('script');
        s.textContent = '(' + fn.toString() + ')()';
        doc.body.appendChild(s);
    }
}
})();
