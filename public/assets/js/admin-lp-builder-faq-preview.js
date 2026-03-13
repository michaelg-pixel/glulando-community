/**
 * glulando.de — FAQ Preview Patch v1.0
 * Adds variant support (stacked_cards, divider, accent_bar) to FAQ preview
 */
(function() {
    if (typeof LPBuilder === 'undefined') return;

    function esc(s) { var d = document.createElement('div'); d.textContent = s; return d.innerHTML; }

    window.__lpFaqV2Render = function(c, p) {
        var v = c.variant || 'stacked_cards';
        var items = c.items || [];
        if (!items.length) return '';

        if (v === 'divider') {
            var h = '<div style="border:1px solid #e2e8f0;border-radius:12px;overflow:hidden;background:#fff">';
            items.forEach(function(f, i) {
                var bd = i > 0 ? 'border-top:1px solid #e2e8f0;' : '';
                h += '<details style="' + bd + '"><summary style="font-weight:600;font-size:15px;cursor:pointer;color:#1f2937;padding:16px 20px;display:flex;justify-content:space-between;align-items:center"><span>' + esc(f.question || f.q || '') + '</span><span style="color:#94a3b8;font-size:12px;flex-shrink:0;margin-left:12px">&#9660;</span></summary><div style="padding:0 20px 16px;color:#64748b;font-size:14px;line-height:1.6">' + esc(f.answer || f.a || '') + '</div></details>';
            });
            return h + '</div>';
        }

        if (v === 'accent_bar') {
            var h = '<div style="display:flex;flex-direction:column;gap:10px">';
            items.forEach(function(f) {
                h += '<details style="background:#fff;border-radius:10px;border-left:4px solid ' + p + ';padding:16px 20px;box-shadow:0 1px 2px rgba(0,0,0,.05)"><summary style="font-weight:600;font-size:15px;cursor:pointer;color:#1f2937;display:flex;justify-content:space-between;align-items:center"><span>' + esc(f.question || f.q || '') + '</span><span style="color:' + p + ';font-size:18px;flex-shrink:0;margin-left:12px">&#8250;</span></summary><p style="margin-top:12px;color:#64748b;font-size:14px;line-height:1.6">' + esc(f.answer || f.a || '') + '</p></details>';
            });
            return h + '</div>';
        }

        /* stacked_cards (default) */
        var h = '<div style="display:flex;flex-direction:column;gap:12px">';
        items.forEach(function(f) {
            h += '<details style="background:#fff;border-radius:12px;padding:18px 20px;box-shadow:0 1px 3px rgba(0,0,0,.08),0 1px 2px rgba(0,0,0,.06)"><summary style="font-weight:600;font-size:15px;cursor:pointer;color:#1f2937;display:flex;justify-content:space-between;align-items:center"><span>' + esc(f.question || f.q || '') + '</span><span style="color:#94a3b8;font-size:18px;flex-shrink:0;margin-left:12px">+</span></summary><p style="margin-top:12px;padding-top:12px;border-top:1px solid #f1f5f9;color:#64748b;font-size:14px;line-height:1.6">' + esc(f.answer || f.a || '') + '</p></details>';
        });
        return h + '</div>';
    };
})();
