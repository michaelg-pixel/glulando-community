/**
 * glulando.de — Caption Templates Library v1.0
 * Admin speichert beste Captions als Vorlagen, KI nutzt sie als Referenz
 * REGEL: < 300 Zeilen
 */

window.CaptionTemplates = {
    _templates: [],

    open() {
        const ov = document.createElement('div'); ov.className = 'modal-overlay'; ov.id = 'cpt-ov';
        ov.innerHTML = `
        <div class="modal" style="max-width:540px;width:calc(100% - 24px);margin:12px auto;max-height:92vh;overflow-y:auto;">
            <div class="modal-header flex justify-between items-center">
                <h2 style="margin:0;font-size:18px;">\uD83D\uDCDD Caption-Vorlagen</h2>
                <button class="btn btn-ghost" onclick="document.getElementById('cpt-ov')?.remove()">\u2715</button>
            </div>
            <div class="modal-body" style="padding:16px;" id="cpt-body">
                <div class="skeleton" style="height:200px;"></div>
            </div>
        </div>`;
        document.body.appendChild(ov);
        ov.addEventListener('click', e => { if (e.target === ov) ov.remove(); });
        this._load();
    },

    async _load() {
        const res = await API.get('/admin/content/caption-templates');
        this._templates = res?.templates || [];
        this._render();
    },

    _render() {
        const b = document.getElementById('cpt-body');
        const cats = { hook: '\uD83C\uDFA3 Hook', cta: '\uD83C\uDFAF CTA', caption: '\uD83D\uDCDD Caption', hashtag_set: '#\uFE0F\u20E3 Hashtags', full: '\uD83D\uDCE6 Komplett' };
        const catChips = Object.entries(cats).map(([k, v]) =>
            `<button class="btn btn-sm cpt-cat" data-cat="${k}" style="font-size:11px;padding:4px 10px;">${v}</button>`
        ).join('');

        const list = this._templates.length ? this._templates.map(t => `
        <div class="card mb-2" style="border-left:3px solid var(--primary);">
            <div class="card-body" style="padding:10px 12px;">
                <div class="flex justify-between items-start gap-2">
                    <div style="flex:1;min-width:0;">
                        <div class="flex gap-1 items-center mb-1">
                            <span class="badge badge-neutral" style="font-size:10px;">${cats[t.category] || t.category}</span>
                            <span class="text-xs text-muted">${t.platform !== 'all' ? t.platform : ''}</span>
                            <span class="text-xs text-muted">\u2022 ${t.usage_count}x</span>
                        </div>
                        <div class="font-semibold text-sm mb-1">${this._esc(t.name)}</div>
                        <div class="text-xs text-muted" style="display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical;overflow:hidden;">${this._esc(t.template_text)}</div>
                        ${t.hashtags?.length ? `<div class="text-xs mt-1" style="color:var(--primary);opacity:.7;">${t.hashtags.slice(0,5).join(' ')}</div>` : ''}
                    </div>
                    <div class="flex gap-1">
                        <button class="btn btn-ghost btn-sm cpt-use" data-id="${t.id}" title="Verwenden">\uD83D\uDCCB</button>
                        <button class="btn btn-ghost btn-sm cpt-del" data-id="${t.id}" style="color:var(--danger);">\uD83D\uDDD1\uFE0F</button>
                    </div>
                </div>
            </div>
        </div>`).join('') : '<div class="empty-state"><div class="icon">\uD83D\uDCDD</div><h3>Keine Vorlagen</h3><p class="text-muted">Speichere deine besten Captions als Vorlagen.</p></div>';

        b.innerHTML = `
        <div class="flex gap-2 mb-3 flex-wrap">
            <button class="btn btn-primary btn-sm" id="cpt-add">\u2795 Neue Vorlage</button>
            <button class="btn btn-secondary btn-sm" id="cpt-ai">\uD83E\uDDE0 KI-Vorlagen generieren</button>
        </div>
        <div class="flex gap-1 flex-wrap mb-3" style="overflow-x:auto;">${catChips}</div>
        <div id="cpt-list">${list}</div>`;

        document.getElementById('cpt-add').onclick = () => this._showEditor();
        document.getElementById('cpt-ai').onclick = () => this._generateAi();
        b.querySelectorAll('.cpt-use').forEach(btn => btn.onclick = () => this._useTemplate(btn.dataset.id));
        b.querySelectorAll('.cpt-del').forEach(btn => btn.onclick = () => this._delete(btn.dataset.id));
        b.querySelectorAll('.cpt-cat').forEach(btn => btn.onclick = () => this._filterCat(btn.dataset.cat));
    },

    _showEditor(existing) {
        const b = document.getElementById('cpt-body');
        const cats = { hook: 'Hook', cta: 'CTA', caption: 'Caption', hashtag_set: 'Hashtag-Set', full: 'Komplett' };
        b.innerHTML = `
        <div class="form-group"><label class="form-label">Name *</label>
            <input class="form-input" id="cpt-name" value="${this._esc(existing?.name || '')}" placeholder="z.B. Mein Power-Hook"></div>
        <div class="form-group"><label class="form-label">Kategorie</label>
            <select class="form-select" id="cpt-cat-sel">${Object.entries(cats).map(([k,v]) => `<option value="${k}" ${existing?.category === k ? 'selected' : ''}>${v}</option>`).join('')}</select></div>
        <div class="form-group"><label class="form-label">Vorlage *</label>
            <textarea class="form-textarea" id="cpt-text" rows="4" placeholder="Schreibe deine Caption-Vorlage... Nutze {thema} als Platzhalter.">${this._esc(existing?.template_text || '')}</textarea>
            <div class="text-xs text-muted mt-1">Platzhalter: {thema}, {name}, {cta}, {emoji}</div></div>
        <div class="form-group"><label class="form-label">Hashtags</label>
            <input class="form-input" id="cpt-hash" value="${(existing?.hashtags || []).join(' ')}" placeholder="#coaching #erfolg"></div>
        <div class="form-group"><label class="form-label">Plattform</label>
            <select class="form-select" id="cpt-plat"><option value="all">Alle</option><option value="instagram">Instagram</option><option value="tiktok">TikTok</option><option value="linkedin">LinkedIn</option><option value="facebook">Facebook</option><option value="youtube">YouTube</option></select></div>
        <div class="flex gap-2 mt-3">
            <button class="btn btn-ghost flex-1" onclick="CaptionTemplates._load();">\u2190 Zur\u00fcck</button>
            <button class="btn btn-primary flex-1" id="cpt-save">\uD83D\uDCBE Speichern</button>
        </div>`;

        if (existing?.platform) document.getElementById('cpt-plat').value = existing.platform;

        document.getElementById('cpt-save').onclick = async () => {
            const name = document.getElementById('cpt-name').value.trim();
            const text = document.getElementById('cpt-text').value.trim();
            if (!name || !text) { Toast.error('Name + Vorlage noetig'); return; }
            const hashStr = document.getElementById('cpt-hash').value.trim();
            const hashtags = hashStr ? hashStr.split(/\s+/).filter(h => h.length > 1).map(h => h.startsWith('#') ? h : '#' + h) : [];
            const payload = {
                name, template_text: text, category: document.getElementById('cpt-cat-sel').value,
                platform: document.getElementById('cpt-plat').value, hashtags
            };
            const res = existing?.id
                ? await API.patch('/admin/content/caption-templates/' + existing.id, payload)
                : await API.post('/admin/content/caption-templates', payload);
            if (res) { Toast.success('Gespeichert!'); this._load(); }
        };
    },

    async _generateAi() {
        const btn = document.getElementById('cpt-ai');
        btn.disabled = true; btn.innerHTML = '<span class="spinner-sm"></span>';
        const res = await API.post('/admin/content/caption-templates/generate');
        btn.disabled = false; btn.innerHTML = '\uD83E\uDDE0 KI-Vorlagen generieren';
        if (res?.generated) { Toast.success(res.generated + ' Vorlagen erstellt!'); this._load(); }
        else Toast.error(res?.message || 'Fehler');
    },

    _useTemplate(id) {
        const t = this._templates.find(x => x.id == id);
        if (!t) return;
        navigator.clipboard.writeText(t.template_text + (t.hashtags?.length ? '\n\n' + t.hashtags.join(' ') : ''))
            .then(() => Toast.success('Kopiert!'));
        API.post('/admin/content/caption-templates/' + id + '/use');
    },

    async _delete(id) {
        if (!confirm('Vorlage l\u00f6schen?')) return;
        await API.del('/admin/content/caption-templates/' + id);
        Toast.success('Gel\u00f6scht'); this._load();
    },

    _filterCat(cat) {
        const items = document.querySelectorAll('#cpt-list .card');
        const tmps = this._templates;
        items.forEach((el, i) => {
            if (i < tmps.length) el.style.display = (tmps[i].category === cat) ? '' : 'none';
        });
    },

    // External API: Get templates for KI reference
    async getForPrompt(platform) {
        if (!this._templates.length) {
            const res = await API.get('/admin/content/caption-templates?limit=10' + (platform ? '&platform=' + platform : ''));
            this._templates = res?.templates || [];
        }
        return this._templates.slice(0, 5).map(t => t.template_text).join('\n---\n');
    },

    _esc(t) { const d = document.createElement('div'); d.textContent = t || ''; return d.innerHTML; }
};
