/**
 * glulando.de — Cookie Banner V2 v1.3
 * v1.3: replace redundant reject-all with DSGVO settings button
 * v1.2: working toggles, reject color editable, single icon fix
 */
(function() {
'use strict';

var COOKIE_DEFAULTS = {
    variant: 'modern_bar',
    text: 'Wir verwenden Cookies, um dir die bestmoegliche Erfahrung auf unserer Website zu bieten.',
    btn_accept: 'Alle akzeptieren',
    btn_decline: 'Ablehnen',
    btn_settings: 'Einstellungen',
    show_settings_btn: true,
    position: 'bottom',
    link_url: '/datenschutz',
    link_text: 'Datenschutzerklaerung',
    bg_color: '',
    btn_accept_color: '#10b981',
    btn_decline_color: '',
    btn_settings_color: '',
    overlay: false,
    icon: true
};

var _origCreate = window.LPBuilderElements.create;
window.LPBuilderElements.create = function(type) {
    if (type === 'cookie_banner') {
        return { id: 'e_' + Math.random().toString(36).substr(2, 6), type: 'cookie_banner',
            content: JSON.parse(JSON.stringify(COOKIE_DEFAULTS)), styles: {} };
    }
    return _origCreate(type);
};

function E(s) { var d = document.createElement('div'); d.textContent = String(s); return d.innerHTML; }

function renderCookie(c) {
    var v = c.variant || 'modern_bar';
    var fn = VARIANTS[v] || VARIANTS.modern_bar;
    return fn(c);
}

function btnAccept(c) {
    var bg = c.btn_accept_color || '#10b981';
    return '<span style="background:' + bg + ';color:#fff;padding:10px 20px;border-radius:8px;font-weight:600;font-size:13px;cursor:pointer;white-space:nowrap;display:inline-block">' + E(c.btn_accept || 'Alle akzeptieren') + '</span>';
}
function btnSettings(c) {
    var bg = c.btn_settings_color || '';
    var s = bg ? 'background:' + bg + ';color:#fff;' : 'background:transparent;color:inherit;border:1px solid rgba(148,163,184,.4);';
    return '<span style="' + s + 'padding:10px 20px;border-radius:8px;font-weight:600;font-size:13px;cursor:pointer;white-space:nowrap;display:inline-flex;align-items:center;gap:6px"><i class="fas fa-cog" style="font-size:12px"></i>' + E(c.btn_settings || 'Einstellungen') + '</span>';
}
function btnDecline(c) {
    var bg = c.btn_decline_color || '';
    var s = bg ? 'background:' + bg + ';color:#fff;' : 'background:#475569;color:#fff;';
    return '<span style="' + s + 'padding:10px 20px;border-radius:8px;font-weight:600;font-size:13px;cursor:pointer;white-space:nowrap;display:inline-block">' + E(c.btn_decline || 'Ablehnen') + '</span>';
}
function btnGroup(c) { return btnSettings(c) + btnDecline(c) + btnAccept(c); }
function linkDs(c) {
    return '<a href="' + E(c.link_url || '#') + '" style="color:inherit;opacity:.6;text-decoration:underline;font-size:12px" target="_blank">' + E(c.link_text || 'Datenschutz') + '</a>';
}
function cookieIcon() {
    return '<i class="fas fa-cookie-bite" style="font-size:24px;color:#f59e0b;flex-shrink:0"></i>';
}

/* Working toggle switch HTML */
function toggleSwitch(checked, disabled) {
    var bg = checked ? '#10b981' : '#d1d5db';
    var cur = disabled ? 'default' : 'pointer';
    var chk = checked ? ' checked' : '';
    var dis = disabled ? ' disabled' : '';
    return '<label style="position:relative;display:inline-block;width:44px;height:24px;flex-shrink:0">'
        + '<input type="checkbox"' + chk + dis + ' style="opacity:0;width:0;height:0;position:absolute"'
        + ' onchange="this.parentElement.querySelector(\'.cb-slider\').style.background=this.checked?\'#10b981\':\'#d1d5db\';this.parentElement.querySelector(\'.cb-knob\').style.transform=this.checked?\'translateX(20px)\':\'translateX(0)\'">'
        + '<span class="cb-slider" style="position:absolute;inset:0;background:' + bg + ';border-radius:24px;cursor:' + cur + ';transition:background .2s"></span>'
        + '<span class="cb-knob" style="position:absolute;left:2px;top:2px;width:20px;height:20px;background:#fff;border-radius:50%;transition:transform .2s;box-shadow:0 1px 3px rgba(0,0,0,.2);transform:' + (checked ? 'translateX(20px)' : 'translateX(0)') + '"></span>'
        + '</label>';
}

var VARIANTS = {
    modern_bar: function(c) {
        var bg = c.bg_color || '#1e293b';
        return '<div style="background:' + bg + ';border-radius:14px;padding:18px 24px;color:#e2e8f0;display:flex;align-items:center;gap:16px;flex-wrap:wrap">'
            + (c.icon !== false ? cookieIcon() : '')
            + '<div style="flex:1;min-width:200px;font-size:13px;line-height:1.6">' + E(c.text || '') + ' ' + linkDs(c) + '</div>'
            + '<div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center">' + btnGroup(c) + '</div></div>';
    },
    floating_card: function(c) {
        var bg = c.bg_color || '#ffffff';
        var txt = bg === '#ffffff' || bg === '#fff' || !c.bg_color ? '#1f2937' : '#e2e8f0';
        return '<div style="background:' + bg + ';border-radius:20px;padding:28px;max-width:440px;margin:0 auto;box-shadow:0 20px 60px rgba(0,0,0,.15);color:' + txt + ';text-align:center">'
            + (c.icon !== false ? '<div style="margin-bottom:12px">' + cookieIcon() + '</div>' : '')
            + '<div style="font-weight:700;font-size:17px;margin-bottom:8px">Cookie-Einstellungen</div>'
            + '<div style="font-size:13px;line-height:1.6;opacity:.8;margin-bottom:16px">' + E(c.text || '') + ' ' + linkDs(c) + '</div>'
            + '<div style="display:flex;flex-direction:column;gap:8px">' + btnAccept(c) + btnDecline(c) + btnSettings(c) + '</div></div>';
    },
    glass: function(c) {
        var bg = c.bg_color || 'rgba(30,41,59,0.85)';
        return '<div style="background:' + bg + ';backdrop-filter:blur(16px);-webkit-backdrop-filter:blur(16px);border-radius:16px;padding:20px 24px;color:#f1f5f9;display:flex;align-items:center;gap:16px;flex-wrap:wrap;border:1px solid rgba(255,255,255,.1)">'
            + (c.icon !== false ? cookieIcon() : '')
            + '<div style="flex:1;min-width:200px;font-size:13px;line-height:1.6">' + E(c.text || '') + ' ' + linkDs(c) + '</div>'
            + '<div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center">' + btnGroup(c) + '</div></div>';
    },
    minimal_toast: function(c) {
        var bg = c.bg_color || '#ffffff';
        var txt = bg === '#ffffff' || bg === '#fff' || !c.bg_color ? '#374151' : '#e2e8f0';
        return '<div style="background:' + bg + ';border-radius:16px;padding:20px;max-width:420px;box-shadow:0 8px 30px rgba(0,0,0,.12);color:' + txt + ';border:1px solid rgba(0,0,0,.06)">'
            + '<div style="display:flex;align-items:start;gap:12px;margin-bottom:14px">'
            + (c.icon !== false ? '<span style="font-size:20px;flex-shrink:0">\ud83c\udf6a</span>' : '')
            + '<div style="font-size:13px;line-height:1.6">' + E(c.text || '') + ' ' + linkDs(c) + '</div></div>'
            + '<div style="display:flex;gap:8px;flex-wrap:wrap">' + btnGroup(c) + '</div></div>';
    },
    full_banner: function(c) {
        var bg = c.bg_color || '#f8fafc';
        var txt = bg === '#f8fafc' || bg === '#ffffff' || bg === '#fff' || !c.bg_color ? '#1f2937' : '#e2e8f0';
        return '<div style="background:' + bg + ';padding:16px 24px;color:' + txt + ';display:flex;align-items:center;justify-content:space-between;gap:16px;flex-wrap:wrap;border-top:1px solid rgba(0,0,0,.08)">'
            + '<div style="display:flex;align-items:center;gap:10px;flex:1;min-width:200px">'
            + (c.icon !== false ? '<span style="font-size:18px">\ud83c\udf6a</span>' : '')
            + '<span style="font-size:13px;line-height:1.5">' + E(c.text || '') + ' ' + linkDs(c) + '</span></div>'
            + '<div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center">' + btnGroup(c) + '</div></div>';
    },
    dsgvo_detail: function(c) {
        var bg = c.bg_color || '#ffffff';
        var txt = !c.bg_color || bg === '#ffffff' || bg === '#fff' ? '#1f2937' : '#e2e8f0';
        var bd = txt === '#1f2937' ? '#e5e7eb' : 'rgba(255,255,255,.15)';
        var cats = [
            ['Notwendig', 'Fuer die Grundfunktion der Website erforderlich.', true, true],
            ['Statistik', 'Hilft uns, die Nutzung der Website zu verstehen.', false, false],
            ['Marketing', 'Ermoeglicht personalisierte Werbung.', false, false]
        ];
        var catHtml = cats.map(function(cat) {
            var lock = cat[3] ? ' <span style="font-size:10px;opacity:.5">(Pflicht)</span>' : '';
            return '<div style="display:flex;align-items:center;justify-content:space-between;padding:12px 0;border-bottom:1px solid ' + bd + '">'
                + '<div><div style="font-weight:600;font-size:14px">' + cat[0] + lock + '</div>'
                + '<div style="font-size:12px;opacity:.6;margin-top:2px">' + cat[1] + '</div></div>'
                + toggleSwitch(cat[2], cat[3]) + '</div>';
        }).join('');
        var saveBg = c.btn_decline_color || '#475569';
        return '<div style="background:' + bg + ';border-radius:20px;padding:28px;max-width:460px;margin:0 auto;box-shadow:0 20px 60px rgba(0,0,0,.15);color:' + txt + '">'
            + (c.icon !== false ? '<div style="text-align:center;margin-bottom:12px">' + cookieIcon() + '</div>' : '')
            + '<div style="font-weight:700;font-size:18px;text-align:center;margin-bottom:6px">Cookie-Einstellungen</div>'
            + '<div style="font-size:13px;line-height:1.6;opacity:.8;text-align:center;margin-bottom:16px">' + E(c.text || '') + ' ' + linkDs(c) + '</div>'
            + '<div style="margin-bottom:20px">' + catHtml + '</div>'
            + '<div style="display:flex;gap:8px">'
            + '<span style="background:' + saveBg + ';color:#fff;padding:10px 20px;border-radius:8px;font-weight:600;font-size:13px;cursor:pointer;white-space:nowrap;display:inline-block;flex:1;text-align:center">Auswahl speichern</span>'
            + btnAccept(c) + '</div></div>';
    }
};

/* Patch builder renderer */
var _origRender = window.LPBuilderElements.render;
window.LPBuilderElements.render = function(el) {
    if (el.type === 'cookie_banner') return renderCookie(el.content || {});
    return _origRender(el);
};

/* Patch preview renderer */
if (window.__lpPreviewExt) {
    window.__lpPreviewExt.cookie_banner = function(c) { return renderCookie(c); };
}

/* Patch settings panel */
var S = window.LPBuilderSettings;
if (S) {
    (function patchPanel() {
        if (!S.showElement.__cbPatched) {
            var _s2 = S.showElement;
            S.showElement = function(el, si, ci, ei) {
                _s2.call(S, el, si, ci, ei);
                if (el.type === 'cookie_banner') {
                    S._cur = { si: si, ci: ci, ei: ei, el: el };
                    var settings = document.getElementById('builder-settings');
                    var panel = settings && settings.querySelector('.b-set-body');
                    if (panel) panel.innerHTML = cookieSettingsPanel(el.content || {});
                    if (settings) settings.classList.add('open');
                }
            };
            S.showElement.__cbPatched = true;
        }
    })();
}

var VARIANT_OPTS = [
    ['modern_bar', 'Moderner Balken'],
    ['floating_card', 'Floating Card'],
    ['glass', 'Glassmorphism'],
    ['minimal_toast', 'Mini Toast'],
    ['full_banner', 'Full-Width Banner'],
    ['dsgvo_detail', 'DSGVO Detail (Kategorien)']
];

function esc(s) { return String(s).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;'); }

function cookieSettingsPanel(c) {
    var h = '<div class="b-set-group"><label><i class="fas fa-magic" style="margin-right:4px;color:#8b5cf6"></i>Design-Vorlage</label>'
        + '<div style="display:grid;grid-template-columns:1fr 1fr;gap:6px">';
    var icons = { modern_bar:'fa-minus', floating_card:'fa-square', glass:'fa-snowflake',
        minimal_toast:'fa-comment', full_banner:'fa-arrows-alt-h', dsgvo_detail:'fa-sliders-h' };
    VARIANT_OPTS.forEach(function(o) {
        var sel = (c.variant || 'modern_bar') === o[0];
        h += '<div onclick="LPBuilderCookieV2.setVariant(\'' + o[0] + '\')" style="cursor:pointer;border:2px solid ' + (sel ? '#8b5cf6' : '#e2e8f0') + ';border-radius:8px;padding:10px;text-align:center;background:' + (sel ? '#8b5cf610' : '#fff') + '">'
            + '<i class="fas ' + (icons[o[0]] || 'fa-cookie') + '" style="font-size:16px;color:' + (sel ? '#8b5cf6' : '#94a3b8') + ';display:block;margin-bottom:4px"></i>'
            + '<span style="font-size:11px;font-weight:600;color:#374151">' + o[1] + '</span></div>';
    });
    h += '</div></div><hr style="border:none;border-top:1px solid #e2e8f0;margin:12px 0">';

    h += '<div class="b-set-group"><label>Banner-Text</label><textarea rows="3" onchange="LPBuilderSettings.updateEl(\'content\',\'text\',this.value)">' + esc(c.text || '') + '</textarea></div>';

    /* Akzeptieren-Button */
    h += '<div class="b-set-group"><label><i class="fas fa-check-circle" style="color:#10b981;margin-right:4px"></i>Akzeptieren-Button</label>'
        + '<input type="text" value="' + esc(c.btn_accept || '') + '" onchange="LPBuilderSettings.updateEl(\'content\',\'btn_accept\',this.value)">'
        + '<div style="display:flex;gap:6px;margin-top:6px"><input type="color" value="' + (c.btn_accept_color || '#10b981') + '" style="width:44px;height:32px" onchange="LPBuilderCookieV2.toggle(\'btn_accept_color\',this.value)"><input type="text" value="' + esc(c.btn_accept_color || '') + '" style="flex:1;font-size:12px" onchange="LPBuilderCookieV2.toggle(\'btn_accept_color\',this.value)"></div></div>';

    /* Ablehnen-Button */
    h += '<div class="b-set-group"><label><i class="fas fa-ban" style="color:#475569;margin-right:4px"></i>Ablehnen-Button</label>'
        + '<input type="text" value="' + esc(c.btn_decline || '') + '" onchange="LPBuilderSettings.updateEl(\'content\',\'btn_decline\',this.value)">'
        + '<div style="display:flex;gap:6px;margin-top:6px"><input type="color" value="' + (c.btn_decline_color || '#475569') + '" style="width:44px;height:32px" onchange="LPBuilderCookieV2.toggle(\'btn_decline_color\',this.value)"><input type="text" value="' + esc(c.btn_decline_color || '') + '" style="flex:1;font-size:12px" onchange="LPBuilderCookieV2.toggle(\'btn_decline_color\',this.value)"></div></div>';

    /* Einstellungen-Button (DSGVO) */
    h += '<div class="b-set-group"><label><i class="fas fa-cog" style="color:#8b5cf6;margin-right:4px"></i>Einstellungen-Button (DSGVO)</label>'
        + '<input type="text" value="' + esc(c.btn_settings || 'Einstellungen') + '" onchange="LPBuilderSettings.updateEl(\'content\',\'btn_settings\',this.value)">'
        + '<div style="display:flex;gap:6px;margin-top:6px"><input type="color" value="' + (c.btn_settings_color || '#64748b') + '" style="width:44px;height:32px" onchange="LPBuilderCookieV2.toggle(\'btn_settings_color\',this.value)"><input type="text" value="' + esc(c.btn_settings_color || '') + '" style="flex:1;font-size:12px" onchange="LPBuilderCookieV2.toggle(\'btn_settings_color\',this.value)"></div></div>';

    h += '<hr style="border:none;border-top:1px solid #e2e8f0;margin:12px 0">';
    h += '<div class="b-set-group"><label>Datenschutz-URL</label><input type="text" value="' + esc(c.link_url || '') + '" onchange="LPBuilderSettings.updateEl(\'content\',\'link_url\',this.value)"></div>';
    h += '<div class="b-set-group"><label>Datenschutz-Linktext</label><input type="text" value="' + esc(c.link_text || '') + '" onchange="LPBuilderSettings.updateEl(\'content\',\'link_text\',this.value)"></div>';

    h += '<hr style="border:none;border-top:1px solid #e2e8f0;margin:12px 0">';
    h += '<div class="b-set-group"><label>Position</label><select onchange="LPBuilderCookieV2.toggle(\'position\',this.value)"><option value="bottom"' + (c.position === 'bottom' ? ' selected' : '') + '>Unten</option><option value="top"' + (c.position === 'top' ? ' selected' : '') + '>Oben</option><option value="center"' + (c.position === 'center' ? ' selected' : '') + '>Mitte / Overlay</option></select></div>';

    h += '<div class="b-set-group"><label>Hintergrundfarbe (leer = Standard)</label><div style="display:flex;gap:6px"><input type="color" value="' + (c.bg_color || '#1e293b') + '" style="width:44px;height:32px" onchange="LPBuilderCookieV2.toggle(\'bg_color\',this.value)"><input type="text" value="' + esc(c.bg_color || '') + '" style="flex:1;font-size:12px" onchange="LPBuilderCookieV2.toggle(\'bg_color\',this.value)"></div></div>';

    h += '<div class="b-set-group"><label style="display:flex;align-items:center;gap:8px"><input type="checkbox" ' + (c.icon !== false ? 'checked' : '') + ' onchange="LPBuilderCookieV2.toggle(\'icon\',this.checked)"> Cookie-Icon anzeigen</label></div>';

    return h;
}

window.LPBuilderCookieV2 = {
    setVariant: function(v) {
        var cur = S._cur; if (!cur) return;
        var d = LPBuilder.getData();
        var el = d.sections[cur.si] && d.sections[cur.si].columns[cur.ci] && d.sections[cur.si].columns[cur.ci].elements[cur.ei];
        if (!el) return;
        el.content.variant = v;
        LPBuilder.render();
        S.showElement(el, cur.si, cur.ci, cur.ei);
    },
    toggle: function(k, v) {
        var cur = S._cur; if (!cur) return;
        var d = LPBuilder.getData();
        var el = d.sections[cur.si] && d.sections[cur.si].columns[cur.ci] && d.sections[cur.si].columns[cur.ci].elements[cur.ei];
        if (!el) return;
        el.content[k] = v;
        LPBuilder.render();
        S.showElement(el, cur.si, cur.ci, cur.ei);
    }
};

})();
