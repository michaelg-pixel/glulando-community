/**
 * admin-course-editor-cover-modules-patch.js v3.7
 * v3.7: Stil-Chips erweitert auf 10 (6 hell, 4 dunkel) + Hell/Dunkel-Badges
 *       Default geaendert auf "minimal" (hell) statt modern_tech (dunkel)
 * v3.6.1: Umlaute gefixt
 * v3.6: Thema-Dropdown + Stil-Chips
 */
(function () {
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

        const dlLink = thumbUrl ? `<a href="${H.esc(thumbUrl)}" download="kurs-cover-${courseId}.png" class="btn btn-secondary btn-sm" style="text-decoration:none;display:inline-flex;align-items:center;gap:4px;">\uD83D\uDCE5 Herunterladen</a>` : '';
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

    // Helle Stile zuerst — der Default startet mit Minimal (hell)
    const STYLES = [
        { id:'minimal',      label:'Minimal',      emoji:'\u25FB\uFE0F', tone:'light' },
        { id:'editorial',    label:'Editorial',    emoji:'\u{1F4F0}',    tone:'light' },
        { id:'pastel',       label:'Pastel',       emoji:'\u{1F33A}',    tone:'light' },
        { id:'warm',         label:'Warm Sunset',  emoji:'\u{1F305}',    tone:'light' },
        { id:'natural',      label:'Natur',        emoji:'\u{1F343}',    tone:'light' },
        { id:'vibrant',      label:'Vibrant',      emoji:'\u{1F308}',    tone:'light' },
        { id:'modern_tech',  label:'Modern Tech',  emoji:'\u{1F4BB}',    tone:'dark' },
        { id:'elegant',      label:'Elegant',      emoji:'\u2728',       tone:'dark' },
        { id:'dark_premium', label:'Dark Premium', emoji:'\u{1F319}',    tone:'dark' },
        { id:'cinematic',    label:'Cinematic',    emoji:'\u{1F3AC}',    tone:'dark' },
    ];

    const TOPICS = [
        { id:'auto',         label:'\u{1F3AF} Automatisch (aus Titel erkennen)' },
        { id:'marketing',    label:'\u{1F4C8} Online Marketing' },
        { id:'business',     label:'\u{1F4BC} Business & Unternehmertum' },
        { id:'finance',      label:'\u{1F4B0} Finanzen & Investments' },
        { id:'mindset',      label:'\u{1F9E0} Mindset & Pers\u00f6nlichkeit' },
        { id:'fitness',      label:'\u{1F4AA} Fitness & Sport' },
        { id:'health',       label:'\u{1F343} Gesundheit & Wellness' },
        { id:'esoteric',     label:'\u{1F52E} Esoterik & Spiritualit\u00e4t' },
        { id:'beauty',       label:'\u{1F484} Beauty & Lifestyle' },
        { id:'relationship', label:'\u{1F493} Partnerschaft & Dating' },
        { id:'tech',         label:'\u{1F916} Tech, KI & Coding' },
        { id:'realestate',   label:'\u{1F3E0} Immobilien' },
        { id:'food',         label:'\u{1F37D}\uFE0F Ern\u00e4hrung & Kochen' },
        { id:'music',        label:'\u{1F3A8} Musik & Kunst' },
        { id:'pet',          label:'\u{1F436} Haustier & Training' },
        { id:'kids_edu',     label:'\u{1F4DA} Kinder & Bildung' },
    ];
    let selectedStyle = 'minimal';
    let selectedTopic = 'auto';

    function openCoverDialog(courseId, presetTitle, presetDesc, onSuccess) {
        if (document.getElementById('gl-cover-dlg')) return;
        const liveTitle = (document.getElementById('ce2-title')?.value ?? presetTitle ?? '').trim();
        const liveDesc  = (document.getElementById('ce2-desc')?.value  ?? presetDesc  ?? '').trim();

        const overlay = document.createElement('div');
        overlay.id = 'gl-cover-dlg';
        overlay.style.cssText = 'position:fixed;top:0;right:0;bottom:0;left:0;background:rgba(10,14,24,.72);z-index:10000;display:flex;align-items:center;justify-content:center;padding:20px;backdrop-filter:blur(6px);';
        overlay.innerHTML = `
          <div style="background:#fff;width:100%;max-width:540px;border-radius:20px;padding:20px 20px 24px;max-height:90vh;overflow-y:auto;box-shadow:0 20px 60px rgba(0,0,0,.35);">
            <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:14px;">
              <div style="font-size:18px;font-weight:700;color:#0f172a;">\u2728 KI-Cover generieren</div>
              <button class="gl-cover-close" style="background:none;border:none;font-size:24px;cursor:pointer;color:#64748b;padding:4px 8px;line-height:1;">\u00d7</button>
            </div>

            <label style="display:block;font-size:13px;font-weight:600;color:#334155;margin-bottom:6px;">\u{1F3F7}\uFE0F Haupttitel</label>
            <input type="text" id="gl-cov-title" value="${H.esc(liveTitle)}" placeholder="z.B. Glulando"
              style="width:100%;border:1px solid #e2e8f0;border-radius:10px;padding:10px 12px;font-size:14px;box-sizing:border-box;color:#0f172a;background:#fff;"/>

            <label style="display:block;font-size:13px;font-weight:600;color:#334155;margin:12px 0 6px;">\u{1F4DD} Untertitel <span style="font-weight:400;color:#94a3b8;">(optional)</span></label>
            <textarea id="gl-cov-subtitle" rows="2" placeholder="z.B. Betriebssystem f\u00fcr deine Vision"
              style="width:100%;border:1px solid #e2e8f0;border-radius:10px;padding:10px 12px;font-size:14px;font-family:inherit;resize:vertical;box-sizing:border-box;color:#0f172a;background:#fff;">${H.esc(liveDesc)}</textarea>

            <label style="display:block;font-size:13px;font-weight:600;color:#334155;margin:14px 0 6px;">\u{1F3AF} Thema / Nische <span style="font-weight:400;color:#94a3b8;">(bestimmt Grafik-Elemente)</span></label>
            <select id="gl-cov-topic" style="width:100%;border:1px solid #e2e8f0;border-radius:10px;padding:10px 12px;font-size:14px;box-sizing:border-box;color:#0f172a;background:#fff;cursor:pointer;">
              ${TOPICS.map(t => `<option value="${t.id}" ${t.id===selectedTopic?'selected':''}>${t.label}</option>`).join('')}
            </select>

            <label style="display:flex;align-items:center;justify-content:space-between;font-size:13px;font-weight:600;color:#334155;margin:14px 0 6px;">
              <span>\u{1F3A8} Stil <span style="font-weight:400;color:#94a3b8;">(Optik)</span></span>
              <span style="font-size:11px;font-weight:500;color:#94a3b8;">\u2600\uFE0F hell &nbsp;\u{1F319} dunkel</span>
            </label>
            <div id="gl-cov-styles" style="display:flex;gap:6px;flex-wrap:wrap;"></div>

            <label style="display:flex;align-items:center;gap:8px;margin:14px 0 6px;cursor:pointer;padding:10px 12px;background:#f8fafc;border-radius:10px;border:1px solid #e2e8f0;">
              <input type="checkbox" id="gl-cov-transparent" style="width:18px;height:18px;cursor:pointer;accent-color:#8b5cf6;">
              <span style="font-size:13px;font-weight:600;color:#334155;">\u{1F3AD} Transparenter Hintergrund <span style="font-weight:400;color:#94a3b8;">(PNG-Overlays)</span></span>
            </label>

            <label style="display:block;font-size:13px;font-weight:600;color:#334155;margin:14px 0 6px;">\u2795 Extra-Prompt <span style="font-weight:400;color:#94a3b8;">(optional)</span></label>
            <input type="text" id="gl-cov-extra" placeholder="z.B. mit handgezeichnet wirkenden Akzenten"
              style="width:100%;border:1px solid #e2e8f0;border-radius:10px;padding:10px 12px;font-size:14px;box-sizing:border-box;color:#0f172a;background:#fff;"/>

            <div style="display:flex;gap:8px;margin-top:18px;">
              <button id="gl-cov-fallback" class="btn btn-secondary" style="flex:1;padding:12px;border-radius:10px;font-weight:600;font-size:13px;">\u26A1 Schnell (GD)</button>
              <button id="gl-cov-go" style="flex:2;padding:12px;border:none;border-radius:10px;font-weight:700;font-size:14px;color:#fff;background:linear-gradient(135deg,#8b5cf6,#3b82f6);cursor:pointer;display:inline-flex;align-items:center;justify-content:center;gap:6px;">\u2728 KI generieren</button>
            </div>
            <div id="gl-cov-status" style="margin-top:10px;font-size:12px;color:#64748b;text-align:center;min-height:16px;"></div>
            <div id="gl-cov-result" style="margin-top:10px;display:none;"></div>
          </div>`;
        document.body.appendChild(overlay);

        renderStyleChips(document.getElementById('gl-cov-styles'));
        document.getElementById('gl-cov-topic').addEventListener('change', (e) => { selectedTopic = e.target.value; });

        const close = () => overlay.remove();
        overlay.querySelector('.gl-cover-close').addEventListener('click', close);
        overlay.addEventListener('click', (e) => { if (e.target === overlay) close(); });

        document.getElementById('gl-cov-go').addEventListener('click', () => runGenerate(courseId, 'ai', onSuccess));
        document.getElementById('gl-cov-fallback').addEventListener('click', () => runGenerate(courseId, 'gd', onSuccess));
    }

    function renderStyleChips(container) {
        container.innerHTML = STYLES.map(s => {
            const isSel = s.id===selectedStyle;
            const toneIcon = s.tone === 'dark' ? '\u{1F319}' : '\u2600\uFE0F';
            return `<button class="gl-cov-chip" data-id="${s.id}"
              style="padding:8px 12px;border:1.5px solid ${isSel?'#8b5cf6':'#e2e8f0'};background:${isSel?'#f5f3ff':'#fff'};color:${isSel?'#6d28d9':'#334155'};border-radius:999px;font-size:12px;font-weight:600;cursor:pointer;transition:all .15s;display:inline-flex;align-items:center;gap:4px;">
              <span style="opacity:.7;font-size:10px;">${toneIcon}</span> ${s.emoji} ${s.label}
            </button>`;
        }).join('');
        container.querySelectorAll('.gl-cov-chip').forEach(btn => {
            btn.addEventListener('click', () => { selectedStyle = btn.dataset.id; renderStyleChips(container); });
        });
    }

    async function runGenerate(courseId, mode, onSuccess) {
        const cTitle = (document.getElementById('gl-cov-title')?.value || '').trim();
        const cDesc  = (document.getElementById('gl-cov-subtitle')?.value || '').trim();
        const extra  = (document.getElementById('gl-cov-extra')?.value || '').trim();
        const transparent = !!document.getElementById('gl-cov-transparent')?.checked;
        const topic = document.getElementById('gl-cov-topic')?.value || 'auto';
        const statusEl = document.getElementById('gl-cov-status');
        const resultEl = document.getElementById('gl-cov-result');
        const goBtn = document.getElementById('gl-cov-go');
        const fbBtn = document.getElementById('gl-cov-fallback');

        if (!cTitle) { statusEl.textContent = 'Bitte Haupttitel eingeben.'; statusEl.style.color = '#dc2626'; return; }

        goBtn.disabled = true; fbBtn.disabled = true;
        goBtn.innerHTML = '<span class="spinner-sm"></span> Generiere...';
        statusEl.style.color = '#64748b';
        statusEl.textContent = mode === 'ai'
            ? (transparent ? 'KI + Background-Remove — ca. 25-50 Sek...' : 'KI arbeitet — ca. 20-40 Sek...')
            : 'GD-Box wird gerendert...';
        resultEl.style.display = 'none';

        const token = localStorage.getItem('gl_token');
        const endpoint = mode === 'ai'
            ? `/api/v1/admin/courses/${courseId}/generate-cover-ai`
            : `/api/v1/admin/courses/${courseId}/generate-cover`;
        const body = mode === 'ai'
            ? { style: selectedStyle, topic, extra_prompt: extra, custom_title: cTitle, custom_description: cDesc, transparent }
            : {};

        try {
            const resp = await fetch(endpoint, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'Authorization': 'Bearer ' + token },
                body: JSON.stringify(body),
            });
            let json; try { json = await resp.json(); } catch (_) { throw new Error('HTTP ' + resp.status); }
            const url      = json?.data?.thumbnail_url;
            const urlSmall = json?.data?.url_small || url;
            if (resp.ok && json?.success && url) {
                applyNewCover(courseId, url);
                statusEl.style.color = '#16a34a';
                statusEl.textContent = json.data?.fallback
                    ? 'Fallback: ' + (json.data.reason || 'GD-Cover')
                    : 'Fertig! Unten herunterladen:';
                if (window.Toast) Toast.success('Cover erstellt!');
                if (typeof onSuccess === 'function') onSuccess(url);
                renderResult(resultEl, courseId, url, urlSmall, transparent);
                goBtn.disabled = false; fbBtn.disabled = false;
                goBtn.innerHTML = '\u2728 Neu generieren';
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
            goBtn.innerHTML = '\u2728 Nochmal versuchen';
        }
    }

    function renderResult(container, courseId, url, urlSmall, transparent) {
        const ext = transparent ? 'png' : (url.split('.').pop().split('?')[0] || 'png');
        const bust = '?v=' + Date.now();
        const checker = transparent
            ? 'background:conic-gradient(#e2e8f0 25%, #fff 0 50%, #e2e8f0 0 75%, #fff 0) 0 0/20px 20px;'
            : 'background:#f1f5f9;';
        container.style.display = 'block';
        container.innerHTML = `
            <div style="${checker}border-radius:10px;padding:12px;text-align:center;margin-bottom:10px;">
                <img src="${H.esc(url)}${bust}" style="max-width:100%;max-height:220px;border-radius:8px;box-shadow:0 4px 16px rgba(0,0,0,.15);"/>
            </div>
            <div style="display:flex;gap:8px;flex-wrap:wrap;">
                <a href="${H.esc(url)}" download="kurs-${courseId}-gross.${ext}" style="flex:1;min-width:140px;text-decoration:none;padding:10px 12px;background:#0f172a;color:#fff;border-radius:10px;font-size:13px;font-weight:600;text-align:center;display:inline-flex;align-items:center;justify-content:center;gap:6px;">
                    \u{1F4E5} Gross <span style="opacity:.6;font-weight:400;font-size:11px;">(Original)</span>
                </a>
                <a href="${H.esc(urlSmall)}" download="kurs-${courseId}-klein-400.${ext}" style="flex:1;min-width:140px;text-decoration:none;padding:10px 12px;background:#334155;color:#fff;border-radius:10px;font-size:13px;font-weight:600;text-align:center;display:inline-flex;align-items:center;justify-content:center;gap:6px;">
                    \u{1F4E5} Klein <span style="opacity:.6;font-weight:400;font-size:11px;">(400x400)</span>
                </a>
            </div>
            <div style="margin-top:8px;font-size:11px;color:#94a3b8;text-align:center;">
                \u{1F4A1} Klein = Digistore24 Produkt-Thumbnail, Gross = Landingpage/Cover
            </div>`;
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
