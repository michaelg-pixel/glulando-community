/**
 * glulando — Builder KI-Create Patch v1.1 (03.07.2026)
 *
 * Ersetzt den "＋ Neue Seite"-Flow auf /admin/builder durch ein
 * Bottom-Sheet: Beschreibung eingeben -> KI generiert komplette Seite
 * (POST /admin/builder/ai/generate) -> Seite angelegt -> Editor.
 * v1.1: 📷 Screenshot hochladen -> KI baut die Seite 1:1 nach
 *       (Canvas-Downscale auf max 1400px, JPEG; POST
 *       /admin/builder/ai/generate-from-image).
 * Fallback "Leer starten" bleibt erhalten. Additiver Patch,
 * admin-builder-pages.js bleibt unveraendert.
 */

const _bldAiCreateInterval = setInterval(() => {
    if (!location.pathname.startsWith('/admin/builder')
        || location.pathname.startsWith('/admin/builder-editor')) return;

    const hook = (btn) => {
        if (!btn || btn.dataset.aiHooked) return;
        btn.dataset.aiHooked = '1';
        btn.onclick = openAiSheet;
    };
    hook(document.getElementById('bld-add'));
    hook(document.getElementById('bld-add-empty'));

    // Datei -> herunterskalierte JPEG-DataURL (max 1400px, spart Upload + KI-Kosten)
    function fileToDataUrl(file) {
        return new Promise((resolve, reject) => {
            const img = new Image();
            const url = URL.createObjectURL(file);
            img.onload = () => {
                URL.revokeObjectURL(url);
                const MAX = 1400;
                let { width: w, height: h } = img;
                if (w > MAX || h > MAX) {
                    const f = MAX / Math.max(w, h);
                    w = Math.round(w * f); h = Math.round(h * f);
                }
                const c = document.createElement('canvas');
                c.width = w; c.height = h;
                c.getContext('2d').drawImage(img, 0, 0, w, h);
                resolve(c.toDataURL('image/jpeg', 0.85));
            };
            img.onerror = () => { URL.revokeObjectURL(url); reject(new Error('Bild konnte nicht gelesen werden')); };
            img.src = url;
        });
    }

    async function createPage(gen, btn, resetLabel) {
        const res = await API.post('/admin/builder/pages', {
            title: gen.title || 'Neue Seite',
            blocks: gen.blocks,
        });
        if (res?.id) {
            Toast.success('Seite von KI erstellt ✨');
            location.href = '/admin/builder-editor?id=' + res.id;
        } else if (btn) {
            btn.disabled = false; btn.textContent = resetLabel;
        }
    }

    function openAiSheet() {
        const m = document.createElement('div');
        m.style.cssText = 'position:fixed;inset:0;background:rgba(0,0,0,.5);z-index:9999;display:flex;align-items:flex-end;justify-content:center;';
        m.innerHTML = `
        <div style="background:var(--bg);border-radius:16px 16px 0 0;max-width:560px;width:100%;max-height:85vh;overflow-y:auto;padding:20px 20px 28px">
            <h3 style="margin:0 0 6px">✨ Seite mit KI erstellen</h3>
            <p class="text-sm text-muted" style="margin:0 0 12px">Beschreibe dein Angebot — die KI baut die komplette Landingpage.</p>
            <textarea class="form-textarea" id="bldai-prompt" rows="4" maxlength="2000"
                placeholder="z.B. Landingpage für mein 5€ WordPress-Plugin 'MemberPilot'. Dunkler Hintergrund, YouTube-Video: https://... Kauf-Link: https://..."></textarea>
            <button class="btn btn-primary" id="bldai-go" style="width:100%;margin-top:12px;padding:14px">✨ Seite generieren</button>
            <div style="display:flex;align-items:center;gap:10px;margin:14px 0 10px">
                <div style="flex:1;height:1px;background:var(--border,#e2e8f0)"></div>
                <span class="text-xs text-muted">oder</span>
                <div style="flex:1;height:1px;background:var(--border,#e2e8f0)"></div>
            </div>
            <button class="btn btn-ghost" id="bldai-shot" style="width:100%;padding:14px;border:2px dashed var(--border,#cbd5e1)">📷 Screenshot hochladen — Seite 1:1 nachbauen</button>
            <input type="file" id="bldai-file" accept="image/png,image/jpeg,image/webp" style="display:none">
            <button class="btn btn-ghost" id="bldai-blank" style="width:100%;margin-top:8px">Leer starten</button>
        </div>`;
        document.body.appendChild(m);
        m.onclick = e => { if (e.target === m) m.remove(); };

        m.querySelector('#bldai-blank').onclick = async () => {
            const title = prompt('Wie soll die Seite heißen?');
            if (!title || !title.trim()) return;
            const res = await API.post('/admin/builder/pages', {
                title: title.trim(),
                blocks: [{ type: 'hero', props: { headline: title.trim(), cta_text: 'Jetzt starten', cta_url: '#' } }],
            });
            if (res?.id) location.href = '/admin/builder-editor?id=' + res.id;
        };

        // 📷 Screenshot -> Vision-KI baut Seite nach
        const shotBtn = m.querySelector('#bldai-shot');
        const fileInp = m.querySelector('#bldai-file');
        shotBtn.onclick = () => fileInp.click();
        fileInp.onchange = async () => {
            const file = fileInp.files && fileInp.files[0];
            if (!file) return;
            shotBtn.disabled = true;
            shotBtn.textContent = '🧠 KI analysiert Screenshot… (bis 90 Sek.)';
            try {
                const dataUrl = await fileToDataUrl(file);
                const hint = m.querySelector('#bldai-prompt').value.trim();
                const gen = await API.post('/admin/builder/ai/generate-from-image', { image: dataUrl, hint });
                if (gen?.blocks) {
                    await createPage(gen, shotBtn, '📷 Screenshot hochladen — Seite 1:1 nachbauen');
                    return;
                }
            } catch (e) {
                Toast.error('Screenshot konnte nicht verarbeitet werden');
            }
            shotBtn.disabled = false;
            shotBtn.textContent = '📷 Screenshot hochladen — Seite 1:1 nachbauen';
            fileInp.value = '';
        };

        m.querySelector('#bldai-go').onclick = async () => {
            const p = m.querySelector('#bldai-prompt').value.trim();
            if (!p) { Toast.error('Bitte Angebot beschreiben'); return; }
            const btn = m.querySelector('#bldai-go');
            btn.disabled = true;
            btn.textContent = '🧠 KI erstellt deine Seite… (bis 60 Sek.)';
            const gen = await API.post('/admin/builder/ai/generate', { prompt: p });
            if (!gen?.blocks) {
                btn.disabled = false;
                btn.textContent = '✨ Seite generieren';
                return; // API-Helper zeigt Fehler-Toast
            }
            await createPage(gen, btn, '✨ Seite generieren');
        };
    }
}, 500);
