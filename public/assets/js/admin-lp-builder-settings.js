/**
 * glulando.de — Visual Page Builder Settings v1.4
 * +Bildgroesse (maxWidth, height, objectFit, align)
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
                html += sizeField('Schriftgroesse', el.styles.fontSize || '32px', 'fontSize');
                html += alignField(el.styles.textAlign || 'center');
                html += colorField('Farbe', el.styles.color || '#1f2937', 'color');
                html += selectField('Gewicht', el.styles.fontWeight || '700', [['400','Normal'],['600','Semi-Bold'],['700','Bold'],['800','Extra-Bold']], 'fontWeight', 'styles');
                break;
            case 'text':
                html += '<div class="b-set-group"><label>Text</label><textarea rows="4" onchange="LPBuilderSettings.updateEl(\'content\',\'text\',this.value)">' + esc(el.content.text || el.content.html || '') + '</textarea></div>';
                html += sizeField('Schriftgroesse', el.styles.fontSize || '16px', 'fontSize');
                html += alignField(el.styles.textAlign || 'left');
                html += colorField('Farbe', el.styles.color || '', 'color');
                break;
            case 'image':
                html += textField('Bild URL', el.content.src || '', 'src', 'content');
                html += '<div class="b-set-group"><label>Bild hochladen</label><input type="file" accept="image/*" onchange="LPBuilderSettings.uploadImage(this)"></div>';
                html += textField('Alt-Text', el.content.alt || '', 'alt', 'content');
                // Bildgroesse
                html += '<div class="b-set-group"><label>Breite</label><div class="b-set-sizes">'
                    + ['25%','50%','75%','100%'].map(function(v) {
                        var active = (el.styles.maxWidth || '100%') === v ? ' active' : '';
                        return '<button class="b-sz-btn' + active + '" onclick="LPBuilderSettings.updateEl(\'styles\',\'maxWidth\',\'' + v + '\')">' + v + '</button>';
                    }).join('')
                    + '</div><input type="text" value="' + esc(el.styles.maxWidth || '100%') + '" placeholder="z.B. 400px, 50%" onchange="LPBuilderSettings.updateEl(\'styles\',\'maxWidth\',this.value)" style="margin-top:6px"></div>';
                html += textField('Hoehe', el.styles.height || '', 'height', 'styles');
                html += selectField('Passform', el.styles.objectFit || 'cover', [['cover','Fuellen (cover)'],['contain','Einpassen (contain)'],['fill','Strecken (fill)'],['none','Original (none)']], 'objectFit', 'styles');
                html += imgAlignField(el.styles.textAlign || 'center');
                html += textField('Border-Radius', el.content.borderRadius || '8px', 'borderRadius', 'content');
                break;
            case 'button':
                html += textField('Button-Text', el.content.text || 'Jetzt starten', 'text');
                html += textField('Link URL', el.content.url || '#', 'url');
                html += colorField('Hintergrund', el.styles.bgColor || '#8b5cf6', 'bgColor', 'styles');
                html += colorField('Textfarbe', el.styles.color || '#ffffff', 'color');
                html += sizeField('Schriftgroesse', el.styles.fontSize || '18px', 'fontSize');
                html += textField('Padding', el.styles.padding || '14px 32px', 'padding', 'styles');
                html += textField('Radius', el.styles.borderRadius || '12px', 'borderRadius', 'styles');
                break;
            case 'video':
                html += textField('Embed URL', el.content.embedUrl || '', 'embedUrl');
                html += '<div class="b-set-group"><p class="b-set-hint">YouTube: youtube.com/embed/VIDEO_ID</p></div>';
                break;
            case 'spacer':
                html += textField('Hoehe', el.content.height || '40px', 'height');
                break;
            case 'divider':
                html += colorField('Farbe', el.styles.color || '#e2e8f0', 'color');
                html += textField('Dicke (px)', el.styles.thickness || '1', 'thickness', 'styles');
                break;
            case 'list':
                html += listEditor(el.content.items || []);
                html += textField('Icon', el.content.icon || '✓', 'icon');
                break;
            case 'testimonial':
                html += '<div class="b-set-group"><label>Zitat</label><textarea rows="3" onchange="LPBuilderSettings.updateEl(\'content\',\'quote\',this.value)">' + esc(el.content.quote || '') + '</textarea></div>';
                html += textField('Name', el.content.author || '', 'author');
                html += textField('Rolle', el.content.role || '', 'role');
                html += rangeField('Sterne', el.content.rating || 5, 1, 5, 'rating');
                break;
            case 'price_box':
                html += textField('Titel', el.content.title || 'Paket', 'title');
                html += textField('Preis', el.content.price || '€97', 'price');
                html += textField('Button-Text', el.content.buttonText || 'Jetzt kaufen', 'buttonText');
                html += textField('Button-URL', el.content.buttonUrl || '#', 'buttonUrl');
                html += listEditor(el.content.features || [], 'features');
                break;
            case 'faq':
                html += faqEditor(el.content.items || []);
                break;
            case 'countdown':
                html += selectField('Modus', el.content.mode || 'evergreen', [['evergreen','Evergreen'],['fixed','Festes Datum']], 'mode');
                html += textField('Dauer (Min)', el.content.duration || '15', 'duration');
                break;
            case 'icon':
                html += textField('Emoji/Icon', el.content.icon || '', 'icon');
                html += sizeField('Groesse', el.styles.fontSize || '48px', 'fontSize');
                html += colorField('Farbe', el.styles.color || '', 'color');
                break;
            case 'html':
                html += '<div class="b-set-group"><label>HTML Code</label><textarea rows="6" style="font-family:monospace;font-size:11px" onchange="LPBuilderSettings.updateEl(\'content\',\'html\',this.value)">' + esc(el.content.html || '') + '</textarea></div>';
                break;
        }
        panel.innerHTML = html;
    }

    function textField(label, value, key, target) {
        if (!target) target = (['fontSize','color','textAlign','fontWeight','padding','borderRadius','bgColor','thickness','margin','maxWidth','height','objectFit'].indexOf(key) >= 0) ? 'styles' : 'content';
        return '<div class="b-set-group"><label>' + label + '</label>'
            + '<input type="text" value="' + esc(value) + '" onchange="LPBuilderSettings.updateEl(\'' + target + '\',\'' + key + '\',this.value)"></div>';
    }

    function colorField(label, value, key, target) {
        target = target || 'styles';
        var colorVal = (value || '#8b5cf6');
        if (colorVal.length === 9 && colorVal[0] === '#') colorVal = colorVal.substring(0, 7);
        return '<div class="b-set-group"><label>' + label + '</label>'
            + '<div style="display:flex;gap:6px;align-items:center">'
            + '<input type="color" value="' + colorVal + '" style="width:44px;height:36px;flex-shrink:0" onchange="LPBuilderSettings.updateEl(\'' + target + '\',\'' + key + '\',this.value)">'
            + '<input type="text" value="' + esc(value) + '" onchange="LPBuilderSettings.updateEl(\'' + target + '\',\'' + key + '\',this.value)" style="flex:1">'
            + '</div></div>';
    }

    function sizeField(label, value, key) {
        return '<div class="b-set-group"><label>' + label + '</label>'
            + '<input type="text" value="' + esc(value) + '" placeholder="16px" onchange="LPBuilderSettings.updateEl(\'styles\',\'' + key + '\',this.value)"></div>';
    }

    function selectField(label, value, options, key, target) {
        target = target || 'content';
        var opts = options.map(function(o) { return '<option value="' + o[0] + '"' + (o[0] === value ? ' selected' : '') + '>' + o[1] + '</option>'; }).join('');
        return '<div class="b-set-group"><label>' + label + '</label>'
            + '<select onchange="LPBuilderSettings.updateEl(\'' + target + '\',\'' + key + '\',this.value)">' + opts + '</select></div>';
    }

    function alignField(cur) {
        var aligns = [['left','fa-align-left'],['center','fa-align-center'],['right','fa-align-right']];
        var btns = aligns.map(function(a) {
            return '<button class="' + (a[0] === cur ? 'active' : '') + '" onclick="LPBuilderSettings.updateEl(\'styles\',\'textAlign\',\'' + a[0] + '\')"><i class="fas ' + a[1] + '"></i></button>';
        }).join('');
        return '<div class="b-set-group"><label>Ausrichtung</label><div class="b-set-align">' + btns + '</div></div>';
    }

    function imgAlignField(cur) {
        var aligns = [['left','Links'],['center','Mitte'],['right','Rechts']];
        var btns = aligns.map(function(a) {
            return '<button class="b-sz-btn' + (a[0] === cur ? ' active' : '') + '" onclick="LPBuilderSettings.updateEl(\'styles\',\'textAlign\',\'' + a[0] + '\')">' + a[1] + '</button>';
        }).join('');
        return '<div class="b-set-group"><label>Ausrichtung</label><div class="b-set-sizes">' + btns + '</div></div>';
    }

    function rangeField(label, value, min, max, key) {
        return '<div class="b-set-group"><label>' + label + ': <strong id="range-val-' + key + '">' + value + '</strong></label>'
            + '<input type="range" min="' + min + '" max="' + max + '" value="' + value + '" oninput="document.getElementById(\'range-val-' + key + '\').textContent=this.value;LPBuilderSettings.updateEl(\'content\',\'' + key + '\',+this.value)"></div>';
    }

    function listEditor(items, field) {
        field = field || 'items';
        var rows = items.map(function(item, i) {
            var txt = typeof item === 'string' ? item : (item.text || '');
            return '<div class="b-list-row"><input type="text" value="' + esc(txt) + '" onchange="LPBuilderSettings.updateListItem(' + i + ',this.value,\'' + field + '\')"><button onclick="LPBuilderSettings.removeListItem(' + i + ',\'' + field + '\')"><i class="fas fa-times"></i></button></div>';
        }).join('');
        return '<div class="b-set-group"><label>Eintraege</label><div id="b-list-editor">' + rows
            + '<button class="b-set-btn-sm" onclick="LPBuilderSettings.addListItem(\'' + field + '\')"><i class="fas fa-plus"></i> Hinzufuegen</button></div></div>';
    }

    function faqEditor(items) {
        var rows = items.map(function(f, i) {
            return '<div class="b-faq-row"><input type="text" value="' + esc(f.q || f.question || '') + '" placeholder="Frage" onchange="LPBuilderSettings.updateFaqItem(' + i + ',\'q\',this.value)">'
                + '<textarea rows="2" onchange="LPBuilderSettings.updateFaqItem(' + i + ',\'a\',this.value)" placeholder="Antwort">' + esc(f.a || f.answer || '') + '</textarea>'
                + '<button onclick="LPBuilderSettings.removeFaqItem(' + i + ')"><i class="fas fa-trash"></i></button></div>';
        }).join('');
        return '<div class="b-set-group"><label>FAQ-Eintraege</label>' + rows
            + '<button class="b-set-btn-sm" onclick="LPBuilderSettings.addFaqItem()"><i class="fas fa-plus"></i> FAQ hinzufuegen</button></div>';
    }

    function updateEl(target, key, value) {
        if (current.type !== 'element') return;
        var updates = {}; updates[target] = {}; updates[target][key] = value;
        LPBuilder.updateElement(current.si, current.ci, current.ei, updates);
    }

    function updateSec(key, value) {
        if (current.type !== 'section') return;
        var d = LPBuilder.getData();
        d.sections[current.si][key] = value;
        LPBuilder.render();
    }

    function updateListItem(idx, value, field) {
        if (current.type !== 'element') return;
        var d = LPBuilder.getData();
        var el = d.sections[current.si].columns[current.ci].elements[current.ei];
        var items = el.content[field || 'items'] || [];
        items[idx] = value;
        el.content[field || 'items'] = items;
        LPBuilder.render();
    }

    function addListItem(field) {
        if (current.type !== 'element') return;
        var d = LPBuilder.getData();
        var el = d.sections[current.si].columns[current.ci].elements[current.ei];
        el.content[field || 'items'] = el.content[field || 'items'] || [];
        el.content[field || 'items'].push('Neuer Eintrag');
        showElement(el, current.si, current.ci, current.ei);
        LPBuilder.render();
    }

    function removeListItem(idx, field) {
        if (current.type !== 'element') return;
        var d = LPBuilder.getData();
        var el = d.sections[current.si].columns[current.ci].elements[current.ei];
        (el.content[field || 'items'] || []).splice(idx, 1);
        showElement(el, current.si, current.ci, current.ei);
        LPBuilder.render();
    }

    function updateFaqItem(idx, key, value) {
        if (current.type !== 'element') return;
        var d = LPBuilder.getData();
        var el = d.sections[current.si].columns[current.ci].elements[current.ei];
        el.content.items[idx][key] = value;
    }

    function addFaqItem() {
        if (current.type !== 'element') return;
        var d = LPBuilder.getData();
        var el = d.sections[current.si].columns[current.ci].elements[current.ei];
        el.content.items = el.content.items || [];
        el.content.items.push({ q: 'Neue Frage?', a: 'Antwort' });
        showElement(el, current.si, current.ci, current.ei);
        LPBuilder.render();
    }

    function removeFaqItem(idx) {
        if (current.type !== 'element') return;
        var d = LPBuilder.getData();
        var el = d.sections[current.si].columns[current.ci].elements[current.ei];
        el.content.items.splice(idx, 1);
        showElement(el, current.si, current.ci, current.ei);
        LPBuilder.render();
    }

    async function uploadImage(input) {
        var file = input.files[0];
        if (!file) return;
        var fd = new FormData();
        fd.append('file', file);
        fd.append('purpose', 'landing_page');
        try {
            var headers = {};
            if (State.token) headers['Authorization'] = 'Bearer ' + State.token;
            var r = await fetch('/api/v1/admin/upload/image', {
                method: 'POST',
                headers: headers,
                body: fd,
                credentials: 'include'
            });
            if (r.status === 401) {
                var refreshed = await API.refreshToken();
                if (refreshed) return uploadImage(input);
                Toast.error('Sitzung abgelaufen'); return;
            }
            var resp = await r.json();
            var url = (resp.data && resp.data.url) || resp.url || null;
            if (url) {
                updateEl('content', 'src', url);
                Toast.success('Bild hochgeladen');
            } else {
                Toast.error(resp.message || resp.error || 'Upload fehlgeschlagen');
            }
        } catch (e) {
            console.error('Upload error:', e);
            Toast.error('Upload-Fehler');
        }
    }

    function getPanel() {
        return document.querySelector('#builder-settings .b-set-body') || document.getElementById('builder-settings') || document.createElement('div');
    }

    function updateHeader(html) {
        var h = document.querySelector('#builder-settings .b-set-header');
        if (h) {
            h.innerHTML = html + ' <button onclick="document.getElementById(\'builder-settings\').classList.remove(\'open\')"><i class="fas fa-times"></i></button>';
        }
    }

    function esc(s) { return String(s).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;'); }

    return {
        init: init, loadGlobal: loadGlobal, showSection: showSection, showElement: showElement,
        updateEl: updateEl, updateSec: updateSec,
        updateListItem: updateListItem, addListItem: addListItem, removeListItem: removeListItem,
        updateFaqItem: updateFaqItem, addFaqItem: addFaqItem, removeFaqItem: removeFaqItem,
        uploadImage: uploadImage
    };
})();
