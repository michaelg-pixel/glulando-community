/**
 * glulando.de — Testimonial V2 Patch v1.0
 * Overrides: render + settings + create for testimonial element
 * Features: Avatar/Image, Carousel/Grid/Spotlight, Video, Rating Summary
 */
(function() {
    var E = window.LPBuilderElements, S = window.LPBuilderSettings;
    if (!E || !S) return;

    // ─── Override create default ───
    var _create = E.create;
    E.create = function(type) {
        if (type !== 'testimonial') return _create(type);
        return {
            id: 'e_' + Math.random().toString(36).substr(2, 6), type: 'testimonial',
            content: {
                layout: 'card',
                items: [{ quote: 'Tolles Produkt!', author: 'Max M.', role: 'Kunde', rating: 5, image: '', verified: true, date: '', video_url: '' }],
                summary: { show: false, avg_rating: 4.9, count: 127, label: 'Bewertungen' },
                auto: true, speed: 5
            }, styles: {}
        };
    };

    // ─── Migrate old format ───
    function migrate(c) {
        if (!c.items) {
            c.items = [{ quote: c.quote || '', author: c.author || '', role: c.role || '', rating: c.rating || 5, image: '', verified: false, date: '', video_url: '' }];
            c.layout = c.layout || 'card';
            c.summary = c.summary || { show: false, avg_rating: 4.9, count: 127, label: 'Bewertungen' };
            c.auto = c.auto !== false; c.speed = c.speed || 5;
        }
        return c;
    }

    function esc(s) { var d = document.createElement('div'); d.textContent = s; return d.innerHTML; }

    // ─── Avatar Helper ───
    function avatar(item, size) {
        size = size || 44;
        if (item.image) return '<img src="' + esc(item.image) + '" style="width:' + size + 'px;height:' + size + 'px;border-radius:50%;object-fit:cover;flex-shrink:0">';
        var initials = (item.author || 'A').split(' ').map(function(w) { return w[0]; }).join('').substr(0, 2).toUpperCase();
        var colors = ['#8b5cf6','#ec4899','#06b6d4','#10b981','#f59e0b','#ef4444'];
        var bg = colors[Math.abs((item.author || '').length) % colors.length];
        return '<div style="width:' + size + 'px;height:' + size + 'px;border-radius:50%;background:' + bg + ';color:#fff;display:flex;align-items:center;justify-content:center;font-weight:700;font-size:' + Math.round(size * 0.38) + 'px;flex-shrink:0">' + esc(initials) + '</div>';
    }

    function stars(r) {
        r = r || 5;
        return '<span style="color:#f59e0b;font-size:14px;letter-spacing:1px">' + '★'.repeat(Math.min(r, 5)) + '☆'.repeat(Math.max(0, 5 - r)) + '</span>';
    }

    function badge(item) {
        if (!item.verified) return '';
        return ' <svg width="14" height="14" viewBox="0 0 24 24" fill="#3b82f6" style="vertical-align:-2px"><path d="M9 16.17L4.83 12l-1.42 1.41L9 19 21 7l-1.41-1.41z"/></svg>';
    }

    function summaryHtml(sum) {
        if (!sum || !sum.show) return '';
        return '<div style="text-align:center;margin-bottom:16px;padding:12px;background:#fefce8;border-radius:12px">'
            + '<span style="color:#f59e0b;font-size:20px;letter-spacing:1px">' + '★'.repeat(Math.round(sum.avg_rating || 5)) + '</span>'
            + '<div style="font-size:14px;margin-top:2px"><strong>' + esc(sum.avg_rating || '5') + '</strong>/5 aus <strong>' + esc(sum.count || '0') + '</strong> ' + esc(sum.label || 'Bewertungen') + '</div></div>';
    }

    // ─── Single Card ───
    function cardHtml(item) {
        var video = '';
        if (item.video_url) video = '<div style="margin-bottom:10px;position:relative;cursor:pointer;background:#000;border-radius:10px;overflow:hidden;padding-bottom:56.25%"><div style="position:absolute;inset:0;display:flex;align-items:center;justify-content:center;color:#fff;font-size:36px;opacity:.8">▶</div></div>';
        return '<div style="background:#fff;border-radius:16px;padding:20px;box-shadow:0 1px 8px rgba(0,0,0,.06);border:1px solid #f1f5f9">'
            + video
            + '<div style="font-size:28px;color:#e2e8f0;font-family:Georgia,serif;line-height:1;margin-bottom:6px">"</div>'
            + stars(item.rating)
            + '<p style="font-style:italic;margin:8px 0 14px;color:#475569;font-size:15px;line-height:1.6">' + esc(item.quote || '') + '</p>'
            + '<div style="display:flex;align-items:center;gap:10px;border-top:1px solid #f1f5f9;padding-top:12px">'
            + avatar(item)
            + '<div><div style="font-weight:600;font-size:14px">' + esc(item.author || '') + badge(item) + '</div>'
            + (item.role ? '<div style="font-size:12px;color:#94a3b8">' + esc(item.role) + '</div>' : '')
            + (item.date ? '<div style="font-size:11px;color:#cbd5e1;margin-top:1px">' + esc(item.date) + '</div>' : '')
            + '</div></div></div>';
    }

    // ─── Override render ───
    var _render = E.render;
    E.render = function(el) {
        if (el.type !== 'testimonial') return _render(el);
        var c = migrate(el.content || {});
        var items = c.items || [];
        if (!items.length) return '<div style="padding:20px;text-align:center;color:#94a3b8">Testimonial hinzufuegen</div>';
        var layout = c.layout || 'card';
        var sum = summaryHtml(c.summary);

        if (layout === 'card') return sum + cardHtml(items[0]);

        if (layout === 'grid') {
            return sum + '<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(260px,1fr));gap:12px">'
                + items.map(function(it) { return cardHtml(it); }).join('') + '</div>';
        }

        if (layout === 'carousel') {
            return sum + '<div style="position:relative">' + cardHtml(items[0])
                + '<div style="display:flex;justify-content:center;gap:6px;margin-top:12px">'
                + items.map(function(_, i) { return '<span style="width:8px;height:8px;border-radius:50%;background:' + (i === 0 ? 'var(--primary,#8b5cf6)' : '#cbd5e1') + '"></span>'; }).join('')
                + '</div><div style="font-size:11px;color:#94a3b8;text-align:center;margin-top:6px"><i class="fas fa-images"></i> ' + items.length + ' Slides — auto-rotierend</div></div>';
        }

        if (layout === 'spotlight') {
            var it = items[0];
            return sum + '<div style="background:linear-gradient(135deg,#1e293b,#334155);border-radius:20px;padding:32px;text-align:center;color:#fff">'
                + avatar(it, 64)
                + '<div style="display:flex;justify-content:center;margin:12px 0">' + avatar(it, 64) + '</div>'
                + stars(it.rating)
                + '<p style="font-style:italic;font-size:18px;margin:12px auto;max-width:480px;line-height:1.6;opacity:.9">"' + esc(it.quote || '') + '"</p>'
                + '<div style="font-weight:700;font-size:16px">' + esc(it.author || '') + badge(it) + '</div>'
                + (it.role ? '<div style="font-size:13px;opacity:.6">' + esc(it.role) + '</div>' : '')
                + '</div>';
        }

        return _render(el);
    };

    // ─── Override settings panel ───
    var _show = S.showElement;
    S.showElement = function(el, si, ci, ei) {
        if (el.type !== 'testimonial') return _show(el, si, ci, ei);
        var c = migrate(el.content || {});
        S._cur = { si: si, ci: ci, ei: ei, el: el };
        var panel = document.querySelector('#builder-settings .b-set-body');
        var h = document.querySelector('#builder-settings .b-set-header');
        if (h) h.innerHTML = '<i class="fas fa-quote-left"></i> Testimonial <button onclick="document.getElementById(\'builder-settings\').classList.remove(\'open\')"><i class="fas fa-times"></i></button>';
        if (!panel) return;

        var html = '';

        // Layout
        html += '<div class="b-set-group"><label>Layout</label><div class="b-set-sizes">'
            + ['card','carousel','grid','spotlight'].map(function(l) {
                var icons = { card: 'fa-id-card', carousel: 'fa-images', grid: 'fa-th', spotlight: 'fa-star' };
                return '<button class="b-sz-btn' + (c.layout === l ? ' active' : '') + '" onclick="TestimonialV2.setLayout(\'' + l + '\')"><i class="fas ' + (icons[l] || 'fa-square') + '"></i></button>';
            }).join('') + '</div></div>';

        // Summary
        html += '<div class="b-set-group"><label style="display:flex;align-items:center;gap:8px"><input type="checkbox" ' + (c.summary && c.summary.show ? 'checked' : '') + ' onchange="TestimonialV2.toggleSummary(this.checked)"> Bewertungs-Zusammenfassung</label></div>';
        if (c.summary && c.summary.show) {
            html += '<div class="b-set-group"><label>Durchschnitt</label><input type="number" step="0.1" min="1" max="5" value="' + (c.summary.avg_rating || 4.9) + '" onchange="TestimonialV2.updateSummary(\'avg_rating\',+this.value)"></div>'
                + '<div class="b-set-group"><label>Anzahl</label><input type="number" value="' + (c.summary.count || 127) + '" onchange="TestimonialV2.updateSummary(\'count\',+this.value)"></div>';
        }

        // Items
        var items = c.items || [];
        html += '<div class="b-set-group"><label>Eintraege (' + items.length + ')</label>';
        items.forEach(function(it, i) {
            html += '<div style="border:1px solid #e2e8f0;border-radius:10px;padding:10px;margin-bottom:8px">'
                + '<textarea rows="2" placeholder="Zitat" onchange="TestimonialV2.upd(' + i + ',\'quote\',this.value)">' + esc(it.quote || '') + '</textarea>'
                + '<div style="display:flex;gap:4px;margin-top:4px"><input type="text" value="' + esc(it.author || '') + '" placeholder="Name" style="flex:1" onchange="TestimonialV2.upd(' + i + ',\'author\',this.value)">'
                + '<input type="text" value="' + esc(it.role || '') + '" placeholder="Rolle" style="flex:1" onchange="TestimonialV2.upd(' + i + ',\'role\',this.value)"></div>'
                + '<div style="display:flex;gap:4px;margin-top:4px;align-items:center">'
                + '<input type="text" value="' + esc(it.image || '') + '" placeholder="Bild-URL" style="flex:1" onchange="TestimonialV2.upd(' + i + ',\'image\',this.value)">'
                + '<input type="file" accept="image/*" style="width:90px;font-size:11px" onchange="TestimonialV2.uploadImg(' + i + ',this)"></div>'
                + '<div style="display:flex;gap:4px;margin-top:4px;align-items:center">'
                + '<label style="font-size:12px;white-space:nowrap;display:flex;gap:3px"><input type="checkbox" ' + (it.verified ? 'checked' : '') + ' onchange="TestimonialV2.upd(' + i + ',\'verified\',this.checked)">Verifiziert</label>'
                + '<input type="number" min="1" max="5" value="' + (it.rating || 5) + '" style="width:46px" onchange="TestimonialV2.upd(' + i + ',\'rating\',+this.value)">'
                + '<input type="text" value="' + esc(it.date || '') + '" placeholder="Datum" style="flex:1" onchange="TestimonialV2.upd(' + i + ',\'date\',this.value)"></div>'
                + '<input type="text" value="' + esc(it.video_url || '') + '" placeholder="Video-URL (optional)" style="margin-top:4px" onchange="TestimonialV2.upd(' + i + ',\'video_url\',this.value)">'
                + '<button class="b-set-btn-sm" style="color:#ef4444;margin-top:4px" onclick="TestimonialV2.remove(' + i + ')"><i class="fas fa-trash"></i> Entfernen</button>'
                + '</div>';
        });
        html += '<button class="b-set-btn-sm" onclick="TestimonialV2.add()"><i class="fas fa-plus"></i> Testimonial</button></div>';

        if (c.layout === 'carousel') {
            html += '<div class="b-set-group"><label style="display:flex;align-items:center;gap:8px"><input type="checkbox" ' + (c.auto !== false ? 'checked' : '') + ' onchange="TestimonialV2.set(\'auto\',this.checked)"> Auto-Rotation</label></div>'
                + '<div class="b-set-group"><label>Geschwindigkeit (Sek)</label><input type="number" value="' + (c.speed || 5) + '" min="1" max="20" onchange="TestimonialV2.set(\'speed\',+this.value)"></div>';
        }

        panel.innerHTML = html;
    };

    // ─── Helpers ───
    function getEl() {
        var c = S._cur; if (!c) return null;
        var d = LPBuilder.getData();
        return d.sections[c.si] && d.sections[c.si].columns[c.ci] && d.sections[c.si].columns[c.ci].elements[c.ei];
    }
    function refresh() { var c = S._cur; if (c) S.showElement(c.el, c.si, c.ci, c.ei); LPBuilder.render(); }

    window.TestimonialV2 = {
        setLayout: function(l) { var el = getEl(); if (el) { el.content.layout = l; refresh(); } },
        toggleSummary: function(v) { var el = getEl(); if (el) { el.content.summary = el.content.summary || {}; el.content.summary.show = v; refresh(); } },
        updateSummary: function(k, v) { var el = getEl(); if (el) { el.content.summary[k] = v; refresh(); } },
        set: function(k, v) { var el = getEl(); if (el) { el.content[k] = v; refresh(); } },
        upd: function(i, k, v) { var el = getEl(); if (el && el.content.items[i]) { el.content.items[i][k] = v; refresh(); } },
        add: function() { var el = getEl(); if (el) { el.content.items.push({ quote: 'Neues Testimonial', author: 'Name', role: '', rating: 5, image: '', verified: false, date: '', video_url: '' }); refresh(); } },
        remove: function(i) { var el = getEl(); if (el) { el.content.items.splice(i, 1); refresh(); } },
        uploadImg: function(i, input) {
            var file = input.files[0]; if (!file) return;
            var fd = new FormData(); fd.append('file', file); fd.append('purpose', 'testimonial');
            var headers = {}; if (State.token) headers['Authorization'] = 'Bearer ' + State.token;
            fetch('/api/v1/admin/upload/image', { method: 'POST', headers: headers, body: fd, credentials: 'include' })
                .then(function(r) { return r.json(); })
                .then(function(resp) {
                    var url = (resp.data && resp.data.url) || resp.url;
                    if (url) { TestimonialV2.upd(i, 'image', url); Toast.success('Bild hochgeladen'); }
                    else Toast.error(resp.message || 'Upload fehlgeschlagen');
                }).catch(function() { Toast.error('Upload-Fehler'); });
        }
    };
})();
