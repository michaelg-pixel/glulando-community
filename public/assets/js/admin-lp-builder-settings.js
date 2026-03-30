/**
 * glulando.de — Visual Page Builder Settings v2.6
 * v2.6 — FIX: markDirty() in updateAndRefresh, updateSec, List/FAQ/Preset-Funktionen
 *          FIX: updateFaqItem hatte weder render() noch markDirty() → FAQ-Änderungen verloren
 * v2.5 — FAQ v2: 5 variants, box_bg, accent_color, first_open
 */
window.LPBuilderSettings = (function() {
    var current = { type: 'none', si: 0, ci: 0, ei: 0 };

    function init() {}

    function loadGlobal(gs) {
        var root = document.documentElement;
        if (gs.primaryColor) root.style.setProperty('--primary', gs.primaryColor);
        if (gs.bgColor) root.style.setProperty('--bg', gs.bgColor);
        if (gs.textColor) root.style.setProperty('--text', gs.textColor);
    }

    function refreshPanel() {
        if (current.type !== 'element') return;
        var d = LPBuilder.getData();
        var el = d.sections[current.si] && d.sections[current.si].columns[current.ci] && d.sections[current.si].columns[current.ci].elements[current.ei];
        if (el) showElement(el, current.si, current.ci, current.ei);
    }

    function updateAndRefresh(target, key, value) {
        if (current.type !== 'element') return;
        var d = LPBuilder.getData();
        var el = d.sections[current.si] && d.sections[current.si].columns[current.ci] && d.sections[current.si].columns[current.ci].elements[current.ei];
        if (!el) return;
        if (target === 'content') { el.content = Object.assign({}, el.content || {}); el.content[key] = value; }
        else if (target === 'styles') { el.styles = Object.assign({}, el.styles || {}); el.styles[key] = value; }
        LPBuilder.render(); LPBuilder.markDirty();
        showElement(el, current.si, current.ci, current.ei);
    }

    function showSection(sec, idx) {
        current = { type: 'section', si: idx };
        var panel = getPanel();
        updateHeader('<i class="fas fa-layer-group"></i> Section ' + (idx+1));
        panel.innerHTML = '<div class="b-set-group"><label>Hintergrundfarbe</label>'
            + '<input type="color" value="' + (sec.bg || '#ffffff') + '" onchange="LPBuilderSettings.updateSec(\'bg\', this.value)"></div>'
            + '<div class="b-set-group"><label>Hintergrundbild URL</label>'
            + '<input type="text" value="' + esc(sec.bgImage || '') + '" placeholder="https://..." onchange="LPBuilderSettings.updateSec(\'bgImage\', this.value)"></div>'
            + '<div class="b-set-group"><label>Padding</label>'
            + '<input type="text" value="' + esc(sec.padding || '60px 0') + '" onchange="LPBuilderSettings.updateSec(\'padding\', this.value)"></div>'
            + '<div class="b-set-group"><label>Spalten-Layout</label>'
            + '<button class="b-set-btn" onclick="LPBuilderSidebar.showLayoutPicker(' + idx + ')"><i class="fas fa-columns"></i> Layout aendern</button></div>';
    }

    function showElement(el, si, ci, ei) {
        current = { type: 'element', si: si, ci: ci, ei: ei, el: el };
        var panel = getPanel();
        var t = el.type;
        updateHeader('<i class="fas fa-edit"></i> ' + t.charAt(0).toUpperCase() + t.slice(1));
        var html = '';
        switch (t) {
            case 'headline':
                html += textField('Text', el.content.text || 'Neue Ueberschrift', 'text');
                html += selectField('Tag', el.content.tag || 'h2', [['h1','H1'],['h2','H2'],['h3','H3'],['h4','H4']], 'tag');
                html += sliderField('Schriftgroesse', parseInt(el.styles.fontSize)||32, 12, 96, 'px', 'fontSize', 'styles');
                html += alignField(el.styles.textAlign || 'center');
                html += colorField('Farbe', el.styles.color || '#1f2937', 'color');
                html += selectField('Gewicht', el.styles.fontWeight || '700', [['400','Normal'],['600','Semi-Bold'],['700','Bold'],['800','Extra-Bold']], 'fontWeight', 'styles');
                break;
            case 'text':
                html += '<div class="b-set-group"><label>Text</label><textarea rows="4" onchange="LPBuilderSettings.updateEl(\'content\',\'text\',this.value)">' + esc(el.content.text || el.content.html || '') + '</textarea></div>';
                html += sliderField('Schriftgroesse', parseInt(el.styles.fontSize)||16, 10, 48, 'px', 'fontSize', 'styles');
                html += alignField(el.styles.textAlign || 'left');
                html += colorField('Farbe', el.styles.color || '', 'color');
                break;
            case 'image':
                html += textField('Bild URL', el.content.src || '', 'src', 'content');
                html += '<div class="b-set-group"><label>Bild hochladen</label><input type="file" accept="image/*" onchange="LPBuilderSettings.uploadImage(this)"></div>';
                html += textField('Alt-Text', el.content.alt || '', 'alt', 'content');
                html += sliderField('Breite', parseInt(el.styles.maxWidth)||100, 10, 100, '%', 'maxWidth', 'styles');
                html += sliderField('Hoehe', parseInt(el.styles.height)||0, 0, 800, 'px', 'height', 'styles');
                html += selectField('Passform', el.styles.objectFit || 'cover', [['cover','Fuellen'],['contain','Einpassen'],['fill','Strecken'],['none','Original']], 'objectFit', 'styles');
                html += alignBtnField('Ausrichtung', el.styles.textAlign || 'center');
                html += sliderField('Rundung', parseInt(el.content.borderRadius)||8, 0, 50, 'px', 'borderRadius', 'content');
                break;
            case 'button':
                html += textField('Button-Text', el.content.text || 'Jetzt starten', 'text');
                html += textField('Link URL', el.content.url || '#', 'url');
                html += btnPresets();
                html += colorField('Hintergrund', el.styles.bgColor || '#8b5cf6', 'bgColor', 'styles');
                html += colorField('Textfarbe', el.styles.color || '#ffffff', 'color');
                html += sliderField('Schriftgroesse', parseInt(el.styles.fontSize)||18, 12, 32, 'px', 'fontSize', 'styles');
                html += sliderField('Rundung', parseInt(el.styles.borderRadius)||12, 0, 50, 'px', 'borderRadius', 'styles');
                html += selectField('Breite', el.styles.btnWidth || 'auto', [['auto','Auto'],['100%','Volle Breite']], 'btnWidth', 'styles');
                html += alignBtnField('Ausrichtung', el.styles.textAlign || 'center');
                break;
            case 'video':
                html += textField('Embed URL', el.content.embedUrl || '', 'embedUrl');
                html += '<div class="b-set-group"><p class="b-set-hint">YouTube: youtube.com/embed/VIDEO_ID</p></div>';
                break;
            case 'spacer':
                html += sliderField('Hoehe', parseInt(el.content.height)||40, 8, 200, 'px', 'height', 'content');
                break;
            case 'divider':
                html += colorField('Farbe', el.styles.color || '#e2e8f0', 'color');
                html += sliderField('Dicke', parseInt(el.styles.thickness)||1, 1, 8, 'px', 'thickness', 'styles');
                break;
            case 'list':
                html += listEditor(el.content.items || []);
                html += textField('Icon', el.content.icon || '\u2713', 'icon');
                break;
            case 'testimonial':
                html += '<div class="b-set-group"><label>Zitat</label><textarea rows="3" onchange="LPBuilderSettings.updateEl(\'content\',\'quote\',this.value)">' + esc(el.content.quote || '') + '</textarea></div>';
                html += textField('Name', el.content.author || '', 'author');
                html += textField('Rolle', el.content.role || '', 'role');
                html += rangeField('Sterne', el.content.rating || 5, 1, 5, 'rating');
                break;
            case 'price_box':
                html += textField('Titel', el.content.title || 'Paket', 'title');
                html += textField('Preis', el.content.price || '\u20ac97', 'price');
                html += textField('Button-Text', el.content.buttonText || 'Jetzt kaufen', 'buttonText');
                html += textField('Button-URL', el.content.buttonUrl || '#', 'buttonUrl');
                html += listEditor(el.content.features || [], 'features');
                break;
            case 'faq':
                html += faqVariantPicker(el.content.variant || 'stacked_cards');
                html += faqColorFields(el.content);
                html += faqEditor(el.content.items || []);
                break;
            case 'countdown': html += countdownSettings(el); break;
            case 'icon':
                if (window.LPBuilderIconV2) {
                    html += LPBuilderIconV2.settingsHtml(el);
                } else {
                    html += textField('Icon', el.content.icon || '', 'icon');
                }
                html += sliderField('Groesse', parseInt(el.content.size || el.styles.fontSize)||48, 16, 128, 'px', 'size', 'content');
                html += colorField('Farbe', el.styles.color || '#8b5cf6', 'color');
                html += alignBtnField('Ausrichtung', el.styles.textAlign || 'center');
                break;
            case 'html':
                html += '<div class="b-set-group"><label>HTML Code</label><textarea rows="6" style="font-family:monospace;font-size:11px" onchange="LPBuilderSettings.updateEl(\'content\',\'html\',this.value)">' + esc(el.content.html || '') + '</textarea></div>';
                break;
        }
        panel.innerHTML = html;
    }

    /* ─── Countdown Settings v2.1 ─── */
    function countdownSettings(el) {
        var c = el.content || {};
        var h = '';
        var layouts = [['default','Standard','fa-th'],['boxed','Boxen','fa-square'],['inline','Inline','fa-grip-lines'],['banner','Banner','fa-window-maximize']];
        var curL = c.layout || 'default';
        var lBtns = layouts.map(function(v) {
            var act = v[0] === curL ? 'background:var(--primary,#8b5cf6);color:#fff;border-color:var(--primary,#8b5cf6)' : 'background:#f8fafc;color:#64748b;border-color:#e2e8f0';
            return '<button style="flex:1;padding:7px 4px;border:1.5px solid;border-radius:8px;cursor:pointer;font-size:10px;font-weight:600;display:flex;flex-direction:column;align-items:center;gap:3px;' + act + '" onclick="LPBuilderSettings.updateAndRefresh(\'content\',\'layout\',\'' + v[0] + '\')">'
                + '<i class="fas ' + v[2] + '" style="font-size:13px"></i>' + v[1] + '</button>';
        }).join('');
        h += '<div class="b-set-group"><label>Layout</label><div style="display:flex;gap:5px">' + lBtns + '</div></div>';
        var variants = [['dark','Dunkel','fa-moon'],['gradient','Gradient','fa-fire'],['minimal','Minimal','fa-minus'],['urgent','Urgent','fa-bolt']];
        var curV = c.variant || 'dark';
        var vBtns = variants.map(function(v) {
            var act = v[0] === curV ? 'background:var(--primary,#8b5cf6);color:#fff;border-color:var(--primary,#8b5cf6)' : 'background:#f8fafc;color:#64748b;border-color:#e2e8f0';
            return '<button style="flex:1;padding:7px 4px;border:1.5px solid;border-radius:8px;cursor:pointer;font-size:10px;font-weight:600;display:flex;flex-direction:column;align-items:center;gap:3px;' + act + '" onclick="LPBuilderSettings.updateAndRefresh(\'content\',\'variant\',\'' + v[0] + '\')">'
                + '<i class="fas ' + v[2] + '" style="font-size:13px"></i>' + v[1] + '</button>';
        }).join('');
        h += '<div class="b-set-group"><label>Farbschema</label><div style="display:flex;gap:5px">' + vBtns + '</div></div>';
        h += selectField('Modus', c.mode || 'evergreen', [['evergreen','Evergreen'],['fixed','Festes Datum']], 'mode');
        if ((c.mode || 'evergreen') === 'fixed') {
            h += '<div class="b-set-group"><label>Enddatum</label><input type="datetime-local" value="' + esc(c.fixed_date || '') + '" onchange="LPBuilderSettings.updateEl(\'content\',\'fixed_date\',this.value)"></div>';
        } else {
            var dd = parseInt(c.duration_days) || 0;
            var dh = parseInt(c.duration_hours) || 0;
            var dm = parseInt(c.duration_minutes);
            if (isNaN(dm)) { var old = parseInt(c.duration) || 15; dh = Math.floor(old / 60); dm = old % 60; }
            h += sliderField('Tage', dd, 0, 30, '', 'duration_days', 'content');
            h += sliderField('Stunden', dh, 0, 23, '', 'duration_hours', 'content');
            h += sliderField('Minuten', dm, 0, 59, '', 'duration_minutes', 'content');
        }
        h += '<div class="b-set-group"><label style="display:flex;align-items:center;gap:8px;cursor:pointer"><input type="checkbox" ' + (c.show_days ? 'checked' : '') + ' onchange="LPBuilderSettings.updateAndRefresh(\'content\',\'show_days\',this.checked)" style="width:16px;height:16px;accent-color:var(--primary,#8b5cf6)"> Tage-Anzeige aktivieren</label></div>';
        h += textField('Label-Text', c.label || 'Angebot endet in:', 'label');
        h += selectField('Nach Ablauf', c.expired_action || 'text', [['text','Text anzeigen'],['hide','Ausblenden'],['redirect','Weiterleitung'],['optin','Opt-in Formular'],['html','Custom HTML']], 'expired_action');
        var ea = c.expired_action || 'text';
        if (ea === 'text') {
            h += textField('Ablauf-Text', c.expired_text || 'Angebot abgelaufen', 'expired_text');
        } else if (ea === 'redirect') {
            h += textField('Redirect URL', c.redirect_url || 'https://', 'redirect_url');
        } else if (ea === 'optin') {
            h += textField('Headline', c.optin_headline || 'Warte! Sichere dir...', 'optin_headline');
            h += textField('Subline', c.optin_subline || 'Trage dich ein:', 'optin_subline');
            h += textField('Button-Text', c.optin_btn_text || 'Jetzt sichern', 'optin_btn_text');
            var rawOptin = ''; try { rawOptin = c.optin_raw_html ? atob(c.optin_raw_html) : ''; } catch(e) { rawOptin = c.optin_raw_html || ''; }
            h += '<div class="b-set-group" style="margin-top:12px">'
                + '<label><i class="fas fa-code" style="margin-right:4px;color:#8b5cf6"></i> Eigenes Formular (Raw HTML)</label>'
                + '<textarea rows="6" style="font-family:monospace;font-size:11px" placeholder="Eigenen Form-Code hier einfuegen (z.B. Quentn, ActiveCampaign, etc.)" onchange="LPBuilderSettings.updateEl(\'content\',\'optin_raw_html\',btoa(unescape(encodeURIComponent(this.value))))">' + esc(rawOptin) + '</textarea>'
                + '<p class="b-set-hint"><i class="fas fa-info-circle"></i> Wenn gesetzt, wird dieses HTML anstelle des Standard-Formulars verwendet. Base64-codiert gespeichert (Cloudflare-sicher).</p></div>';
        } else if (ea === 'html') {
            var rawHtml = ''; try { rawHtml = c.expired_html ? atob(c.expired_html) : ''; } catch(e) { rawHtml = c.expired_html || ''; }
            h += '<div class="b-set-group"><label>HTML nach Ablauf</label>'
                + '<textarea rows="5" style="font-family:monospace;font-size:11px" onchange="LPBuilderSettings.updateEl(\'content\',\'expired_html\',btoa(this.value))">' + esc(rawHtml) + '</textarea>'
                + '<p class="b-set-hint">Raw HTML/JS - wird Base64-codiert gespeichert</p></div>';
        }
        return h;
    }

    function textField(label, value, key, target) {
        if (!target) target = (['fontSize','color','textAlign','fontWeight','padding','borderRadius','bgColor','thickness','margin','maxWidth','height','objectFit','btnWidth'].indexOf(key) >= 0) ? 'styles' : 'content';
        return '<div class="b-set-group"><label>' + label + '</label>'
            + '<input type="text" value="' + esc(value) + '" onchange="LPBuilderSettings.updateEl(\'' + target + '\',\'' + key + '\',this.value)"></div>';
    }
    function colorField(label, value, key, target) {
        target = target || 'styles';
        var colorVal = (value || '#8b5cf6'); if (colorVal.length === 9 && colorVal[0] === '#') colorVal = colorVal.substring(0, 7);
        return '<div class="b-set-group"><label>' + label + '</label><div style="display:flex;gap:6px;align-items:center">'
            + '<input type="color" value="' + colorVal + '" style="width:44px;height:36px;flex-shrink:0" onchange="LPBuilderSettings.updateAndRefresh(\'' + target + '\',\'' + key + '\',this.value)">'
            + '<input type="text" value="' + esc(value) + '" onchange="LPBuilderSettings.updateAndRefresh(\'' + target + '\',\'' + key + '\',this.value)" style="flex:1">'
            + '</div></div>';
    }
    function sliderField(label, value, min, max, unit, key, target) {
        target = target || 'styles'; var num = parseInt(value) || min;
        var uid = 'sl-' + key + '-' + Math.random().toString(36).substr(2,4);
        var displayVal = (key === 'height' && num === 0) ? 'auto' : (num + unit);
        return '<div class="b-set-group"><label>' + label + ': <strong id="' + uid + '">' + displayVal + '</strong></label>'
            + '<input type="range" min="' + min + '" max="' + max + '" value="' + num + '" class="b-slider" '
            + 'oninput="LPBuilderSettings._onSlide(\'' + uid + '\',\'' + target + '\',\'' + key + '\',this.value,\'' + unit + '\')"></div>';
    }
    function _onSlide(uid, target, key, val, unit) {
        var n = parseInt(val); var display = (key === 'height' && n === 0) ? 'auto' : (n + unit);
        var el = document.getElementById(uid); if (el) el.textContent = display;
        var cssVal = (key === 'height' && n === 0) ? '' : (n + unit);
        updateEl(target, key, cssVal);
    }
    function selectField(label, value, options, key, target) {
        target = target || 'content';
        var opts = options.map(function(o) { return '<option value="' + o[0] + '"' + (o[0] === value ? ' selected' : '') + '>' + o[1] + '</option>'; }).join('');
        return '<div class="b-set-group"><label>' + label + '</label>'
            + '<select onchange="LPBuilderSettings.updateAndRefresh(\'' + target + '\',\'' + key + '\',this.value)">' + opts + '</select></div>';
    }
    function alignField(cur) {
        var aligns = [['left','fa-align-left'],['center','fa-align-center'],['right','fa-align-right']];
        return '<div class="b-set-group"><label>Ausrichtung</label><div class="b-set-align">' + aligns.map(function(a) {
            return '<button class="' + (a[0] === cur ? 'active' : '') + '" onclick="LPBuilderSettings.updateAndRefresh(\'styles\',\'textAlign\',\'' + a[0] + '\')"><i class="fas ' + a[1] + '"></i></button>';
        }).join('') + '</div></div>';
    }
    function alignBtnField(label, cur) {
        var aligns = [['left','<i class="fas fa-align-left"></i>'],['center','<i class="fas fa-align-center"></i>'],['right','<i class="fas fa-align-right"></i>']];
        return '<div class="b-set-group"><label>' + label + '</label><div class="b-set-sizes">' + aligns.map(function(a) {
            return '<button class="b-sz-btn' + (a[0] === cur ? ' active' : '') + '" onclick="LPBuilderSettings.updateAndRefresh(\'styles\',\'textAlign\',\'' + a[0] + '\')">' + a[1] + '</button>';
        }).join('') + '</div></div>';
    }
    function btnPresets() {
        var presets = [{name:'Pill'},{name:'Eckig'},{name:'Rund'},{name:'Klein'},{name:'Gross'},{name:'Outline'}];
        return '<div class="b-set-group"><label>Design-Vorlage</label><div class="b-preset-grid">' + presets.map(function(p,i) {
            return '<button class="b-preset-btn" onclick="LPBuilderSettings.applyBtnPreset(' + i + ')">' + p.name + '</button>';
        }).join('') + '</div></div>';
    }
    function applyBtnPreset(idx) {
        var presets = [{borderRadius:'50px',padding:'14px 36px',fontSize:'18px'},{borderRadius:'4px',padding:'14px 32px',fontSize:'18px'},{borderRadius:'16px',padding:'16px 40px',fontSize:'20px'},{borderRadius:'8px',padding:'8px 20px',fontSize:'14px'},{borderRadius:'16px',padding:'18px 48px',fontSize:'22px'},{borderRadius:'12px',padding:'12px 28px',fontSize:'16px',bgColor:'transparent',color:'#8b5cf6'}];
        if (!presets[idx] || current.type !== 'element') return;
        var d = LPBuilder.getData(); var el = d.sections[current.si].columns[current.ci].elements[current.ei];
        Object.assign(el.styles, presets[idx]); LPBuilder.render(); LPBuilder.markDirty(); showElement(el, current.si, current.ci, current.ei);
    }
    function rangeField(label, value, min, max, key) {
        return '<div class="b-set-group"><label>' + label + ': <strong id="range-val-' + key + '">' + value + '</strong></label>'
            + '<input type="range" min="' + min + '" max="' + max + '" value="' + value + '" oninput="document.getElementById(\'range-val-' + key + '\').textContent=this.value;LPBuilderSettings.updateEl(\'content\',\'' + key + '\',+this.value)"></div>';
    }
    function listEditor(items, field) {
        field = field || 'items';
        return '<div class="b-set-group"><label>Eintraege</label><div id="b-list-editor">' + items.map(function(item, i) {
            var txt = typeof item === 'string' ? item : (item.text || '');
            return '<div class="b-list-row"><input type="text" value="' + esc(txt) + '" onchange="LPBuilderSettings.updateListItem(' + i + ',this.value,\'' + field + '\')"><button onclick="LPBuilderSettings.removeListItem(' + i + ',\'' + field + '\')"><i class="fas fa-times"></i></button></div>';
        }).join('') + '<button class="b-set-btn-sm" onclick="LPBuilderSettings.addListItem(\'' + field + '\')"><i class="fas fa-plus"></i> Hinzufuegen</button></div></div>';
    }

    /* ─── FAQ v2: 5 Varianten ─── */
    function faqVariantPicker(cur) {
        var variants = [['stacked_cards','Karten','fa-th-large'],['divider','Klassisch','fa-list'],['accent_bar','Akzent','fa-grip-lines-vertical'],['bubble','Bubble','fa-comment-dots'],['numbered','Nummern','fa-sort-numeric-down']];
        return '<div class="b-set-group"><label>Design-Variante</label><div style="display:flex;gap:6px;flex-wrap:wrap">' + variants.map(function(v) {
            var active = v[0] === cur ? 'background:var(--primary,#8b5cf6);color:#fff;border-color:var(--primary,#8b5cf6)' : 'background:#f8fafc;color:#64748b;border-color:#e2e8f0';
            return '<button style="flex:1;min-width:55px;padding:8px 4px;border:1.5px solid;border-radius:8px;cursor:pointer;font-size:11px;font-weight:600;display:flex;flex-direction:column;align-items:center;gap:4px;' + active + '" onclick="LPBuilderSettings.updateAndRefresh(\'content\',\'variant\',\'' + v[0] + '\')">'
                + '<i class="fas ' + v[2] + '" style="font-size:16px"></i>' + v[1] + '</button>';
        }).join('') + '</div></div>';
    }
    function faqColorFields(c) {
        var h = '';
        h += colorField('Box-Hintergrund', c.box_bg || '', 'box_bg', 'content');
        h += colorField('Akzentfarbe', c.accent_color || '', 'accent_color', 'content');
        h += '<div class="b-set-group"><label style="display:flex;align-items:center;gap:8px;cursor:pointer">'
            + '<input type="checkbox" ' + (c.first_open ? 'checked' : '') + ' onchange="LPBuilderSettings.updateAndRefresh(\'content\',\'first_open\',this.checked)" style="width:16px;height:16px;accent-color:var(--primary,#8b5cf6)"> Erste Frage aufgeklappt</label></div>';
        return h;
    }
    function faqEditor(items) {
        return '<div class="b-set-group"><label>FAQ-Eintraege</label>' + items.map(function(f, i) {
            return '<div class="b-faq-row"><input type="text" value="' + esc(f.q || f.question || '') + '" placeholder="Frage" onchange="LPBuilderSettings.updateFaqItem(' + i + ',\'q\',this.value)">'
                + '<textarea rows="2" onchange="LPBuilderSettings.updateFaqItem(' + i + ',\'a\',this.value)" placeholder="Antwort">' + esc(f.a || f.answer || '') + '</textarea>'
                + '<button onclick="LPBuilderSettings.removeFaqItem(' + i + ')"><i class="fas fa-trash"></i></button></div>';
        }).join('') + '<button class="b-set-btn-sm" onclick="LPBuilderSettings.addFaqItem()"><i class="fas fa-plus"></i> FAQ hinzufuegen</button></div>';
    }

    function updateEl(target, key, value) {
        if (current.type !== 'element') return;
        var updates = {}; updates[target] = {}; updates[target][key] = value;
        LPBuilder.updateElement(current.si, current.ci, current.ei, updates);
    }
    // FIX v2.6: alle direkten Datenänderungen markDirty() hinzugefügt
    function updateSec(key, value) { if (current.type !== 'section') return; var d = LPBuilder.getData(); d.sections[current.si][key] = value; LPBuilder.render(); LPBuilder.markDirty(); }
    function updateListItem(idx, value, field) { if (current.type !== 'element') return; var d = LPBuilder.getData(); (d.sections[current.si].columns[current.ci].elements[current.ei].content[field || 'items'] || [])[idx] = value; LPBuilder.render(); LPBuilder.markDirty(); }
    function addListItem(field) { if (current.type !== 'element') return; var d = LPBuilder.getData(); var el = d.sections[current.si].columns[current.ci].elements[current.ei]; el.content[field || 'items'] = el.content[field || 'items'] || []; el.content[field || 'items'].push('Neuer Eintrag'); showElement(el, current.si, current.ci, current.ei); LPBuilder.render(); LPBuilder.markDirty(); }
    function removeListItem(idx, field) { if (current.type !== 'element') return; var d = LPBuilder.getData(); var el = d.sections[current.si].columns[current.ci].elements[current.ei]; (el.content[field || 'items'] || []).splice(idx, 1); showElement(el, current.si, current.ci, current.ei); LPBuilder.render(); LPBuilder.markDirty(); }
    // FIX v2.6: updateFaqItem hatte weder render() noch markDirty() → FAQ-Änderungen waren sofort verloren
    function updateFaqItem(idx, key, value) { if (current.type !== 'element') return; var d = LPBuilder.getData(); d.sections[current.si].columns[current.ci].elements[current.ei].content.items[idx][key] = value; LPBuilder.render(); LPBuilder.markDirty(); }
    function addFaqItem() { if (current.type !== 'element') return; var d = LPBuilder.getData(); var el = d.sections[current.si].columns[current.ci].elements[current.ei]; el.content.items = el.content.items || []; el.content.items.push({ q: 'Neue Frage?', a: 'Antwort' }); showElement(el, current.si, current.ci, current.ei); LPBuilder.render(); LPBuilder.markDirty(); }
    function removeFaqItem(idx) { if (current.type !== 'element') return; var d = LPBuilder.getData(); var el = d.sections[current.si].columns[current.ci].elements[current.ei]; el.content.items.splice(idx, 1); showElement(el, current.si, current.ci, current.ei); LPBuilder.render(); LPBuilder.markDirty(); }

    async function uploadImage(input) {
        var file = input.files[0]; if (!file) return;
        var fd = new FormData(); fd.append('file', file); fd.append('purpose', 'landing_page');
        try {
            var headers = {}; if (State.token) headers['Authorization'] = 'Bearer ' + State.token;
            var r = await fetch('/api/v1/admin/upload/image', { method: 'POST', headers: headers, body: fd, credentials: 'include' });
            if (r.status === 401) { var refreshed = await API.refreshToken(); if (refreshed) return uploadImage(input); Toast.error('Sitzung abgelaufen'); return; }
            var resp = await r.json(); var url = (resp.data && resp.data.url) || resp.url || null;
            if (url) { updateEl('content', 'src', url); Toast.success('Bild hochgeladen'); } else { Toast.error(resp.message || resp.error || 'Upload fehlgeschlagen'); }
        } catch (e) { Toast.error('Upload-Fehler'); }
    }

    async function uploadImageToKey(input, contentKey) {
        var file = input.files[0]; if (!file) return;
        var fd = new FormData(); fd.append('file', file); fd.append('purpose', 'landing_page');
        try {
            var headers = {}; if (State.token) headers['Authorization'] = 'Bearer ' + State.token;
            var r = await fetch('/api/v1/admin/upload/image', { method: 'POST', headers: headers, body: fd, credentials: 'include' });
            if (r.status === 401) { var refreshed = await API.refreshToken(); if (refreshed) return uploadImageToKey(input, contentKey); Toast.error('Sitzung abgelaufen'); return; }
            var resp = await r.json(); var url = (resp.data && resp.data.url) || resp.url || null;
            if (url) {
                updateEl('content', contentKey, url);
                setTimeout(function() {
                    var d = LPBuilder.getData();
                    var el = d.sections[current.si] && d.sections[current.si].columns[current.ci] && d.sections[current.si].columns[current.ci].elements[current.ei];
                    if (el) LPBuilderSettings.showElement(el, current.si, current.ci, current.ei);
                }, 50);
                Toast.success('Bild hochgeladen');
            } else { Toast.error(resp.message || resp.error || 'Upload fehlgeschlagen'); }
        } catch (e) { Toast.error('Upload-Fehler'); }
    }

    function getPanel() { return document.querySelector('#builder-settings .b-set-body') || document.getElementById('builder-settings') || document.createElement('div'); }
    function updateHeader(html) { var h = document.querySelector('#builder-settings .b-set-header'); if (h) h.innerHTML = html + ' <button onclick="document.getElementById(\'builder-settings\').classList.remove(\'open\')"><i class="fas fa-times"></i></button>'; }
    function esc(s) { return String(s).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;'); }

    return {
        init:init, loadGlobal:loadGlobal, showSection:showSection, showElement:showElement,
        updateEl:updateEl, updateAndRefresh:updateAndRefresh, updateSec:updateSec,
        _onSlide:_onSlide, applyBtnPreset:applyBtnPreset,
        updateListItem:updateListItem, addListItem:addListItem, removeListItem:removeListItem,
        updateFaqItem:updateFaqItem, addFaqItem:addFaqItem, removeFaqItem:removeFaqItem,
        uploadImage:uploadImage, uploadImageToKey:uploadImageToKey
    };
})();
