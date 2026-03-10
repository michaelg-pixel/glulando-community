/**
 * admin-webinar-ai-enhance.js v1.1
 * KI-Add-on Buttons + Share-Link fuer den Webinar-Editor
 *
 * v1.1: + Kopierbarer Share-Link + Embed-Code
 */
(function() {
    const _origOpen = window.openWebinarEditor;
    if (!_origOpen) { console.warn('[WebinarEnhance] openWebinarEditor nicht gefunden'); return; }

    const COSTS = {
        description: { key: 'webinar_description_generate', cr: 1, label: 'Beschreibung' },
        cta:         { key: 'webinar_cta_generate',         cr: 1, label: 'CTA-Texte' },
        scarcity:    { key: 'webinar_scarcity_generate',     cr: 1, label: 'Scarcity' },
        fakechats:   { key: 'webinar_fakechats_generate',    cr: 2, label: 'Fake-Chats' },
        thumbnail:   { key: 'webinar_thumbnail_generate',    cr: 3, label: 'Thumbnail' },
        all:         { key: 'webinar_enhance_all',           cr: 8, label: 'Alles aufhuebschen' },
    };

    function aiBtn(action, cr, label, style) {
        return `<button class="btn btn-sm we-ai-btn" data-action="${action}" 
            style="background:linear-gradient(135deg,#667eea,#764ba2);color:#fff;border:none;
            font-size:12px;padding:4px 10px;border-radius:6px;cursor:pointer;white-space:nowrap;${style || ''}">
            ✨ ${label} <span style="opacity:0.7;font-size:11px;">(${cr} Cr)</span></button>`;
    }

    window.openWebinarEditor = function(webinarId, data, onSave) {
        _origOpen(webinarId, data, onSave);
        if (!webinarId) return;
        setTimeout(() => injectEnhanceUI(webinarId, data), 150);
    };

    function getWebinarUrl(webinarId) {
        return `${location.origin}/webinars/${webinarId}`;
    }

    function injectEnhanceUI(webinarId, data) {
        const overlay = document.querySelector('.modal-overlay:last-of-type');
        if (!overlay) return;

        loadBalance(overlay);

        // ── Share-Link Box im Footer-Bereich ──
        const footer = overlay.querySelector('.flex.justify-between.items-center.mt-4');
        if (footer) {
            // Share-Link ersetzen den einfachen Vorschau-Link
            const leftSlot = footer.querySelector('div:first-child');
            if (leftSlot) {
                const url = getWebinarUrl(webinarId);
                leftSlot.innerHTML = `
                    <div style="display:flex;align-items:center;gap:6px;flex-wrap:wrap;">
                        <div style="display:flex;align-items:center;background:var(--bg-secondary);border-radius:8px;
                            padding:2px 4px 2px 10px;font-size:12px;max-width:320px;overflow:hidden;">
                            <span id="we-share-url" style="white-space:nowrap;overflow:hidden;text-overflow:ellipsis;
                                color:var(--text-secondary);user-select:all;">${url}</span>
                            <button class="btn btn-ghost btn-sm" id="we-copy-link" title="Link kopieren"
                                style="padding:4px 8px;font-size:14px;flex-shrink:0;">📋</button>
                        </div>
                        <a href="${url}" target="_blank" class="btn btn-ghost btn-sm" style="font-size:12px;">👁 Vorschau</a>
                        <button class="btn btn-ghost btn-sm" id="we-show-embed" style="font-size:12px;">&lt;/&gt; Embed</button>
                    </div>`;
            }

            // Copy handler
            overlay.querySelector('#we-copy-link')?.addEventListener('click', () => {
                navigator.clipboard.writeText(getWebinarUrl(webinarId)).then(() => {
                    Toast.success('Link kopiert!');
                    const btn = overlay.querySelector('#we-copy-link');
                    if (btn) { btn.textContent = '✅'; setTimeout(() => btn.textContent = '📋', 1500); }
                });
            });

            // Embed-Code anzeigen
            overlay.querySelector('#we-show-embed')?.addEventListener('click', () => {
                const embedCode = `<iframe src="${getWebinarUrl(webinarId)}?embed=1" width="100%" height="600" frameborder="0" allowfullscreen></iframe>`;
                const existing = overlay.querySelector('#we-embed-box');
                if (existing) { existing.remove(); return; }
                const box = document.createElement('div');
                box.id = 'we-embed-box';
                box.style.cssText = 'margin-top:8px;';
                box.innerHTML = `
                    <div style="background:var(--bg-secondary);border-radius:8px;padding:10px;position:relative;">
                        <div style="font-size:11px;color:var(--text-secondary);margin-bottom:4px;">Embed-Code:</div>
                        <textarea id="we-embed-code" readonly style="width:100%;height:50px;font-family:monospace;
                            font-size:11px;background:var(--bg);border:1px solid var(--border);border-radius:6px;
                            padding:6px;resize:none;">${embedCode}</textarea>
                        <button class="btn btn-sm btn-secondary" id="we-copy-embed" 
                            style="position:absolute;top:8px;right:8px;font-size:11px;">📋 Kopieren</button>
                    </div>`;
                footer.parentNode.insertBefore(box, footer.nextSibling);
                overlay.querySelector('#we-copy-embed')?.addEventListener('click', () => {
                    navigator.clipboard.writeText(embedCode).then(() => Toast.success('Embed-Code kopiert!'));
                });
            });

            // ── KI Enhance Bar ──
            const bar = document.createElement('div');
            bar.id = 'we-enhance-bar';
            bar.style.cssText = 'border-top:1px solid var(--border);padding:12px 0;margin-top:12px;';
            bar.innerHTML = `
                <div style="display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:8px;">
                    <div style="display:flex;align-items:center;gap:6px;flex-wrap:wrap;">
                        <span style="font-size:13px;font-weight:600;">✨ KI-Add-ons:</span>
                        ${aiBtn('description', 1, 'Beschreibung')}
                        ${aiBtn('cta', 1, 'CTA')}
                        ${aiBtn('scarcity', 1, 'Scarcity')}
                        ${aiBtn('fakechats', 2, 'Chats')}
                        ${aiBtn('thumbnail', 3, 'Thumbnail')}
                    </div>
                    <div style="display:flex;align-items:center;gap:8px;">
                        ${aiBtn('all', 8, 'Alles aufhuebschen', 'background:linear-gradient(135deg,#f59e0b,#ef4444);padding:6px 14px;font-size:13px;')}
                        <span id="we-credit-badge" style="font-size:12px;padding:4px 10px;border-radius:6px;
                            background:var(--bg-secondary);font-weight:600;">💰 ...</span>
                    </div>
                </div>
                <div id="we-ai-status" style="margin-top:8px;display:none;"></div>`;
            footer.parentNode.insertBefore(bar, footer);
        }

        // Event Delegation fuer AI-Buttons
        overlay.addEventListener('click', async (e) => {
            const btn = e.target.closest('.we-ai-btn');
            if (!btn) return;
            const action = btn.dataset.action;
            const cost = COSTS[action];
            if (!cost) return;
            if (!confirm(`✨ "${cost.label}" generieren?\n\nKosten: ${cost.cr} Credits`)) return;

            btn.disabled = true;
            const origHtml = btn.innerHTML;
            btn.innerHTML = '<span class="spinner-sm"></span>';
            const statusEl = document.getElementById('we-ai-status');
            if (statusEl) { statusEl.style.display = 'block'; statusEl.innerHTML = `<span class="text-sm" style="color:var(--primary);">⏳ ${cost.label} wird generiert...</span>`; }

            try {
                const ep = action === 'all' ? `/admin/webinars/${webinarId}/enhance/all` : `/admin/webinars/${webinarId}/enhance/${action}`;
                const res = await API.post(ep);
                if (res) { Toast.success(`✨ ${cost.label} generiert!`); applyResult(action, res, overlay); loadBalance(overlay); if (statusEl) statusEl.innerHTML = `<span class="text-sm" style="color:var(--success);">✅ ${cost.label} erfolgreich!</span>`; }
            } catch (err) {
                Toast.error(err.message || 'Fehler'); if (statusEl) statusEl.innerHTML = `<span class="text-sm" style="color:var(--danger);">❌ ${err.message || 'Fehler'}</span>`;
            }
            btn.disabled = false; btn.innerHTML = origHtml;
        });

        // Tab-Inline-Buttons
        const tabs = overlay.querySelector('#we-tabs');
        if (tabs) tabs.addEventListener('click', () => setTimeout(() => injectTabButtons(webinarId, overlay), 100));
        setTimeout(() => injectTabButtons(webinarId, overlay), 200);
    }

    function injectTabButtons(webinarId, overlay) {
        const tc = overlay.querySelector('#we-tab-content');
        if (!tc) return;
        const descField = tc.querySelector('#we-desc');
        if (descField && !descField.parentNode.querySelector('.we-ai-inline')) {
            const w = document.createElement('div'); w.className = 'we-ai-inline'; w.style.cssText = 'display:flex;justify-content:flex-end;margin-top:4px;'; w.innerHTML = aiBtn('description', 1, 'KI schreiben'); descField.parentNode.appendChild(w);
        }
        const ctaField = tc.querySelector('#we-cta-text');
        if (ctaField && !ctaField.parentNode.querySelector('.we-ai-inline')) {
            const w = document.createElement('div'); w.className = 'we-ai-inline'; w.style.cssText = 'display:flex;justify-content:flex-end;margin-top:4px;'; w.innerHTML = aiBtn('cta', 1, 'KI vorschlagen'); ctaField.parentNode.appendChild(w);
        }
        const thumbUrl = tc.querySelector('#we-thumb-url');
        if (thumbUrl && !thumbUrl.parentNode.parentNode.querySelector('.we-ai-inline')) {
            const w = document.createElement('div'); w.className = 'we-ai-inline'; w.style.cssText = 'display:flex;justify-content:flex-end;margin-top:4px;'; w.innerHTML = aiBtn('thumbnail', 3, 'KI generieren'); thumbUrl.parentNode.parentNode.appendChild(w);
        }
    }

    function applyResult(action, res, overlay) {
        const data = res.data || res;
        switch (action) {
            case 'description': { const el = overlay.querySelector('#we-desc'); if (el && data.description) el.value = data.description; break; }
            case 'cta':
                if (data.cta_text) { const el = overlay.querySelector('#we-cta-text'); if (el) el.value = data.cta_text; }
                if (data.cta_button_text) { const el = overlay.querySelector('#we-cta-btn'); if (el) el.value = data.cta_button_text; }
                if (data.offer_title) { const el = overlay.querySelector('#we-offer-title'); if (el) el.value = data.offer_title; }
                break;
            case 'scarcity': Toast.success(`Scarcity: "${data.scarcity_text || ''}"`); break;
            case 'fakechats': Toast.success(`${data.count || 0} Fake-Chats generiert!`); break;
            case 'thumbnail':
                if (data.thumbnail_url) { const el = overlay.querySelector('#we-thumb-url'); if (el) el.value = data.thumbnail_url; const p = overlay.querySelector('#we-thumb-preview'); if (p) p.innerHTML = `<img src="${data.thumbnail_url}" style="max-height:80px;border-radius:8px;">`; }
                break;
            case 'all':
                if (data.description) { const el = overlay.querySelector('#we-desc'); if (el) el.value = data.description; }
                if (data.cta_text) { const el = overlay.querySelector('#we-cta-text'); if (el) el.value = data.cta_text; }
                if (data.cta_button_text) { const el = overlay.querySelector('#we-cta-btn'); if (el) el.value = data.cta_button_text; }
                break;
        }
    }

    async function loadBalance(overlay) {
        try {
            const res = await API.get('/credits/balance');
            const balance = res?.data?.balance ?? res?.balance ?? '?';
            const badge = overlay.querySelector('#we-credit-badge');
            if (badge) { badge.textContent = `💰 ${balance} Credits`; badge.style.color = balance < 10 ? 'var(--danger)' : ''; }
        } catch (e) {}
    }

    console.log('[WebinarEnhance] v1.1 ✨ + Share-Link geladen');
})();
