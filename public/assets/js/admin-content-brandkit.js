/**
 * glulando.de — Content Brand Kit v1.0
 * Admin definiert: Farben, Fonts, Logo-Platzierung, Wasserzeichen
 * Wird bei Content-Generierung automatisch angewendet
 * REGEL: < 300 Zeilen
 */

window.ContentBrandKit = {
    _kit: null,

    open() {
        const ov = document.createElement('div'); ov.className = 'modal-overlay'; ov.id = 'bk-ov';
        ov.innerHTML = `
        <div class="modal" style="max-width:520px;width:calc(100% - 24px);margin:12px auto;max-height:92vh;overflow-y:auto;">
            <div class="modal-header flex justify-between items-center">
                <h2 style="margin:0;font-size:18px;">\uD83C\uDFA8 Brand Kit</h2>
                <button class="btn btn-ghost" onclick="document.getElementById('bk-ov')?.remove()">\u2715</button>
            </div>
            <div class="modal-body" style="padding:16px;" id="bk-body">
                <div class="skeleton" style="height:300px;"></div>
            </div>
        </div>`;
        document.body.appendChild(ov);
        ov.addEventListener('click', e => { if (e.target === ov) ov.remove(); });
        this._load();
    },

    async _load() {
        const res = await API.get('/admin/content/brand-kit');
        this._kit = res?.brand_kit || {};
        this._render();
    },

    _render() {
        const k = this._kit;
        const colors = k.brand_colors || {};
        const presets = { modern: 'Modern', minimal: 'Minimal', bold: 'Bold', elegant: 'Elegant', playful: 'Playful' };
        const positions = { 'top-left': '\u2196 Oben Links', 'top-right': '\u2197 Oben Rechts', 'bottom-left': '\u2199 Unten Links', 'bottom-right': '\u2198 Unten Rechts', center: '\u2B1C Mitte' };

        document.getElementById('bk-body').innerHTML = `
        <div style="background:linear-gradient(135deg,#8B5CF622,#3B82F622);border-radius:12px;padding:14px;border:1px solid #8B5CF644;margin-bottom:16px;">
            <div style="font-size:13px;">Definiere dein Brand Kit einmalig. Alle generierten Medien (Reels, Stories, Carousels, Thumbnails) bekommen automatisch dein Branding.</div>
        </div>

        <div style="font-size:14px;font-weight:600;margin-bottom:10px;">\uD83C\uDFA8 Farben</div>
        <div style="display:grid;grid-template-columns:1fr 1fr 1fr;gap:8px;margin-bottom:16px;">
            <div class="form-group"><label class="form-label text-xs">Prim\u00e4r</label>
                <div class="flex gap-1 items-center"><input type="color" id="bk-c1" value="${colors.primary || '#1E40AF'}" style="width:36px;height:36px;border:none;cursor:pointer;">
                <input class="form-input" id="bk-c1t" value="${colors.primary || '#1E40AF'}" style="font-size:11px;"></div></div>
            <div class="form-group"><label class="form-label text-xs">Sekund\u00e4r</label>
                <div class="flex gap-1 items-center"><input type="color" id="bk-c2" value="${colors.secondary || '#F59E0B'}" style="width:36px;height:36px;border:none;cursor:pointer;">
                <input class="form-input" id="bk-c2t" value="${colors.secondary || '#F59E0B'}" style="font-size:11px;"></div></div>
            <div class="form-group"><label class="form-label text-xs">Akzent</label>
                <div class="flex gap-1 items-center"><input type="color" id="bk-c3" value="${colors.accent || '#EC4899'}" style="width:36px;height:36px;border:none;cursor:pointer;">
                <input class="form-input" id="bk-c3t" value="${colors.accent || '#EC4899'}" style="font-size:11px;"></div></div>
        </div>

        <div style="font-size:14px;font-weight:600;margin-bottom:10px;">\uD83D\uDD24 Typografie</div>
        <div style="display:grid;grid-template-columns:1fr 1fr;gap:8px;margin-bottom:16px;">
            <div class="form-group"><label class="form-label text-xs">Headline-Font</label>
                <select class="form-select" id="bk-font-h"><option>Inter</option><option>Poppins</option><option>Montserrat</option><option>Playfair Display</option><option>Oswald</option><option>Roboto</option><option>Raleway</option></select></div>
            <div class="form-group"><label class="form-label text-xs">Body-Font</label>
                <select class="form-select" id="bk-font-b"><option>Inter</option><option>Open Sans</option><option>Lato</option><option>Nunito</option><option>Roboto</option></select></div>
        </div>

        <div style="font-size:14px;font-weight:600;margin-bottom:10px;">\uD83C\uDFAF Logo & Wasserzeichen</div>
        <div class="form-group"><label class="form-label text-xs">Logo URL</label>
            <div class="flex gap-2 items-center">
                ${k.logo_url ? `<img src="${k.logo_url}" style="width:40px;height:40px;border-radius:6px;object-fit:contain;background:var(--bg-secondary);">` : ''}
                <input class="form-input" id="bk-logo" value="${k.logo_url || ''}" placeholder="https://... oder aus Branding">
                <button class="btn btn-ghost btn-sm" id="bk-logo-sync" title="Aus Branding laden">\uD83D\uDD04</button>
            </div></div>
        <div style="display:grid;grid-template-columns:1fr 1fr;gap:8px;margin-bottom:8px;">
            <div class="form-group"><label class="form-label text-xs">Logo-Position</label>
                <select class="form-select" id="bk-logo-pos">${Object.entries(positions).map(([k2,v]) => `<option value="${k2}" ${k.logo_position === k2 ? 'selected' : ''}>${v}</option>`).join('')}</select></div>
            <div class="form-group"><label class="form-label text-xs">Logo-Opacity</label>
                <input type="range" id="bk-logo-op" min="0.1" max="1" step="0.1" value="${k.logo_opacity || 0.8}" style="width:100%;margin-top:8px;">
                <div class="text-xs text-muted text-center" id="bk-logo-op-val">${Math.round((k.logo_opacity || 0.8) * 100)}%</div></div>
        </div>
        <div class="form-group">
            <label class="form-label text-xs flex items-center gap-2">
                <input type="checkbox" id="bk-wm-on" ${k.watermark_enabled ? 'checked' : ''}> Wasserzeichen aktivieren</label>
            <input class="form-input" id="bk-wm-text" value="${this._esc(k.watermark_text || '')}" placeholder="@deineMarke" style="${k.watermark_enabled ? '' : 'opacity:.5;'}"></div>

        <div style="font-size:14px;font-weight:600;margin-bottom:10px;">\uD83D\uDDBC\uFE0F Overlay-Stil</div>
        <div style="display:grid;grid-template-columns:1fr 1fr;gap:8px;margin-bottom:8px;">
            <div class="form-group"><label class="form-label text-xs">Text-Farbe</label>
                <input type="color" id="bk-txt-col" value="${k.default_text_color || '#FFFFFF'}" style="width:100%;height:32px;border:none;cursor:pointer;"></div>
            <div class="form-group"><label class="form-label text-xs">BG-Overlay</label>
                <input type="color" id="bk-bg-col" value="${k.default_bg_overlay || '#000000'}" style="width:100%;height:32px;border:none;cursor:pointer;"></div>
        </div>
        <div class="form-group"><label class="form-label text-xs">Stil-Preset</label>
            <div class="flex gap-2 flex-wrap">${Object.entries(presets).map(([pk,pv]) =>
                `<button class="btn btn-sm bk-preset ${k.style_preset === pk ? 'btn-primary' : 'btn-ghost'}" data-p="${pk}">${pv}</button>`).join('')}
            </div></div>

        <div id="bk-preview" style="margin:16px 0;border-radius:12px;overflow:hidden;aspect-ratio:1;max-width:200px;margin:16px auto;position:relative;background:#111;">
            <div id="bk-prev-inner" style="position:absolute;inset:0;display:flex;align-items:center;justify-content:center;padding:16px;">
                <div style="text-align:center;color:#fff;"><div style="font-size:18px;font-weight:700;">Headline</div><div style="font-size:12px;opacity:.8;">Subline Text</div></div>
            </div>
        </div>

        <div class="flex gap-2">
            <button class="btn btn-ghost flex-1" onclick="document.getElementById('bk-ov')?.remove()">Abbrechen</button>
            <button class="btn btn-primary flex-1" id="bk-save">\uD83D\uDCBE Speichern</button>
        </div>`;

        // Sync color inputs
        ['c1','c2','c3'].forEach(id => {
            document.getElementById('bk-'+id).oninput = e => document.getElementById('bk-'+id+'t').value = e.target.value;
            document.getElementById('bk-'+id+'t').oninput = e => document.getElementById('bk-'+id).value = e.target.value;
        });

        document.getElementById('bk-logo-op').oninput = e => document.getElementById('bk-logo-op-val').textContent = Math.round(e.target.value * 100) + '%';
        document.getElementById('bk-wm-on').onchange = e => document.getElementById('bk-wm-text').style.opacity = e.target.checked ? '1' : '.5';
        document.querySelectorAll('.bk-preset').forEach(b => b.onclick = () => {
            document.querySelectorAll('.bk-preset').forEach(x => x.className = 'btn btn-sm bk-preset btn-ghost');
            b.className = 'btn btn-sm bk-preset btn-primary';
        });

        document.getElementById('bk-logo-sync').onclick = () => {
            const logo = State.webapp?.logo_url;
            if (logo) { document.getElementById('bk-logo').value = logo; Toast.success('Logo geladen'); }
            else Toast.error('Kein Logo im Branding');
        };

        if (k.font_headline) document.getElementById('bk-font-h').value = k.font_headline;
        if (k.font_body) document.getElementById('bk-font-b').value = k.font_body;

        document.getElementById('bk-save').onclick = () => this._save();
    },

    async _save() {
        const preset = document.querySelector('.bk-preset.btn-primary')?.dataset.p || 'modern';
        const payload = {
            brand_colors: {
                primary: document.getElementById('bk-c1').value,
                secondary: document.getElementById('bk-c2').value,
                accent: document.getElementById('bk-c3').value,
            },
            font_headline: document.getElementById('bk-font-h').value,
            font_body: document.getElementById('bk-font-b').value,
            logo_url: document.getElementById('bk-logo').value.trim(),
            logo_position: document.getElementById('bk-logo-pos').value,
            logo_opacity: parseFloat(document.getElementById('bk-logo-op').value),
            watermark_enabled: document.getElementById('bk-wm-on').checked ? 1 : 0,
            watermark_text: document.getElementById('bk-wm-text').value.trim(),
            default_text_color: document.getElementById('bk-txt-col').value,
            default_bg_overlay: document.getElementById('bk-bg-col').value,
            style_preset: preset,
        };
        const res = await API.post('/admin/content/brand-kit', payload);
        if (res) { Toast.success('Brand Kit gespeichert!'); document.getElementById('bk-ov')?.remove(); }
        else Toast.error('Fehler');
    },

    // External: get brand kit for content generation prompts
    async getForPrompt() {
        if (!this._kit) {
            const res = await API.get('/admin/content/brand-kit');
            this._kit = res?.brand_kit || {};
        }
        return this._kit;
    },

    _esc(t) { const d = document.createElement('div'); d.textContent = t || ''; return d.innerHTML; }
};
