/**
 * glulando.de — Progress Bar V2 v1.0
 * Adds: 5 layout variants, dynamic range slider, animated stripes, gradient
 * Patches: elements-v2 renderer + settings-v2 panel + defaults
 */
(function() {
var orig = window.LPBuilderElements;
var S = window.LPBuilderSettings;
if (!orig || !S) return;

/* ── Patch defaults ── */
var _create = orig.create;
orig.create = function(type) {
    if (type === 'progress_bar') {
        return {
            id: 'e_' + Math.random().toString(36).substr(2, 6),
            type: 'progress_bar',
            content: { percent: 83, label: '{percent}% der Plaetze vergeben', color: '#ef4444',
                       variant: 'default', show_label: true, height: 14, animate: true,
                       bg_color: '#e2e8f0', label_inside: false, icon: '' },
            styles: {}
        };
    }
    return _create(type);
};

/* ── Patch renderer ── */
var _render = orig.render;
orig.render = function(el) {
    if (el.type === 'progress_bar') return renderPB(el.content || {});
    return _render(el);
};

function esc(s) { var d = document.createElement('div'); d.textContent = String(s); return d.innerHTML; }

function renderPB(c) {
    var pct = parseInt(c.percent) || 0;
    var lbl = (c.label || '').replace('{percent}', pct);
    var color = c.color || '#ef4444';
    var bg = c.bg_color || '#e2e8f0';
    var h = parseInt(c.height) || 14;
    var v = c.variant || 'default';
    var anim = c.animate;
    var icon = c.icon || '';
    var iconHtml = icon ? '<i class="fas ' + esc(icon) + '" style="margin-right:6px"></i>' : '';

    /* Label above */
    var labelAbove = '';
    if (c.show_label && !c.label_inside) {
        labelAbove = '<div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:6px">'
            + '<span style="font-weight:600;font-size:14px;color:#1f2937">' + iconHtml + esc(lbl) + '</span>'
            + '<span style="font-weight:700;font-size:14px;color:' + color + '">' + pct + '%</span></div>';
    }

    /* Stripe animation CSS */
    var stripeStyle = '';
    if (anim && (v === 'striped' || v === 'default')) {
        stripeStyle = 'background-image:linear-gradient(45deg,rgba(255,255,255,.15) 25%,transparent 25%,transparent 50%,rgba(255,255,255,.15) 50%,rgba(255,255,255,.15) 75%,transparent 75%,transparent);background-size:' + (h * 2) + 'px ' + (h * 2) + 'px;animation:lp-pb-stripe 1s linear infinite;';
    }

    if (v === 'default' || v === 'striped') {
        var fillBg = color;
        if (v === 'striped') stripeStyle = 'background-image:linear-gradient(45deg,rgba(255,255,255,.2) 25%,transparent 25%,transparent 50%,rgba(255,255,255,.2) 50%,rgba(255,255,255,.2) 75%,transparent 75%,transparent);background-size:' + (h * 2) + 'px ' + (h * 2) + 'px;' + (anim ? 'animation:lp-pb-stripe 1s linear infinite;' : '');
        var labelIn = '';
        if (c.label_inside && c.show_label && pct > 15) {
            labelIn = '<span style="position:absolute;right:8px;top:50%;transform:translateY(-50%);font-size:11px;font-weight:700;color:#fff">' + pct + '%</span>';
        }
        return (anim ? '<style>@keyframes lp-pb-stripe{from{background-position:0 0}to{background-position:' + (h * 2) + 'px 0}}</style>' : '')
            + '<div style="padding:8px 0">' + labelAbove
            + '<div style="background:' + bg + ';border-radius:99px;height:' + h + 'px;overflow:hidden;position:relative">'
            + '<div style="background:' + fillBg + ';height:100%;width:' + pct + '%;border-radius:99px;transition:width .6s ease;position:relative;' + stripeStyle + '">'
            + labelIn + '</div></div></div>';
    }

    if (v === 'gradient') {
        return '<div style="padding:8px 0">' + labelAbove
            + '<div style="background:' + bg + ';border-radius:99px;height:' + h + 'px;overflow:hidden">'
            + '<div style="background:linear-gradient(90deg,' + color + ',' + _lighten(color) + ');height:100%;width:' + pct + '%;border-radius:99px;transition:width .6s ease;box-shadow:0 2px 8px ' + color + '44"></div>'
            + '</div></div>';
    }

    if (v === 'steps') {
        var steps = 10;
        var filled = Math.round(pct / steps);
        var stepsHtml = '';
        for (var i = 0; i < steps; i++) {
            var isFilled = i < filled;
            stepsHtml += '<div style="flex:1;height:' + h + 'px;border-radius:4px;background:' + (isFilled ? color : bg) + ';transition:background .3s"></div>';
        }
        return '<div style="padding:8px 0">' + labelAbove
            + '<div style="display:flex;gap:4px">' + stepsHtml + '</div></div>';
    }

    if (v === 'circle') {
        var size = 100, stroke = 8;
        var r = (size - stroke) / 2;
        var circ = 2 * Math.PI * r;
        var offset = circ - (pct / 100) * circ;
        return '<div style="text-align:center;padding:12px 0">'
            + '<div style="position:relative;display:inline-block;width:' + size + 'px;height:' + size + 'px">'
            + '<svg width="' + size + '" height="' + size + '" viewBox="0 0 ' + size + ' ' + size + '">'
            + '<circle cx="' + (size / 2) + '" cy="' + (size / 2) + '" r="' + r + '" fill="none" stroke="' + bg + '" stroke-width="' + stroke + '"/>'
            + '<circle cx="' + (size / 2) + '" cy="' + (size / 2) + '" r="' + r + '" fill="none" stroke="' + color + '" stroke-width="' + stroke + '" stroke-linecap="round" stroke-dasharray="' + circ + '" stroke-dashoffset="' + offset + '" transform="rotate(-90 ' + (size / 2) + ' ' + (size / 2) + ')" style="transition:stroke-dashoffset .6s ease"/>'
            + '</svg>'
            + '<div style="position:absolute;inset:0;display:flex;align-items:center;justify-content:center;font-size:22px;font-weight:800;color:' + color + '">' + pct + '%</div>'
            + '</div>'
            + (c.show_label ? '<div style="font-weight:600;font-size:14px;margin-top:8px;color:#1f2937">' + iconHtml + esc(lbl) + '</div>' : '')
            + '</div>';
    }

    if (v === 'pill') {
        return '<div style="padding:8px 0">' + labelAbove
            + '<div style="background:' + bg + ';border-radius:99px;height:' + Math.max(h, 28) + 'px;overflow:hidden;position:relative">'
            + '<div style="background:' + color + ';height:100%;width:' + pct + '%;border-radius:99px;transition:width .6s ease;display:flex;align-items:center;justify-content:flex-end;padding-right:12px">'
            + '<span style="font-size:12px;font-weight:700;color:#fff">' + pct + '%</span>'
            + '</div></div></div>';
    }

    /* fallback */
    return '<div style="padding:8px 0">' + labelAbove
        + '<div style="background:' + bg + ';border-radius:99px;height:' + h + 'px;overflow:hidden">'
        + '<div style="background:' + color + ';height:100%;width:' + pct + '%;border-radius:99px;transition:width .6s"></div>'
        + '</div></div>';
}

function _lighten(hex) {
    hex = hex.replace('#', '');
    if (hex.length === 3) hex = hex[0]+hex[0]+hex[1]+hex[1]+hex[2]+hex[2];
    var r = Math.min(255, parseInt(hex.substr(0,2),16) + 60);
    var g = Math.min(255, parseInt(hex.substr(2,2),16) + 60);
    var b = Math.min(255, parseInt(hex.substr(4,2),16) + 60);
    return '#' + ((1<<24)+(r<<16)+(g<<8)+b).toString(16).slice(1);
}

/* ── Patch Settings Panel ── */
var _showEl = S.showElement;
S.showElement = function(el, si, ci, ei) {
    if (el.type !== 'progress_bar') return _showEl(el, si, ci, ei);
    _showEl(el, si, ci, ei);
    S._cur = { si:si, ci:ci, ei:ei, el:el };
    var settings = document.getElementById('builder-settings');
    var panel = settings && settings.querySelector('.b-set-body');
    var header = settings && settings.querySelector('.b-set-header');
    if (header) header.innerHTML = '<i class="fas fa-tasks"></i> Fortschrittsbalken <button onclick="document.getElementById(\'builder-settings\').classList.remove(\'open\')"><i class="fas fa-times"></i></button>';
    if (panel) panel.innerHTML = buildPanel(el.content || {});
    if (settings) settings.classList.add('open');
};

function e(s) { return String(s).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;'); }

function buildPanel(c) {
    var pct = parseInt(c.percent) || 83;
    var v = c.variant || 'default';
    var h = parseInt(c.height) || 14;

    /* Layout Picker */
    var layouts = [
        ['default','Balken','fa-minus'],
        ['striped','Gestreift','fa-bars'],
        ['gradient','Gradient','fa-palette'],
        ['steps','Stufen','fa-th'],
        ['circle','Kreis','fa-circle-notch'],
        ['pill','Pill','fa-capsules']
    ];
    var html = '<div class="b-set-group"><label><i class="fas fa-th-large" style="margin-right:4px;color:#8b5cf6"></i>Layout</label>'
        + '<div style="display:grid;grid-template-columns:1fr 1fr 1fr;gap:6px">';
    layouts.forEach(function(l) {
        var active = l[0] === v;
        html += '<div onclick="LPBuilderProgressV2.setVariant(\'' + l[0] + '\')" style="cursor:pointer;border:2px solid ' + (active ? '#8b5cf6' : '#e2e8f0') + ';border-radius:8px;padding:10px 6px;text-align:center;background:' + (active ? '#8b5cf620' : '#fff') + ';transition:all .15s">'
            + '<i class="fas ' + l[2] + '" style="font-size:16px;color:' + (active ? '#8b5cf6' : '#94a3b8') + ';display:block;margin-bottom:4px"></i>'
            + '<span style="font-size:10px;font-weight:600;color:' + (active ? '#8b5cf6' : '#64748b') + '">' + l[1] + '</span></div>';
    });
    html += '</div></div>';

    /* Percent Slider — uses updateAndRefresh for live update */
    html += '<div class="b-set-group"><label>Prozent: <strong id="rv-pct" style="color:#8b5cf6">' + pct + '%</strong></label>'
        + '<input type="range" min="0" max="100" value="' + pct + '" style="width:100%" '
        + 'oninput="document.getElementById(\'rv-pct\').textContent=this.value+\'%\';LPBuilderSettings.updateAndRefresh(\'content\',\'percent\',parseInt(this.value))"></div>';

    /* Label */
    html += '<div class="b-set-group"><label>Label-Text</label>'
        + '<input type="text" value="' + e(c.label || '') + '" placeholder="{percent}% vergeben" '
        + 'onchange="LPBuilderSettings.updateAndRefresh(\'content\',\'label\',this.value)">'
        + '<p style="font-size:11px;color:#94a3b8;margin-top:2px">{percent} wird durch den Wert ersetzt</p></div>';

    /* Colors */
    html += '<div class="b-set-group"><label>Balken-Farbe</label>'
        + '<div style="display:flex;gap:6px;flex-wrap:wrap">';
    var presetColors = ['#ef4444','#f59e0b','#10b981','#3b82f6','#8b5cf6','#ec4899','#1e293b'];
    presetColors.forEach(function(pc) {
        var active = pc === (c.color || '#ef4444');
        html += '<div onclick="LPBuilderSettings.updateAndRefresh(\'content\',\'color\',\'' + pc + '\')" style="width:28px;height:28px;border-radius:50%;background:' + pc + ';cursor:pointer;border:3px solid ' + (active ? '#1f2937' : 'transparent') + ';transition:border .15s"></div>';
    });
    html += '<input type="color" value="' + (c.color || '#ef4444') + '" style="width:28px;height:28px;border:none;padding:0;cursor:pointer;border-radius:50%" '
        + 'onchange="LPBuilderSettings.updateAndRefresh(\'content\',\'color\',this.value)">';
    html += '</div></div>';

    html += '<div class="b-set-group"><label>Hintergrund-Farbe</label>'
        + '<div style="display:flex;gap:6px"><input type="color" value="' + (c.bg_color || '#e2e8f0') + '" style="width:44px;height:36px" onchange="LPBuilderSettings.updateAndRefresh(\'content\',\'bg_color\',this.value)">'
        + '<input type="text" value="' + e(c.bg_color || '#e2e8f0') + '" style="flex:1" onchange="LPBuilderSettings.updateAndRefresh(\'content\',\'bg_color\',this.value)"></div></div>';

    /* Height */
    if (v !== 'circle') {
        html += '<div class="b-set-group"><label>Hoehe: <strong id="rv-h">' + h + 'px</strong></label>'
            + '<input type="range" min="6" max="40" value="' + h + '" style="width:100%" '
            + 'oninput="document.getElementById(\'rv-h\').textContent=this.value+\'px\';LPBuilderSettings.updateAndRefresh(\'content\',\'height\',parseInt(this.value))"></div>';
    }

    /* Icon */
    html += '<div class="b-set-group"><label>Icon (optional)</label>'
        + '<input type="text" value="' + e(c.icon || '') + '" placeholder="z.B. fa-fire, fa-users" '
        + 'onchange="LPBuilderSettings.updateAndRefresh(\'content\',\'icon\',this.value)">'
        + '<p style="font-size:11px;color:#94a3b8;margin-top:2px">FontAwesome Icon vor dem Label</p></div>';

    /* Toggles */
    html += '<div class="b-set-group"><label style="display:flex;align-items:center;gap:8px">'
        + '<input type="checkbox" ' + (c.show_label !== false ? 'checked' : '') + ' onchange="LPBuilderSettings.updateAndRefresh(\'content\',\'show_label\',this.checked)"> Label anzeigen</label></div>';

    if (v !== 'circle' && v !== 'steps') {
        html += '<div class="b-set-group"><label style="display:flex;align-items:center;gap:8px">'
            + '<input type="checkbox" ' + (c.label_inside ? 'checked' : '') + ' onchange="LPBuilderSettings.updateAndRefresh(\'content\',\'label_inside\',this.checked)"> Prozent im Balken</label></div>';
    }

    if (v === 'default' || v === 'striped') {
        html += '<div class="b-set-group"><label style="display:flex;align-items:center;gap:8px">'
            + '<input type="checkbox" ' + (c.animate ? 'checked' : '') + ' onchange="LPBuilderSettings.updateAndRefresh(\'content\',\'animate\',this.checked)"> Streifen-Animation</label></div>';
    }

    return html;
}

/* ── Public API ── */
window.LPBuilderProgressV2 = {
    setVariant: function(v) {
        LPBuilderSettings.updateAndRefresh('content', 'variant', v);
    }
};
})();
