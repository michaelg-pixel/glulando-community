/**
 * glulando.de — Content Repurpose v3.0
 * v3.0: Upload → direkt Text-Editor (kein Zwischenschritt)
 */

window.ContentRepurpose = {
    _file: null, _previewUrl: null,

    open() {
        this._file = null; this._previewUrl = null;
        const ov = document.createElement('div'); ov.className = 'modal-overlay'; ov.id = 'crp-ov';
        ov.innerHTML = `
        <div class="modal" style="max-width:540px;width:calc(100% - 24px);margin:12px auto;max-height:92vh;overflow-y:auto;">
            <div class="modal-header flex justify-between items-center">
                <div class="flex items-center gap-2">
                    <div style="width:34px;height:34px;border-radius:50%;background:linear-gradient(135deg,#10B981,#3B82F6);display:flex;align-items:center;justify-content:center;font-size:16px;">\u2B06\uFE0F</div>
                    <div><div class="font-semibold" style="font-size:15px;">Content erstellen</div>
                    <div class="text-xs text-muted">Bild hochladen \u2192 Text + Style</div></div>
                </div>
                <button class="btn btn-ghost" onclick="document.getElementById('crp-ov')?.remove()">\u2715</button>
            </div>
            <div class="modal-body" style="padding:16px;" id="crp-body">
                <div id="crp-drop" style="border:2px dashed var(--border);border-radius:12px;padding:40px 16px;text-align:center;cursor:pointer;">
                    <div style="font-size:40px;margin-bottom:8px;">\uD83D\uDCC1</div>
                    <div style="font-size:16px;font-weight:600;margin-bottom:4px;">Bild hochladen</div>
                    <div class="text-sm text-muted">Drag &amp; Drop oder klicken</div>
                    <div class="text-xs text-muted mt-2">PNG, JPG, WEBP \u2022 max 100MB</div>
                    <input type="file" id="crp-file" accept="image/*" style="display:none;">
                </div>
            </div>
        </div>`;
        document.body.appendChild(ov);
        ov.addEventListener('click', e => { if (e.target === ov) ov.remove(); });

        const drop = document.getElementById('crp-drop');
        const inp = document.getElementById('crp-file');
        drop.onclick = () => inp.click();
        drop.ondragover = e => { e.preventDefault(); drop.style.borderColor = 'var(--primary)'; };
        drop.ondragleave = () => { drop.style.borderColor = 'var(--border)'; };
        drop.ondrop = e => { e.preventDefault(); drop.style.borderColor = 'var(--border)'; if (e.dataTransfer.files.length) this._onFile(e.dataTransfer.files[0]); };
        inp.onchange = () => { if (inp.files[0]) this._onFile(inp.files[0]); };
    },

    _onFile(file) {
        if (file.size > 100 * 1024 * 1024) { Toast.error('Max 100MB'); return; }
        if (!file.type.startsWith('image')) { Toast.error('Nur Bilder'); return; }
        this._file = file;
        this._previewUrl = URL.createObjectURL(file);
        // Close upload modal, open text editor directly
        document.getElementById('crp-ov')?.remove();
        if (window.ContentTextEditor) {
            window.ContentTextEditor.open(this._previewUrl, this._file);
        } else {
            Toast.error('Text-Editor nicht geladen. Bitte Seite neu laden.');
        }
    }
};
