/**
 * admin-course-editor-cover-modules-patch.js v3.0
 * v3.0: KI-Cover Dialog (Thema + Stil + freier Prompt) — foto-realistisch via fal.ai Flux
 *       Fallback-Button "Schnell (GD-Box)"
 * v2.1: BUG FIX json.data.url -> json.data.thumbnail_url
 * v2.0: Module sofort laden + Retry
 * v1.0: Cover-Download + Lektionen-Tab Fix
 */
(function () {
    const _origOpen = window.openCourseEditor;
    if (!_origOpen) return;

    window.openCourseEditor = function (courseId, courseData, onSave) {
        _origOpen(courseId, courseData, onSave);
        if (!courseId) return;
        waitForModal(courseId, 0);
    };

    function waitForModal(courseId, attempt) {
        if (attempt > 20) return;
        const tabs = document.getElementById('ce2-tabs');
        const state = window._ce2State;
        if (!tabs || !state) { setTimeout(() => waitForModal(courseId, attempt + 1), 200); return; }
        injectCoverDownload(courseId);
        ensureModulesLoaded(courseId);
        patchTabCounts();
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
        dlWrap.querySelector('.ce2-cover-ai')?.addEventListener('click', () => openCoverDialog(courseId));
    }

    // ─── Dialog ───────────────────────────────────────────────────────
    function openCoverDialog(courseId) {
        if (document.getElementById('gl-cover-dlg')) return;
        const state = window._ce2State || {};
        const defaultTheme = (state.title || '').trim() + (state.description ? ' — ' + state.description.trim() : '');

        const overlay = document.createElement('div');
        overlay.id = 'gl-cover-dlg';
        overlay.style.cssText = 'position:fixed;inset:0;background:rgba(10,14,24,.72);z-index:10000;display:flex;align-items:flex-end;justify-content:center;padding:0;backdrop-filter:blur(6px);';
        overlay.innerHTML = `
            <div style="background:#fff;width:100%;max-width:520px;border-radius:20px 20px 0 0;padding:20px 20px 24px;max-height:92vh;overflow-y:auto;box-shadow:0 -8px 40px rgba(0,0,0,.3);">
              <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:14px;">
                <div style="font-size:18px;font-weight:700;display:flex;align-items:center;gap:8px;">\u2728 KI-Cover generieren</div>
                <button class="gl-cover-close" style="background:none;border:none;font-size:24px;cursor:pointer;color:#64748b;padding:4px 8px;">\u00d7</button>
              </div>

              <label style="display:block;font-size:13px;font-weight:600;color:#334155;margin-bottom:6px;">\u{1F3AF} Thema / Beschreibung</label>
              <textarea id="gl-cov-theme" rows="3" placeholder="z.B. KI Community Plattform — Betriebssystem fuer Visionaere"
                style="width:100%;border:1px solid #e2e8f0;border-radius:10px;padding:10px 12px;font-size:14px;font-family:inherit;resize:vertical;box-sizing:border-box;">${H.esc(defaultTheme)}</textarea>
              <div style="font-size:11px;color:#94a3b8;margin-top:4px;">Wird als Titel + Untertitel auf die Box gerendert.</div>

              <label style="display:block;font-size:13px;font-weight:600;color:#334155;margin:14px 0 6px;">\u{1F3A8} Stil</label>
              <div id="gl-cov-styles" style="display:flex;gap:6px;flex-wrap:wrap;"></div>

              <label style="display:block;font-size:13px;font-weight:600;color:#334155;margin:14px 0 6px;">\u2795 Extra-Prompt <span style="font-weight:400;color:#94a3b8;">(optional)</span></label>
              <input type="text" id="gl-cov-extra" placeholder="z.B. mit leuchtenden Netzwerk-Knoten im Hintergrund"
                style="width:100%;border:1px solid #e2e8f0;border-radius:10px;padding:10px 12px;font-size:14px;box-sizing:border-box;"/>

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

        document.getElementById('gl-cov-go').addEventListener('click', () => runGenerate(courseId, 'ai'));
        document.getElementById('gl-cov-fallback').addEventListener('click', () => runGenerate(courseId, 'gd'));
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
            btn.addEventListener('click', () => {
                selectedStyle = btn.dataset.id;
                renderStyleChips(container);
            });
        });
    }

    async function runGenerate(courseId, mode) {
        const themeEl = document.getElementById('gl-cov-theme');
        const extraEl = document.getElementById('gl-cov-extra');
        const statusEl = document.getElementById('gl-cov-status');
        const goBtn = document.getElementById('gl-cov-go');
        const fbBtn = document.getElementById('gl-cov-fallback');
        const theme = (themeEl?.value || '').trim();
        const extra = (extraEl?.value || '').trim();

        if (mode === 'ai' && !theme) { statusEl.textContent = 'Bitte Thema eingeben.'; statusEl.style.color = '#dc2626'; return; }

        goBtn.disabled = true; fbBtn.disabled = true;
        goBtn.innerHTML = '<span class="spinner-sm"></span> Generiere...';
        statusEl.style.color = '#64748b';
        statusEl.textContent = mode === 'ai' ? 'KI arbeitet — das kann 15-30 Sekunden dauern...' : 'GD-Box wird gerendert...';

        const token = localStorage.getItem('gl_token');
        const endpoint = mode === 'ai'
            ? `/api/v1/admin/courses/${courseId}/generate-cover-ai`
            : `/api/v1/admin/courses/${courseId}/generate-cover`;

        // Fuer KI: Thema als custom_title splitten (vor dem em-dash = Titel, rest = Desc)
        let body = {};
        if (mode === 'ai') {
            const parts = theme.split(/\s*[—–-]\s*/);
            const cTitle = parts[0]?.trim() || theme;
            const cDesc  = parts.slice(1).join(' — ').trim();
            body = { style: selectedStyle, extra_prompt: extra, custom_title: cTitle, custom_description: cDesc };
        }

        try {
            const resp = await fetch(endpoint, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'Authorization': 'Bearer ' + token },
                body: JSON.stringify(body),
            });
            const json = await resp.json();
            const url = json.data?.thumbnail_url;
            if (json.success && url) {
                applyNewCover(courseId, url);
                statusEl.style.color = '#16a34a';
                statusEl.textContent = json.data?.fallback
                    ? 'Fallback genutzt: ' + (json.data.reason || 'GD-Cover')
                    : (mode === 'ai' ? 'KI-Cover erstellt!' : 'GD-Cover erstellt!');
                setTimeout(() => { document.getElementById('gl-cover-dlg')?.remove(); }, 900);
                if (window.Toast) Toast.success(statusEl.textContent);
            } else {
                statusEl.style.color = '#dc2626';
                statusEl.textContent = json.message || 'Fehler bei der Generierung.';
                goBtn.disabled = false; fbBtn.disabled = false;
                goBtn.innerHTML = '\u2728 Nochmal versuchen';
            }
        } catch (e) {
            statusEl.style.color = '#dc2626';
            statusEl.textContent = 'Netzwerkfehler: ' + e.message;
            goBtn.disabled = false; fbBtn.disabled = false;
            goBtn.innerHTML = '\u2728 Nochmal versuchen';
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
        if (img) { img.src = url; }
        else {
            img = document.createElement('img');
            img.src = url;
            img.style.cssText = 'max-height:180px;border-radius:10px;box-shadow:0 4px 16px rgba(0,0,0,.15);';
            preview.insertBefore(img, preview.firstChild);
        }
        let link = preview.querySelector('.ce2-cover-dl a');
        const dlWrap = preview.querySelector('.ce2-cover-dl');
        if (!link && dlWrap) {
            link = document.createElement('a');
            link.download = `kurs-cover-${courseId}.png`;
            link.className = 'btn btn-secondary btn-sm';
            link.style.cssText = 'text-decoration:none;display:inline-flex;align-items:center;gap:4px;';
            link.innerHTML = '\uD83D\uDCE5 Herunterladen';
            dlWrap.insertBefore(link, dlWrap.firstChild);
        }
        if (link) link.href = url;
    }

    function patchTabCounts() {
        const state = window._ce2State; if (!state) return;
        const total = state.modules.reduce((s, m) => s + (m.lessons || []).length, 0);
        const modTab = document.querySelector('#ce2-tabs [data-tab="modules"]');
        if (!modTab) return;
        const countBadge = modTab.querySelector('.tab-count');
        if (countBadge) { countBadge.textContent = total; }
        else {
            const badge = document.createElement('span');
            badge.className = 'tab-count';
            badge.style.cssText = 'background:var(--primary);color:#fff;font-size:11px;padding:1px 7px;border-radius:10px;margin-left:6px;';
            badge.textContent = total;
            modTab.appendChild(badge);
        }
    }
})();
