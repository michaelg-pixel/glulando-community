/**
 * glulando — admin-courses-cover-gen-patch.js v1.5 (Juni 2026)
 *
 * Cover-Generator-UI im Kurs-Grunddaten-Modal:
 *   - 🎁 3D-Box (sofort, PHP-GD lokal) + 🎨 KI-Cover (~30s, Gemini/OpenAI/fal.ai)
 *
 * v1.5: + DS24-Download (transparent) — erzeugt aus dem fertigen Cover eine
 *   quadratische, transparente PNG-Variante (max 500px) für den DS24-Upload.
 *   Nutzt /cover-transparentize (fal.ai birefnet im Backend).
 * v1.4: TIMEOUT_AI 90s→240s (Backend macht 2x Gemini je 120s).
 * v1.3: Vorschau-Box auf breites 16:9-Format + volle Breite (object-fit:contain).
 * v1.2: FIX "Keine URL" — eigener fetch() statt API.post() (bypass 25s-Timeout).
 * v1.1: API/Toast direkt statt window.API
 *
 * Endpoints: POST /api/v1/admin/courses/cover-generate
 *            POST /api/v1/admin/courses/cover-transparentize
 * Mobile-optimiert.
 */

(function () {
    if (window.__GL_COURSE_COVER_PATCH) return;
    window.__GL_COURSE_COVER_PATCH = true;

    const TIMEOUT_BOX   = 15000;    // 3D-Box: schnell, nur lokal
    const TIMEOUT_AI    = 240000;   // KI-Cover: bis zu 240s (Backend: 2x Gemini je 120s)
    const TIMEOUT_TRANS = 90000;    // DS24-Transparent: fal.ai birefnet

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
                🎁 3D-Box: sofort fertig, kein API-Key nötig. 🎨 KI-Cover: braucht Gemini-, OpenAI- oder fal.ai-Key (~30 Sek).
            </p>
            <div id="cg-preview" style="display:none;margin-top:10px"></div>
        `;
        group.appendChild(wrap);

        wrap.querySelector('#cg-box').onclick = () => runGenerate('box');
        wrap.querySelector('#cg-ai').onclick  = () => runGenerate('ai');
    }

    /**
     * Eigener fetch — bypasst api-resilience-patch.
     * Wirft Error mit echter Server-Message bei Fehler.
     */
    async function apiFetch(endpoint, payload, timeoutMs) {
        const base = (typeof API !== 'undefined' && API?.base) ? API.base : '/api/v1';
        const url  = base + endpoint;

        const headers = { 'Content-Type': 'application/json', 'Accept': 'application/json' };
        const tok = (typeof State !== 'undefined' && State?.token) ? State.token : null;
        if (tok) headers['Authorization'] = 'Bearer ' + tok;

        const ctrl = new AbortController();
        const timer = setTimeout(() => ctrl.abort(), timeoutMs);

        try {
            const res = await fetch(url, {
                method: 'POST',
                headers,
                credentials: 'include',
                body: JSON.stringify(payload),
                signal: ctrl.signal
            });
            clearTimeout(timer);

            let data = null;
            try { data = await res.json(); } catch (_) { /* leere/kaputte Response */ }

            if (!res.ok) {
                const msg = data?.message || data?.error || `Server-Fehler ${res.status}`;
                const err = new Error(msg);
                err.status = res.status;
                throw err;
            }
            // API wrapped Format: { success, data: {...} } ODER direkt { url, ... }
            return data?.data || data || {};
        } catch (e) {
            clearTimeout(timer);
            if (e.name === 'AbortError') {
                throw new Error('Zeitüberschreitung nach ' + Math.round(timeoutMs/1000) + 's — bitte erneut versuchen.');
            }
            throw e;
        }
    }

    function toAbs(url) {
        return url.startsWith('http') ? url : `${location.protocol}//${location.host}${url}`;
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
                ${mode === 'ai' ? '🎨 KI generiert Cover... (kann bis zu 2 Min dauern, bitte warten)' : '🎁 3D-Box wird gerendert...'}
                <div class="skeleton" style="height:160px;margin-top:10px;border-radius:6px"></div>
            </div>
        `;

        try {
            const payload = { mode, title, description: desc };
            const timeout = mode === 'ai' ? TIMEOUT_AI : TIMEOUT_BOX;
            const data = await apiFetch('/admin/courses/cover-generate', payload, timeout);

            if (!data?.url) {
                throw new Error(data?.message || 'Server gab keine URL zurück');
            }

            const absUrl = toAbs(data.url);
            const styleLabel = data.mode === 'ai'
                ? `KI · ${data.style || ''}`
                : (data.theme ? `3D-Box · ${data.theme}` : '3D-Box');

            renderPreview(absUrl, data.url, styleLabel, mode);
        } catch (err) {
            console.error('[cover-gen]', err);
            previewEl.innerHTML = `
                <div style="padding:12px;background:#fef2f2;border:1px solid #fca5a5;border-radius:8px;color:#7f1d1d;font-size:12px;line-height:1.5">
                    <strong>Fehler:</strong> ${escapeHtml(err?.message || 'Unbekannt')}
                </div>
            `;
        } finally {
            boxBtn.disabled = false; aiBtn.disabled = false;
        }
    }

    function renderPreview(absUrl, relUrl, styleLabel, mode) {
        const previewEl = document.getElementById('cg-preview');
        if (!previewEl) return;

        previewEl.innerHTML = `
            <div style="padding:10px;background:var(--bg-secondary);border:1px solid var(--border);border-radius:8px">
                <div style="position:relative;aspect-ratio:16/9;width:100%;margin:0 auto 10px;border-radius:6px;overflow:hidden;background:#0f172a">
                    <img src="${absUrl}" alt="Cover Preview" style="width:100%;height:100%;object-fit:contain;display:block">
                </div>
                <div style="text-align:center;font-size:11px;color:var(--text-muted);margin-bottom:10px">${styleLabel}</div>
                <div style="display:flex;gap:6px;flex-wrap:wrap">
                    <button type="button" class="btn btn-primary" id="cg-use" style="flex:1;min-width:110px;padding:8px 10px;font-size:12px">✓ Übernehmen</button>
                    <button type="button" class="btn btn-ghost" id="cg-retry" style="flex:1;min-width:80px;padding:8px 10px;font-size:12px">🔄 Neu</button>
                    <a href="${absUrl}" download class="btn btn-ghost" style="flex:1;min-width:90px;padding:8px 10px;font-size:12px;text-decoration:none;text-align:center">⬇ Download</a>
                </div>
                <button type="button" class="btn btn-ghost" id="cg-ds24"
                    style="width:100%;margin-top:6px;padding:8px 10px;font-size:12px;font-weight:600">
                    🛒 DS24-Variante (transparent) herunterladen
                </button>
                <div id="cg-ds24-result" style="margin-top:8px"></div>
                <p class="text-xs text-muted" style="margin:8px 0 0;text-align:center">„Download" = Cover mit Hintergrund. „DS24-Variante" = transparenter Hintergrund, quadratisch, fertig für den DS24-Produktbild-Upload.</p>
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
        document.getElementById('cg-ds24').onclick = (e) => makeDs24(relUrl, e.currentTarget);
    }

    async function makeDs24(relUrl, btn) {
        const resultEl = document.getElementById('cg-ds24-result');
        if (btn) { btn.disabled = true; btn.textContent = '⏳ Erstelle transparente DS24-Variante...'; }
        if (resultEl) resultEl.innerHTML = '';

        try {
            const data = await apiFetch('/admin/courses/cover-transparentize', { url: relUrl }, TIMEOUT_TRANS);
            if (!data?.url) throw new Error(data?.message || 'Keine URL zurück');

            const dsAbs = toAbs(data.url);
            if (resultEl) {
                resultEl.innerHTML = `
                    <div style="padding:8px;background:#fff;border:1px solid var(--border);border-radius:8px;text-align:center">
                        <div style="background-image:linear-gradient(45deg,#eee 25%,transparent 25%,transparent 75%,#eee 75%),linear-gradient(45deg,#eee 25%,#fff 25%,#fff 75%,#eee 75%);background-size:16px 16px;background-position:0 0,8px 8px;border-radius:6px;padding:8px;display:inline-block">
                            <img src="${dsAbs}" alt="DS24 transparent" style="max-width:160px;max-height:160px;display:block">
                        </div>
                        <a href="${dsAbs}" download class="btn btn-primary" style="display:block;margin-top:8px;padding:8px 10px;font-size:12px;text-decoration:none">⬇ DS24-Bild herunterladen (PNG, transparent)</a>
                    </div>
                `;
            }
            (typeof Toast !== 'undefined') && Toast.success?.('DS24-Variante fertig');
        } catch (err) {
            console.error('[cover-ds24]', err);
            if (resultEl) {
                resultEl.innerHTML = `
                    <div style="padding:10px;background:#fef2f2;border:1px solid #fca5a5;border-radius:8px;color:#7f1d1d;font-size:12px;line-height:1.5">
                        <strong>Fehler:</strong> ${escapeHtml(err?.message || 'Unbekannt')}
                    </div>
                `;
            }
        } finally {
            if (btn) { btn.disabled = false; btn.textContent = '🛒 DS24-Variante (transparent) herunterladen'; }
        }
    }

    function escapeHtml(s) {
        return String(s).replace(/[&<>"']/g, c => (
            {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]
        ));
    }
})();
