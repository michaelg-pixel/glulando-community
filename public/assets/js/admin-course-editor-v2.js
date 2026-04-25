/**
 * glulando — admin-course-editor-v2.js v2.2
 * v2.2: Hinweis-Text unter Gamification-Punkte (Auto-Reward-Verknuepfung)
 * v2.1: Zugangslevel-Select entfernt — wird automatisch aus Preis abgeleitet
 *       (Preis > 0 → premium, sonst → member). UI dadurch schlanker.
 * v2.0: UMBAU — Laedt Module aus course_modules/course_videos via API
 *       Drip-Content (drip_type, drip_days) pro Modul nativ im Editor
 *       Vollautomatische Transkription
 * v1.6: Vollautomatische Transkription
 */

window._ce2State = null;
window._ce2ShowPreview = null;
const _ce2Transcribing = new Set();

async function openCourseEditor(courseId, courseData, onSave) {
    let d = courseData || {};

    // Bei Bearbeitung: vollstaendige Daten inkl. Module vom Server laden
    if (courseId && !d._fullyLoaded) {
        try {
            const token = localStorage.getItem('gl_token');
            const resp = await fetch(`/api/v1/admin/courses/${courseId}`, {
                headers: { 'Authorization': 'Bearer ' + token }
            });
            const json = await resp.json();
            if (json.success || json.data) {
                const data = json.data || json;
                d = { ...d, ...data.course, modules: data.modules || d.modules || [], _fullyLoaded: true };
            }
        } catch (e) {
            console.warn('Course load fallback:', e);
        }
    }

    const isEdit = !!courseId;
    const modules = d.modules || [];
    const videos = d.videos || (d.video_ids ? (typeof d.video_ids === 'string' ? JSON.parse(d.video_ids) : d.video_ids) : []);

    const state = {
        title: d.title || '', description: d.description || '', thumbnail_url: d.thumbnail_url || '',
        access_level: d.access_level || 'member', category: d.category || '', status: d.status || 'draft',
        gamification_points: d.gamification_points || 0,
        price: d.price || '', payment_provider: d.payment_provider || 'none',
        stripe_price_id: d.stripe_price_id || '', digistore_product_id: d.digistore_product_id || '',
        modules: modules.length ? modules.map(m => ({
            id: m.id || null, title: m.title, description: m.description || '', sort_order: m.sort_order || 0,
            drip_type: m.drip_type || 'immediate', drip_days: m.drip_days || 0,
            lessons: (m.lessons || []).map(l => ({
                id: l.id || null, title: l.title, video_url: l.video_url || '', is_free_preview: !!l.is_free_preview,
                summary: l.summary || '', transcript: l.transcript || '', drip_days: l.drip_days || 0
            }))
        })) : [{
            title: 'Modul 1', description: '', sort_order: 0, drip_type: 'immediate', drip_days: 0,
            lessons: videos.map((v, i) => ({
                title: typeof v === 'string' ? `Lektion ${i+1}` : (v.title || `Lektion ${i+1}`),
                video_url: typeof v === 'string' ? v : (v.video_url || ''),
                is_free_preview: typeof v === 'object' ? !!v.is_free_preview : false,
                summary: typeof v === 'object' ? (v.summary || '') : '',
                transcript: typeof v === 'object' ? (v.transcript || '') : '',
                drip_days: 0
            }))
        }]
    };

    window._ce2State = state;
    window._ce2ShowPreview = showAiStructurePreview;

    const { overlay, close } = createModal(
        `📚 ${isEdit ? 'Kurs bearbeiten' : 'Neuen Kurs erstellen'}`, '850px',
        `<div class="tabs" id="ce2-tabs" style="margin-bottom:16px;">
            <button class="tab active" data-tab="info">📝 Kurs-Info</button>
            <button class="tab" data-tab="modules">📦 Module & Lektionen</button>
            <button class="tab" data-tab="drip">⏰ Zeitsteuerung</button>
            <button class="tab" data-tab="payment">💳 Zahlung</button>
        </div>
        <div id="ce2-tab-content"></div>
        <div class="flex justify-between items-center mt-4 pt-4" style="border-top:1px solid var(--border);">
            <div>${isEdit ? `<a href="/courses/${courseId}" target="_blank" class="btn btn-ghost btn-sm">👁 Vorschau</a>` : ''}</div>
            <div class="flex gap-2">
                <button class="btn btn-ghost" id="ce2-cancel">Abbrechen</button>
                <button class="btn btn-primary btn-lg" id="ce2-save">💾 ${isEdit ? 'Aktualisieren' : 'Kurs erstellen'}</button>
            </div>
        </div>`
    );

    function renderTab(tab) {
        const tc = document.getElementById('ce2-tab-content');
        if (tab === 'info') renderInfoTab(tc);
        else if (tab === 'modules') { renderModules(tc); autoTranscribeAll(); }
        else if (tab === 'drip') renderDripTab(tc);
        else if (tab === 'payment') renderPaymentTab(tc);
    }

    function renderInfoTab(tc) {
        tc.innerHTML = `
            <div class="form-group"><label class="form-label">Kurs-Titel *</label>
                <input class="form-input" id="ce2-title" value="${H.esc(state.title)}" placeholder="z.B. KI-Business Masterclass"></div>
            <div class="form-group"><label class="form-label">Beschreibung</label>
                <textarea class="form-textarea" id="ce2-desc" rows="3" placeholder="Was lernt man?">${H.esc(state.description)}</textarea></div>
            <div class="form-group"><label class="form-label">🖼️ Kurs-Thumbnail</label>
                <div style="display:flex;gap:8px;align-items:center;">
                    <input class="form-input" id="ce2-thumb-url" value="${H.esc(state.thumbnail_url)}" placeholder="URL oder Datei hochladen" style="flex:1;">
                    <label class="btn btn-secondary btn-sm" style="cursor:pointer;white-space:nowrap;">📁 Datei
                        <input type="file" id="ce2-thumb-file" accept="image/*" style="display:none;">
                    </label>
                </div>
                <div id="ce2-thumb-preview" style="margin-top:8px;">
                    ${state.thumbnail_url ? `<img src="${H.esc(state.thumbnail_url)}" style="max-height:80px;border-radius:8px;">` : ''}
                </div>
            </div>
            <div class="form-group"><label class="form-label">Kategorie</label>
                <input class="form-input" id="ce2-category" value="${H.esc(state.category)}" placeholder="z.B. Marketing, KI"></div>
            <div style="display:grid;grid-template-columns:1fr 1fr;gap:12px;">
                <div class="form-group">
                    <label class="form-label">🏆 Gamification-Punkte</label>
                    <input class="form-input" type="number" id="ce2-points" value="${state.gamification_points}" min="0" max="10000" step="5">
                    <div style="font-size:11px;color:var(--text-secondary);margin-top:4px;line-height:1.4;">
                        💡 Bei <strong>&gt; 0</strong> + Status „Veröffentlicht" erscheint dieser Kurs automatisch in der Community unter <strong>Rewards</strong> einlösbar.
                    </div>
                </div>
                <div class="form-group"><label class="form-label">Status</label>
                    <select class="form-select" id="ce2-status">
                        <option value="draft" ${state.status==='draft'?'selected':''}>📝 Entwurf</option>
                        <option value="published" ${state.status==='published'?'selected':''}>✅ Veröffentlicht</option>
                    </select></div>
            </div>
            <div style="margin-top:4px;padding:10px 12px;background:rgba(59,130,246,.08);border:1px solid rgba(59,130,246,.2);border-radius:8px;font-size:12px;color:var(--text-secondary);line-height:1.5;">
                💡 <strong>Zugang</strong> wird automatisch aus dem Tab <strong>💳 Zahlung</strong> abgeleitet:<br>
                Preis gesetzt → Premium · Kein Preis → Members
            </div>`;
        const fileInput = document.getElementById('ce2-thumb-file');
        const urlInput = document.getElementById('ce2-thumb-url');
        const preview = document.getElementById('ce2-thumb-preview');
        if (fileInput) fileInput.addEventListener('change', async (e) => {
            const file = e.target.files[0]; if (!file) return;
            preview.innerHTML = '<span class="text-sm text-muted">⏳ Hochladen...</span>';
            try { const r = await AdminUpload.image(file, 'course_thumbnail'); urlInput.value = r.url; state.thumbnail_url = r.url; preview.innerHTML = `<img src="${r.url}" style="max-height:80px;border-radius:8px;">`; Toast.success('Thumbnail hochgeladen!'); }
            catch (err) { preview.innerHTML = `<span style="color:var(--danger);">❌ ${err.message}</span>`; }
        });
        if (urlInput) urlInput.addEventListener('input', () => { state.thumbnail_url = urlInput.value; preview.innerHTML = urlInput.value ? `<img src="${H.esc(urlInput.value)}" style="max-height:80px;border-radius:8px;" onerror="this.style.display='none'">` : ''; });
    }

    function renderPaymentTab(tc) {
        tc.innerHTML = `
            <div style="background:linear-gradient(135deg,#3b82f622,#8b5cf622);border-radius:12px;padding:16px;border:1px solid #3b82f644;margin-bottom:16px;">
                <div style="font-size:14px;font-weight:600;color:#3b82f6;">💳 Zahlungsanbieter</div>
                <div style="font-size:13px;color:var(--text-secondary);">Verknüpfe diesen Kurs mit Stripe oder Digistore24. Preis = 0 oder leer → kostenlos für alle Members.</div>
            </div>
            <div class="form-group"><label class="form-label">Preis (EUR)</label>
                <input class="form-input" type="number" id="ce2-price" value="${state.price}" step="0.01" min="0" placeholder="0.00 = kostenlos"></div>
            <div class="form-group"><label class="form-label">Zahlungsanbieter</label>
                <select class="form-select" id="ce2-provider">
                    <option value="none" ${state.payment_provider==='none'?'selected':''}>— Keiner —</option>
                    <option value="stripe" ${state.payment_provider==='stripe'?'selected':''}>💳 Stripe</option>
                    <option value="digistore" ${state.payment_provider==='digistore'?'selected':''}>🛒 Digistore24</option>
                </select></div>
            <div id="ce2-provider-fields"></div>`;
        const renderPF = () => {
            const p = document.getElementById('ce2-provider').value, c = document.getElementById('ce2-provider-fields');
            if (p === 'stripe') c.innerHTML = `<div class="form-group" style="margin-top:12px;"><label class="form-label">Stripe Price-ID</label><input class="form-input" id="ce2-stripe-id" value="${H.esc(state.stripe_price_id)}" placeholder="price_1Abc123..."></div>`;
            else if (p === 'digistore') c.innerHTML = `<div class="form-group" style="margin-top:12px;"><label class="form-label">Digistore Produkt-ID</label><input class="form-input" id="ce2-digi-id" value="${H.esc(state.digistore_product_id)}" placeholder="123456"></div>`;
            else c.innerHTML = '';
        };
        document.getElementById('ce2-provider').addEventListener('change', renderPF);
        renderPF();
    }

    /* ═══════════════════════════════════════════════
     * DRIP-TAB — Zeitsteuerung pro Modul
     * ═══════════════════════════════════════════════ */
    function renderDripTab(tc) {
        const dripLabels = {
            'immediate': '▶️ Sofort freigeschaltet',
            'days_after_enrollment': '📅 X Tage nach Anmeldung',
            'days_after_previous': '⏩ X Tage nach vorigem Modul'
        };

        const hasDrip = state.modules.some(m => m.drip_type !== 'immediate');

        tc.innerHTML = `
            <div style="background:linear-gradient(135deg,#f59e0b22,#ef444422);border-radius:12px;padding:16px;border:1px solid #f59e0b44;margin-bottom:16px;">
                <div style="font-size:14px;font-weight:600;color:#f59e0b;">⏰ Zeitgesteuerte Freischaltung (Drip Content)</div>
                <div style="font-size:13px;color:var(--text-secondary);margin-top:4px;">
                    Bestimme, wann Module fuer Mitglieder sichtbar werden. Ideal fuer Kurs-Launches und schrittweises Lernen.
                </div>
            </div>
            ${!hasDrip ? `<div style="background:var(--bg-input);border-radius:10px;padding:16px;text-align:center;margin-bottom:16px;">
                <div style="font-size:28px;margin-bottom:8px;">🔓</div>
                <div style="font-size:14px;font-weight:600;color:var(--text);">Aktuell: Alles sofort verfuegbar</div>
                <div style="font-size:13px;color:var(--text-secondary);margin-top:4px;">Aendere die Einstellungen unten, um Module zeitversetzt freizuschalten.</div>
            </div>` : ''}
            <div id="ce2-drip-list">
                ${state.modules.map((m, mi) => `
                    <div class="card mb-3" style="border-left:3px solid ${m.drip_type === 'immediate' ? '#10b981' : '#f59e0b'};">
                        <div style="padding:12px 16px;">
                            <div style="display:flex;align-items:center;gap:8px;margin-bottom:10px;">
                                <span style="font-weight:700;color:#8B5CF6;min-width:32px;">M${mi+1}</span>
                                <span style="font-weight:600;font-size:14px;flex:1;">${H.esc(m.title)}</span>
                                <span class="badge badge-neutral" style="font-size:11px;">${m.lessons.length} Lektionen</span>
                            </div>
                            <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;">
                                <label class="form-label" style="font-size:12px;margin:0;min-width:80px;">Freischaltung:</label>
                                <select class="form-select drip-sel" data-mi="${mi}" style="width:auto;font-size:13px;padding:6px 10px;height:auto;">
                                    <option value="immediate" ${m.drip_type==='immediate'?'selected':''}>▶️ Sofort</option>
                                    <option value="days_after_enrollment" ${m.drip_type==='days_after_enrollment'?'selected':''}>📅 Tage nach Anmeldung</option>
                                    <option value="days_after_previous" ${m.drip_type==='days_after_previous'?'selected':''}>⏩ Tage nach vorigem Modul</option>
                                </select>
                                <div class="drip-days-group" data-mi="${mi}" style="display:${m.drip_type==='immediate'?'none':'flex'};align-items:center;gap:6px;">
                                    <input class="form-input drip-days" type="number" data-mi="${mi}" value="${m.drip_days}" min="0" max="365"
                                        style="width:70px;font-size:13px;padding:6px 10px;height:auto;text-align:center;">
                                    <span style="font-size:13px;color:var(--text-secondary);">Tage</span>
                                </div>
                            </div>
                            ${m.drip_type !== 'immediate' ? `
                            <div style="margin-top:8px;padding:8px 12px;background:var(--bg-input);border-radius:8px;font-size:12px;color:#f59e0b;">
                                🔒 Wird ${m.drip_days} Tage ${m.drip_type === 'days_after_enrollment' ? 'nach Anmeldung' : 'nach vorigem Modul'} freigeschaltet
                            </div>` : ''}
                        </div>
                    </div>
                `).join('')}
            </div>
            <div style="margin-top:12px;padding:12px;background:var(--bg-input);border-radius:10px;font-size:12px;color:var(--text-secondary);">
                💡 <strong>Tipp:</strong> Modul 1 sollte immer auf "Sofort" stehen. Setze ab Modul 2 z.B. "7 Tage nach Anmeldung" fuer woechentliche Freischaltung.
            </div>`;

        // Events binden
        tc.querySelectorAll('.drip-sel').forEach(sel => sel.addEventListener('change', (e) => {
            const mi = parseInt(e.target.dataset.mi);
            state.modules[mi].drip_type = e.target.value;
            if (e.target.value === 'immediate') state.modules[mi].drip_days = 0;
            const daysGroup = tc.querySelector(`.drip-days-group[data-mi="${mi}"]`);
            if (daysGroup) daysGroup.style.display = e.target.value === 'immediate' ? 'none' : 'flex';
        }));
        tc.querySelectorAll('.drip-days').forEach(inp => inp.addEventListener('input', (e) => {
            state.modules[parseInt(e.target.dataset.mi)].drip_days = parseInt(e.target.value) || 0;
        }));
    }

    /* ═══════════════════════════════════════════════
     * MODULE & LEKTIONEN
     * ═══════════════════════════════════════════════ */
    function renderModules(tc) {
        const total = state.modules.reduce((s, m) => s + m.lessons.length, 0);
        tc.innerHTML = `
            <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:12px;">
                <span class="text-sm text-muted">${state.modules.length} Modul${state.modules.length!==1?'e':''} · ${total} Lektion${total!==1?'en':''}</span>
                <button class="btn btn-primary btn-sm" id="ce2-add-mod">${icon('plus')} Modul</button>
            </div>
            <div id="ce2-mod-list">${state.modules.map((m, mi) => renderModule(m, mi)).join('')}</div>`;
        document.getElementById('ce2-add-mod')?.addEventListener('click', () => {
            state.modules.push({ title: `Modul ${state.modules.length+1}`, description: '', sort_order: state.modules.length, drip_type: 'immediate', drip_days: 0, lessons: [] });
            renderModules(tc);
        });
        bindModuleEvents(tc);
    }

    function renderModule(m, mi) {
        const dripBadge = m.drip_type !== 'immediate'
            ? `<span style="font-size:10px;background:#f59e0b22;color:#f59e0b;padding:2px 6px;border-radius:4px;margin-left:4px;">🔒 ${m.drip_days}d</span>`
            : '';
        return `<div class="card mb-3" style="border-left:3px solid #8B5CF6;">
            <div style="padding:12px 16px;background:var(--bg-secondary);border-bottom:1px solid var(--border);display:flex;align-items:center;gap:8px;">
                <span style="font-weight:700;color:#8B5CF6;min-width:24px;">M${mi+1}</span>
                <input class="form-input" value="${H.esc(m.title)}" data-mi="${mi}" data-field="mod-title" style="flex:1;font-weight:600;font-size:15px;">
                ${dripBadge}
                <button class="btn btn-ghost btn-sm mod-up" data-mi="${mi}" ${mi===0?'disabled style="opacity:.3"':''}>⬆</button>
                <button class="btn btn-ghost btn-sm mod-down" data-mi="${mi}" ${mi===state.modules.length-1?'disabled style="opacity:.3"':''}>⬇</button>
                <button class="btn btn-danger btn-sm mod-del" data-mi="${mi}">✕</button>
            </div>
            <div style="padding:12px 16px;">
                ${m.lessons.map((l, li) => renderLesson(l, mi, li)).join('')}
                <button class="btn btn-secondary btn-sm add-lesson" data-mi="${mi}" style="width:100%;margin-top:8px;">${icon('plus')} Lektion</button>
            </div>
        </div>`;
    }

    function renderLesson(l, mi, li) {
        const hasSummary = !!(l.summary || l.transcript);
        const isRunning = _ce2Transcribing.has(`${mi}-${li}`);
        const needsTranscript = l.video_url && !l.transcript && isValidVideoUrl(l.video_url);
        return `<div style="margin-bottom:8px;background:var(--bg-input);border-radius:8px;border-left:3px solid ${l.is_free_preview?'var(--success)':'var(--primary)'};">
            <div style="display:flex;align-items:center;gap:6px;padding:8px;flex-wrap:wrap;">
                <span class="badge badge-neutral" style="min-width:22px;text-align:center;font-size:11px;">${li+1}</span>
                <input class="form-input" value="${H.esc(l.title)}" data-mi="${mi}" data-li="${li}" data-field="les-title" placeholder="Titel" style="flex:1;min-width:100px;font-size:13px;">
                <input class="form-input" value="${H.esc(l.video_url)}" data-mi="${mi}" data-li="${li}" data-field="les-url" placeholder="Video-URL" style="flex:1;min-width:100px;font-size:13px;">
                <label style="display:flex;align-items:center;gap:3px;font-size:11px;white-space:nowrap;cursor:pointer;">
                    <input type="checkbox" data-mi="${mi}" data-li="${li}" data-field="les-free" ${l.is_free_preview?'checked':''}>Gratis</label>
                <button class="btn btn-ghost btn-sm les-toggle-detail" data-mi="${mi}" data-li="${li}" title="Zusammenfassung/Transkript" style="font-size:14px;${hasSummary?'color:var(--success);':'color:var(--text-secondary);'}">${hasSummary?'📝':'📄'}</button>
                <button class="btn btn-ghost btn-sm les-up" data-mi="${mi}" data-li="${li}" ${li===0?'disabled style="opacity:.3"':''}>⬆</button>
                <button class="btn btn-ghost btn-sm les-down" data-mi="${mi}" data-li="${li}" ${li===state.modules[mi].lessons.length-1?'disabled style="opacity:.3"':''}>⬇</button>
                <button class="btn btn-danger btn-sm les-del" data-mi="${mi}" data-li="${li}">✕</button>
            </div>
            ${isRunning ? `<div class="les-auto-status" data-mi="${mi}" data-li="${li}" style="padding:2px 8px 6px;font-size:11px;color:var(--primary);">⏳ Transkription laeuft...</div>` : (needsTranscript ? `<div class="les-auto-status" data-mi="${mi}" data-li="${li}" style="padding:2px 8px 6px;font-size:11px;color:var(--text-secondary);">⏳ Transkription wartet...</div>` : '')}
            <div class="les-detail" data-mi="${mi}" data-li="${li}" style="display:none;padding:4px 8px 10px 8px;">
                <div style="margin-bottom:6px;">
                    <label class="form-label" style="font-size:11px;">📋 Zusammenfassung</label>
                    <textarea class="form-textarea" data-mi="${mi}" data-li="${li}" data-field="les-summary" rows="2" placeholder="Was wird in dieser Lektion behandelt?" style="font-size:12px;">${H.esc(l.summary || '')}</textarea>
                </div>
                <div>
                    <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:4px;">
                        <label class="form-label" style="font-size:11px;margin:0;">🎙️ Transkript</label>
                        <button class="btn btn-sm les-transcribe" data-mi="${mi}" data-li="${li}" style="font-size:11px;padding:3px 10px;background:linear-gradient(135deg,#8b5cf6,#3b82f6);color:#fff;border:none;border-radius:6px;">
                            🎙️ Neu transkribieren
                        </button>
                    </div>
                    <textarea class="form-textarea les-transcript-field" data-mi="${mi}" data-li="${li}" data-field="les-transcript" rows="4" placeholder="Wird automatisch erstellt..." style="font-size:12px;">${H.esc(l.transcript || '')}</textarea>
                </div>
            </div>
        </div>`;
    }

    // ─── Vollautomatische Transkription ──────────────────────

    async function autoTranscribeAll() {
        const queue = [];
        state.modules.forEach((m, mi) => {
            m.lessons.forEach((l, li) => {
                if (l.video_url && !l.transcript && isValidVideoUrl(l.video_url)) {
                    queue.push({ mi, li });
                }
            });
        });
        if (!queue.length) return;
        Toast.info(`🎙️ Auto-Transkription fuer ${queue.length} Lektion${queue.length > 1 ? 'en' : ''} gestartet...`);
        for (const { mi, li } of queue) {
            await transcribeLesson(mi, li, true);
        }
    }

    async function transcribeLesson(mi, li, isAuto = false) {
        const lesson = state.modules[mi]?.lessons[li];
        if (!lesson?.video_url) { if (!isAuto) Toast.error('Bitte zuerst eine Video-URL eintragen.'); return; }
        const key = `${mi}-${li}`;
        if (_ce2Transcribing.has(key)) return;
        _ce2Transcribing.add(key);
        const autoStatus = overlay.querySelector(`.les-auto-status[data-mi="${mi}"][data-li="${li}"]`);
        const btn = overlay.querySelector(`.les-transcribe[data-mi="${mi}"][data-li="${li}"]`);
        const textarea = overlay.querySelector(`.les-transcript-field[data-mi="${mi}"][data-li="${li}"]`);
        if (autoStatus) { autoStatus.style.color = 'var(--primary)'; autoStatus.innerHTML = '⏳ Transkription laeuft...'; }
        if (btn) { btn.disabled = true; btn.innerHTML = '<span class="spinner-sm"></span> Laeuft...'; }
        try {
            const token = localStorage.getItem('gl_token');
            const resp = await fetch('/api/v1/admin/courses/transcribe', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'Authorization': 'Bearer ' + token },
                body: JSON.stringify({ video_url: lesson.video_url })
            });
            const json = await resp.json();
            if (json.success) {
                lesson.transcript = json.data.transcript;
                if (textarea) textarea.value = json.data.transcript;
                const chars = json.data.length;
                if (autoStatus) { autoStatus.innerHTML = `✅ Transkript (${chars.toLocaleString()} Zeichen)`; autoStatus.style.color = 'var(--success)'; }
                const toggleBtn = overlay.querySelector(`.les-toggle-detail[data-mi="${mi}"][data-li="${li}"]`);
                if (toggleBtn) { toggleBtn.textContent = '📝'; toggleBtn.style.color = 'var(--success)'; }
            } else {
                if (autoStatus) { autoStatus.innerHTML = '❌ ' + (json.message || 'Fehler'); autoStatus.style.color = 'var(--danger)'; }
                if (!isAuto) Toast.error(json.message || 'Transkription fehlgeschlagen');
            }
        } catch (e) {
            if (autoStatus) { autoStatus.innerHTML = '❌ Netzwerkfehler'; autoStatus.style.color = 'var(--danger)'; }
        }
        _ce2Transcribing.delete(key);
        if (btn) { btn.disabled = false; btn.innerHTML = '🎙️ Neu transkribieren'; }
    }

    function isValidVideoUrl(url) {
        if (!url || url.length < 10) return false;
        return url.includes('vimeo.com') || url.includes('youtube.com') || url.includes('youtu.be') || url.includes('bunny.net') || url.includes('wistia.com') || url.startsWith('https://');
    }

    function bindModuleEvents(tc) {
        tc.querySelectorAll('[data-field="mod-title"]').forEach(inp => inp.addEventListener('input', () => { state.modules[parseInt(inp.dataset.mi)].title = inp.value; }));
        tc.querySelectorAll('[data-field="les-title"]').forEach(inp => inp.addEventListener('input', () => { state.modules[parseInt(inp.dataset.mi)].lessons[parseInt(inp.dataset.li)].title = inp.value; }));
        tc.querySelectorAll('[data-field="les-url"]').forEach(inp => {
            inp.addEventListener('input', () => { state.modules[parseInt(inp.dataset.mi)].lessons[parseInt(inp.dataset.li)].video_url = inp.value; });
            inp.addEventListener('blur', () => {
                const mi = parseInt(inp.dataset.mi), li = parseInt(inp.dataset.li);
                const lesson = state.modules[mi]?.lessons[li];
                if (!lesson) return;
                const url = inp.value.trim();
                if (url && isValidVideoUrl(url) && !lesson.transcript) {
                    transcribeLesson(mi, li, true);
                }
            });
        });
        tc.querySelectorAll('[data-field="les-free"]').forEach(inp => inp.addEventListener('change', () => { state.modules[parseInt(inp.dataset.mi)].lessons[parseInt(inp.dataset.li)].is_free_preview = inp.checked; }));
        tc.querySelectorAll('[data-field="les-summary"]').forEach(inp => inp.addEventListener('input', () => { state.modules[parseInt(inp.dataset.mi)].lessons[parseInt(inp.dataset.li)].summary = inp.value; }));
        tc.querySelectorAll('[data-field="les-transcript"]').forEach(inp => inp.addEventListener('input', () => { state.modules[parseInt(inp.dataset.mi)].lessons[parseInt(inp.dataset.li)].transcript = inp.value; }));
        tc.querySelectorAll('.les-toggle-detail').forEach(btn => btn.addEventListener('click', () => {
            const panel = tc.querySelector(`.les-detail[data-mi="${btn.dataset.mi}"][data-li="${btn.dataset.li}"]`);
            if (panel) panel.style.display = panel.style.display === 'none' ? 'block' : 'none';
        }));
        tc.querySelectorAll('.les-transcribe').forEach(btn => btn.addEventListener('click', () => {
            const mi = parseInt(btn.dataset.mi), li = parseInt(btn.dataset.li);
            state.modules[mi].lessons[li].transcript = '';
            transcribeLesson(mi, li, false);
        }));
        tc.querySelectorAll('.mod-up').forEach(b => b.addEventListener('click', () => { const i=parseInt(b.dataset.mi); [state.modules[i-1],state.modules[i]]=[state.modules[i],state.modules[i-1]]; renderModules(tc); }));
        tc.querySelectorAll('.mod-down').forEach(b => b.addEventListener('click', () => { const i=parseInt(b.dataset.mi); [state.modules[i],state.modules[i+1]]=[state.modules[i+1],state.modules[i]]; renderModules(tc); }));
        tc.querySelectorAll('.mod-del').forEach(b => b.addEventListener('click', () => { if(!confirm('Modul loeschen?')) return; state.modules.splice(parseInt(b.dataset.mi),1); renderModules(tc); }));
        tc.querySelectorAll('.add-lesson').forEach(b => b.addEventListener('click', () => { const mi=parseInt(b.dataset.mi); state.modules[mi].lessons.push({title:`Lektion ${state.modules[mi].lessons.length+1}`,video_url:'',is_free_preview:false,summary:'',transcript:'',drip_days:0}); renderModules(tc); }));
        tc.querySelectorAll('.les-up').forEach(b => b.addEventListener('click', () => { const mi=parseInt(b.dataset.mi),li=parseInt(b.dataset.li); const ls=state.modules[mi].lessons; [ls[li-1],ls[li]]=[ls[li],ls[li-1]]; renderModules(tc); }));
        tc.querySelectorAll('.les-down').forEach(b => b.addEventListener('click', () => { const mi=parseInt(b.dataset.mi),li=parseInt(b.dataset.li); const ls=state.modules[mi].lessons; [ls[li],ls[li+1]]=[ls[li+1],ls[li]]; renderModules(tc); }));
        tc.querySelectorAll('.les-del').forEach(b => b.addEventListener('click', () => { state.modules[parseInt(b.dataset.mi)].lessons.splice(parseInt(b.dataset.li),1); renderModules(tc); }));
    }

    function showAiStructurePreview() {
        overlay.querySelectorAll('#ce2-tabs .tab').forEach(t => t.classList.remove('active'));
        overlay.querySelectorAll('#ce2-tabs .tab')[1].classList.add('active');
        const tc = document.getElementById('ce2-tab-content');
        tc.innerHTML = `<div style="background:linear-gradient(135deg,#10b98122,#059e6922);border-radius:12px;padding:16px;border:1px solid #10b98144;margin-bottom:16px;">
            <div style="font-size:14px;font-weight:600;color:#10b981;">✅ KI-Kursstruktur generiert!</div></div>`;
        const mc = document.createElement('div'); tc.appendChild(mc); renderModules(mc);
    }

    overlay.querySelector('#ce2-tabs').addEventListener('click', (e) => {
        if (!e.target.classList.contains('tab')) return;
        syncInfo();
        overlay.querySelectorAll('#ce2-tabs .tab').forEach(t => t.classList.remove('active'));
        e.target.classList.add('active');
        renderTab(e.target.dataset.tab);
    });

    function syncInfo() {
        const g = id => document.getElementById(id);
        if (g('ce2-title')) state.title = g('ce2-title').value;
        if (g('ce2-desc')) state.description = g('ce2-desc').value;
        if (g('ce2-thumb-url')) state.thumbnail_url = g('ce2-thumb-url').value;
        if (g('ce2-category')) state.category = g('ce2-category').value;
        if (g('ce2-points')) state.gamification_points = parseInt(g('ce2-points').value) || 0;
        if (g('ce2-status')) state.status = g('ce2-status').value;
        if (g('ce2-price')) state.price = parseFloat(g('ce2-price').value) || '';
        if (g('ce2-provider')) state.payment_provider = g('ce2-provider').value;
        if (g('ce2-stripe-id')) state.stripe_price_id = g('ce2-stripe-id').value;
        if (g('ce2-digi-id')) state.digistore_product_id = g('ce2-digi-id').value;
        // Auto-Ableitung Zugangslevel: Preis > 0 → premium, sonst → member
        // (Bestehender Wert bleibt fuer 'free'-Kurse erhalten falls schon gesetzt)
        const priceNum = parseFloat(state.price) || 0;
        if (priceNum > 0) {
            state.access_level = 'premium';
        } else if (state.access_level !== 'free') {
            state.access_level = 'member';
        }
    }

    document.getElementById('ce2-save').addEventListener('click', async () => {
        syncInfo();
        if (!state.title) { Toast.error('Bitte Titel eingeben!'); return; }

        // video_ids JSON fuer Backward-Compat
        const allVideos = [];
        state.modules.forEach(m => m.lessons.forEach(l => {
            const entry = { title: l.title, video_url: l.video_url, is_free_preview: l.is_free_preview, module_title: m.title };
            if (l.summary) entry.summary = l.summary;
            if (l.transcript) entry.transcript = l.transcript;
            allVideos.push(entry);
        }));

        const payload = {
            title: state.title, description: state.description, thumbnail_url: state.thumbnail_url,
            access_level: state.access_level, category: state.category, status: state.status,
            gamification_points: state.gamification_points,
            // Module mit Drip-Settings → werden in course_modules + course_videos gespeichert
            modules: state.modules.map((m, mi) => ({
                title: m.title, description: m.description || '', sort_order: mi,
                drip_type: m.drip_type || 'immediate', drip_days: m.drip_days || 0,
                lessons: m.lessons.map((l, li) => ({
                    title: l.title, video_url: l.video_url, is_free_preview: l.is_free_preview,
                    summary: l.summary || '', transcript: l.transcript || '',
                    sort_order: li, drip_days: l.drip_days || 0
                }))
            })),
            // Backward-compat JSON
            video_ids: allVideos,
            price: state.price || null, payment_provider: state.payment_provider,
            stripe_price_id: state.stripe_price_id || null, digistore_product_id: state.digistore_product_id || null,
        };

        const btn = document.getElementById('ce2-save');
        btn.disabled = true; btn.innerHTML = '<span class="spinner-sm"></span> Speichern...';
        const res = isEdit ? await API.patch(`/admin/courses/${courseId}`, payload) : await API.post('/admin/courses', payload);
        btn.disabled = false; btn.textContent = '💾 ' + (isEdit ? 'Aktualisieren' : 'Kurs erstellen');
        if (res) { Toast.success(isEdit ? 'Kurs aktualisiert!' : 'Kurs erstellt!'); close(); if (onSave) onSave(); }
    });

    document.getElementById('ce2-cancel').addEventListener('click', close);
    renderTab('info');
}
