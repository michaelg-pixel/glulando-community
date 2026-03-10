/**
 * admin-lp-builder-webinar.js v1.0
 * Webinar-Embed Element fuer den Landing Page Builder
 * 
 * Fuegt hinzu:
 * - Neues Element "webinar_embed" in Sidebar (Kategorie: conversion)
 * - Dropdown mit allen Webinaren des Admins
 * - Vorschau im Builder mit Thumbnail + Info
 * - Settings-Panel mit Webinar-Auswahl + Layout-Optionen
 * - Rendert auf der Live-Seite als vollstaendigen Webinar-Player
 */
(function() {
    const Sidebar = window.LPBuilderSidebar;
    const Elements = window.LPBuilderElements;
    if (!Sidebar || !Elements) { console.warn('[LPWebinar] Builder nicht geladen'); return; }

    // ── Sidebar: Element hinzufuegen ──
    const _origRender = Sidebar.renderPalette;
    Sidebar.renderPalette = function() {
        _origRender();
        // Webinar-Element in conversion-Kategorie injizieren
        const convGrid = document.querySelector('.b-sb-cat[data-cat="conversion"] .b-sb-grid');
        if (convGrid && !convGrid.querySelector('[data-type="webinar_embed"]')) {
            const item = document.createElement('div');
            item.className = 'b-sb-item';
            item.draggable = true;
            item.dataset.type = 'webinar_embed';
            item.innerHTML = '<i class="fas fa-broadcast-tower"></i><span>Webinar</span>';
            item.addEventListener('dragstart', (e) => Sidebar.onDrag(e, 'webinar_embed'));
            item.addEventListener('click', () => Sidebar.onClick('webinar_embed'));
            convGrid.appendChild(item);
        }
    };

    // ── Element: create + render ──
    const _origCreate = Elements.create;
    const _origRenderEl = Elements.render;

    Elements.create = function(type) {
        if (type === 'webinar_embed') {
            return {
                id: 'e_' + Math.random().toString(36).substr(2, 6),
                type: 'webinar_embed',
                content: { webinar_id: '', webinar_title: '', webinar_thumb: '', show_chat: true, show_cta: true, aspect: '16:9' },
                styles: { borderRadius: '12px', maxWidth: '100%' }
            };
        }
        return _origCreate(type);
    };

    Elements.render = function(el) {
        if (el.type === 'webinar_embed') return renderWebinarEmbed(el.content, el.styles);
        return _origRenderEl(el);
    };

    function esc(s) { var d = document.createElement('div'); d.textContent = s; return d.innerHTML; }

    function renderWebinarEmbed(c, s) {
        if (!c.webinar_id) {
            return `<div style="border:2px dashed #8b5cf6;border-radius:${s.borderRadius || '12px'};padding:40px;text-align:center;background:rgba(139,92,246,0.05);">
                <i class="fas fa-broadcast-tower" style="font-size:36px;color:#8b5cf6;margin-bottom:8px;display:block;"></i>
                <div style="font-weight:700;font-size:16px;color:#8b5cf6;margin-bottom:4px;">Webinar einbetten</div>
                <div style="font-size:13px;color:#64748b;">Waehle ein Webinar in den Einstellungen rechts</div>
            </div>`;
        }

        var thumb = c.webinar_thumb
            ? `<img src="${esc(c.webinar_thumb)}" style="width:100%;height:100%;object-fit:cover;">`
            : `<div style="width:100%;height:100%;background:linear-gradient(135deg,#1e1b4b,#312e81);display:flex;align-items:center;justify-content:center;">
                <span style="font-size:48px;">▶</span></div>`;

        var badges = '';
        if (c.show_chat) badges += '<span style="background:#10b981;color:#fff;padding:2px 8px;border-radius:4px;font-size:10px;font-weight:600;">💬 Chat</span> ';
        if (c.show_cta) badges += '<span style="background:#f59e0b;color:#fff;padding:2px 8px;border-radius:4px;font-size:10px;font-weight:600;">🎯 CTA</span> ';

        return `<div style="border-radius:${s.borderRadius || '12px'};overflow:hidden;border:1px solid #e2e8f0;background:#000;position:relative;">
            <div style="position:relative;padding-bottom:${c.aspect === '4:3' ? '75%' : '56.25%'};">
                <div style="position:absolute;inset:0;color:#fff;">${thumb}</div>
                <div style="position:absolute;inset:0;background:rgba(0,0,0,0.4);display:flex;flex-direction:column;align-items:center;justify-content:center;">
                    <div style="width:64px;height:64px;border-radius:50%;background:rgba(255,255,255,0.2);display:flex;align-items:center;justify-content:center;margin-bottom:12px;backdrop-filter:blur(4px);">
                        <span style="font-size:28px;margin-left:4px;">▶</span>
                    </div>
                    <div style="font-weight:700;font-size:16px;text-shadow:0 1px 4px rgba(0,0,0,0.5);">${esc(c.webinar_title || 'Webinar')}</div>
                </div>
            </div>
            <div style="background:#1e1b4b;padding:8px 12px;display:flex;align-items:center;justify-content:space-between;">
                <div style="display:flex;gap:6px;">${badges}</div>
                <span style="color:#a5b4fc;font-size:11px;">🎥 EverWebinar Player</span>
            </div>
        </div>`;
    }

    // ── Settings: Webinar-Dropdown ──
    // Patch das Settings-Panel wenn ein webinar_embed selektiert wird
    let webinarCache = null;

    async function loadWebinars() {
        if (webinarCache) return webinarCache;
        try {
            const res = await API.get('/admin/webinars');
            webinarCache = res?.webinars || res?.data?.webinars || [];
        } catch (e) { webinarCache = []; }
        return webinarCache;
    }

    // Hook into LPBuilder settings rendering
    const _origSettings = window.LPBuilderSettings?.renderForElement;
    if (window.LPBuilderSettings) {
        const _origRenderForEl = window.LPBuilderSettings.renderForElement;
        window.LPBuilderSettings.renderForElement = function(el, secIdx, colIdx, elIdx) {
            if (el.type === 'webinar_embed') {
                renderWebinarSettings(el, secIdx, colIdx, elIdx);
                return;
            }
            if (_origRenderForEl) return _origRenderForEl(el, secIdx, colIdx, elIdx);
        };
    }

    async function renderWebinarSettings(el, si, ci, ei) {
        const panel = document.getElementById('builder-settings-body') || document.getElementById('builder-settings');
        if (!panel) return;

        const c = el.content || {};
        const webinars = await loadWebinars();

        const options = webinars.map(w =>
            `<option value="${w.id}" ${w.id == c.webinar_id ? 'selected' : ''}>${esc(w.title)} ${w.status === 'live' ? '🔴' : w.status === 'ended' ? '✅' : '📅'}</option>`
        ).join('');

        panel.innerHTML = `
            <div class="b-settings-section">
                <h4 style="margin:0 0 12px;">🎥 Webinar einbetten</h4>
                <div class="form-group">
                    <label class="form-label">Webinar auswaehlen</label>
                    <select class="form-select" id="ws-webinar-id">
                        <option value="">— Webinar waehlen —</option>
                        ${options}
                    </select>
                    ${!webinars.length ? '<div class="form-hint" style="color:var(--warning);">Noch keine Webinare erstellt. Gehe zu Webinare → Erstellen.</div>' : ''}
                </div>
                <div class="form-group">
                    <label class="form-label">Seitenverhältnis</label>
                    <select class="form-select" id="ws-aspect">
                        <option value="16:9" ${c.aspect === '16:9' ? 'selected' : ''}>16:9 (Widescreen)</option>
                        <option value="4:3" ${c.aspect === '4:3' ? 'selected' : ''}>4:3 (Standard)</option>
                    </select>
                </div>
                <div class="form-group">
                    <label style="display:flex;align-items:center;gap:8px;cursor:pointer;">
                        <input type="checkbox" id="ws-chat" ${c.show_chat !== false ? 'checked' : ''}>
                        <span>💬 Live-Chat anzeigen</span>
                    </label>
                </div>
                <div class="form-group">
                    <label style="display:flex;align-items:center;gap:8px;cursor:pointer;">
                        <input type="checkbox" id="ws-cta" ${c.show_cta !== false ? 'checked' : ''}>
                        <span>🎯 CTA-Button anzeigen</span>
                    </label>
                </div>
                <div class="form-group">
                    <label class="form-label">Rahmen-Radius</label>
                    <input class="form-input" type="text" id="ws-radius" value="${el.styles?.borderRadius || '12px'}" placeholder="12px">
                </div>
                ${c.webinar_id ? `<a href="/webinars/${c.webinar_id}" target="_blank" class="btn btn-ghost btn-sm btn-block mt-2">👁 Webinar-Vorschau</a>` : ''}
            </div>`;

        // Bind Events
        const update = () => {
            const wId = document.getElementById('ws-webinar-id')?.value || '';
            const selected = webinars.find(w => w.id == wId);
            LPBuilder.updateElement(si, ci, ei, {
                content: {
                    webinar_id: wId,
                    webinar_title: selected?.title || '',
                    webinar_thumb: selected?.thumbnail_url || '',
                    show_chat: document.getElementById('ws-chat')?.checked ?? true,
                    show_cta: document.getElementById('ws-cta')?.checked ?? true,
                    aspect: document.getElementById('ws-aspect')?.value || '16:9',
                },
                styles: { borderRadius: document.getElementById('ws-radius')?.value || '12px' }
            });
        };

        ['ws-webinar-id', 'ws-aspect', 'ws-chat', 'ws-cta', 'ws-radius'].forEach(id => {
            const el = document.getElementById(id);
            if (el) el.addEventListener('change', update);
            if (el && el.type === 'text') el.addEventListener('input', update);
        });
    }

    // Re-trigger Sidebar-Render damit Element erscheint
    setTimeout(() => { if (Sidebar.renderPalette) Sidebar.renderPalette(); }, 500);

    console.log('[LPWebinar] Webinar-Embed Element geladen');
})();
