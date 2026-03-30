/**
 * glulando.de — Preview Ext Patch v2.2
 * v2.2 — robust indexOf matching (statt strict ===), star_rating + email_optin fallback
 * Replaces placeholder [type] divs in preview iframe with real renderers.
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
        if (!doc || !doc.body) return;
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

        /* Match .ew wrappers 1:1 with element data — robust indexOf check */
        var wrappers = doc.querySelectorAll('.ew');
        allEls.forEach(function(el, i) {
            if (i >= wrappers.length) return;
            var type = el.type;
            if (!ext[type]) return;
            var w = wrappers[i];
            var txt = w.textContent.trim();
            /* v2.2: indexOf statt strict === um Whitespace-Probleme zu vermeiden */
            if (txt.indexOf('[' + type + ']') !== -1) {
                try {
                    w.innerHTML = ext[type](el.content || {}, primary);
                } catch(e) {
                    console.warn('[PreviewExtPatch] Render error for', type, e);
                }
            }
        });

        /* Inject scripts for interactive elements */
        _injectIfNeeded(doc, '[data-et-h]', function() {
            document.querySelectorAll('[data-et-h]').forEach(function(w) {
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
    }, 450); /* v2.2: 450ms statt 300ms — mehr Zeit für iframe-Rendering */
};

function _injectIfNeeded(doc, sel, fn) {
    if (doc.querySelector(sel)) {
        var s = doc.createElement('script');
        s.textContent = '(' + fn.toString() + ')()';
        doc.body.appendChild(s);
    }
}
})();

/* ── Extend __lpPreviewExt mit fehlenden Elementen ── */
(function() {
    function E(s) { var d = document.createElement('div'); d.textContent = String(s||''); return d.innerHTML; }

    /* star_rating — Fallback falls preview-renderers.js nicht greift */
    if (!window.__lpPreviewExt) window.__lpPreviewExt = {};

    window.__lpPreviewExt.star_rating = function(c) {
        var rating = parseFloat(c.rating) || 4.5;
        var count  = parseInt(c.count) || 0;
        var label  = c.label || '';
        var full   = Math.floor(rating);
        var half   = (rating % 1 >= 0.5) ? 1 : 0;
        var stars  = '\u2605'.repeat(full) + (half ? '\u00bd' : '') + '\u2606'.repeat(5 - full - half);
        var sub    = '';
        if (count || label) {
            sub = '<div style="font-size:15px;color:#475569;margin-top:4px;font-weight:600">'
                + rating.toFixed(1) + '/5'
                + (count ? ' \u2014 ' + count.toLocaleString('de-DE') + (label ? ' ' + E(label) : '') : '')
                + '</div>';
        }
        return '<div style="text-align:center;padding:16px">'
            + '<div style="font-size:28px;color:#f59e0b;letter-spacing:4px">' + stars + '</div>'
            + sub + '</div>';
    };

    /* email_optin — direkte Registrierung als Fallback */
    window.__lpPreviewExt.email_optin = window.__lpPreviewExt.email_optin || function(c) {
        return '<div style="background:#f8fafc;border-radius:16px;padding:24px;text-align:center">'
            + '<div style="font-size:20px;font-weight:700;margin-bottom:4px">' + E(c.headline || '') + '</div>'
            + '<div style="font-size:14px;color:#64748b;margin-bottom:16px">' + E(c.subline || '') + '</div>'
            + '<div style="display:flex;gap:8px;max-width:400px;margin:0 auto">'
            + '<input type="email" placeholder="' + E(c.placeholder || 'E-Mail') + '" style="flex:1;padding:10px 14px;border:1px solid #e2e8f0;border-radius:8px;font-size:14px">'
            + '<span style="background:' + (c.btn_color || '#8b5cf6') + ';color:#fff;padding:10px 20px;border-radius:8px;font-weight:600;font-size:14px;white-space:nowrap">'
            + E(c.btn_text || 'Absenden') + '</span></div></div>';
    };
})();
