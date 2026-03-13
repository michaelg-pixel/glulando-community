/**
 * glulando.de — Logo Bar Enhanced v1.0
 * Vordefinierte Logo-Presets nach Branche + eigene Bild-URLs
 * Patch: Ueberschreibt logo_bar in Elements, Settings, Preview
 */
(function() {
    var E = window.LPBuilderElements;
    var S = window.LPBuilderSettings;
    var SV2 = window.LPBuilderSettingsV2;
    if (!E || !S || !SV2) return;

    /* ── Presets ── */
    var LOGO_PRESETS = [
        { name: 'Medien DE', icon: 'fa-newspaper', logos: [
            { label:'SPIEGEL' },{ label:'FOCUS' },{ label:'BILD' },{ label:'Stern' },{ label:'FAZ' }
        ]},
        { name: 'Business', icon: 'fa-briefcase', logos: [
            { label:'Handelsblatt' },{ label:'Manager Magazin' },{ label:'Wirtschaftswoche' },{ label:'Capital' }
        ]},
        { name: 'Tech / Startups', icon: 'fa-rocket', logos: [
            { label:'TechCrunch' },{ label:'Wired' },{ label:'t3n' },{ label:'Gruenderszene' },{ label:'ProductHunt' }
        ]},
        { name: 'Coaching', icon: 'fa-graduation-cap', logos: [
            { label:'ProvenExpert' },{ label:'Trustpilot' },{ label:'Google Reviews' },{ label:'eKomi' }
        ]},
        { name: 'Fitness', icon: 'fa-dumbbell', logos: [
            { label:"Men's Health" },{ label:'FitForFun' },{ label:'Shape' },{ label:'EatSmarter' }
        ]},
        { name: 'Finanzen', icon: 'fa-chart-line', logos: [
            { label:'Forbes' },{ label:'Bloomberg' },{ label:'Finanzen.net' },{ label:'Boerse Online' }
        ]},
        { name: 'TV / Radio', icon: 'fa-tv', logos: [
            { label:'ARD' },{ label:'ZDF' },{ label:'RTL' },{ label:'ProSieben' },{ label:'SAT.1' }
        ]},
        { name: 'Leer (eigene)', icon: 'fa-plus-circle', logos: [
            { label:'Logo 1' },{ label:'Logo 2' },{ label:'Logo 3' },{ label:'Logo 4' }
        ]}
    ];

    /* ── Override create default ── */
    var _origCreate = E.create;
    E.create = function(type) {
        if (type === 'logo_bar') {
            return {
                id: 'e_' + Math.random().toString(36).substr(2, 6),
                type: 'logo_bar',
                content: {
                    headline: 'Bekannt aus',
                    variant: 'default',
                    logos: [
                        { label: 'SPIEGEL', src: '' },
                        { label: 'FOCUS', src: '' },
                        { label: 'Handelsblatt', src: '' },
                        { label: 'Forbes', src: '' }
                    ]
                },
                styles: {}
            };
        }
        return _origCreate(type);
    };

    /* ── Normalize: alte string-logos → objects ── */
    function normLogos(logos) {
        if (!logos || !logos.length) return [];
        return logos.map(function(l) {
            if (typeof l === 'string') return { label: l, src: '' };
            return l;
        });
    }

    /* ── Canvas Renderer (Editor) ── */
    var _origRender = E.render;
    E.render = function(el) {
        if (el.type === 'logo_bar') return renderLogoBar(el.content || {});
        return _origRender(el);
    };

    function renderLogoBar(c) {
        var logos = normLogos(c.logos || []);
        var v = c.variant || 'default';
        var filter = v === 'grayscale' ? 'filter:grayscale(1);opacity:.6;' : v === 'dark' ? 'filter:brightness(0);opacity:.5;' : 'opacity:.6;';
        var h = '<div style="text-align:center;padding:16px 0">';
        if (c.headline) h += '<div style="font-size:12px;text-transform:uppercase;letter-spacing:2px;color:#94a3b8;margin-bottom:12px">' + esc(c.headline) + '</div>';
        h += '<div style="display:flex;justify-content:center;align-items:center;gap:24px;flex-wrap:wrap">';
        logos.forEach(function(l) {
            if (l.src) {
                h += '<img src="' + esc(l.src) + '" alt="' + esc(l.label || '') + '" style="height:32px;max-width:120px;object-fit:contain;' + filter + '">';
            } else {
                h += '<div style="background:#f1f5f9;border-radius:8px;padding:10px 20px;font-size:14px;font-weight:700;color:#64748b;' + filter + '">' + esc(l.label || '') + '</div>';
            }
        });
        h += '</div></div>';
        return h;
    }

    /* ── Settings Panel ── */
    var _origShowEl = S.showElement;
    var _prevShow = S.showElement;
    // Hook into showElement chain — check if already patched by settings-v2
    S.showElement = function(el, si, ci, ei) {
        if (el.type !== 'logo_bar') return _prevShow(el, si, ci, ei);
        _prevShow(el, si, ci, ei);
        SV2._lbCur = { si: si, ci: ci, ei: ei, el: el };
        var settings = document.getElementById('builder-settings');
        var panel = settings && settings.querySelector('.b-set-body');
        var hdr = settings && settings.querySelector('.b-set-header');
        if (hdr) hdr.innerHTML = '<i class="fas fa-images"></i> Logo-Leiste <button onclick="document.getElementById(\'builder-settings\').classList.remove(\'open\')"><i class="fas fa-times"></i></button>';
        if (panel) panel.innerHTML = buildLogoPanel(el.content || {});
        if (settings) settings.classList.add('open');
    };

    function esc(s) { return String(s).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;'); }

    function buildLogoPanel(c) {
        var logos = normLogos(c.logos || []);
        var v = c.variant || 'default';

        // Presets grid
        var h = '<div class="b-set-group"><label><i class="fas fa-magic" style="margin-right:4px;color:#8b5cf6"></i>Branchen-Vorlagen</label>'
            + '<div style="display:grid;grid-template-columns:1fr 1fr;gap:6px">';
        LOGO_PRESETS.forEach(function(pr, i) {
            h += '<div onclick="LPBuilderSettingsV2.applyLogoPreset(' + i + ')" style="cursor:pointer;border:1px solid #e2e8f0;border-radius:8px;padding:10px;text-align:center;transition:all .15s;background:#fff" onmouseover="this.style.borderColor=\'#8b5cf6\';this.style.background=\'#f5f3ff\'" onmouseout="this.style.borderColor=\'#e2e8f0\';this.style.background=\'#fff\'">'
                + '<i class="fas ' + pr.icon + '" style="font-size:18px;color:#8b5cf6;display:block;margin-bottom:4px"></i>'
                + '<span style="font-size:11px;font-weight:600;color:#374151">' + pr.name + '</span>'
                + '</div>';
        });
        h += '</div></div>';

        h += '<hr style="border:none;border-top:1px solid #e2e8f0;margin:12px 0">';

        // Headline
        h += '<div class="b-set-group"><label>Headline</label><input type="text" value="' + esc(c.headline || '') + '" onchange="LPBuilderSettings.updateEl(\'content\',\'headline\',this.value)"></div>';

        // Variant
        h += '<div class="b-set-group"><label>Darstellung</label><select onchange="LPBuilderSettings.updateAndRefresh(\'content\',\'variant\',this.value)">'
            + '<option value="default"' + (v === 'default' ? ' selected' : '') + '>Standard</option>'
            + '<option value="grayscale"' + (v === 'grayscale' ? ' selected' : '') + '>Graustufen</option>'
            + '<option value="dark"' + (v === 'dark' ? ' selected' : '') + '>Dunkel</option>'
            + '</select></div>';

        // Individual logos
        h += '<div class="b-set-group"><label>Logos (' + logos.length + ')</label>';
        logos.forEach(function(l, i) {
            h += '<div style="border:1px solid #e2e8f0;border-radius:8px;padding:8px;margin-bottom:6px">'
                + '<div style="display:flex;gap:4px;margin-bottom:4px">'
                + '<input type="text" value="' + esc(l.label || '') + '" placeholder="Name" style="flex:1" onchange="LPBuilderSettingsV2.updateLogo(' + i + ',\'label\',this.value)">'
                + '<button onclick="LPBuilderSettingsV2.removeLogo(' + i + ')" style="color:#ef4444;background:none;border:none;cursor:pointer;padding:4px"><i class="fas fa-times"></i></button>'
                + '</div>'
                + '<input type="text" value="' + esc(l.src || '') + '" placeholder="Bild-URL (optional)" style="font-size:12px" onchange="LPBuilderSettingsV2.updateLogo(' + i + ',\'src\',this.value)">'
                + (l.src ? '<img src="' + esc(l.src) + '" style="height:24px;margin-top:4px;object-fit:contain">' : '')
                + '</div>';
        });
        h += '<button class="b-set-btn-sm" onclick="LPBuilderSettingsV2.addLogo()"><i class="fas fa-plus"></i> Logo</button></div>';

        h += '<div class="b-set-group"><p class="b-set-hint"><i class="fas fa-info-circle" style="margin-right:4px"></i>Tipp: Lade Logos als PNG/SVG hoch und fuege die URL ein. Ohne URL wird der Name als Text angezeigt.</p></div>';
        return h;
    }

    /* ── Settings Actions ── */
    function getLbEl() {
        var c = SV2._lbCur || S._cur; if (!c) return null;
        var d = LPBuilder.getData();
        return d.sections[c.si] && d.sections[c.si].columns[c.ci] && d.sections[c.si].columns[c.ci].elements[c.ei];
    }
    function lbRefresh() {
        var c = SV2._lbCur || S._cur; if (!c) return;
        LPBuilder.render();
        S.showElement(c.el, c.si, c.ci, c.ei);
    }

    SV2.applyLogoPreset = function(i) {
        var el = getLbEl(); if (!el) return;
        var pr = LOGO_PRESETS[i]; if (!pr) return;
        el.content.logos = JSON.parse(JSON.stringify(pr.logos));
        lbRefresh();
    };
    SV2.updateLogo = function(i, k, v) {
        var el = getLbEl(); if (!el) return;
        el.content.logos = normLogos(el.content.logos || []);
        if (el.content.logos[i]) { el.content.logos[i][k] = v; lbRefresh(); }
    };
    SV2.addLogo = function() {
        var el = getLbEl(); if (!el) return;
        el.content.logos = normLogos(el.content.logos || []);
        el.content.logos.push({ label: 'Neues Logo', src: '' });
        lbRefresh();
    };
    SV2.removeLogo = function(i) {
        var el = getLbEl(); if (!el) return;
        el.content.logos = normLogos(el.content.logos || []);
        el.content.logos.splice(i, 1);
        lbRefresh();
    };

    /* ── Export for preview ── */
    window.__lpLogoBarRender = function(c) { return renderLogoBar(c); };
})();
