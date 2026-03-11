/**
 * glulando.de — Testimonial Preview Patch v1.0
 * Patches LPBuilder.openPreview to render Testimonial V2 in preview
 */
(function() {
    if (typeof LPBuilder === 'undefined') return;
    var _open = LPBuilder.openPreview;
    if (!_open) return;

    // Wait for preview to be patched, then re-patch rEl inside
    // Simpler approach: inject CSS + override via postMessage after write
    // Best approach: monkey-patch the preview's rEl output

    // We intercept openPreview and fix the HTML after doc.write
    LPBuilder.openPreview = function() {
        _open.call(this);
        // After original runs, patch the iframe content
        setTimeout(function() {
            var frame = document.getElementById('builder-preview-frame');
            if (!frame) return;
            var doc = frame.contentDocument || (frame.contentWindow && frame.contentWindow.document);
            if (!doc) return;
            // Find old testimonial blocks and replace
            var d = LPBuilder.getData();
            if (!d || !d.sections) return;
            var ewDivs = doc.querySelectorAll('.ew');
            var idx = 0;
            d.sections.forEach(function(sec) {
                (sec.columns || []).forEach(function(col) {
                    (col.elements || []).forEach(function(el) {
                        if (el.type === 'testimonial' && ewDivs[idx]) {
                            ewDivs[idx].innerHTML = renderTestimonialPreview(el.content || {});
                        }
                        idx++;
                    });
                });
            });
        }, 200);
    };

    function esc(s) { var d = document.createElement('div'); d.textContent = s; return d.innerHTML; }

    function renderTestimonialPreview(c) {
        // Migrate old format
        if (!c.items) {
            c.items = [{ quote: c.quote || '', author: c.author || '', role: c.role || '', rating: c.rating || 5, image: '', verified: false, date: '', video_url: '' }];
            c.layout = c.layout || 'card';
            c.summary = c.summary || { show: false };
        }
        var items = c.items || [];
        if (!items.length) return '';
        var layout = c.layout || 'card';
        var sum = summaryHtml(c.summary);

        if (layout === 'card') return sum + cardHtml(items[0]);
        if (layout === 'grid') return sum + '<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(260px,1fr));gap:12px">' + items.map(cardHtml).join('') + '</div>';
        if (layout === 'carousel') return sum + cardHtml(items[0]) + dots(items);
        if (layout === 'spotlight') return sum + spotHtml(items[0]);
        return sum + cardHtml(items[0]);
    }

    function avatar(item, size) {
        size = size || 44;
        if (item.image) return '<img src="' + esc(item.image) + '" style="width:' + size + 'px;height:' + size + 'px;border-radius:50%;object-fit:cover">';
        var init = (item.author || 'A').split(' ').map(function(w) { return w[0]; }).join('').substr(0, 2).toUpperCase();
        var colors = ['#8b5cf6','#ec4899','#06b6d4','#10b981','#f59e0b','#ef4444'];
        var bg = colors[Math.abs((item.author || '').length) % colors.length];
        return '<div style="width:' + size + 'px;height:' + size + 'px;border-radius:50%;background:' + bg + ';color:#fff;display:inline-flex;align-items:center;justify-content:center;font-weight:700;font-size:' + Math.round(size * 0.38) + 'px">' + esc(init) + '</div>';
    }

    function stars(r) { r = Math.min(r || 5, 5); return '<span style="color:#f59e0b;font-size:14px;letter-spacing:1px">' + '\u2605'.repeat(r) + '\u2606'.repeat(5 - r) + '</span>'; }

    function badge(it) {
        return it.verified ? ' <svg width="14" height="14" viewBox="0 0 24 24" fill="#3b82f6" style="vertical-align:-2px"><path d="M9 16.17L4.83 12l-1.42 1.41L9 19 21 7l-1.41-1.41z"/></svg>' : '';
    }

    function summaryHtml(s) {
        if (!s || !s.show) return '';
        return '<div style="text-align:center;margin-bottom:16px;padding:12px;background:#fefce8;border-radius:12px">'
            + '<span style="color:#f59e0b;font-size:20px">' + '\u2605'.repeat(Math.round(s.avg_rating || 5)) + '</span>'
            + '<div style="font-size:14px;margin-top:2px"><strong>' + esc(s.avg_rating || '5') + '</strong>/5 aus <strong>' + esc(s.count || '0') + '</strong> ' + esc(s.label || 'Bewertungen') + '</div></div>';
    }

    function cardHtml(it) {
        return '<div style="background:#fff;border-radius:16px;padding:20px;box-shadow:0 1px 8px rgba(0,0,0,.06);border:1px solid #f1f5f9">'
            + '<div style="font-size:28px;color:#e2e8f0;font-family:Georgia,serif;line-height:1;margin-bottom:6px">\u201C</div>'
            + stars(it.rating)
            + '<p style="font-style:italic;margin:8px 0 14px;color:#475569;font-size:15px;line-height:1.6">' + esc(it.quote || '') + '</p>'
            + '<div style="display:flex;align-items:center;gap:10px;border-top:1px solid #f1f5f9;padding-top:12px">'
            + avatar(it)
            + '<div><div style="font-weight:600;font-size:14px">' + esc(it.author || '') + badge(it) + '</div>'
            + (it.role ? '<div style="font-size:12px;color:#94a3b8">' + esc(it.role) + '</div>' : '')
            + (it.date ? '<div style="font-size:11px;color:#cbd5e1">' + esc(it.date) + '</div>' : '')
            + '</div></div></div>';
    }

    function spotHtml(it) {
        return '<div style="background:linear-gradient(135deg,#1e293b,#334155);border-radius:20px;padding:32px;text-align:center;color:#fff">'
            + '<div style="display:flex;justify-content:center;margin-bottom:12px">' + avatar(it, 64) + '</div>'
            + stars(it.rating)
            + '<p style="font-style:italic;font-size:18px;margin:12px auto;max-width:480px;line-height:1.6;opacity:.9">\u201C' + esc(it.quote || '') + '\u201D</p>'
            + '<div style="font-weight:700;font-size:16px">' + esc(it.author || '') + badge(it) + '</div>'
            + (it.role ? '<div style="font-size:13px;opacity:.6">' + esc(it.role) + '</div>' : '')
            + '</div>';
    }

    function dots(items) {
        return '<div style="display:flex;justify-content:center;gap:6px;margin-top:12px">'
            + items.map(function(_, i) { return '<span style="width:8px;height:8px;border-radius:50%;background:' + (i === 0 ? '#8b5cf6' : '#cbd5e1') + '"></span>'; }).join('') + '</div>';
    }
})();
