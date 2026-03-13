/**
 * glulando.de — Counter Enhanced v1.0
 * Branchen-Presets, animated count up/down, variants, icons
 * Patch: overrides counter in Elements, Settings, Preview
 */
(function() {
    var E = window.LPBuilderElements;
    var S = window.LPBuilderSettings;
    var SV2 = window.LPBuilderSettingsV2;
    if (!E || !S || !SV2) return;

    /* ── Presets ── */
    var PRESETS = [
        { name:'Coaching', icon:'fa-graduation-cap', color:'#8b5cf6', items:[
            { number:'12847', suffix:'+', label:'Teilnehmer', icon:'fa-users', dir:'up' },
            { number:'98', suffix:'%', label:'Zufriedenheit', icon:'fa-heart', dir:'up' },
            { number:'50', suffix:'+', label:'Kurse', icon:'fa-play-circle', dir:'up' }
        ]},
        { name:'E-Commerce', icon:'fa-shopping-cart', color:'#3b82f6', items:[
            { number:'45320', suffix:'+', label:'Bestellungen', icon:'fa-box', dir:'up' },
            { number:'4.9', suffix:'/5', label:'Bewertung', icon:'fa-star', dir:'up' },
            { number:'24', suffix:'h', label:'Lieferzeit', icon:'fa-truck', dir:'down' }
        ]},
        { name:'SaaS', icon:'fa-cloud', color:'#06b6d4', items:[
            { number:'99.9', suffix:'%', label:'Uptime', icon:'fa-server', dir:'up' },
            { number:'3200', suffix:'+', label:'Unternehmen', icon:'fa-building', dir:'up' },
            { number:'0', suffix:'s', label:'Setup-Zeit', icon:'fa-bolt', dir:'down' }
        ]},
        { name:'Fitness', icon:'fa-dumbbell', color:'#ef4444', items:[
            { number:'8500', suffix:'+', label:'Transformationen', icon:'fa-fire', dir:'up' },
            { number:'95', suffix:'%', label:'Erfolgsquote', icon:'fa-trophy', dir:'up' },
            { number:'12', suffix:'', label:'Wochen Programm', icon:'fa-calendar', dir:'down' }
        ]},
        { name:'Finanzen', icon:'fa-chart-line', color:'#059669', items:[
            { number:'2.4', suffix:'Mio', label:'verwaltetes Kapital', icon:'fa-coins', dir:'up' },
            { number:'340', suffix:'+', label:'Mandanten', icon:'fa-user-tie', dir:'up' },
            { number:'15', suffix:'+', label:'Jahre Erfahrung', icon:'fa-award', dir:'up' }
        ]},
        { name:'Agentur', icon:'fa-rocket', color:'#f59e0b', items:[
            { number:'500', suffix:'+', label:'Projekte', icon:'fa-folder', dir:'up' },
            { number:'150', suffix:'%', label:'Avg. ROAS', icon:'fa-chart-bar', dir:'up' },
            { number:'48', suffix:'h', label:'Response-Zeit', icon:'fa-clock', dir:'down' }
        ]},
        { name:'Gesundheit', icon:'fa-heartbeat', color:'#ec4899', items:[
            { number:'25000', suffix:'+', label:'Patienten', icon:'fa-user-md', dir:'up' },
            { number:'4.8', suffix:'/5', label:'Bewertung', icon:'fa-star', dir:'up' },
            { number:'10', suffix:'min', label:'Wartezeit', icon:'fa-hourglass', dir:'down' }
        ]},
        { name:'Leer (eigene)', icon:'fa-plus-circle', color:'#64748b', items:[
            { number:'0', suffix:'+', label:'Zaehler 1', icon:'', dir:'up' },
            { number:'0', suffix:'%', label:'Zaehler 2', icon:'', dir:'up' },
            { number:'0', suffix:'', label:'Zaehler 3', icon:'', dir:'up' }
        ]}
    ];

    /* ── Override create ── */
    var _origCreate = E.create;
    E.create = function(type) {
        if (type === 'counter') {
            return {
                id: 'e_' + Math.random().toString(36).substr(2, 6),
                type: 'counter',
                content: {
                    variant: 'default',
                    animate: true,
                    duration: 2,
                    color: '#8b5cf6',
                    items: JSON.parse(JSON.stringify(PRESETS[0].items))
                },
                styles: {}
            };
        }
        return _origCreate(type);
    };

    /* ── Canvas Renderer (Editor) ── */
    var _origRender = E.render;
    E.render = function(el) {
        if (el.type === 'counter') return renderCounter(el.content || {});
        return _origRender(el);
    };

    function esc(s) { return String(s).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;'); }

    function renderCounter(c) {
        var items = c.items || [];
        var v = c.variant || 'default';
        var col = c.color || '#8b5cf6';
        var anim = c.animate !== false;
        var h = '';

        if (v === 'cards') {
            h = '<div style="display:flex;justify-content:center;gap:16px;flex-wrap:wrap;padding:20px 0">';
            items.forEach(function(it) {
                var dir = it.dir === 'down' ? '<i class="fas fa-arrow-down" style="font-size:9px;color:#ef4444;margin-left:4px"></i>' : '<i class="fas fa-arrow-up" style="font-size:9px;color:#10b981;margin-left:4px"></i>';
                h += '<div style="background:#f8fafc;border:1px solid #e2e8f0;border-radius:16px;padding:20px 24px;text-align:center;min-width:140px;flex:1;max-width:200px">';
                if (it.icon) h += '<div style="width:40px;height:40px;border-radius:50%;background:' + col + '15;display:flex;align-items:center;justify-content:center;margin:0 auto 10px"><i class="fas ' + esc(it.icon) + '" style="color:' + col + ';font-size:16px"></i></div>';
                h += '<div style="font-size:32px;font-weight:800;color:' + col + '">' + esc(it.number || '0') + esc(it.suffix || '') + (anim ? dir : '') + '</div>';
                h += '<div style="font-size:13px;color:#64748b;margin-top:4px">' + esc(it.label || '') + '</div></div>';
            });
            h += '</div>';
        } else if (v === 'minimal') {
            h = '<div style="display:flex;justify-content:center;gap:48px;flex-wrap:wrap;padding:20px 0">';
            items.forEach(function(it) {
                h += '<div style="text-align:center">';
                h += '<div style="font-size:40px;font-weight:800;color:' + col + ';line-height:1.1">' + esc(it.number || '0') + '<span style="font-size:24px">' + esc(it.suffix || '') + '</span></div>';
                h += '<div style="font-size:12px;color:#94a3b8;margin-top:4px;text-transform:uppercase;letter-spacing:1px">' + esc(it.label || '') + '</div></div>';
            });
            h += '</div>';
        } else if (v === 'banner') {
            h = '<div style="background:' + col + ';border-radius:12px;padding:20px;display:flex;justify-content:space-around;flex-wrap:wrap;gap:16px">';
            items.forEach(function(it) {
                h += '<div style="text-align:center;color:#fff">';
                if (it.icon) h += '<i class="fas ' + esc(it.icon) + '" style="font-size:20px;opacity:.7;margin-bottom:6px;display:block"></i>';
                h += '<div style="font-size:32px;font-weight:800">' + esc(it.number || '0') + esc(it.suffix || '') + '</div>';
                h += '<div style="font-size:12px;opacity:.8;margin-top:2px">' + esc(it.label || '') + '</div></div>';
            });
            h += '</div>';
        } else {
            h = '<div style="display:flex;justify-content:center;gap:40px;flex-wrap:wrap;padding:20px 0">';
            items.forEach(function(it) {
                h += '<div style="text-align:center">';
                if (it.icon) h += '<i class="fas ' + esc(it.icon) + '" style="color:' + col + ';font-size:20px;margin-bottom:6px;display:block"></i>';
                h += '<div style="font-size:36px;font-weight:800;color:' + col + '">' + esc(it.number || '0') + esc(it.suffix || '') + '</div>';
                h += '<div style="font-size:13px;color:#64748b">' + esc(it.label || '') + '</div></div>';
            });
            h += '</div>';
        }
        if (anim) h += '<div style="font-size:10px;color:#94a3b8;text-align:center;margin-top:2px"><i class="fas fa-magic" style="margin-right:3px"></i>Animiert beim Scrollen (' + (c.duration || 2) + 's)</div>';
        return h;
    }

    /* ── Settings Panel ── */
    var _prevShow = S.showElement;
    S.showElement = function(el, si, ci, ei) {
        if (el.type !== 'counter') return _prevShow(el, si, ci, ei);
        _prevShow(el, si, ci, ei);
        SV2._cntCur = { si: si, ci: ci, ei: ei, el: el };
        var settings = document.getElementById('builder-settings');
        var panel = settings && settings.querySelector('.b-set-body');
        var hdr = settings && settings.querySelector('.b-set-header');
        if (hdr) hdr.innerHTML = '<i class="fas fa-sort-numeric-up"></i> Counter <button onclick="document.getElementById(\'builder-settings\').classList.remove(\'open\')"><i class="fas fa-times"></i></button>';
        if (panel) panel.innerHTML = buildCounterPanel(el.content || {});
        if (settings) settings.classList.add('open');
    };

    function buildCounterPanel(c) {
        var items = c.items || [];
        var v = c.variant || 'default';
        var col = c.color || '#8b5cf6';

        // Presets
        var h = '<div class="b-set-group"><label><i class="fas fa-magic" style="margin-right:4px;color:#8b5cf6"></i>Branchen-Vorlagen</label>'
            + '<div style="display:grid;grid-template-columns:1fr 1fr;gap:6px">';
        PRESETS.forEach(function(pr, i) {
            h += '<div onclick="LPBuilderSettingsV2.applyCounterPreset(' + i + ')" style="cursor:pointer;border:1px solid #e2e8f0;border-radius:8px;padding:10px;text-align:center;transition:all .15s;background:#fff" onmouseover="this.style.borderColor=\'' + pr.color + '\';this.style.background=\'' + pr.color + '08\'" onmouseout="this.style.borderColor=\'#e2e8f0\';this.style.background=\'#fff\'">'
                + '<i class="fas ' + pr.icon + '" style="font-size:18px;color:' + pr.color + ';display:block;margin-bottom:4px"></i>'
                + '<span style="font-size:11px;font-weight:600;color:#374151">' + pr.name + '</span></div>';
        });
        h += '</div></div><hr style="border:none;border-top:1px solid #e2e8f0;margin:12px 0">';

        // Variant + color
        h += '<div class="b-set-group"><label>Darstellung</label><select onchange="LPBuilderSettings.updateAndRefresh(\'content\',\'variant\',this.value)">'
            + [['default','Standard'],['cards','Karten'],['minimal','Minimal'],['banner','Banner (farbig)']].map(function(o) { return '<option value="' + o[0] + '"' + (o[0] === v ? ' selected' : '') + '>' + o[1] + '</option>'; }).join('')
            + '</select></div>';
        h += '<div class="b-set-group"><label>Farbe</label><div style="display:flex;gap:6px"><input type="color" value="' + (col) + '" style="width:44px;height:36px" onchange="LPBuilderSettings.updateAndRefresh(\'content\',\'color\',this.value)"><input type="text" value="' + esc(col) + '" style="flex:1" onchange="LPBuilderSettings.updateAndRefresh(\'content\',\'color\',this.value)"></div></div>';

        // Animation
        h += '<div class="b-set-group"><label style="display:flex;align-items:center;gap:8px"><input type="checkbox" ' + (c.animate !== false ? 'checked' : '') + ' onchange="LPBuilderSettings.updateAndRefresh(\'content\',\'animate\',this.checked)"> Animiert hochzaehlen</label></div>';
        if (c.animate !== false) {
            h += '<div class="b-set-group"><label>Dauer: <strong>' + (c.duration || 2) + '</strong>s</label>'
                + '<input type="range" min="0.5" max="5" step="0.5" value="' + (c.duration || 2) + '" oninput="this.previousElementSibling.querySelector(\'strong\').textContent=this.value;LPBuilderSettings.updateEl(\'content\',\'duration\',+this.value)"></div>';
        }

        // Items
        h += '<div class="b-set-group"><label>Zaehler (' + items.length + ')</label>';
        items.forEach(function(it, i) {
            var dirUp = (it.dir || 'up') === 'up';
            h += '<div style="border:1px solid #e2e8f0;border-radius:8px;padding:8px;margin-bottom:6px">'
                + '<div style="display:flex;gap:4px;margin-bottom:4px">'
                + '<input type="text" value="' + esc(it.number || '') + '" placeholder="Zahl" style="width:70px" onchange="LPBuilderSettingsV2.updateCntItem(' + i + ',\'number\',this.value)">'
                + '<input type="text" value="' + esc(it.suffix || '') + '" placeholder="+" style="width:40px" onchange="LPBuilderSettingsV2.updateCntItem(' + i + ',\'suffix\',this.value)">'
                + '<input type="text" value="' + esc(it.label || '') + '" placeholder="Label" style="flex:1" onchange="LPBuilderSettingsV2.updateCntItem(' + i + ',\'label\',this.value)">'
                + '<button onclick="LPBuilderSettingsV2.removeCntItem(' + i + ')" style="color:#ef4444;background:none;border:none;cursor:pointer;padding:4px"><i class="fas fa-times"></i></button></div>'
                + '<div style="display:flex;gap:4px;align-items:center">'
                + '<input type="text" value="' + esc(it.icon || '') + '" placeholder="fa-icon" style="width:90px;font-size:12px" onchange="LPBuilderSettingsV2.updateCntItem(' + i + ',\'icon\',this.value)">'
                + '<select style="font-size:12px;flex:1" onchange="LPBuilderSettingsV2.updateCntItem(' + i + ',\'dir\',this.value)">'
                + '<option value="up"' + (dirUp ? ' selected' : '') + '>\u2191 Hochzaehlen</option>'
                + '<option value="down"' + (!dirUp ? ' selected' : '') + '>\u2193 Runterzaehlen</option>'
                + '</select></div></div>';
        });
        h += '<button class="b-set-btn-sm" onclick="LPBuilderSettingsV2.addCntItem()"><i class="fas fa-plus"></i> Zaehler</button></div>';
        h += '<div class="b-set-group"><p class="b-set-hint"><i class="fas fa-info-circle" style="margin-right:4px"></i>Icons: fa-users, fa-heart, fa-star, fa-fire, fa-trophy, fa-bolt, fa-clock, fa-coins, fa-building, fa-chart-bar</p></div>';
        return h;
    }

    /* ── Settings Actions ── */
    function getCntEl() {
        var c = SV2._cntCur || S._cur; if (!c) return null;
        var d = LPBuilder.getData();
        return d.sections[c.si] && d.sections[c.si].columns[c.ci] && d.sections[c.si].columns[c.ci].elements[c.ei];
    }
    function cntRefresh() {
        var c = SV2._cntCur || S._cur; if (!c) return;
        LPBuilder.render();
        S.showElement(c.el, c.si, c.ci, c.ei);
    }

    SV2.applyCounterPreset = function(i) {
        var el = getCntEl(); if (!el) return;
        var pr = PRESETS[i]; if (!pr) return;
        el.content.items = JSON.parse(JSON.stringify(pr.items));
        el.content.color = pr.color;
        cntRefresh();
    };
    SV2.updateCntItem = function(i, k, v) {
        var el = getCntEl(); if (!el || !el.content.items[i]) return;
        el.content.items[i][k] = v; cntRefresh();
    };
    SV2.addCntItem = function() {
        var el = getCntEl(); if (!el) return;
        if (!el.content.items) el.content.items = [];
        el.content.items.push({ number: '0', suffix: '+', label: 'Neu', icon: '', dir: 'up' });
        cntRefresh();
    };
    SV2.removeCntItem = function(i) {
        var el = getCntEl(); if (!el) return;
        el.content.items.splice(i, 1); cntRefresh();
    };

    /* ── Export for preview ── */
    window.__lpCounterRender = renderCounter;
})();
