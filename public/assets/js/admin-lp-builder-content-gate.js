/**
 * glulando.de — Page Builder Content Gate v1.1
 * Zeitschloss-Element: blendet nachfolgende Inhalte nach X Minuten ein
 * Patch: registriert sich in Sidebar, Elements, Settings
 * Public-Page-Logik: PHP ContentGateRenderer (inline JS per Gate)
 */
(function() {
    'use strict';

    /* ─── 1. Sidebar: Element registrieren ─── */
    var origInit = LPBuilderSidebar.init;
    LPBuilderSidebar.init = function() {
        origInit();
        setTimeout(patchSidebarDOM, 80);
    };

    function patchSidebarDOM() {
        document.querySelectorAll('.b-sb-cat').forEach(function(cat) {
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

    /* Also patch mobile sheet */
    var origShowMobile = LPBuilderSidebar.showMobileSheet;
    LPBuilderSidebar.showMobileSheet = function() {
        origShowMobile();
        setTimeout(patchSidebarDOM, 100);
    };

    /* ─── 2. Elements: create + render ─── */
    var origCreate = LPBuilderElements.create;
    LPBuilderElements.create = function(type) {
        if (type === 'content_gate') {
            return {
                id: 'e_' + Math.random().toString(36).substr(2, 6),
                type: 'content_gate',
                content: {
                    delay_min: 5, delay_sec: 0,
                    display_mode: 'countdown',
                    teaser_text: 'Dieser Inhalt wird bald freigeschaltet...',
                    animation: 'fade', variant: 'card',
                    icon: 'fa-lock', show_icon: true,
                    gate_label: 'Inhalt wird freigeschaltet in:'
                },
                styles: { textAlign: 'center', accentColor: '' }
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
        var total = (parseInt(c.delay_min) || 0) * 60 + (parseInt(c.delay_sec) || 0);
        var mm = String(Math.floor(total / 60)).padStart(2, '0');
        var ss = String(total % 60).padStart(2, '0');
        var accent = s.accentColor || 'var(--primary,#8b5cf6)';
        var mode = c.display_mode || 'countdown';
        var variant = c.variant || 'card';
        var anim = c.animation || 'fade';
        var wrapBg, wrapBorder, txtCol, subCol, iconBg;
        if (variant === 'gradient') {
            wrapBg = 'linear-gradient(135deg,#6366f1,#8b5cf6,#a78bfa)';
            wrapBorder = 'none'; txtCol = '#fff'; subCol = 'rgba(255,255,255,.7)';
            iconBg = 'rgba(255,255,255,.15)';
        } else if (variant === 'minimal') {
            var bd = dk() ? '#334155' : '#e2e8f0';
            wrapBg = 'transparent'; wrapBorder = '2px dashed ' + bd;
            txtCol = dk() ? '#e2e8f0' : '#1f2937'; subCol = dk() ? '#94a3b8' : '#64748b';
            iconBg = dk() ? '#1e293b' : '#f1f5f9';
        } else {
            wrapBg = dk() ? '#1e293b' : '#f8fafc';
            wrapBorder = '1px solid ' + (dk() ? '#334155' : '#e2e8f0');
            txtCol = dk() ? '#e2e8f0' : '#1f2937'; subCol = dk() ? '#94a3b8' : '#64748b';
            iconBg = dk() ? '#334155' : '#e2e8f0';
        }
        var h = '<div style="background:' + wrapBg + ';border:' + wrapBorder + ';border-radius:16px;padding:24px 20px;text-align:' + (s.textAlign || 'center') + '">';
        if (c.show_icon !== false) {
            h += '<div style="width:48px;height:48px;border-radius:50%;background:' + iconBg + ';display:inline-flex;align-items:center;justify-content:center;margin-bottom:12px">'
                + '<i class="fas ' + (c.icon || 'fa-lock') + '" style="font-size:20px;color:' + accent + '"></i></div>';
        }
        h += '<div style="font-weight:600;font-size:14px;color:' + txtCol + ';margin-bottom:8px">' + esc(c.gate_label || 'Inhalt wird freigeschaltet in:') + '</div>';
        if (mode === 'countdown') {
            h += '<div style="display:inline-flex;gap:8px;margin:8px 0">'
                + tBox(mm, 'Min', accent, variant) + '<span style="font-size:24px;font-weight:700;color:' + txtCol + ';opacity:.4;align-self:center">:</span>'
                + tBox(ss, 'Sek', accent, variant) + '</div>';
        } else if (mode === 'teaser') {
            h += '<p style="font-size:13px;color:' + subCol + ';margin:4px 0;line-height:1.5">' + esc(c.teaser_text || '') + '</p>';
        }
        var animLabel = anim === 'fade' ? 'Fade-in' : anim === 'slide' ? 'Slide' : 'Sofort';
        h += '<div style="margin-top:10px;display:inline-flex;gap:6px;flex-wrap:wrap;justify-content:center">'
            + bdg(animLabel, 'fa-magic', subCol) + bdg(mm + ':' + ss, 'fa-clock', subCol) + '</div>';
        h += '<div style="margin-top:16px;border-top:2px dashed ' + accent + ';padding-top:8px;font-size:11px;color:' + subCol + ';opacity:.6">'
            + '<i class="fas fa-arrow-down" style="margin-right:4px"></i> Nachfolgende Elemente werden nach Ablauf eingeblendet</div>';
        return h + '</div>';
    }

    function tBox(v, l, accent, variant) {
        var bg = variant === 'gradient' ? 'rgba(0,0,0,.2)' : (dk() ? '#334155' : '#fff');
        var col = variant === 'gradient' ? '#fff' : (dk() ? '#e2e8f0' : '#1f2937');
        var sh = variant === 'card' ? 'box-shadow:0 1px 3px rgba(0,0,0,.08);' : '';
        return '<div style="background:' + bg + ';border-radius:10px;padding:10px 14px;min-width:56px;' + sh + '">'
            + '<div style="font-family:monospace;font-size:26px;font-weight:800;color:' + col + ';line-height:1.2">' + v + '</div>'
            + '<div style="font-size:9px;text-transform:uppercase;letter-spacing:1px;opacity:.5;color:' + col + ';margin-top:2px">' + l + '</div></div>';
    }
    function bdg(t, i, c) {
        return '<span style="font-size:10px;color:' + c + ';background:rgba(128,128,128,.1);padding:2px 8px;border-radius:4px">'
            + '<i class="fas ' + i + '" style="margin-right:3px"></i>' + t + '</span>';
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
        h += sliderF('Minuten', parseInt(c.delay_min) || 0, 0, 60, '', 'delay_min');
        h += sliderF('Sekunden', parseInt(c.delay_sec) || 0, 0, 59, '', 'delay_sec');
        var modes = [['countdown','Countdown','fa-clock'],['teaser','Teaser','fa-align-left'],['hidden','Versteckt','fa-eye-slash']];
        h += btnGroup('Anzeige-Modus', modes, c.display_mode || 'countdown', 'display_mode');
        if ((c.display_mode || 'countdown') === 'teaser') {
            h += '<div class="b-set-group"><label>Teaser-Text</label>'
                + '<textarea rows="2" onchange="LPBuilderSettings.updateEl(\'content\',\'teaser_text\',this.value)">' + esc(c.teaser_text || '') + '</textarea></div>';
        }
        h += '<div class="b-set-group"><label>Label-Text</label>'
            + '<input type="text" value="' + esc(c.gate_label || '') + '" onchange="LPBuilderSettings.updateEl(\'content\',\'gate_label\',this.value)"></div>';
        h += btnGroup('Animation', [['fade','Fade-in','fa-sun'],['slide','Slide','fa-arrow-down'],['none','Keine','fa-ban']], c.animation || 'fade', 'animation');
        h += btnGroup('Design', [['card','Karte','fa-square'],['gradient','Gradient','fa-palette'],['minimal','Minimal','fa-minus']], c.variant || 'card', 'variant');
        h += '<div class="b-set-group"><label style="display:flex;align-items:center;gap:8px;cursor:pointer">'
            + '<input type="checkbox" ' + (c.show_icon !== false ? 'checked' : '') + ' onchange="LPBuilderSettings.updateAndRefresh(\'content\',\'show_icon\',this.checked)" style="width:16px;height:16px;accent-color:var(--primary,#8b5cf6)"> Icon anzeigen</label></div>';
        if (c.show_icon !== false) {
            var icons = ['fa-lock','fa-hourglass-half','fa-clock','fa-shield-alt','fa-gem','fa-gift'];
            h += '<div class="b-set-group"><label>Icon</label><div style="display:flex;gap:6px;flex-wrap:wrap">';
            icons.forEach(function(ic) {
                var act = ic === (c.icon || 'fa-lock') ? 'background:var(--primary,#8b5cf6);color:#fff' : 'background:#f1f5f9;color:#64748b';
                h += '<button style="width:36px;height:36px;border:none;border-radius:8px;cursor:pointer;' + act + '" onclick="LPBuilderSettings.updateAndRefresh(\'content\',\'icon\',\'' + ic + '\')"><i class="fas ' + ic + '"></i></button>';
            });
            h += '</div></div>';
        }
        var acVal = s.accentColor || '#8b5cf6';
        h += '<div class="b-set-group"><label>Akzentfarbe</label><div style="display:flex;gap:6px;align-items:center">'
            + '<input type="color" value="' + acVal + '" style="width:44px;height:36px;flex-shrink:0" onchange="LPBuilderSettings.updateAndRefresh(\'styles\',\'accentColor\',this.value)">'
            + '<input type="text" value="' + esc(acVal) + '" style="flex:1" onchange="LPBuilderSettings.updateAndRefresh(\'styles\',\'accentColor\',this.value)">'
            + '</div></div>';
        panel.innerHTML = h;
    }

    function sliderF(label, val, min, max, unit, key) {
        var uid = 'cg-' + key + '-' + Math.random().toString(36).substr(2, 4);
        return '<div class="b-set-group"><label>' + label + ': <strong id="' + uid + '">' + val + unit + '</strong></label>'
            + '<input type="range" min="' + min + '" max="' + max + '" value="' + val + '" class="b-slider" '
            + 'oninput="document.getElementById(\'' + uid + '\').textContent=this.value+\'' + unit + '\';LPBuilderSettings.updateAndRefresh(\'content\',\'' + key + '\',+this.value)"></div>';
    }

    function btnGroup(label, items, cur, key) {
        var h = '<div class="b-set-group"><label>' + label + '</label><div style="display:flex;gap:5px">';
        items.forEach(function(m) {
            var act = m[0] === cur ? 'background:var(--primary,#8b5cf6);color:#fff;border-color:var(--primary,#8b5cf6)' : 'background:#f8fafc;color:#64748b;border-color:#e2e8f0';
            h += '<button style="flex:1;padding:8px 4px;border:1.5px solid;border-radius:8px;cursor:pointer;font-size:11px;font-weight:600;display:flex;flex-direction:column;align-items:center;gap:3px;' + act + '" onclick="LPBuilderSettings.updateAndRefresh(\'content\',\'' + key + '\',\'' + m[0] + '\')">'
                + '<i class="fas ' + m[2] + '" style="font-size:14px"></i>' + m[1] + '</button>';
        });
        return h + '</div></div>';
    }
})();
