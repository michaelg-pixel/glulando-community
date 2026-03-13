/**
 * glulando.de — Evergreen Timer V2 v1.0
 * Upgrade: Varianten, Layouts, Cookie-Persistenz, Label-Presets,
 * Tage-Support, Optin/Redirect nach Ablauf, Preview-Rendering
 */
(function() {
    var E = window.LPBuilderElements;
    var S = window.LPBuilderSettings;
    var SV2 = window.LPBuilderSettingsV2;
    if (!E || !S || !SV2) return;

    /* ── Label Presets ── */
    var LABEL_PRESETS = [
        { label:'Dein Angebot laeuft ab in:', icon:'fa-clock', color:'#dc2626' },
        { label:'Nur noch fuer kurze Zeit!', icon:'fa-fire', color:'#f59e0b' },
        { label:'Exklusiver Rabatt endet in:', icon:'fa-percent', color:'#8b5cf6' },
        { label:'Dein Platz wird reserviert fuer:', icon:'fa-user-lock', color:'#3b82f6' },
        { label:'Sonderpreis endet in:', icon:'fa-tag', color:'#059669' },
        { label:'Letzte Chance — Timer laeuft:', icon:'fa-exclamation-triangle', color:'#ef4444' }
    ];

    /* ── Override create ── */
    var _origCreate = E.create;
    E.create = function(type) {
        if (type === 'evergreen_timer') {
            return {
                id: 'e_' + Math.random().toString(36).substr(2, 6),
                type: 'evergreen_timer',
                content: {
                    variant: 'gradient', layout: 'default',
                    duration_days: 0, duration_hours: 2, duration_min: 0,
                    show_days: false,
                    label: 'Dein Angebot laeuft ab in:',
                    persistence: 'cookie', cookie_days: 7,
                    expired_action: 'text',
                    expired_text: 'Dieses Angebot ist leider abgelaufen.',
                    redirect_url: '',
                    optin_headline: 'Warte!', optin_subline: 'Sichere dir einen neuen Zugang:',
                    optin_btn_text: 'Jetzt sichern'
                },
                styles: {}
            };
        }
        return _origCreate(type);
    };

    /* ── Canvas Renderer (Editor) ── */
    var _origRender = E.render;
    E.render = function(el) {
        if (el.type === 'evergreen_timer') return renderEvergreen(el.content || {});
        return _origRender(el);
    };

    function esc(s) { return String(s).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;'); }

    function renderEvergreen(c) {
        var v = c.variant || 'gradient', lay = c.layout || 'default';
        var label = esc(c.label || 'Angebot laeuft ab in:');
        var sd = c.show_days;
        var wBg, dBg, tCol = '#fff', anim = '', lExtra = '';

        if (v === 'dark') { wBg = 'background:#1e293b'; dBg = '#334155'; }
        else if (v === 'gradient') { wBg = 'background:linear-gradient(135deg,#dc2626,#991b1b)'; dBg = 'rgba(0,0,0,.25)'; }
        else if (v === 'urgent') { wBg = 'background:linear-gradient(135deg,#f59e0b,#ef4444)'; dBg = 'rgba(0,0,0,.2)'; lExtra = 'text-transform:uppercase;letter-spacing:1px;font-weight:700;'; }
        else { wBg = 'border:1px solid #e2e8f0;color:#1f2937'; dBg = '#f1f5f9'; tCol = '#1f2937'; }

        var units = sd ? ['Tage','Std','Min','Sek'] : ['Std','Min','Sek'];
        var vals = sd
            ? [c.duration_days||0, c.duration_hours||2, c.duration_min||0, '00']
            : [c.duration_hours||2, c.duration_min||0, '00'];

        var persist = c.persistence === 'cookie'
            ? '<i class="fas fa-cookie" style="margin-right:3px"></i>Cookie ('+esc(c.cookie_days||7)+' Tage)'
            : '<i class="fas fa-window-maximize" style="margin-right:3px"></i>Session';

        var actionLabel = { hide:'Ausblenden', redirect:'Redirect', text:'Text', optin:'Opt-in' };
        var aLbl = actionLabel[c.expired_action||'text'] || 'Text';

        var digits;
        if (lay === 'inline') {
            digits = units.map(function(l, i) {
                var sep = i > 0 ? '<span style="opacity:.3;margin:0 2px">:</span>' : '';
                return sep + '<span style="font-family:monospace;font-weight:700;font-size:20px">'
                    + String(vals[i]).toString().padStart(2,'0') + '</span>'
                    + '<span style="font-size:10px;opacity:.5;margin-right:4px">' + l[0] + '</span>';
            }).join('');
            return '<div style="' + wBg + ';border-radius:10px;padding:12px 20px;display:flex;align-items:center;justify-content:center;gap:12px;flex-wrap:wrap;color:' + tCol + '">'
                + '<span style="font-size:13px;opacity:.7;' + lExtra + '">' + (v === 'urgent' ? '\u26a0 ' : '') + label + '</span>'
                + '<span style="display:flex;align-items:baseline;gap:2px">' + digits + '</span></div>'
                + metaBar(persist, aLbl);
        }

        digits = units.map(function(l, i) {
            return '<div><span style="display:inline-block;background:' + dBg + ';padding:8px 12px;border-radius:8px;font-family:monospace;font-size:24px;font-weight:700;min-width:48px">'
                + String(vals[i]).toString().padStart(2, '0')
                + '</span><div style="font-size:10px;opacity:.5;margin-top:4px">' + l + '</div></div>';
        }).join('<span style="font-size:24px;font-weight:700;opacity:.3;margin-top:6px">:</span>');

        return '<div style="' + wBg + ';border-radius:12px;padding:16px;text-align:center;color:' + tCol + '">'
            + '<div style="font-size:13px;opacity:.7;margin-bottom:8px;' + lExtra + '">'
            + (v === 'urgent' ? '\u26a0 ' : '') + label + '</div>'
            + '<div style="display:flex;justify-content:center;gap:8px;flex-wrap:wrap">' + digits + '</div>'
            + '</div>' + metaBar(persist, aLbl);
    }

    function metaBar(persist, action) {
        return '<div style="display:flex;justify-content:center;gap:16px;margin-top:4px;font-size:10px;color:#94a3b8">'
            + '<span>' + persist + '</span>'
            + '<span><i class="fas fa-hourglass-end" style="margin-right:3px"></i>Ablauf: ' + action + '</span>'
            + '</div>';
    }

    /* ── Settings Panel ── */
    var _prevShow = S.showElement;
    S.showElement = function(el, si, ci, ei) {
        if (el.type !== 'evergreen_timer') return _prevShow(el, si, ci, ei);
        _prevShow(el, si, ci, ei);
        SV2._egCur = { si: si, ci: ci, ei: ei, el: el };
        var settings = document.getElementById('builder-settings');
        var panel = settings && settings.querySelector('.b-set-body');
        var hdr = settings && settings.querySelector('.b-set-header');
        if (hdr) hdr.innerHTML = '<i class="fas fa-hourglass-half"></i> Evergreen-Timer <button onclick="document.getElementById(\'builder-settings\').classList.remove(\'open\')"><i class="fas fa-times"></i></button>';
        if (panel) panel.innerHTML = buildPanel(el.content || {});
        if (settings) settings.classList.add('open');
    };

    function buildPanel(c) {
        var h = '';
        /* Label Presets */
        h += '<div class="b-set-group"><label><i class="fas fa-magic" style="margin-right:4px;color:#8b5cf6"></i>Urgency-Vorlagen</label>'
            + '<div style="display:flex;flex-direction:column;gap:4px">';
        LABEL_PRESETS.forEach(function(p, i) {
            var sel = c.label === p.label;
            h += '<div onclick="LPBuilderSettingsV2.applyEgLabel(' + i + ')" style="cursor:pointer;padding:8px 10px;border:1px solid ' + (sel ? p.color : '#e2e8f0') + ';border-radius:8px;display:flex;align-items:center;gap:8px;transition:all .15s;background:' + (sel ? p.color + '08' : '#fff') + '" onmouseover="this.style.borderColor=\'' + p.color + '\'" onmouseout="this.style.borderColor=\'' + (sel ? p.color : '#e2e8f0') + '\'">'
                + '<i class="fas ' + p.icon + '" style="color:' + p.color + ';width:16px;text-align:center"></i>'
                + '<span style="font-size:12px;font-weight:' + (sel ? '700' : '400') + '">' + esc(p.label) + '</span></div>';
        });
        h += '</div></div><hr style="border:none;border-top:1px solid #e2e8f0;margin:12px 0">';
        h += grp('Label (eigener Text)', '<input type="text" value="' + esc(c.label || '') + '" onchange="LPBuilderSettings.updateAndRefresh(\'content\',\'label\',this.value)">');
        h += sel('Variante', c.variant || 'gradient', [['dark', 'Dark'], ['gradient', 'Rot Gradient'], ['urgent', 'Urgent (Orange)'], ['minimal', 'Minimal/Hell']], 'variant');
        h += sel('Layout', c.layout || 'default', [['default', 'Standard'], ['inline', 'Inline (kompakt)']], 'layout');
        h += '<div class="b-set-group"><label>Dauer</label><div style="display:flex;gap:6px">'
            + '<div style="flex:1"><input type="number" min="0" value="' + (c.duration_days || 0) + '" style="width:100%" onchange="LPBuilderSettings.updateAndRefresh(\'content\',\'duration_days\',+this.value)"><div style="font-size:10px;color:#94a3b8;text-align:center">Tage</div></div>'
            + '<div style="flex:1"><input type="number" min="0" max="23" value="' + (c.duration_hours || 2) + '" style="width:100%" onchange="LPBuilderSettings.updateAndRefresh(\'content\',\'duration_hours\',+this.value)"><div style="font-size:10px;color:#94a3b8;text-align:center">Std</div></div>'
            + '<div style="flex:1"><input type="number" min="0" max="59" value="' + (c.duration_min || 0) + '" style="width:100%" onchange="LPBuilderSettings.updateAndRefresh(\'content\',\'duration_min\',+this.value)"><div style="font-size:10px;color:#94a3b8;text-align:center">Min</div></div>'
            + '</div></div>';
        h += chk('Tage anzeigen', c.show_days, 'show_days');
        h += sel('Speicherung', c.persistence || 'cookie', [['cookie', 'Cookie (browserweit)'], ['session', 'Session (nur Tab)']], 'persistence');
        if ((c.persistence || 'cookie') === 'cookie') {
            h += grp('Cookie-Dauer (Tage)', '<input type="number" min="1" max="365" value="' + (c.cookie_days || 7) + '" onchange="LPBuilderSettings.updateAndRefresh(\'content\',\'cookie_days\',+this.value)">'
                + '<p class="b-set-hint">Besucher sieht gleichen Timer X Tage lang</p>');
        }
        h += sel('Nach Ablauf', c.expired_action || 'text', [
            ['text', 'Text anzeigen'], ['hide', 'Ausblenden'], ['redirect', 'Weiterleiten'], ['optin', 'E-Mail Opt-in']
        ], 'expired_action');
        if (c.expired_action === 'text' || !c.expired_action) {
            h += grp('Abgelaufen-Text', '<input type="text" value="' + esc(c.expired_text || '') + '" onchange="LPBuilderSettings.updateEl(\'content\',\'expired_text\',this.value)">');
        } else if (c.expired_action === 'redirect') {
            h += grp('Redirect-URL', '<input type="text" value="' + esc(c.redirect_url || '') + '" placeholder="https://..." onchange="LPBuilderSettings.updateEl(\'content\',\'redirect_url\',this.value)">');
        } else if (c.expired_action === 'optin') {
            h += grp('Headline', '<input type="text" value="' + esc(c.optin_headline || '') + '" onchange="LPBuilderSettings.updateEl(\'content\',\'optin_headline\',this.value)">');
            h += grp('Subline', '<input type="text" value="' + esc(c.optin_subline || '') + '" onchange="LPBuilderSettings.updateEl(\'content\',\'optin_subline\',this.value)">');
            h += grp('Button-Text', '<input type="text" value="' + esc(c.optin_btn_text || '') + '" onchange="LPBuilderSettings.updateEl(\'content\',\'optin_btn_text\',this.value)">');
        }
        h += '<div class="b-set-group" style="background:#eff6ff;border-radius:8px;padding:10px;margin-top:8px">'
            + '<p style="font-size:11px;color:#1d4ed8;margin:0"><i class="fas fa-info-circle" style="margin-right:4px"></i>'
            + '<strong>Evergreen vs Countdown:</strong> Startet individuell pro Besucher. Der normale Countdown zaehlt fuer alle gleich.</p></div>';
        return h;
    }

    function grp(label, inner) { return '<div class="b-set-group"><label>' + label + '</label>' + inner + '</div>'; }
    function sel(label, val, opts, key) {
        return '<div class="b-set-group"><label>' + label + '</label><select onchange="LPBuilderSettings.updateAndRefresh(\'content\',\'' + key + '\',this.value)">'
            + opts.map(function(o) { return '<option value="' + o[0] + '"' + (o[0] === val ? ' selected' : '') + '>' + o[1] + '</option>'; }).join('') + '</select></div>';
    }
    function chk(label, val, key) {
        return '<div class="b-set-group"><label style="display:flex;align-items:center;gap:8px"><input type="checkbox" ' + (val ? 'checked' : '') + ' onchange="LPBuilderSettings.updateAndRefresh(\'content\',\'' + key + '\',this.checked)"> ' + label + '</label></div>';
    }

    /* ── Settings Actions ── */
    SV2.applyEgLabel = function(i) {
        var el = getEgEl(); if (!el) return;
        var p = LABEL_PRESETS[i]; if (!p) return;
        el.content.label = p.label;
        egRefresh();
    };

    function getEgEl() {
        var c = SV2._egCur || S._cur; if (!c) return null;
        var d = LPBuilder.getData();
        return d.sections[c.si] && d.sections[c.si].columns[c.ci] && d.sections[c.si].columns[c.ci].elements[c.ei];
    }
    function egRefresh() {
        var c = SV2._egCur || S._cur; if (!c) return;
        LPBuilder.render();
        S.showElement(c.el, c.si, c.ci, c.ei);
    }

    /* ── Preview: chain openPreview to render evergreen_timer ── */
    if (typeof LPBuilder !== 'undefined' && LPBuilder.openPreview) {
        var _origPreview = LPBuilder.openPreview;
        LPBuilder.openPreview = function() {
            _origPreview.call(this);
            setTimeout(function() {
                var frame = document.getElementById('builder-preview-frame');
                if (!frame) return;
                var doc = frame.contentDocument || (frame.contentWindow && frame.contentWindow.document);
                if (!doc || !doc.body) return;
                var d = LPBuilder.getData();
                if (!d || !d.sections) return;
                var elIdx = 0;
                var placeholders = doc.querySelectorAll('div.ew');
                d.sections.forEach(function(sec) {
                    (sec.columns || []).forEach(function(col) {
                        (col.elements || []).forEach(function(el) {
                            if (el.type === 'evergreen_timer' && placeholders[elIdx]) {
                                var inner = placeholders[elIdx].innerHTML;
                                if (inner.indexOf('[evergreen_timer]') >= 0) {
                                    placeholders[elIdx].innerHTML = buildPreviewHtml(el.content || {});
                                }
                            }
                            elIdx++;
                        });
                    });
                });
                var script = doc.createElement('script');
                script.textContent = egScript();
                doc.body.appendChild(script);
            }, 250);
        };
    }

    function buildPreviewHtml(c) {
        var v = c.variant || 'gradient', lay = c.layout || 'default';
        var sd = c.show_days;
        var dur = ((parseInt(c.duration_days) || 0) * 86400) + ((parseInt(c.duration_hours) || 0) * 3600) + ((parseInt(c.duration_min) || 0) * 60);
        var uid = 'eg_' + Math.random().toString(36).substr(2, 6);
        var label = esc(c.label || 'Angebot laeuft ab in:');
        var wBg, dBg, tCol = '#fff', animCls = '', lExtra = '';
        if (v === 'dark') { wBg = 'background:#1e293b'; dBg = '#334155'; }
        else if (v === 'gradient') { wBg = 'background:linear-gradient(135deg,#dc2626,#991b1b)'; dBg = 'rgba(0,0,0,.25)'; }
        else if (v === 'urgent') { wBg = 'background:linear-gradient(135deg,#f59e0b,#ef4444)'; dBg = 'rgba(0,0,0,.2)'; animCls = ';animation:gl-cd-pulse 2s infinite'; lExtra = 'text-transform:uppercase;letter-spacing:1px;font-weight:700;'; }
        else { wBg = 'border:1px solid #e2e8f0;color:#1f2937'; dBg = '#f1f5f9'; tCol = '#1f2937'; }
        var units = sd ? ['Tage', 'Std', 'Min', 'Sek'] : ['Std', 'Min', 'Sek'];
        var attrs = 'id="' + uid + '" data-eg-el="1" data-eg-dur="' + dur + '" data-eg-persist="' + esc(c.persistence || 'cookie') + '" data-eg-cookie="' + (c.cookie_days || 7) + '" data-eg-action="' + esc(c.expired_action || 'text') + '" data-eg-exptext="' + esc(c.expired_text || 'Abgelaufen') + '" data-eg-redirect="' + esc(c.redirect_url || '') + '"' + (sd ? ' data-eg-days="1"' : '');
        if (c.expired_action === 'optin') {
            var oh = '<div style="background:#f8fafc;border-radius:12px;padding:24px;text-align:center"><div style="font-size:20px;font-weight:700;margin-bottom:4px">' + esc(c.optin_headline || 'Warte!') + '</div><div style="font-size:14px;color:#64748b;margin-bottom:16px">' + esc(c.optin_subline || '') + '</div><div style="display:flex;gap:8px;max-width:380px;margin:0 auto"><input type="email" placeholder="Deine E-Mail" style="flex:1;padding:10px 14px;border:1px solid #e2e8f0;border-radius:8px;font-size:14px"><button style="background:#8b5cf6;color:#fff;padding:10px 20px;border:none;border-radius:8px;font-weight:600;font-size:14px;cursor:pointer;white-space:nowrap">' + esc(c.optin_btn_text || 'Jetzt sichern') + '</button></div></div>';
            attrs += ' data-eg-html="' + encodeURIComponent(oh) + '"';
        }
        var pre = v === 'urgent' ? '\u26a0 ' : '';
        if (lay === 'inline') {
            var iH = units.map(function(l, i) {
                var sep = i > 0 ? '<span style="opacity:.3;margin:0 2px">:</span>' : '';
                return sep + '<span class="eg-d" style="font-family:monospace;font-weight:700;font-size:20px">00</span>'
                    + '<span style="font-size:10px;opacity:.5;margin-right:4px">' + l[0] + '</span>';
            }).join('');
            return '<div ' + attrs + ' style="' + wBg + ';border-radius:10px;padding:12px 20px;display:flex;align-items:center;justify-content:center;gap:12px;flex-wrap:wrap;color:' + tCol + animCls + '">'
                + '<span style="font-size:13px;opacity:.7;' + lExtra + '">' + pre + label + '</span>'
                + '<span style="display:flex;align-items:baseline;gap:2px">' + iH + '</span></div>';
        }
        var dH = units.map(function(l) {
            return '<div><span class="eg-d" style="display:inline-block;background:' + dBg + ';padding:8px 12px;border-radius:8px;font-family:monospace;font-size:24px;font-weight:700;min-width:48px">00</span>'
                + '<div style="font-size:10px;opacity:.5;margin-top:4px">' + l + '</div></div>';
        }).join('<span style="font-size:24px;font-weight:700;opacity:.3;margin-top:6px">:</span>');
        return '<div ' + attrs + ' style="' + wBg + ';border-radius:12px;padding:16px;text-align:center;color:' + tCol + animCls + '">'
            + '<div style="font-size:13px;opacity:.7;margin-bottom:8px;' + lExtra + '">' + pre + label + '</div>'
            + '<div style="display:flex;justify-content:center;gap:8px;flex-wrap:wrap">' + dH + '</div></div>';
    }

    function egScript() {
        return 'document.querySelectorAll("[data-eg-el]").forEach(function(w){var dur=parseInt(w.dataset.egDur)||900,persist=w.dataset.egPersist||"cookie",cookieDays=parseInt(w.dataset.egCookie)||7,ea=w.dataset.egAction||"text",et=w.dataset.egExptext||"Abgelaufen",ru=w.dataset.egRedirect||"",eh=w.dataset.egHtml||"",sd=w.dataset.egDays==="1",k="gl_eg_"+w.id,end;if(persist==="cookie"){var m=document.cookie.match(new RegExp("(^|;\\\\s*)"+k+"=([^;]+)"));if(m){end=parseInt(m[2])}else{end=Date.now()+dur*1000;document.cookie=k+"="+end+";path=/;max-age="+(cookieDays*86400)}}else{var s=sessionStorage.getItem(k);if(s){end=parseInt(s)}else{end=Date.now()+dur*1000;sessionStorage.setItem(k,end)}}var ds=w.querySelectorAll(".eg-d");function u(){var r=Math.max(0,Math.floor((end-Date.now())/1000)),dd=Math.floor(r/86400),hh,mm,ss;if(sd){hh=Math.floor((r%86400)/3600);mm=Math.floor((r%3600)/60);ss=r%60;if(ds[0])ds[0].textContent=String(dd).padStart(2,"0");if(ds[1])ds[1].textContent=String(hh).padStart(2,"0");if(ds[2])ds[2].textContent=String(mm).padStart(2,"0");if(ds[3])ds[3].textContent=String(ss).padStart(2,"0")}else{hh=Math.floor(r/3600);mm=Math.floor((r%3600)/60);ss=r%60;if(ds[0])ds[0].textContent=String(hh).padStart(2,"0");if(ds[1])ds[1].textContent=String(mm).padStart(2,"0");if(ds[2])ds[2].textContent=String(ss).padStart(2,"0")}if(r<=0){clearInterval(iv);if(ea==="hide")w.style.display="none";else if(ea==="redirect"&&ru)window.location.href=ru;else if(ea==="optin"&&eh){try{w.outerHTML=decodeURIComponent(eh)}catch(e){w.innerHTML=et}}else w.innerHTML="<div style=\\"padding:16px;text-align:center;font-weight:700;font-size:18px;opacity:.7\\">"+et+"</div>"}}var iv=setInterval(u,1000);u()});';
    }

    window.__lpEvergreenRender = buildPreviewHtml;
    window.__lpEvergreenScript = egScript;
})();