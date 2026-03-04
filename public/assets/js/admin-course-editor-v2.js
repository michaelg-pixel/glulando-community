/**
 * glulando — admin-course-editor-v2.js v1.2
 * - Gamification-Punkte, Module/Lektionen
 * - NEU: Zahlungsanbieter (Stripe/Digistore) + Preis
 * - Fix: Thumbnail-Upload + Vorschau
 */

window._ce2State = null;
window._ce2ShowPreview = null;

function openCourseEditor(courseId, courseData, onSave) {
    const d = courseData || {};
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
            id: m.id, title: m.title, description: m.description || '', sort_order: m.sort_order || 0,
            lessons: (m.lessons || []).map(l => ({ id: l.id, title: l.title, video_url: l.video_url || '', is_free_preview: !!l.is_free_preview }))
        })) : [{
            title: 'Modul 1', description: '', sort_order: 0,
            lessons: videos.map((v, i) => ({ title: typeof v === 'string' ? `Lektion ${i+1}` : (v.title || `Lektion ${i+1}`), video_url: typeof v === 'string' ? v : (v.video_url || ''), is_free_preview: typeof v === 'object' ? !!v.is_free_preview : false }))
        }]
    };

    window._ce2State = state;
    window._ce2ShowPreview = showAiStructurePreview;

    const { overlay, close } = createModal(
        `📚 ${isEdit ? 'Kurs bearbeiten' : 'Neuen Kurs erstellen'}`, '850px',
        `<div class="tabs" id="ce2-tabs" style="margin-bottom:16px;">
            <button class="tab active" data-tab="info">📝 Kurs-Info</button>
            <button class="tab" data-tab="modules">📦 Module & Lektionen</button>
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
        else if (tab === 'modules') renderModules(tc);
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
                <div class="form-hint">Wird in der Kurs-Übersicht angezeigt (empfohlen: 16:9, mind. 640px breit)</div>
            </div>
            <div style="display:grid;grid-template-columns:1fr 1fr;gap:12px;">
                <div class="form-group"><label class="form-label">Zugangslevel</label>
                    <select class="form-select" id="ce2-access">
                        <option value="free" ${state.access_level==='free'?'selected':''}>🆓 Kostenlos</option>
                        <option value="member" ${state.access_level==='member'?'selected':''}>👤 Member</option>
                        <option value="premium" ${state.access_level==='premium'?'selected':''}>⭐ Premium</option>
                    </select></div>
                <div class="form-group"><label class="form-label">Kategorie</label>
                    <input class="form-input" id="ce2-category" value="${H.esc(state.category)}" placeholder="z.B. Marketing, KI"></div>
            </div>
            <div style="display:grid;grid-template-columns:1fr 1fr;gap:12px;">
                <div class="form-group"><label class="form-label">🏆 Gamification-Punkte (XP)</label>
                    <input class="form-input" type="number" id="ce2-points" value="${state.gamification_points}" min="0" max="10000" step="5">
                    <div class="form-hint">XP bei Kursabschluss. 0 = keine.</div></div>
                <div class="form-group"><label class="form-label">Status</label>
                    <select class="form-select" id="ce2-status">
                        <option value="draft" ${state.status==='draft'?'selected':''}>📝 Entwurf</option>
                        <option value="published" ${state.status==='published'?'selected':''}>✅ Veröffentlicht</option>
                    </select></div>
            </div>`;
        // Thumbnail upload binding
        const fileInput = document.getElementById('ce2-thumb-file');
        const urlInput = document.getElementById('ce2-thumb-url');
        const preview = document.getElementById('ce2-thumb-preview');
        if (fileInput) {
            fileInput.addEventListener('change', async (e) => {
                const file = e.target.files[0];
                if (!file) return;
                preview.innerHTML = '<span class="text-sm text-muted">⏳ Hochladen...</span>';
                try {
                    const result = await AdminUpload.image(file, 'course_thumbnail');
                    urlInput.value = result.url;
                    state.thumbnail_url = result.url;
                    preview.innerHTML = `<img src="${result.url}" style="max-height:80px;border-radius:8px;">`;
                    Toast.success('Thumbnail hochgeladen!');
                } catch (err) {
                    preview.innerHTML = `<span class="text-sm" style="color:var(--danger);">❌ ${err.message}</span>`;
                }
            });
        }
        // URL manual change → update preview
        if (urlInput) {
            urlInput.addEventListener('input', () => {
                state.thumbnail_url = urlInput.value;
                if (urlInput.value) preview.innerHTML = `<img src="${H.esc(urlInput.value)}" style="max-height:80px;border-radius:8px;" onerror="this.style.display='none'">`;
                else preview.innerHTML = '';
            });
        }
    }

    function renderPaymentTab(tc) {
        tc.innerHTML = `
            <div style="background:linear-gradient(135deg,#3b82f622,#8b5cf622);border-radius:12px;padding:16px;border:1px solid #3b82f644;margin-bottom:16px;">
                <div style="font-size:14px;font-weight:600;color:#3b82f6;margin-bottom:4px;">💳 Zahlungsanbieter zuordnen</div>
                <div style="font-size:13px;color:var(--text-secondary);">Verknüpfe diesen Kurs mit einem Stripe-Produkt oder Digistore24-Produkt für automatische Freischaltung nach Zahlung.</div>
            </div>
            <div class="form-group"><label class="form-label">Preis (EUR)</label>
                <input class="form-input" type="number" id="ce2-price" value="${state.price}" step="0.01" min="0" placeholder="0.00 = kostenlos">
                <div class="form-hint">Leer oder 0 = kein Bezahlkurs</div></div>
            <div class="form-group"><label class="form-label">Zahlungsanbieter</label>
                <select class="form-select" id="ce2-provider" style="font-size:15px;">
                    <option value="none" ${state.payment_provider==='none'?'selected':''}>— Kein Zahlungsanbieter —</option>
                    <option value="stripe" ${state.payment_provider==='stripe'?'selected':''}>💳 Stripe</option>
                    <option value="digistore" ${state.payment_provider==='digistore'?'selected':''}>🛒 Digistore24</option>
                </select></div>
            <div id="ce2-provider-fields"></div>`;

        const renderProviderFields = () => {
            const provider = document.getElementById('ce2-provider').value;
            const container = document.getElementById('ce2-provider-fields');
            if (provider === 'stripe') {
                container.innerHTML = `
                    <div class="card" style="border-left:3px solid #635bff;margin-top:12px;">
                        <div class="card-body">
                            <div style="display:flex;align-items:center;gap:8px;margin-bottom:12px;">
                                <span style="font-size:20px;">💳</span>
                                <span style="font-weight:600;">Stripe-Konfiguration</span>
                            </div>
                            <div class="form-group"><label class="form-label">Stripe Price-ID</label>
                                <input class="form-input" id="ce2-stripe-id" value="${H.esc(state.stripe_price_id)}" placeholder="price_1Abc123...">
                                <div class="form-hint">Findest du im <a href="https://dashboard.stripe.com/products" target="_blank" style="color:#635bff;">Stripe Dashboard</a> → Produkt → Price-ID kopieren</div></div>
                        </div>
                    </div>`;
            } else if (provider === 'digistore') {
                container.innerHTML = `
                    <div class="card" style="border-left:3px solid #e67e22;margin-top:12px;">
                        <div class="card-body">
                            <div style="display:flex;align-items:center;gap:8px;margin-bottom:12px;">
                                <span style="font-size:20px;">🛒</span>
                                <span style="font-weight:600;">Digistore24-Konfiguration</span>
                            </div>
                            <div class="form-group"><label class="form-label">Digistore Produkt-ID</label>
                                <input class="form-input" id="ce2-digi-id" value="${H.esc(state.digistore_product_id)}" placeholder="123456">
                                <div class="form-hint">Findest du im Digistore24 Dashboard → Produkt → Produkt-ID</div></div>
                        </div>
                    </div>`;
            } else {
                container.innerHTML = `<div class="text-sm text-muted" style="padding:12px 0;">Kein Zahlungsanbieter — Kurs wird über Zugangslevel (Member/Premium) gesteuert.</div>`;
            }
        };
        document.getElementById('ce2-provider').addEventListener('change', renderProviderFields);
        renderProviderFields();
    }

    function renderModules(tc) {
        const totalLessons = state.modules.reduce((s, m) => s + m.lessons.length, 0);
        tc.innerHTML = `
            <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:12px;">
                <span class="text-sm text-muted">${state.modules.length} Modul${state.modules.length!==1?'e':''} · ${totalLessons} Lektion${totalLessons!==1?'en':''}</span>
                <button class="btn btn-primary btn-sm" id="ce2-add-mod">${icon('plus')} Modul hinzufügen</button>
            </div>
            <div id="ce2-mod-list">${state.modules.map((m, mi) => renderModule(m, mi)).join('')}</div>`;
        document.getElementById('ce2-add-mod')?.addEventListener('click', () => {
            state.modules.push({ title: `Modul ${state.modules.length+1}`, description: '', sort_order: state.modules.length, lessons: [] });
            renderModules(tc);
        });
        bindModuleEvents(tc);
    }

    function renderModule(m, mi) {
        return `<div class="card mb-3" style="border-left:3px solid #8B5CF6;">
            <div style="padding:12px 16px;background:var(--bg-secondary);border-bottom:1px solid var(--border);display:flex;align-items:center;gap:8px;">
                <span style="font-weight:700;color:#8B5CF6;min-width:24px;">M${mi+1}</span>
                <input class="form-input" value="${H.esc(m.title)}" data-mi="${mi}" data-field="mod-title" style="flex:1;font-weight:600;font-size:15px;">
                <button class="btn btn-ghost btn-sm mod-up" data-mi="${mi}" ${mi===0?'disabled style="opacity:.3"':''}>⬆</button>
                <button class="btn btn-ghost btn-sm mod-down" data-mi="${mi}" ${mi===state.modules.length-1?'disabled style="opacity:.3"':''}>⬇</button>
                <button class="btn btn-danger btn-sm mod-del" data-mi="${mi}">✕</button>
            </div>
            <div style="padding:12px 16px;">
                ${m.lessons.map((l, li) => renderLesson(l, mi, li)).join('')}
                <button class="btn btn-secondary btn-sm add-lesson" data-mi="${mi}" style="width:100%;margin-top:8px;">${icon('plus')} Lektion hinzufügen</button>
            </div>
        </div>`;
    }

    function renderLesson(l, mi, li) {
        return `<div style="display:flex;align-items:center;gap:6px;padding:8px;margin-bottom:6px;background:var(--bg-input);border-radius:8px;border-left:3px solid ${l.is_free_preview?'var(--success)':'var(--primary)'};">
            <span class="badge badge-neutral" style="min-width:22px;text-align:center;font-size:11px;">${li+1}</span>
            <input class="form-input" value="${H.esc(l.title)}" data-mi="${mi}" data-li="${li}" data-field="les-title" placeholder="Titel" style="flex:1;font-size:13px;">
            <input class="form-input" value="${H.esc(l.video_url)}" data-mi="${mi}" data-li="${li}" data-field="les-url" placeholder="Video-URL" style="flex:1;font-size:13px;">
            <label style="display:flex;align-items:center;gap:3px;font-size:11px;white-space:nowrap;cursor:pointer;">
                <input type="checkbox" data-mi="${mi}" data-li="${li}" data-field="les-free" ${l.is_free_preview?'checked':''}>Gratis</label>
            <button class="btn btn-ghost btn-sm les-up" data-mi="${mi}" data-li="${li}" ${li===0?'disabled style="opacity:.3"':''}>⬆</button>
            <button class="btn btn-ghost btn-sm les-down" data-mi="${mi}" data-li="${li}" ${li===state.modules[mi].lessons.length-1?'disabled style="opacity:.3"':''}>⬇</button>
            <button class="btn btn-danger btn-sm les-del" data-mi="${mi}" data-li="${li}">✕</button>
        </div>`;
    }

    function bindModuleEvents(tc) {
        tc.querySelectorAll('[data-field="mod-title"]').forEach(inp => inp.addEventListener('input', () => { state.modules[parseInt(inp.dataset.mi)].title = inp.value; }));
        tc.querySelectorAll('[data-field="les-title"]').forEach(inp => inp.addEventListener('input', () => { state.modules[parseInt(inp.dataset.mi)].lessons[parseInt(inp.dataset.li)].title = inp.value; }));
        tc.querySelectorAll('[data-field="les-url"]').forEach(inp => inp.addEventListener('input', () => { state.modules[parseInt(inp.dataset.mi)].lessons[parseInt(inp.dataset.li)].video_url = inp.value; }));
        tc.querySelectorAll('[data-field="les-free"]').forEach(inp => inp.addEventListener('change', () => { state.modules[parseInt(inp.dataset.mi)].lessons[parseInt(inp.dataset.li)].is_free_preview = inp.checked; }));
        tc.querySelectorAll('.mod-up').forEach(b => b.addEventListener('click', () => { const i=parseInt(b.dataset.mi); [state.modules[i-1],state.modules[i]]=[state.modules[i],state.modules[i-1]]; renderModules(tc); }));
        tc.querySelectorAll('.mod-down').forEach(b => b.addEventListener('click', () => { const i=parseInt(b.dataset.mi); [state.modules[i],state.modules[i+1]]=[state.modules[i+1],state.modules[i]]; renderModules(tc); }));
        tc.querySelectorAll('.mod-del').forEach(b => b.addEventListener('click', () => { if(!confirm('Modul mit Lektionen löschen?')) return; state.modules.splice(parseInt(b.dataset.mi),1); renderModules(tc); }));
        tc.querySelectorAll('.add-lesson').forEach(b => b.addEventListener('click', () => { const mi=parseInt(b.dataset.mi); state.modules[mi].lessons.push({title:`Lektion ${state.modules[mi].lessons.length+1}`,video_url:'',is_free_preview:false}); renderModules(tc); }));
        tc.querySelectorAll('.les-up').forEach(b => b.addEventListener('click', () => { const mi=parseInt(b.dataset.mi),li=parseInt(b.dataset.li); const ls=state.modules[mi].lessons; [ls[li-1],ls[li]]=[ls[li],ls[li-1]]; renderModules(tc); }));
        tc.querySelectorAll('.les-down').forEach(b => b.addEventListener('click', () => { const mi=parseInt(b.dataset.mi),li=parseInt(b.dataset.li); const ls=state.modules[mi].lessons; [ls[li],ls[li+1]]=[ls[li+1],ls[li]]; renderModules(tc); }));
        tc.querySelectorAll('.les-del').forEach(b => b.addEventListener('click', () => { state.modules[parseInt(b.dataset.mi)].lessons.splice(parseInt(b.dataset.li),1); renderModules(tc); }));
    }

    function showAiStructurePreview() {
        overlay.querySelectorAll('#ce2-tabs .tab').forEach(t => t.classList.remove('active'));
        overlay.querySelectorAll('#ce2-tabs .tab')[1].classList.add('active');
        const tc = document.getElementById('ce2-tab-content');
        tc.innerHTML = `
            <div style="background:linear-gradient(135deg,#10b98122,#059e6922);border-radius:12px;padding:16px;border:1px solid #10b98144;margin-bottom:16px;">
                <div style="font-size:14px;font-weight:600;color:#10b981;margin-bottom:4px;">✅ KI-Kursstruktur generiert!</div>
                <div style="font-size:13px;color:var(--text-secondary);">Bearbeite Module und Lektionen frei.</div>
            </div>`;
        const mc = document.createElement('div');
        tc.appendChild(mc);
        renderModules(mc);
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
        if (g('ce2-access')) state.access_level = g('ce2-access').value;
        if (g('ce2-category')) state.category = g('ce2-category').value;
        if (g('ce2-points')) state.gamification_points = parseInt(g('ce2-points').value) || 0;
        if (g('ce2-status')) state.status = g('ce2-status').value;
        if (g('ce2-price')) state.price = parseFloat(g('ce2-price').value) || '';
        if (g('ce2-provider')) state.payment_provider = g('ce2-provider').value;
        if (g('ce2-stripe-id')) state.stripe_price_id = g('ce2-stripe-id').value;
        if (g('ce2-digi-id')) state.digistore_product_id = g('ce2-digi-id').value;
    }

    document.getElementById('ce2-save').addEventListener('click', async () => {
        syncInfo();
        if (!state.title) { Toast.error('Bitte Titel eingeben!'); return; }
        const allVideos = [];
        state.modules.forEach(m => m.lessons.forEach(l => allVideos.push({ title: l.title, video_url: l.video_url, is_free_preview: l.is_free_preview, module_title: m.title })));
        const payload = {
            title: state.title, description: state.description, thumbnail_url: state.thumbnail_url,
            access_level: state.access_level, category: state.category, status: state.status,
            gamification_points: state.gamification_points, modules: state.modules, video_ids: allVideos,
            price: state.price || null, payment_provider: state.payment_provider,
            stripe_price_id: state.stripe_price_id || null,
            digistore_product_id: state.digistore_product_id || null,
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
