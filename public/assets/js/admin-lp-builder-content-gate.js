/**
 * glulando.de — Page Builder Content Gate v1.0
 * Zeitschloss-Element: blendet nachfolgende Inhalte nach X Minuten ein
 * Patch: registriert sich in Sidebar, Elements, Settings, Preview
 */
(function() {
    'use strict';

    /* ─── 1. Sidebar: Element registrieren ─── */
    var origInit = LPBuilderSidebar.init;
    LPBuilderSidebar.init = function() {
        origInit();
        /* inject into DOM after rendering */
        setTimeout(patchSidebarDOM, 80);
    };

    function patchSidebarDOM() {
        var cats = document.querySelectorAll('.b-sb-cat');
        cats.forEach(function(cat) {
            if (cat.dataset.cat === 'conversion') {
                var grid = cat.querySelector('.b-sb-grid');
                if (grid && !grid.querySelector('[data-type="content_gate"]')) {
                    var item = document.createElement('div');
                    item.className = 'b-sb-item';
                    item.draggable = true;
                    item.dataset.type = 'content_gate';
                    item.setAttribute('ondragstart', "LPBuilderSidebar.onDrag(event,'content_gate')");
                    item.setAttribute('onclick', "LPBuilderSidebar.onClick('content_gate')");
                    item.innerHTML = '<i class="fas fa-hourglass-start"></i><span>Zeitschloss</span>';
                    grid.appendChild(item);
                }
            }
        });
    }

    /* ─── 2. Elements: create + render ─── */
    var origCreate = LPBuilderElements.create;
    LPBuilderElements.create = function(type) {
        if (type === 'content_gate') {
            return {
                id: 'e_' + Math.random().toString(36).substr(2, 6),
                type: 'content_gate',
                content: {
                    delay_min: 5,
                    delay_sec: 0,
                    display_mode: 'countdown',  /* countdown | teaser | hidden */
                    teaser_text: 'Dieser Inhalt wird bald freigeschaltet...',
                    animation: 'fade',           /* fade | slide | none */
                    variant: 'card',             /* minimal | card | gradient */
                    icon: 'fa-lock',
                    show_icon: true,
                    gate_label: 'Inhalt wird freigeschaltet in:'
                },
                styles: {
                    textAlign: 'center',
                    accentColor: ''
                }
            };
        }
        return origCreate(type);
    };

    var origRender = LPBuilderElements.render;
    LPBuilderElements.render = function(el) {
        if (el.type === 'content_gate') return renderGatePreview(el);
        return origRender(el);
    };

    function dk() { return document.body.classList.contains('dark'); }

    function renderGatePreview(el) {
        var c = el.content || {}, s = el.styles || {};
        var totalSec = (parseInt(c.delay_min) || 0) * 60 + (parseInt(c.delay_sec) || 0);
        var mm = String(Math.floor(totalSec / 60)).padStart(2, '0');
        var ss = String(totalSec % 60).padStart(2, '0');
        var accent = s.accentColor || 'var(--primary,#8b5cf6)';
        var mode = c.display_mode || 'countdown';
        var variant = c.variant || 'card';
        var anim = c.animation || 'fade';

        /* variant styles */
        var wrapBg, wrapBorder, txtCol, subCol, iconBg;
        if (variant === 'gradient') {
            wrapBg = 'linear-gradient(135deg, #6366f1, #8b5cf6, #a78bfa)';
            wrapBorder = 'none'; txtCol = '#fff'; subCol = 'rgba(255,255,255,.7)'; iconBg = 'rgba(255,255,255,.15)';
        } else if (variant === 'minimal') {
            var bd = dk() ? '#334155' : '#e2e8f0';
            wrapBg = 'transparent'; wrapBorder = '2px dashed ' + bd;
            txtCol = dk() ? '#e2e8f0' : '#1f2937'; subCol = dk() ? '#94a3b8' : '#64748b'; iconBg = dk() ? '#1e293b' : '#f1f5f9';
        } else {
            wrapBg = dk() ? '#1e293b' : '#f8fafc';
            wrapBorder = '1px solid ' + (dk() ? '#334155' : '#e2e8f0');
            txtCol = dk() ? '#e2e8f0' : '#1f2937'; subCol = dk() ? '#94a3b8' : '#64748b'; iconBg = dk() ? '#334155' : '#e2e8f0';
        }

        var html = '<div style="background:' + wrapBg + ';border:' + wrapBorder + ';border-radius:16px;padding:24px 20px;text-align:' + (s.textAlign || 'center') + '">';

        /* Icon */
        if (c.show_icon !== false) {
            html += '<div style="width:48px;height:48px;border-radius:50%;background:' + iconBg + ';display:inline-flex;align-items:center;justify-content:center;margin-bottom:12px">'
                + '<i class="fas ' + (c.icon || 'fa-lock') + '" style="font-size:20px;color:' + accent + '"></i></div>';
        }

        /* Label */
        html += '<div style="font-weight:600;font-size:14px;color:' + txtCol + ';margin-bottom:8px">'
            + esc(c.gate_label || 'Inhalt wird freigeschaltet in:') + '</div>';

        /* Mode-specific content */
        if (mode === 'countdown') {
            html += '<div style="display:inline-flex;gap:8px;margin:8px 0">';
            html += timerBox(mm, 'Min', accent, variant);
            html += '<span style="font-size:24px;font-weight:700;color:' + txtCol + ';opacity:.4;align-self:center">:</span>';
            html += timerBox(ss, 'Sek', accent, variant);
            html += '</div>';
        } else if (mode === 'teaser') {
            html += '<p style="font-size:13px;color:' + subCol + ';margin:4px 0;line-height:1.5">' + esc(c.teaser_text || '') + '</p>';
        }
        /* hidden mode: just the icon + label */

        /* Animation + badge */
        var animLabel = anim === 'fade' ? 'Fade-in' : anim === 'slide' ? 'Slide-down' : 'Sofort';
        html += '<div style="margin-top:10px;display:inline-flex;gap:6px;flex-wrap:wrap;justify-content:center">';
        html += badge(animLabel, 'fa-magic', subCol);
        html += badge(mm + ':' + ss, 'fa-clock', subCol);
        html += '</div>';

        /* Gate indicator line */
        html += '<div style="margin-top:16px;border-top:2px dashed ' + accent + ';padding-top:8px;font-size:11px;color:' + subCol + ';opacity:.6">'
            + '<i class="fas fa-arrow-down" style="margin-right:4px"></i> Nachfolgende Elemente werden nach Ablauf eingeblendet</div>';

        html += '</div>';
        return html;
    }

    function timerBox(val, label, accent, variant) {
        var bg = variant === 'gradient' ? 'rgba(0,0,0,.2)' : (dk() ? '#334155' : '#fff');
        var col = variant === 'gradient' ? '#fff' : (dk() ? '#e2e8f0' : '#1f2937');
        var shadow = variant === 'card' ? 'box-shadow:0 1px 3px rgba(0,0,0,.08);' : '';
        return '<div style="background:' + bg + ';border-radius:10px;padding:10px 14px;min-width:56px;' + shadow + '">'
            + '<div style="font-family:monospace;font-size:26px;font-weight:800;color:' + col + ';line-height:1.2">' + val + '</div>'
            + '<div style="font-size:9px;text-transform:uppercase;letter-spacing:1px;opacity:.5;color:' + col + ';margin-top:2px">' + label + '</div></div>';
    }

    function badge(text, icon, col) {
        return '<span style="font-size:10px;color:' + col + ';background:rgba(128,128,128,.1);padding:2px 8px;border-radius:4px">'
            + '<i class="fas ' + icon + '" style="margin-right:3px"></i>' + text + '</span>';
    }

    function esc(s) { var d = document.createElement('div'); d.textContent = s; return d.innerHTML; }

    /* ─── 3. Settings Panel ─── */
    var origShowEl = LPBuilderSettings.showElement;
    LPBuilderSettings.showElement = function(el, si, ci, ei) {
        if (el.type === 'content_gate') { renderGateSettings(el, si, ci, ei); return; }
        origShowEl(el, si, ci, ei);
    };

    function renderGateSettings(el, si, ci, ei) {
        var c = el.content || {}, s = el.styles || {};
        var panel = document.querySelector('#builder-settings .b-set-body') || document.getElementById('builder-settings');
        var header = document.querySelector('#builder-settings .b-set-header');
        if (header) header.innerHTML = '<i class="fas fa-hourglass-start"></i> Zeitschloss <button onclick="document.getElementById(\'builder-settings\').classList.remove(\'open\')"><i class="fas fa-times"></i></button>';

        var h = '';

        /* Delay */
        h += sliderF('Minuten', parseInt(c.delay_min) || 0, 0, 60, '', 'delay_min');
        h += sliderF('Sekunden', parseInt(c.delay_sec) || 0, 0, 59, '', 'delay_sec');

        /* Display mode */
        var modes = [['countdown', 'Countdown', 'fa-clock'], ['teaser', 'Teaser-Text', 'fa-align-left'], ['hidden', 'Versteckt', 'fa-eye-slash']];
        var curM = c.display_mode || 'countdown';
        h += '<div class="b-set-group"><label>Anzeige-Modus</label><div style="display:flex;gap:5px">';
        modes.forEach(function(m) {
            var act = m[0] === curM ? 'background:var(--primary,#8b5cf6);color:#fff;border-color:var(--primary,#8b5cf6)' : 'background:#f8fafc;color:#64748b;border-color:#e2e8f0';
            h += '<button style="flex:1;padding:8px 4px;border:1.5px solid;border-radius:8px;cursor:pointer;font-size:11px;font-weight:600;display:flex;flex-direction:column;align-items:center;gap:3px;' + act + '" onclick="LPBuilderSettings.updateAndRefresh(\'content\',\'display_mode\',\'' + m[0] + '\')">'
                + '<i class="fas ' + m[2] + '" style="font-size:14px"></i>' + m[1] + '</button>';
        });
        h += '</div></div>';

        /* Teaser text (only if mode=teaser) */
        if (curM === 'teaser') {
            h += '<div class="b-set-group"><label>Teaser-Text</label>'
                + '<textarea rows="2" onchange="LPBuilderSettings.updateEl(\'content\',\'teaser_text\',this.value)">' + esc(c.teaser_text || '') + '</textarea></div>';
        }

        /* Label */
        h += '<div class="b-set-group"><label>Label-Text</label>'
            + '<input type="text" value="' + esc(c.gate_label || 'Inhalt wird freigeschaltet in:') + '" onchange="LPBuilderSettings.updateEl(\'content\',\'gate_label\',this.value)"></div>';

        /* Animation */
        var anims = [['fade', 'Fade-in', 'fa-sun'], ['slide', 'Slide', 'fa-arrow-down'], ['none', 'Keine', 'fa-ban']];
        var curA = c.animation || 'fade';
        h += '<div class="b-set-group"><label>Animation</label><div style="display:flex;gap:5px">';
        anims.forEach(function(a) {
            var act = a[0] === curA ? 'background:var(--primary,#8b5cf6);color:#fff;border-color:var(--primary,#8b5cf6)' : 'background:#f8fafc;color:#64748b;border-color:#e2e8f0';
            h += '<button style="flex:1;padding:8px 4px;border:1.5px solid;border-radius:8px;cursor:pointer;font-size:11px;font-weight:600;display:flex;flex-direction:column;align-items:center;gap:3px;' + act + '" onclick="LPBuilderSettings.updateAndRefresh(\'content\',\'animation\',\'' + a[0] + '\')">'
                + '<i class="fas ' + a[2] + '" style="font-size:14px"></i>' + a[1] + '</button>';
        });
        h += '</div></div>';

        /* Variant */
        var vars = [['card', 'Karte', 'fa-square'], ['gradient', 'Gradient', 'fa-palette'], ['minimal', 'Minimal', 'fa-minus']];
        var curV = c.variant || 'card';
        h += '<div class="b-set-group"><label>Design</label><div style="display:flex;gap:5px">';
        vars.forEach(function(v) {
            var act = v[0] === curV ? 'background:var(--primary,#8b5cf6);color:#fff;border-color:var(--primary,#8b5cf6)' : 'background:#f8fafc;color:#64748b;border-color:#e2e8f0';
            h += '<button style="flex:1;padding:8px 4px;border:1.5px solid;border-radius:8px;cursor:pointer;font-size:11px;font-weight:600;display:flex;flex-direction:column;align-items:center;gap:3px;' + act + '" onclick="LPBuilderSettings.updateAndRefresh(\'content\',\'variant\',\'' + v[0] + '\')">'
                + '<i class="fas ' + v[2] + '" style="font-size:14px"></i>' + v[1] + '</button>';
        });
        h += '</div></div>';

        /* Icon toggle + picker */
        h += '<div class="b-set-group"><label style="display:flex;align-items:center;gap:8px;cursor:pointer">'
            + '<input type="checkbox" ' + (c.show_icon !== false ? 'checked' : '') + ' onchange="LPBuilderSettings.updateAndRefresh(\'content\',\'show_icon\',this.checked)" style="width:16px;height:16px;accent-color:var(--primary,#8b5cf6)"> Icon anzeigen</label></div>';
        if (c.show_icon !== false) {
            var icons = ['fa-lock', 'fa-hourglass-half', 'fa-clock', 'fa-shield-alt', 'fa-gem', 'fa-gift'];
            h += '<div class="b-set-group"><label>Icon</label><div style="display:flex;gap:6px;flex-wrap:wrap">';
            icons.forEach(function(ic) {
                var act = ic === (c.icon || 'fa-lock') ? 'background:var(--primary,#8b5cf6);color:#fff' : 'background:#f1f5f9;color:#64748b';
                h += '<button style="width:36px;height:36px;border:none;border-radius:8px;cursor:pointer;' + act + '" onclick="LPBuilderSettings.updateAndRefresh(\'content\',\'icon\',\'' + ic + '\')"><i class="fas ' + ic + '"></i></button>';
            });
            h += '</div></div>';
        }

        /* Accent color */
        var acVal = s.accentColor || '#8b5cf6';
        h += '<div class="b-set-group"><label>Akzentfarbe</label><div style="display:flex;gap:6px;align-items:center">'
            + '<input type="color" value="' + acVal + '" style="width:44px;height:36px;flex-shrink:0" onchange="LPBuilderSettings.updateAndRefresh(\'styles\',\'accentColor\',this.value)">'
            + '<input type="text" value="' + esc(acVal) + '" onchange="LPBuilderSettings.updateAndRefresh(\'styles\',\'accentColor\',this.value)" style="flex:1">'
            + '</div></div>';

        panel.innerHTML = h;
    }

    function sliderF(label, value, min, max, unit, key) {
        var uid = 'cg-' + key + '-' + Math.random().toString(36).substr(2, 4);
        return '<div class="b-set-group"><label>' + label + ': <strong id="' + uid + '">' + value + unit + '</strong></label>'
            + '<input type="range" min="' + min + '" max="' + max + '" value="' + value + '" class="b-slider" '
            + 'oninput="document.getElementById(\'' + uid + '\').textContent=this.value+\'' + unit + '\';LPBuilderSettings.updateAndRefresh(\'content\',\'' + key + '\',+this.value)"></div>';
    }

    /* ─── 4. Preview HTML (public page) ─── */
    var origRenderElHtml = LPBuilder.renderElHtml || null;
    /* Patch renderPreviewHtml to inject gate logic */
    var origPreview = LPBuilder.openPreview;
    var origRenderPreviewHtml = null;

    /* We override the full preview to inject gate JS */
    if (typeof LPBuilder.renderPreviewHtml === 'function') {
        origRenderPreviewHtml = LPBuilder.renderPreviewHtml;
    }

})();
