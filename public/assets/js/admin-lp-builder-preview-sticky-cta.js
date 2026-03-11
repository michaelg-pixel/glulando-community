/**
 * glulando.de — Preview Sticky CTA Patch v1.0
 * Patches openPreview to render sticky_cta as fixed bar
 */
(function() {
    if (typeof LPBuilder === 'undefined') return;
    var _orig = LPBuilder.openPreview;
    if (!_orig) return;

    LPBuilder.openPreview = function() {
        _orig.call(this);
        /* After original preview renders, inject sticky CTAs into iframe */
        var frame = document.getElementById('builder-preview-frame');
        if (!frame) return;
        setTimeout(function() {
            var doc = frame.contentDocument || frame.contentWindow.document;
            if (!doc || !doc.body) return;
            var d = LPBuilder.getData();
            if (!d || !d.sections) return;
            /* Remove any [sticky_cta] placeholder divs and collect CTA data */
            var ctas = [];
            d.sections.forEach(function(sec) {
                (sec.columns || []).forEach(function(col) {
                    (col.elements || []).forEach(function(el) {
                        if (el.type === 'sticky_cta') ctas.push(el.content || {});
                    });
                });
            });
            if (!ctas.length) return;
            /* Remove placeholder [sticky_cta] blocks */
            var placeholders = doc.querySelectorAll('.ew');
            placeholders.forEach(function(ew) {
                if (ew.textContent.trim() === '[sticky_cta]') ew.remove();
            });
            /* Inject real sticky CTAs + styles */
            var style = doc.createElement('style');
            style.textContent = '@media(max-width:640px){.gl-scta{flex-direction:column!important;gap:8px!important;text-align:center}}';
            doc.head.appendChild(style);
            ctas.forEach(function(c) {
                var bgc = c.bg || '#1e293b';
                var pos = (c.position || 'bottom') === 'top' ? 'top' : 'bottom';
                var btnColor = c.btn_color || '#8b5cf6';
                var uid = 'scta_' + Math.random().toString(36).substr(2, 6);
                var shadow = pos === 'top' ? '0 2px 12px rgba(0,0,0,.15)' : '0 -2px 12px rgba(0,0,0,.15)';
                var bar = doc.createElement('div');
                bar.id = uid;
                bar.className = 'gl-scta';
                bar.style.cssText = 'position:fixed;' + pos + ':0;left:0;right:0;z-index:50;background:' + bgc + ';padding:12px 24px;display:flex;align-items:center;justify-content:center;gap:16px;box-shadow:' + shadow;
                if (c.subtext) {
                    var sp = doc.createElement('span');
                    sp.style.cssText = 'color:#e2e8f0;font-size:13px;opacity:.8';
                    sp.textContent = c.subtext;
                    bar.appendChild(sp);
                }
                var a = doc.createElement('a');
                a.href = c.url || '#';
                a.style.cssText = 'background:' + btnColor + ';color:#fff;padding:10px 24px;border-radius:8px;font-weight:700;font-size:14px;text-decoration:none;white-space:nowrap';
                a.textContent = c.text || 'Button';
                bar.appendChild(a);
                if (c.dismissible) {
                    var btn = doc.createElement('button');
                    btn.innerHTML = '&times;';
                    btn.style.cssText = 'background:none;border:none;color:#fff;opacity:.5;font-size:22px;cursor:pointer;padding:0 4px;line-height:1;flex-shrink:0';
                    btn.onclick = function() {
                        bar.remove();
                        doc.body.style['padding' + (pos === 'top' ? 'Top' : 'Bottom')] = '0';
                    };
                    bar.appendChild(btn);
                }
                doc.body.appendChild(bar);
                doc.body.style['padding' + (pos === 'top' ? 'Top' : 'Bottom')] = '56px';
            });
        }, 100);
    };
})();