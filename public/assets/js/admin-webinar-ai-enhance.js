/**
 * admin-webinar-ai-enhance.js — KI-Add-on Buttons fuer den Webinar-Editor
 * v1.0 — Injiziert ✨-Buttons + Credit-Anzeige in openWebinarEditor
 *
 * Features:
 * - ✨ Beschreibung generieren (1 Cr)
 * - ✨ CTA-Texte generieren (1 Cr)
 * - ✨ Scarcity-Text (1 Cr)
 * - ✨ Fake-Chats generieren (2 Cr)
 * - ✨ Thumbnail generieren (3 Cr)
 * - ✨ Alles aufhuebschen (8 Cr Kombi)
 * - 🔄 Klonen + KI optimieren (2 Cr)
 */
(function() {
    const _origOpen = window.openWebinarEditor;
    if (!_origOpen) { console.warn('[WebinarEnhance] openWebinarEditor nicht gefunden'); return; }

    // Credit-Kosten Map
    const COSTS = {
        description: { key: 'webinar_description_generate', cr: 1, label: 'Beschreibung' },
        cta:         { key: 'webinar_cta_generate',         cr: 1, label: 'CTA-Texte' },
        scarcity:    { key: 'webinar_scarcity_generate',     cr: 1, label: 'Scarcity' },
        fakechats:   { key: 'webinar_fakechats_generate',    cr: 2, label: 'Fake-Chats' },
        thumbnail:   { key: 'webinar_thumbnail_generate',    cr: 3, label: 'Thumbnail' },
        all:         { key: 'webinar_enhance_all',           cr: 8, label: 'Alles aufhuebschen' },
    };

    // ✨ Button HTML
    function aiBtn(action, cr, label, style) {
        return `<button class="btn btn-sm we-ai-btn" data-action="${action}" 
            style="background:linear-gradient(135deg,#667eea,#764ba2);color:#fff;border:none;
            font-size:12px;padding:4px 10px;border-radius:6px;cursor:pointer;white-space:nowrap;${style || ''}">
            ✨ ${label} <span style="opacity:0.7;font-size:11px;">(${cr} Cr)</span></button>`;
    }

    // Override openWebinarEditor
    window.openWebinarEditor = function(webinarId, data, onSave) {
        _origOpen(webinarId, data, onSave);

        // Nur bei existierenden Webinaren (Edit-Mode)
        if (!webinarId) return;

        // Warten bis Modal gerendert ist
        setTimeout(() => injectEnhanceUI(webinarId, data), 150);
    };

    function injectEnhanceUI(webinarId, data) {
        const overlay = document.querySelector('.modal-overlay:last-of-type');
        if (!overlay) return;

        // Credit-Balance laden + anzeigen
        loadBalance(overlay);

        // Enhance-Bar vor den Save-Buttons
        const footer = overlay.querySelector('.flex.justify-between.items-center.mt-4');
        if (footer) {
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
            if (!action) return;

            const cost = COSTS[action];
            if (!cost) return;

            if (!confirm(`✨ "${cost.label}" generieren?\n\nKosten: ${cost.cr} Credits`)) return;

            btn.disabled = true;
            const origHtml = btn.innerHTML;
            btn.innerHTML = '<span class="spinner-sm"></span>';

            const statusEl = document.getElementById('we-ai-status');
            if (statusEl) {
                statusEl.style.display = 'block';
                statusEl.innerHTML = `<span class="text-sm" style="color:var(--primary);">⏳ ${cost.label} wird generiert...</span>`;
            }

            try {
                const endpoint = action === 'all'
                    ? `/admin/webinars/${webinarId}/enhance/all`
                    : `/admin/webinars/${webinarId}/enhance/${action}`;
                const res = await API.post(endpoint);

                if (res) {
                    Toast.success(`✨ ${cost.label} generiert!`);
                    applyResult(action, res, overlay);
                    loadBalance(overlay);
                    if (statusEl) statusEl.innerHTML = `<span class="text-sm" style="color:var(--success);">✅ ${cost.label} erfolgreich!</span>`;
                }
            } catch (err) {
                Toast.error(err.message || 'Fehler bei KI-Generierung');
                if (statusEl) statusEl.innerHTML = `<span class="text-sm" style="color:var(--danger);">❌ Fehler: ${err.message || 'Unbekannt'}</span>`;
            }

            btn.disabled = false;
            btn.innerHTML = origHtml;
        });

        // Tab-Wechsel: Buttons in Tabs injizieren
        const tabs = overlay.querySelector('#we-tabs');
        if (tabs) {
            const origHandler = tabs.onclick;
            tabs.addEventListener('click', () => {
                setTimeout(() => injectTabButtons(webinarId, overlay), 100);
            });
        }
        // Initial fuer den aktiven Tab
        setTimeout(() => injectTabButtons(webinarId, overlay), 200);
    }

    function injectTabButtons(webinarId, overlay) {
        const tc = overlay.querySelector('#we-tab-content');
        if (!tc) return;

        // Beschreibung-Feld: ✨-Button daneben
        const descField = tc.querySelector('#we-desc');
        if (descField && !descField.parentNode.querySelector('.we-ai-inline')) {
            const wrap = document.createElement('div');
            wrap.className = 'we-ai-inline';
            wrap.style.cssText = 'display:flex;justify-content:flex-end;margin-top:4px;';
            wrap.innerHTML = aiBtn('description', 1, 'KI schreiben');
            descField.parentNode.appendChild(wrap);
        }

        // CTA-Text Feld
        const ctaField = tc.querySelector('#we-cta-text');
        if (ctaField && !ctaField.parentNode.querySelector('.we-ai-inline')) {
            const wrap = document.createElement('div');
            wrap.className = 'we-ai-inline';
            wrap.style.cssText = 'display:flex;justify-content:flex-end;margin-top:4px;';
            wrap.innerHTML = aiBtn('cta', 1, 'KI vorschlagen');
            ctaField.parentNode.appendChild(wrap);
        }

        // Thumbnail-Bereich
        const thumbUrl = tc.querySelector('#we-thumb-url');
        if (thumbUrl && !thumbUrl.parentNode.parentNode.querySelector('.we-ai-inline')) {
            const wrap = document.createElement('div');
            wrap.className = 'we-ai-inline';
            wrap.style.cssText = 'display:flex;justify-content:flex-end;margin-top:4px;';
            wrap.innerHTML = aiBtn('thumbnail', 3, 'KI generieren');
            thumbUrl.parentNode.parentNode.appendChild(wrap);
        }
    }

    function applyResult(action, res, overlay) {
        const data = res.data || res;
        switch (action) {
            case 'description':
                const descEl = overlay.querySelector('#we-desc');
                if (descEl && data.description) descEl.value = data.description;
                break;
            case 'cta':
                if (data.cta_text) { const el = overlay.querySelector('#we-cta-text'); if (el) el.value = data.cta_text; }
                if (data.cta_button_text) { const el = overlay.querySelector('#we-cta-btn'); if (el) el.value = data.cta_button_text; }
                if (data.offer_title) { const el = overlay.querySelector('#we-offer-title'); if (el) el.value = data.offer_title; }
                break;
            case 'scarcity':
                Toast.success(`Scarcity: "${data.scarcity_text || ''}"`);
                break;
            case 'fakechats':
                Toast.success(`${data.count || 0} Fake-Chats generiert!`);
                break;
            case 'thumbnail':
                if (data.thumbnail_url) {
                    const el = overlay.querySelector('#we-thumb-url');
                    if (el) el.value = data.thumbnail_url;
                    const prev = overlay.querySelector('#we-thumb-preview');
                    if (prev) prev.innerHTML = `<img src="${data.thumbnail_url}" style="max-height:80px;border-radius:8px;">`;
                }
                break;
            case 'all':
                // Alle Felder updaten wo moeglich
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
            if (badge) {
                badge.textContent = `💰 ${balance} Credits`;
                badge.style.color = balance < 10 ? 'var(--danger)' : '';
            }
        } catch (e) { /* silent */ }
    }

    console.log('[WebinarEnhance] ✨ KI-Add-on Buttons geladen');
})();
