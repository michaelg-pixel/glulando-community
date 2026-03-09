/**
 * glulando.de — Visual Page Builder Settings v1.0
 * Settings-Panel (links): Element- und Section-Einstellungen
 * Mobil: Bottom-Sheet
 */
window.LPBuilderSettings = (function() {
    let current = { type: 'none', si: 0, ci: 0, ei: 0 };

    function loadGlobal(gs) {
        // Apply CSS vars
        const root = document.documentElement;
        if (gs.primaryColor) root.style.setProperty('--primary', gs.primaryColor);
        if (gs.bgColor) root.style.setProperty('--bg', gs.bgColor);
        if (gs.textColor) root.style.setProperty('--text', gs.textColor);
        if (gs.fontFamily) root.style.setProperty('--font', gs.fontFamily);
    }

    function showSection(sec, idx) {
        current = { type: 'section', si: idx };
        const panel = getPanel();
        panel.innerHTML = `
            <div class="b-set-header"><i class="fas fa-layer-group"></i> Section ${idx+1}</div>
            <div class="b-set-group">
                <label>Hintergrundfarbe</label>
                <input type="color" value="${sec.bg || '#ffffff'}" onchange="LPBuilderSettings.updateSec('bg', this.value)">
            </div>
            <div class="b-set-group">
                <label>Hintergrundbild URL</label>
                <input type="text" value="${sec.bgImage || ''}" placeholder="https://..." onchange="LPBuilderSettings.updateSec('bgImage', this.value)">
            </div>
            <div class="b-set-group">
                <label>Padding</label>
                <input type="text" value="${sec.padding || '60px 0'}" placeholder="60px 0" onchange="LPBuilderSettings.updateSec('padding', this.value)">
            </div>
            <div class="b-set-group">
                <label>Spalten-Layout</label>
                <button class="b-set-btn" onclick="LPBuilderSidebar.showLayoutPicker(${idx})"><i class="fas fa-columns"></i> Layout ändern</button>
            </div>`;
    }

    function showElement(el, si, ci, ei) {
        current = { type: 'element', si, ci, ei, el };
        const panel = getPanel();
        const t = el.type;
        let html = `<div class="b-set-header"><i class="fas fa-edit"></i> ${t}</div>`;

        // Type-specific settings
        switch (t) {
            case 'headline':
                html += textField('Text', el.content.text || '', 'text');
                html += selectField('Tag', el.content.tag || 'h2', [['h1','H1'],['h2','H2'],['h3','H3'],['h4','H4']], 'tag');
                html += sizeField('Größe', el.styles.fontSize || '32px', 'fontSize');
                html += alignField(el.styles.textAlign || 'center');
                html += colorField('Farbe', el.styles.color || '', 'color');
                break;
            case 'text':
                html += `<div class="b-set-group"><label>Text</label><div class="b-set-hint">Direkt im Canvas bearbeiten</div></div>`;
                html += sizeField('Größe', el.styles.fontSize || '16px', 'fontSize');
                html += alignField(el.styles.textAlign || 'left');
                break;
            case 'image':
                html += textField('Bild URL', el.content.src || '', 'src', 'content');
                html += `<div class="b-set-group"><label>Hochladen</label>
                    <input type="file" accept="image/*" onchange="LPBuilderSettings.uploadImage(this)"></div>`;
                html += textField('Alt-Text', el.content.alt || '', 'alt', 'content');
                html += textField('Border-Radius', el.content.borderRadius || '8px', 'borderRadius', 'content');
                break;
            case 'button':
                html += textField('Text', el.content.text || '', 'text');
                html += textField('Link', el.content.url || '#', 'url');
                html += textField('Untertext', el.content.subtext || '', 'subtext');
                html += colorField('Hintergrund', el.styles.bgColor || '', 'bgColor', 'styles');
                html += colorField('Textfarbe', el.styles.color || '#ffffff', 'color');
                html += sizeField('Größe', el.styles.fontSize || '18px', 'fontSize');
                html += textField('Padding', el.styles.padding || '14px 32px', 'padding', 'styles');
                html += textField('Radius', el.styles.borderRadius || '12px', 'borderRadius', 'styles');
                break;
            case 'video':
                html += textField('Video URL', el.content.video_url || '', 'video_url');
                html += selectField('Plattform', el.content.video_type || 'youtube', [['youtube','YouTube'],['vimeo','Vimeo'],['wistia','Wistia'],['custom','Eigene']], 'video_type');
                break;
            case 'spacer':
                html += textField('Höhe', el.content.height || '40px', 'height');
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
                html += textField('Zitat', el.content.quote || '', 'quote');
                html += textField('Name', el.content.author || '', 'author');
                html += textField('Rolle', el.content.role || '', 'role');
                html += rangeField('Sterne', el.content.rating || 5, 1, 5, 'rating');
                break;
            case 'price_box':
                html += textField('Preis', el.content.price || '47', 'price');
                html += textField('Währung', el.content.currency || '€', 'currency');
                html += textField('Label', el.content.label || '', 'label');
                html += textField('Button', el.content.button_text || 'Kaufen', 'button_text');
                html += textField('Badge', el.content.badge || '', 'badge');
                html += listEditor(el.content.features || [], 'features');
                break;
            case 'faq':
                html += faqEditor(el.content.items || []);
                break;
            case 'countdown':
                html += selectField('Modus', el.content.mode || 'evergreen', [['evergreen','Evergreen'],['fixed','Festes Datum']], 'mode');
                html += textField('Dauer (Min)', el.content.duration || '15', 'duration');
                html += textField('Label', el.content.label || '', 'label');
                break;
            case 'icon':
                html += textField('Icon-Klasse', el.content.icon || 'fa-star', 'icon');
                html += textField('Größe', el.content.size || '48px', 'size');
                html += colorField('Farbe', el.styles.color || '', 'color');
                html += textField('Text darunter', el.content.text || '', 'text');
                break;
            case 'html':
                html += `<div class="b-set-group"><label>HTML Code</label>
                    <textarea rows="6" style="width:100%;font-family:monospace;font-size:12px" 
                    onchange="LPBuilderSettings.updateEl('content','html',this.value)">${esc(el.content.html||'')}</textarea></div>`;
                break;
        }
        panel.innerHTML = html;
    }

    // ─── Field Helpers ───
    function textField(label, value, key, target) {
        target = target || (key === 'text' || key === 'quote' || key === 'author' || key === 'role' || key === 'label' || key === 'badge' || key === 'button_text' || key === 'price' || key === 'currency' || key === 'height' || key === 'icon' || key === 'size' || key === 'video_url' || key === 'src' || key === 'alt' || key === 'borderRadius' || key === 'url' || key === 'subtext' || key === 'duration' || key === 'mode' ? 'content' : 'styles');
        return `<div class="b-set-group"><label>${label}</label>
            <input type="text" value="${esc(value)}" onchange="LPBuilderSettings.updateEl('${target}','${key}',this.value)"></div>`;
    }

    function colorField(label, value, key, target) {
        target = target || 'styles';
        return `<div class="b-set-group"><label>${label}</label>
            <div style="display:flex;gap:8px;align-items:center">
                <input type="color" value="${value || '#8b5cf6'}" onchange="LPBuilderSettings.updateEl('${target}','${key}',this.value)" style="width:40px;height:32px">
                <input type="text" value="${value}" onchange="LPBuilderSettings.updateEl('${target}','${key}',this.value)" style="flex:1"></div></div>`;
    }

    function sizeField(label, value, key) {
        return `<div class="b-set-group"><label>${label}</label>
            <input type="text" value="${value}" onchange="LPBuilderSettings.updateEl('styles','${key}',this.value)" placeholder="16px"></div>`;
    }

    function selectField(label, value, options, key) {
        const opts = options.map(([v, l]) => `<option value="${v}" ${v === value ? 'selected' : ''}>${l}</option>`).join('');
        return `<div class="b-set-group"><label>${label}</label>
            <select onchange="LPBuilderSettings.updateEl('content','${key}',this.value)">${opts}</select></div>`;
    }

    function alignField(current) {
        const aligns = ['left', 'center', 'right'];
        const icons = { left: 'fa-align-left', center: 'fa-align-center', right: 'fa-align-right' };
        return `<div class="b-set-group"><label>Ausrichtung</label><div class="b-set-align">
            ${aligns.map(a => `<button class="${a === current ? 'active' : ''}" onclick="LPBuilderSettings.updateEl('styles','textAlign','${a}')"><i class="fas ${icons[a]}"></i></button>`).join('')}</div></div>`;
    }

    function rangeField(label, value, min, max, key) {
        return `<div class="b-set-group"><label>${label}: <span id="range-val-${key}">${value}</span></label>
            <input type="range" min="${min}" max="${max}" value="${value}" 
            oninput="document.getElementById('range-val-${key}').textContent=this.value;LPBuilderSettings.updateEl('content','${key}',+this.value)"></div>`;
    }

    function listEditor(items, field) {
        field = field || 'items';
        return `<div class="b-set-group"><label>Einträge</label>
            <div id="b-list-editor">
                ${items.map((item, i) => {
                    const txt = typeof item === 'string' ? item : (item.text || '');
                    return `<div class="b-list-row"><input type="text" value="${esc(txt)}" data-idx="${i}" onchange="LPBuilderSettings.updateListItem(${i},this.value,'${field}')"><button onclick="LPBuilderSettings.removeListItem(${i},'${field}')"><i class="fas fa-times"></i></button></div>`;
                }).join('')}
                <button class="b-set-btn-sm" onclick="LPBuilderSettings.addListItem('${field}')"><i class="fas fa-plus"></i> Hinzufügen</button>
            </div></div>`;
    }

    function faqEditor(items) {
        return `<div class="b-set-group"><label>FAQ-Einträge</label>
            ${items.map((f, i) => `<div class="b-faq-row">
                <input type="text" value="${esc(f.q || f.question || '')}" placeholder="Frage" onchange="LPBuilderSettings.updateFaqItem(${i},'q',this.value)">
                <textarea rows="2" onchange="LPBuilderSettings.updateFaqItem(${i},'a',this.value)" placeholder="Antwort">${esc(f.a || f.answer || '')}</textarea>
                <button onclick="LPBuilderSettings.removeFaqItem(${i})"><i class="fas fa-trash"></i></button>
            </div>`).join('')}
            <button class="b-set-btn-sm" onclick="LPBuilderSettings.addFaqItem()"><i class="fas fa-plus"></i> FAQ hinzufügen</button></div>`;
    }

    // ─── Update Handlers ───
    function updateEl(target, key, value) {
        if (current.type !== 'element') return;
        const updates = {};
        updates[target] = {};
        updates[target][key] = value;
        LPBuilder.updateElement(current.si, current.ci, current.ei, updates);
        LPBuilder.render();
    }

    function updateSec(key, value) {
        if (current.type !== 'section') return;
        const d = LPBuilder.getData();
        d.sections[current.si][key] = value;
        LPBuilder.render();
    }

    function updateListItem(idx, value, field) {
        if (current.type !== 'element') return;
        const d = LPBuilder.getData();
        const el = d.sections[current.si].columns[current.ci].elements[current.ei];
        const items = el.content[field || 'items'] || [];
        items[idx] = value;
        el.content[field || 'items'] = items;
        LPBuilder.render();
    }

    function addListItem(field) {
        if (current.type !== 'element') return;
        const d = LPBuilder.getData();
        const el = d.sections[current.si].columns[current.ci].elements[current.ei];
        el.content[field || 'items'] = el.content[field || 'items'] || [];
        el.content[field || 'items'].push('Neuer Eintrag');
        showElement(el, current.si, current.ci, current.ei);
        LPBuilder.render();
    }

    function removeListItem(idx, field) {
        if (current.type !== 'element') return;
        const d = LPBuilder.getData();
        const el = d.sections[current.si].columns[current.ci].elements[current.ei];
        (el.content[field || 'items'] || []).splice(idx, 1);
        showElement(el, current.si, current.ci, current.ei);
        LPBuilder.render();
    }

    function updateFaqItem(idx, key, value) {
        if (current.type !== 'element') return;
        const d = LPBuilder.getData();
        const el = d.sections[current.si].columns[current.ci].elements[current.ei];
        el.content.items[idx][key] = value;
    }

    function addFaqItem() {
        if (current.type !== 'element') return;
        const d = LPBuilder.getData();
        const el = d.sections[current.si].columns[current.ci].elements[current.ei];
        el.content.items = el.content.items || [];
        el.content.items.push({ q: 'Neue Frage?', a: 'Antwort' });
        showElement(el, current.si, current.ci, current.ei);
        LPBuilder.render();
    }

    function removeFaqItem(idx) {
        if (current.type !== 'element') return;
        const d = LPBuilder.getData();
        const el = d.sections[current.si].columns[current.ci].elements[current.ei];
        el.content.items.splice(idx, 1);
        showElement(el, current.si, current.ci, current.ei);
        LPBuilder.render();
    }

    async function uploadImage(input) {
        const file = input.files[0];
        if (!file) return;
        const fd = new FormData();
        fd.append('image', file);
        try {
            const r = await fetch('/api/admin/lp-builder/upload', { method: 'POST', body: fd, credentials: 'same-origin' });
            const data = await r.json();
            if (data.success && data.url) { updateEl('content', 'src', data.url); }
            else showToast(data.error || 'Upload fehlgeschlagen', 'error');
        } catch (e) { showToast('Upload-Fehler', 'error'); }
    }

    function getPanel() {
        return document.getElementById('builder-settings') || document.createElement('div');
    }

    function esc(s) { return String(s).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;'); }

    return { loadGlobal, showSection, showElement, updateEl, updateSec, updateListItem, addListItem, removeListItem, updateFaqItem, addFaqItem, removeFaqItem, uploadImage };
})();
