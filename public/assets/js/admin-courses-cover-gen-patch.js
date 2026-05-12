/**
 * glulando — admin-courses-cover-gen-patch.js v1.1 (Mai 2026)
 *
 * Fügt Cover-Generator-UI ins Kurs-Grunddaten-Modal ein:
 *   - 2 Buttons unter "Thumbnail-URL": 🎁 3D-Box (sofort) + 🎨 KI-Cover (~30 Sek)
 *   - Klick → Loading → Preview erscheint inline → Buttons "Übernehmen" + "Neu" + Download
 *
 * v1.1: FIX — `window.API` ist undefined. Direkt `API` und `Toast` nutzen.
 *
 * Backend: POST /admin/courses/cover-generate
 * Mobile-optimiert.
 */

(function () {
    if (window.__GL_COURSE_COVER_PATCH) return;
    window.__GL_COURSE_COVER_PATCH = true;

    const obs = new MutationObserver((muts) => {
        for (const m of muts) {
            for (const node of m.addedNodes) {
                if (node.nodeType !== 1) continue;
                const thumb = node.querySelector?.('#cm-thumb');
                if (thumb && !thumb.dataset.coverPatched) {
                    thumb.dataset.coverPatched = '1';
                    injectGenerator(thumb);
                }
            }
        }
    });
    obs.observe(document.body, { childList: true, subtree: true });

    function injectGenerator(thumbInput) {
        const group = thumbInput.closest('.form-group');
        if (!group) return;

        const wrap = document.createElement('div');
        wrap.id = 'cm-cover-gen';
        wrap.style.cssText = 'margin-top:8px';
        wrap.innerHTML = `
            <div style="display:flex;gap:6px;flex-wrap:wrap">
                <button type="button" class="btn btn-ghost" id="cg-box"
                    style="flex:1;min-width:130px;padding:8px 10px;font-size:12px;font-weight:600">
                    🎁 3D-Box generieren
                </button>
                <button type="button" class="btn btn-ghost" id="cg-ai"
                    style="flex:1;min-width:130px;padding:8px 10px;font-size:12px;font-weight:600;background:linear-gradient(135deg,#8b5cf6,#4f46e5);color:#fff">
                    🎨 KI-Cover (~30s)
                </button>
            </div>
            <p class="text-xs text-muted" style="margin:6px 0 0">
                3D-Box ist sofort fertig. KI-Cover braucht einen API-Key (Gemini/OpenAI/fal.ai) und ca. 30 Sek.
            </p>
            <div id="cg-preview" style="display:none;margin-top:10px"></div>
        `;
        group.appendChild(wrap);

        wrap.querySelector('#cg-box').onclick = () => runGenerate('box');
        wrap.querySelector('#cg-ai').onclick  = () => runGenerate('ai');
    }

    async function runGenerate(mode) {
        const modal = document.querySelector('div[style*="position:fixed"] div[style*="max-width:560px"]') || document;
        const v = (sel) => (modal.querySelector?.(sel)?.value || '').trim();

        const title = v('#cm-title');
        if (!title) {
            (typeof Toast !== 'undefined') && Toast.error?.('Bitte erst einen Titel eingeben');
            return;
        }
        const desc = v('#cm-headline') || v('#cm-desc').slice(0, 120);

        const previewEl = document.getElementById('cg-preview');
        const boxBtn = document.getElementById('cg-box');
        const aiBtn  = document.getElementById('cg-ai');
        if (!previewEl) return;

        boxBtn.disabled = true; aiBtn.disabled = true;
        previewEl.style.display = 'block';
        previewEl.innerHTML = `
            <div style="padding:14px;background:var(--bg-secondary);border:1px solid var(--border);border-radius:8px;text-align:center;font-size:13px;color:var(--text-muted)">
                ${mode === 'ai' ? '🎨 KI generiert Cover... (kann bis 30 Sek dauern)' : '🎁 3D-Box wird gerendert...'}
                <div class="skeleton" style="height:160px;margin-top:10px;border-radius:6px"></div>
            </div>
        `;

        try {
            if (typeof API === 'undefined' || !API?.post) {
                throw new Error('API-Helper nicht verfügbar — Seite neu laden');
            }

            const payload = { mode, title, description: desc };
            const res = await API.post('/admin/courses/cover-generate', payload);
            const data = res?.data || res;
            if (!data?.url) {
                throw new Error(res?.message || 'Keine URL zurückgegeben');
            }

            const absUrl = data.url.startsWith('http') ? data.url
                          : `${location.protocol}//${location.host}${data.url}`;
            const styleLabel = data.mode === 'ai'
                ? `KI · ${data.style || ''}`
                : (data.theme ? `3D-Box · ${data.theme}` : '3D-Box');

            previewEl.innerHTML = `
                <div style="padding:10px;background:var(--bg-secondary);border:1px solid var(--border);border-radius:8px">
                    <div style="position:relative;aspect-ratio:4/5;max-width:200px;margin:0 auto 10px;border-radius:6px;overflow:hidden;background:#0f172a">
                        <img src="${absUrl}" alt="Cover Preview" style="width:100%;height:100%;object-fit:cover;display:block">
                    </div>
                    <div style="text-align:center;font-size:11px;color:var(--text-muted);margin-bottom:10px">${styleLabel}</div>
                    <div style="display:flex;gap:6px;flex-wrap:wrap">
                        <button type="button" class="btn btn-primary" id="cg-use" style="flex:1;min-width:110px;padding:8px 10px;font-size:12px">✓ Übernehmen</button>
                        <button type="button" class="btn btn-ghost" id="cg-retry" style="flex:1;min-width:90px;padding:8px 10px;font-size:12px">🔄 Neu</button>
                        <a href="${absUrl}" download class="btn btn-ghost" style="flex:1;min-width:90px;padding:8px 10px;font-size:12px;text-decoration:none;text-align:center">⬇ Download</a>
                    </div>
                    <p class="text-xs text-muted" style="margin:8px 0 0;text-align:center">Mit „Download" speicherst du das Bild für den DS24-Upload als Produktbild.</p>
                </div>
            `;

            document.getElementById('cg-use').onclick = () => {
                const thumb = document.getElementById('cm-thumb');
                if (thumb) {
                    thumb.value = absUrl;
                    thumb.dispatchEvent(new Event('input', { bubbles: true }));
                    (typeof Toast !== 'undefined') && Toast.success?.('Cover übernommen');
                    previewEl.style.display = 'none';
                }
            };
            document.getElementById('cg-retry').onclick = () => runGenerate(mode);
        } catch (err) {
            console.error('[cover-gen]', err);
            previewEl.innerHTML = `
                <div style="padding:12px;background:#fef2f2;border:1px solid #fca5a5;border-radius:8px;color:#7f1d1d;font-size:12px">
                    Fehler: ${(err?.message || 'Unbekannt')}
                </div>
            `;
        } finally {
            boxBtn.disabled = false; aiBtn.disabled = false;
        }
    }
})();
