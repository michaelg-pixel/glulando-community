/**
 * admin-course-editor-cover-modules-patch.js v3.3
 * v3.3: Dialog als window.openGlCoverDialog(courseId, title, desc) exportiert
 *       — damit er auch direkt aus der Kurs-Liste aufgerufen werden kann
 * v3.2: MutationObserver survives Tab-Wechsel
 * v3.1: Live-DOM-Read, Titel+Untertitel getrennt
 * v3.0: KI-Cover Dialog via fal.ai Flux
 */
(function () {
    // ─── Dialog global exportieren ─────────────────────────────────
    window.openGlCoverDialog = function (courseId, presetTitle, presetDesc, onSuccess) {
        openCoverDialog(courseId, presetTitle, presetDesc, onSuccess);
    };

    const _origOpen = window.openCourseEditor;
    if (_origOpen) {
        window.openCourseEditor = function (courseId, courseData, onSave) {
            _origOpen(courseId, courseData, onSave);
            if (!courseId) return;
            waitForModal(courseId, 0);
        };
    }

    function waitForModal(courseId, attempt) {
        if (attempt > 20) return;
        const tabs = document.getElementById('ce2-tabs');
        const tabContent = document.getElementById('ce2-tab-content');
        const state = window._ce2State;
        if (!tabs || !tabContent || !state) { setTimeout(() => waitForModal(courseId, attempt + 1), 200); return; }
        injectCoverDownload(courseId);
        ensureModulesLoaded(courseId);
        patchTabCounts();
        setupTabSurvivor(courseId, tabContent);
    }

    function setupTabSurvivor(courseId, tabContent) {
        if (tabContent._glCoverObs) return;
        const obs = new MutationObserver(() => {
            if (!document.contains(tabContent)) { obs.disconnect(); tabContent._glCoverObs = null; return; }
            const preview = document.getElementById('ce2-thumb-preview');
            if (preview && !preview.querySelector('.ce2-cover-dl')) injectCoverDownload(courseId);
            const modTab = document.querySelector('#ce2-tabs [data-tab="modules"]');
            if (modTab && !modTab.querySelector('.tab-count')) patchTabCounts();
        });
        obs.observe(tabContent, { childList: true, subtree: true });
        tabContent._glCoverObs = obs;
    }

    async function ensureModulesLoaded(courseId) {
        const state = window._ce2State; if (!state) return;
        const total = state.modules.reduce((s, m) => s + (m.lessons || []).length, 0);
        if (total > 0) { patchTabCounts(); return; }
        try {
            const token = localStorage.getItem('gl_token');
            const resp = await fetch(`/api/v1/admin/courses/${courseId}`, { headers: { 'Authorization': 'Bearer ' + token } });
            const json = await resp.json();
            const data = json.data || json;
            const apiModules = data.modules || [];
            if (apiModules.length > 0 && apiModules.some(m => (m.lessons || []).length > 0)) {
                state.modules = apiModules.map(m => ({
                    id: m.id || null, title: m.title, description: m.description || '',
                    sort_order: m.sort_order || 0, drip_type: m.drip_type || 'immediate', drip_days: m.drip_days || 0,
                    lessons: (m.lessons || []).map(l => ({
                        id: l.id || null, title: l.title, video_url: l.video_url || '',
                        is_free_preview: !!l.is_free_preview, summary: l.summary || '',
                        transcript: l.transcript || '', drip_days: l.drip_days || 0
                    }))
                }));
                patchTabCounts();
                const activeTab = document.querySelector('#ce2-tabs .tab.active');
                if (activeTab && activeTab.dataset.tab === 'modules') activeTab.click();
            }
        } catch (e) { console.warn('Module reload failed:', e); }
    }

    function injectCoverDownload(courseId) {
        const thumbPreview = document.getElementById('ce2-thumb-preview');
        if (!thumbPreview || thumbPreview.querySelector('.ce2-cover-dl')) return;
        const state = window._ce2State;
        const thumbUrl = state?.thumbnail_url || '';

        const dlWrap = document.createElement('div');
        dlWrap.className = 'ce2-cover-dl';
        dlWrap.style.cssText = 'margin-top:10px;display:flex;gap:8px;align-items:center;flex-wrap:wrap;';

        const img = thumbPreview.querySelector('img');
        if (img) { img.style.maxHeight = '180px'; img.style.borderRadius = '10px'; img.style.boxShadow = '0 4px 16px rgba(0,0,0,.15)'; }

        const dlLink = thumbUrl
            ? `<a href="${H.esc(thumbUrl)}" download="kurs-cover-${courseId}.png" class="btn btn-secondary btn-sm" style="text-decoration:none;display:inline-flex;align-items:center;gap:4px;">\uD83D\uDCE5 Herunterladen</a>`
            : '';

        dlWrap.innerHTML = dlLink + `
            <button class="btn btn-sm ce2-cover-ai" style="background:linear-gradient(135deg,#8b5cf6,#3b82f6);color:#fff;border:none;display:inline-flex;align-items:center;gap:6px;padding:8px 14px;border-radius:8px;font-weight:600;">
                \u2728 ${thumbUrl ? 'Neues KI-Cover' : 'KI-Cover erstellen'}
            </button>`;

        thumbPreview.appendChild(dlWrap);
        dlWrap.querySelector('.ce2-cover-ai')?.addEventListener('click', () => {
            const s = window._ce2State || {};
            openCoverDialog(courseId, s.title, s.description);
        });
    }

    // ─── Dialog ───────────────────────────────────────────────────────
    function openCoverDialog(courseId, presetTitle, presetDesc, onSuccess) {
        if (document.getElementById('gl-cover-dlg')) return;

        const liveTitle = (document.getElementById('ce2-title')?.value ?? presetTitle ?? '').trim();
        const liveDesc  = (document.getElementById('ce2-desc')?.value  ?? presetDesc  ?? '').trim();

        const overlay = document.createElement('div');
        overlay.id = 'gl-cover-dlg';
        overlay.style.cssText = 'position:fixed;top:0;right:0;bottom:0;left:0;background:rgba(10,14,24,.72);z-index:10000;display:flex;align-items:flex-end;justify-content:center;padding:0;backdrop-filter:blur(6px);';
        overlay.innerHTML = `
            <div style="background:#fff;width:100%;max-width:520px;border-radius:20px 20px 0 0;padding:20px 20px 28px;max-height:92vh;overflow-y:auto;box-shadow:0 -8px 40px rgba(0,0,0,.3);">
              <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:14px;">
                <div style="font-size:18px;font-weight:700;display:flex;align-items:center;gap:8px;color:#0f172a;">\u2728 KI-Cover generieren</div>
                <button class="gl-cover-close" style="background:none;border:none;font-size:24px;cursor:pointer;color:#64748b;padding:4px 8px;line-height:1;">\u00d7</button>
              </div>

              <label style="display:block;font-size:13px;font-weight:600;color:#334155;margin-bottom:6px;">\u{1F3F7}\uFE0F Haupttitel <span style="font-weight:400;color:#94a3b8;">(gross auf der Box)</span></label>
              <input type="text" id="gl-cov-title" value="${H.esc(liveTitle)}" placeholder="z.B. Glulando"
                style="width:100%;border:1px solid #e2e8f0;border-radius:10px;padding:10px 12px;font-size:14px;box-sizing:border-box;color:#0f172a;background:#fff;"/>

              <label style="display:block;font-size:13px;font-weight:600;color:#334155;margin:12px 0 6px;">\u{1F4DD} Untertitel <span style="font-weight:400;color:#94a3b8;">(klein darunter)</span></label>
              <textarea id="gl-cov-subtitle" rows="2" placeholder="z.B. KI Community Plattform \u2014 Betriebssystem fuer deine Vision"
                style="width:100%;border:1px solid #e2e8f0;border-radius:10px;padding:10px 12px;font-size:14px;font-family:inherit;resize:vertical;box-sizing:border-box;color:#0f172a;background:#fff;">${H.esc(liveDesc)}</textarea>

              <label style="display:block;font-size:13px;font-weight:600;color:#334155;margin:14px 0 6px;">\u{1F3A8} Stil</label>
              <div id="gl-cov-styles" style="display:flex;gap:6px;flex-wrap:wrap;"></div>

              <label style="display:block;font-size:13px;font-weight:600;color:#334155;margin:14px 0 6px;">\u2795 Extra-Prompt <span style="font-weight:400;color:#94a3b8;">(optional)</span></label>
              <input type="text" id="gl-cov-extra" placeholder="z.B. mit leuchtenden Netzwerk-Knoten im Hintergrund"
                style="width:100%;border:1px solid #e2e8f0;border-radius:10px;padding:10px 12px;font-size:14px;box-sizing:border-box;color:#0f172a;background:#fff;"/>

              <div style="display:flex;gap:8px;margin-top:18px;">
                <button id="gl-cov-fallback" class="btn btn-secondary" style="flex:1;padding:12px;border-radius:10px;font-weight:600;font-size:13px;">
                  \u26A1 Schnell (GD)
                </button>
                <button id="gl-cov-go" style="flex:2;padding:12px;border:none;border-radius:10px;font-weight:700;font-size:14px;color:#fff;background:linear-gradient(135deg,#8b5cf6,#3b82f6);cursor:pointer;display:inline-flex;align-items:center;justify-content:center;gap:6px;">
                  \u2728 KI generieren
                </button>
              </div>
              <div id="gl-cov-status" style="margin-top:10px;font-size:12px;color:#64748b;text-align:center;min-height:16px;"></div>
            </div>`;
        document.body.appendChild(overlay);

        renderStyleChips(document.getElementById('gl-cov-styles'));

        const close = () => overlay.remove();
        overlay.querySelector('.gl-cover-close').addEventListener('click', close);
        overlay.addEventListener('click', (e) => { if (e.target === overlay) close(); });

        document.getElementById('gl-cov-go').addEventListener('click', () => runGenerate(courseId, 'ai', onSuccess));
        document.getElementById('gl-cov-fallback').addEventListener('click', () => runGenerate(courseId, 'gd', onSuccess));
    }

    const STYLES = [
        { id:'modern_tech', label:'Modern Tech', emoji:'\u{1F4BB}' },
        { id:'elegant',     label:'Elegant',     emoji:'\u2728' },
        { id:'dark_premium',label:'Dunkel Premium', emoji:'\u{1F319}' },
        { id:'minimal',     label:'Minimal',     emoji:'\u25FB\uFE0F' },
        { id:'vibrant',     label:'Vibrant',     emoji:'\u{1F308}' },
        { id:'nature',      label:'Natur',       emoji:'\u{1F343}' },
        { id:'fitness',     label:'Fitness',     emoji:'\u{1F4AA}' },
    ];
    let selectedStyle = 'modern_tech';

    function renderStyleChips(container) {
        container.innerHTML = STYLES.map(s => `
            <button class="gl-cov-chip" data-id="${s.id}"
              style="padding:8px 12px;border:1.5px solid ${s.id===selectedStyle?'#8b5cf6':'#e2e8f0'};background:${s.id===selectedStyle?'#f5f3ff':'#fff'};color:${s.id===selectedStyle?'#6d28d9':'#334155'};border-radius:999px;font-size:12px;font-weight:600;cursor:pointer;transition:all .15s;">
              ${s.emoji} ${s.label}
            </button>`).join('');
        container.querySelectorAll('.gl-cov-chip').forEach(btn => {
            btn.addEventListener('click', () => { selectedStyle = btn.dataset.id; renderStyleChips(container); });
        });
    }

    async function runGenerate(courseId, mode, onSuccess) {
        const titleEl    = document.getElementById('gl-cov-title');
        const subtitleEl = document.getElementById('gl-cov-subtitle');
        const extraEl    = document.getElementById('gl-cov-extra');
        const statusEl   = document.getElementById('gl-cov-status');
        const goBtn      = document.getElementById('gl-cov-go');
        const fbBtn      = document.getElementById('gl-cov-fallback');

        const cTitle = (titleEl?.value    || '').trim();
        const cDesc  = (subtitleEl?.value || '').trim();
        const extra  = (extraEl?.value    || '').trim();

        if (!cTitle) { statusEl.textContent = 'Bitte Haupttitel eingeben.'; statusEl.style.color = '#dc2626'; titleEl?.focus(); return; }

        goBtn.disabled = true; fbBtn.disabled = true;
        const origGoHtml = goBtn.innerHTML;
        goBtn.innerHTML = '<span class="spinner-sm"></span> Generiere...';
        statusEl.style.color = '#64748b';
        statusEl.textContent = mode === 'ai' ? 'KI arbeitet — ca. 15-30 Sekunden...' : 'GD-Box wird gerendert...';

        const token = localStorage.getItem('gl_token');
        const endpoint = mode === 'ai'
            ? `/api/v1/admin/courses/${courseId}/generate-cover-ai`
            : `/api/v1/admin/courses/${courseId}/generate-cover`;

        const body = mode === 'ai'
            ? { style: selectedStyle, extra_prompt: extra, custom_title: cTitle, custom_description: cDesc }
            : {};

        try {
            const resp = await fetch(endpoint, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'Authorization': 'Bearer ' + token },
                body: JSON.stringify(body),
            });
            let json;
            try { json = await resp.json(); } catch (_) { throw new Error('HTTP ' + resp.status); }

            const url = json?.data?.thumbnail_url;
            if (resp.ok && json?.success && url) {
                applyNewCover(courseId, url);
                statusEl.style.color = '#16a34a';
                statusEl.textContent = json.data?.fallback
                    ? 'Fallback: ' + (json.data.reason || 'GD-Cover')
                    : (mode === 'ai' ? 'KI-Cover erstellt!' : 'GD-Cover erstellt!');
                if (window.Toast) Toast.success(statusEl.textContent);
                if (typeof onSuccess === 'function') onSuccess(url);
                setTimeout(() => { document.getElementById('gl-cover-dlg')?.remove(); }, 900);
            } else {
                statusEl.style.color = '#dc2626';
                statusEl.textContent = json?.message || 'Fehler bei der Generierung.';
                goBtn.disabled = false; fbBtn.disabled = false;
                goBtn.innerHTML = '\u2728 Nochmal versuchen';
            }
        } catch (e) {
            statusEl.style.color = '#dc2626';
            statusEl.textContent = 'Netzwerkfehler: ' + (e?.message || e);
            goBtn.disabled = false; fbBtn.disabled = false;
            goBtn.innerHTML = origGoHtml || '\u2728 KI generieren';
        }
    }

    function applyNewCover(courseId, url) {
        const state = window._ce2State;
        if (state) state.thumbnail_url = url;
        const thumbInput = document.getElementById('ce2-thumb-url');
        if (thumbInput) thumbInput.value = url;

        const preview = document.getElementById('ce2-thumb-preview');
        if (!preview) return;
        let img = preview.querySelector('img');
        if (img) img.src = url;
        else {
            img = document.createElement('img');
            img.src = url;
            img.style.cssText = 'max-height:180px;border-radius:10px;box-shadow:0 4px 16px rgba(0,0,0,.15);';
            preview.insertBefore(img, preview.firstChild);
        }
        const dlWrap = preview.querySelector('.ce2-cover-dl');
        if (!dlWrap) return;
        let link = dlWrap.querySelector('a');
        if (!link) {
            link = document.createElement('a');
            link.download = `kurs-cover-${courseId}.png`;
            link.className = 'btn btn-secondary btn-sm';
            link.style.cssText = 'text-decoration:none;display:inline-flex;align-items:center;gap:4px;';
            link.innerHTML = '\uD83D\uDCE5 Herunterladen';
            dlWrap.insertBefore(link, dlWrap.firstChild);
        }
        link.href = url;
    }

    function patchTabCounts() {
        const state = window._ce2State; if (!state) return;
        const total = state.modules.reduce((s, m) => s + (m.lessons || []).length, 0);
        const modTab = document.querySelector('#ce2-tabs [data-tab="modules"]');
        if (!modTab) return;
        const countBadge = modTab.querySelector('.tab-count');
        if (countBadge) countBadge.textContent = total;
        else {
            const badge = document.createElement('span');
            badge.className = 'tab-count';
            badge.style.cssText = 'background:var(--primary);color:#fff;font-size:11px;padding:1px 7px;border-radius:10px;margin-left:6px;';
            badge.textContent = total;
            modTab.appendChild(badge);
        }
    }
})();
