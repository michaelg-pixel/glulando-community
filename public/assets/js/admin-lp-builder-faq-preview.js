/**
 * glulando.de — FAQ Preview Patch v2.0
 * 5 variants: stacked_cards, divider, accent_bar, bubble, numbered
 * + box_bg, accent_color, first_open support
 */
(function() {
    if (typeof LPBuilder === 'undefined') return;

    function esc(s) { var d = document.createElement('div'); d.textContent = s; return d.innerHTML; }

    window.__lpFaqV2Render = function(c, p) {
        var v = c.variant || 'stacked_cards';
        var items = c.items || [];
        if (!items.length) return '';
        var bg = c.box_bg || '';
        var accent = c.accent_color || p || '#8b5cf6';
        var fo = c.first_open || false;

        if (v === 'divider') {
            var boxBg = bg || '#fff';
            var h = '<div style="border:1px solid #e2e8f0;border-radius:12px;overflow:hidden;background:' + boxBg + '">';
            items.forEach(function(f, i) {
                var bd = i > 0 ? 'border-top:1px solid #e2e8f0;' : '';
                var op = (fo && i === 0) ? ' open' : '';
                h += '<details style="' + bd + '"' + op + '><summary style="font-weight:600;font-size:15px;cursor:pointer;color:#1f2937;padding:16px 20px;display:flex;justify-content:space-between;align-items:center;list-style:none"><span>' + esc(f.question || f.q || '') + '</span><span style="color:#94a3b8;font-size:12px;flex-shrink:0;margin-left:12px">&#9660;</span></summary><div style="padding:0 20px 16px;color:#64748b;font-size:14px;line-height:1.6">' + esc(f.answer || f.a || '') + '</div></details>';
            });
            return h + '</div>';
        }

        if (v === 'accent_bar') {
            var h = '<div style="display:flex;flex-direction:column;gap:10px">';
            items.forEach(function(f, i) {
                var boxBg = bg || '#fff';
                var op = (fo && i === 0) ? ' open' : '';
                h += '<details style="background:' + boxBg + ';border-radius:10px;border-left:4px solid ' + accent + ';padding:16px 20px;box-shadow:0 1px 2px rgba(0,0,0,.05)"' + op + '><summary style="font-weight:600;font-size:15px;cursor:pointer;color:#1f2937;list-style:none;display:flex;justify-content:space-between;align-items:center"><span>' + esc(f.question || f.q || '') + '</span><span style="color:' + accent + ';font-size:18px;flex-shrink:0;margin-left:12px">&#8250;</span></summary><p style="margin-top:12px;color:#64748b;font-size:14px;line-height:1.6">' + esc(f.answer || f.a || '') + '</p></details>';
            });
            return h + '</div>';
        }

        if (v === 'bubble') {
            var h = '<div style="display:flex;flex-direction:column;gap:14px">';
            items.forEach(function(f, i) {
                var boxBg = bg || '#f0f4ff';
                var op = (fo && i === 0) ? ' open' : '';
                h += '<details style="background:' + boxBg + ';border-radius:20px 20px 20px 4px;padding:18px 22px;border:1px solid rgba(0,0,0,.06)"' + op + '><summary style="font-weight:600;font-size:15px;cursor:pointer;color:#1f2937;list-style:none;display:flex;justify-content:space-between;align-items:center"><span style="display:flex;align-items:center;gap:8px"><span style="color:' + accent + '">&#10067;</span>' + esc(f.question || f.q || '') + '</span><span style="color:' + accent + ';font-size:14px;flex-shrink:0;margin-left:12px;transition:transform .2s">&#9662;</span></summary><p style="margin-top:12px;padding-top:12px;border-top:1px solid rgba(0,0,0,.06);color:#64748b;font-size:14px;line-height:1.7">' + esc(f.answer || f.a || '') + '</p></details>';
            });
            return h + '</div>';
        }

        if (v === 'numbered') {
            var h = '<div style="display:flex;flex-direction:column;gap:12px">';
            items.forEach(function(f, i) {
                var boxBg = bg || '#fff';
                var op = (fo && i === 0) ? ' open' : '';
                h += '<details style="background:' + boxBg + ';border-radius:12px;padding:16px 20px;box-shadow:0 1px 3px rgba(0,0,0,.08);border:1px solid #e2e8f0"' + op + '><summary style="font-weight:600;font-size:15px;cursor:pointer;color:#1f2937;list-style:none;display:flex;align-items:center;gap:12px"><span style="flex-shrink:0;width:32px;height:32px;border-radius:50%;background:' + accent + ';color:#fff;display:flex;align-items:center;justify-content:center;font-size:14px;font-weight:700">' + (i+1) + '</span><span style="flex:1">' + esc(f.question || f.q || '') + '</span><span style="color:#94a3b8;font-size:14px;flex-shrink:0;margin-left:8px">+</span></summary><p style="margin-top:12px;padding-left:44px;color:#64748b;font-size:14px;line-height:1.6">' + esc(f.answer || f.a || '') + '</p></details>';
            });
            return h + '</div>';
        }

        /* stacked_cards (default) */
        var h = '<div style="display:flex;flex-direction:column;gap:12px">';
        items.forEach(function(f, i) {
            var boxBg = bg || '#fff';
            var op = (fo && i === 0) ? ' open' : '';
            h += '<details style="background:' + boxBg + ';border-radius:12px;padding:18px 20px;box-shadow:0 1px 3px rgba(0,0,0,.08),0 1px 2px rgba(0,0,0,.06)"' + op + '><summary style="font-weight:600;font-size:15px;cursor:pointer;color:#1f2937;list-style:none;display:flex;justify-content:space-between;align-items:center"><span>' + esc(f.question || f.q || '') + '</span><span style="color:' + accent + ';font-size:18px;flex-shrink:0;margin-left:12px">+</span></summary><p style="margin-top:12px;padding-top:12px;border-top:1px solid #f1f5f9;color:#64748b;font-size:14px;line-height:1.6">' + esc(f.answer || f.a || '') + '</p></details>';
        });
        return h + '</div>';
    };
})();
