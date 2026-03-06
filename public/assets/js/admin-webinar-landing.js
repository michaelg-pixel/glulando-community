/**
 * admin-webinar-landing.js — Landing Page Tab im Webinar-Editor
 * v2.0 — Benefits, Testimonials, Danke-Seite Config, KI-Prompt
 */
(function() {
    const _orig = window.openWebinarEditor;
    window.openWebinarEditor = function(webinarId, data, onSave) {
        _orig(webinarId, data, function() { if (onSave) onSave(); });
        setTimeout(() => _injectLandingTab(webinarId, data, onSave), 50);
    };

    function _injectLandingTab(webinarId, data, onSave) {
        const tabs = document.getElementById('we-tabs');
        if (!tabs || tabs.dataset.landingInjected) return;
        tabs.dataset.landingInjected = '1';
        const btn = document.createElement('button');
        btn.className = 'tab'; btn.dataset.tab = 'landing'; btn.textContent = 'Landing Page';
        tabs.appendChild(btn);
        tabs.addEventListener('click', e => {
            if (!e.target.classList.contains('tab') || e.target.dataset.tab !== 'landing') return;
            tabs.querySelectorAll('.tab').forEach(t => t.classList.remove('active'));
            e.target.classList.add('active');
            renderLandingTab(webinarId, data, onSave);
        });
    }

    function renderLandingTab(webinarId, data, onSave) {
        const tc = document.getElementById('we-tab-content');
        if (!tc) return;
        const d = data || {};
        const cfg = (typeof d.landing_config === 'string' ? JSON.parse(d.landing_config || '{}') : d.landing_config) || {};
        const ar  = (typeof d.autoresponder_config === 'string' ? JSON.parse(d.autoresponder_config || '{}') : d.autoresponder_config) || {};
        const ty  = (typeof d.thank_you_config === 'string' ? JSON.parse(d.thank_you_config || '{}') : d.thank_you_config) || {};
        const tpl = d.landing_template || 'classic';
        const slug = d.slug || '';
        const benefits = cfg.benefits || [];
        const testimonials = cfg.testimonials || [];
        const proofStats = cfg.proof_stats || [];

        tc.innerHTML = `
        <!-- KI-Generator -->
        <div class="card mb-4" style="background:linear-gradient(135deg,rgba(102,126,234,.08),rgba(118,75,162,.08));border:1px solid rgba(102,126,234,.2);border-radius:14px;">
            <div class="card-body" style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:12px;">
                <div>
                    <div style="font-weight:700;color:var(--text);margin-bottom:4px;">Landing Page mit KI generieren</div>
                    <div class="text-sm" style="color:var(--text-secondary);">KI erstellt Texte, Benefits, Testimonials und Danke-Seite.</div>
                </div>
                <button class="btn btn-secondary" id="wl-ai-gen" style="background:linear-gradient(135deg,#667eea,#764ba2);color:#fff;border:none;">Generieren</button>
            </div>
        </div>

        <!-- Slug & Vorschau -->
        <div class="card mb-4"><div class="card-header" style="background:var(--bg-input);"><h3 style="margin:0;color:var(--text);">Oeffentliche URL</h3></div>
            <div class="card-body"><div class="flex gap-2 items-center flex-wrap mb-2">
                <span class="text-sm" style="color:var(--text-secondary);">${location.protocol}//${location.host}/w/</span>
                <input class="form-input" id="wl-slug" value="${H.esc(slug)}" placeholder="mein-webinar" style="max-width:200px;">
                ${webinarId && slug ? `<a href="/w/${H.esc(slug)}" target="_blank" class="btn btn-ghost btn-sm">Vorschau</a>` : ''}
            </div></div>
        </div>

        <!-- Template -->
        <div class="card mb-4"><div class="card-header" style="background:var(--bg-input);"><h3 style="margin:0;color:var(--text);">Layout</h3></div>
            <div class="card-body"><div class="flex gap-3 flex-wrap" id="wl-tpl-chooser">
                ${[
                    {id:'classic', label:'Classic', desc:'Headline, Video, Formular, Host'},
                    {id:'bold',    label:'Bold',    desc:'Grosse Hero, zentriert, Impact'},
                    {id:'authority',label:'Authority',desc:'Host prominent, Social Proof'},
                ].map(t => `
                    <label class="wl-tpl-card" style="cursor:pointer;flex:1;min-width:140px;">
                        <input type="radio" name="wl-tpl" value="${t.id}" ${tpl === t.id ? 'checked' : ''} style="display:none;">
                        <div style="border:2px solid ${tpl===t.id?'var(--primary)':'var(--border)'};border-radius:10px;padding:14px;text-align:center;transition:border-color .2s;">
                            <div style="font-weight:700;color:var(--text);">${t.label}</div>
                            <div style="font-size:12px;color:var(--text-secondary);margin-top:4px;">${t.desc}</div>
                        </div>
                    </label>`).join('')}
            </div></div>
        </div>

        <!-- Texte -->
        <div class="card mb-4"><div class="card-header" style="background:var(--bg-input);"><h3 style="margin:0;color:var(--text);">Texte & Inhalt</h3></div>
            <div class="card-body">
                <div class="form-group"><label class="form-label">Headline</label>
                    <input class="form-input" id="wl-headline" value="${H.esc(cfg.headline||d.title||'')}" placeholder="Die 5 KI-Strategien, die dein Business verdoppeln"></div>
                <div class="form-group"><label class="form-label">Sub-Headline</label>
                    <input class="form-input" id="wl-sub" value="${H.esc(cfg.subheadline||'')}" placeholder="In 60 Minuten erfaehrst du..."></div>
                <div class="grid-2">
                    <div class="form-group"><label class="form-label">Button-Text</label>
                        <input class="form-input" id="wl-btn-text" value="${H.esc(cfg.cta_button||'Jetzt kostenlos anmelden')}"></div>
                    <div class="form-group"><label class="form-label">Akzentfarbe</label>
                        <div class="flex gap-2 items-center">
                            <input type="color" id="wl-color" value="${H.esc(cfg.accent_color||'#818cf8')}" style="width:48px;height:36px;border:none;cursor:pointer;border-radius:6px;">
                            <span class="text-sm" style="color:var(--text-secondary);">Button & Highlights</span>
                        </div></div>
                </div>
                <div class="form-group"><label class="form-label">Brand-Name (Nav)</label>
                    <input class="form-input" id="wl-brand" value="${H.esc(cfg.brand_name||'')}" placeholder="z.B. ScaleUp Academy"></div>
                <div class="form-group"><label style="display:flex;align-items:center;gap:8px;cursor:pointer;">
                    <input type="checkbox" id="wl-show-video" ${cfg.show_video_on_landing ? 'checked' : ''} style="width:16px;height:16px;">
                    <span class="text-sm font-semibold" style="color:var(--text);">Einladungsvideo auf Landing Page zeigen</span>
                </label></div>
            </div>
        </div>

        <!-- Benefits -->
        <div class="card mb-4"><div class="card-header" style="background:var(--bg-input);"><h3 style="margin:0;color:var(--text);">Benefits / Lernpunkte</h3></div>
            <div class="card-body">
                <div class="form-group"><label class="form-label">Ueberschrift</label>
                    <input class="form-input" id="wl-ben-headline" value="${H.esc(cfg.benefits_headline||'Praxiserprobte Strategien, sofort umsetzbar')}"></div>
                <div id="wl-benefits-list"></div>
                <button class="btn btn-secondary btn-sm mt-2" id="wl-add-benefit">+ Benefit hinzufuegen</button>
            </div>
        </div>

        <!-- Social Proof -->
        <div class="card mb-4"><div class="card-header" style="background:var(--bg-input);"><h3 style="margin:0;color:var(--text);">Social Proof</h3></div>
            <div class="card-body">
                <div class="form-group"><label class="form-label">Statistiken (Wert | Label)</label>
                <div id="wl-stats-list"></div>
                <button class="btn btn-secondary btn-sm mt-2" id="wl-add-stat">+ Statistik</button></div>
                <div class="form-group mt-4"><label class="form-label">Testimonials</label>
                <div id="wl-testi-list"></div>
                <button class="btn btn-secondary btn-sm mt-2" id="wl-add-testi">+ Testimonial</button></div>
            </div>
        </div>

        <!-- Host -->
        <div class="card mb-4"><div class="card-header" style="background:var(--bg-input);"><h3 style="margin:0;color:var(--text);">Gastgeber</h3></div>
            <div class="card-body">
                <div class="grid-2">
                    <div class="form-group"><label class="form-label">Name</label>
                        <input class="form-input" id="wl-host-name" value="${H.esc(cfg.host_name||'')}" placeholder="Max Mustermann"></div>
                    <div class="form-group"><label class="form-label">Titel</label>
                        <input class="form-input" id="wl-host-title" value="${H.esc(cfg.host_title||'')}" placeholder="KI-Marketing Experte"></div>
                </div>
                <div class="form-group"><label class="form-label">Foto-URL</label>
                    <input class="form-input" id="wl-host-img" value="${H.esc(cfg.host_image||'')}"></div>
                <div class="form-group"><label class="form-label">Bio</label>
                    <textarea class="form-textarea" id="wl-host-bio" rows="2">${H.esc(cfg.host_bio||'')}</textarea></div>
            </div>
        </div>

        <!-- Trust -->
        <div class="card mb-4"><div class="card-header" style="background:var(--bg-input);"><h3 style="margin:0;color:var(--text);">Trust-Elemente</h3></div>
            <div class="card-body">
                <div class="form-group"><input class="form-input" id="wl-trust1" value="${H.esc(cfg.trust_1||'')}" placeholder="100% kostenlos & unverbindlich"></div>
                <div class="form-group"><input class="form-input" id="wl-trust2" value="${H.esc(cfg.trust_2||'')}" placeholder="Kein Spam, jederzeit abmeldbar"></div>
                <div class="form-group"><input class="form-input" id="wl-trust3" value="${H.esc(cfg.trust_3||'')}" placeholder="DSGVO-konform & SSL-verschluesselt"></div>
            </div>
        </div>

        <!-- Danke-Seite -->
        <div class="card mb-4"><div class="card-header" style="background:var(--bg-input);"><h3 style="margin:0;color:var(--text);">Danke-Seite (nach Anmeldung)</h3></div>
            <div class="card-body">
                <div class="form-group"><label class="form-label">Headline</label>
                    <input class="form-input" id="wl-ty-headline" value="${H.esc(ty.headline||'Du bist dabei!')}" placeholder="Du bist dabei!"></div>
                <div class="form-group"><label class="form-label">Text</label>
                    <textarea class="form-textarea" id="wl-ty-text" rows="2">${H.esc(ty.text||'Wir haben dir eine Bestaetigungs-E-Mail gesendet. Bitte klicke auf den Link darin.')}</textarea></div>
                <div class="form-group"><label class="form-label">Redirect-URL (optional, nach 3 Sek.)</label>
                    <input class="form-input" id="wl-ty-redirect" value="${H.esc(ty.redirect_url||'')}" placeholder="https://... oder /p/danke-seite"></div>
            </div>
        </div>

        <!-- Autoresponder -->
        <div class="card mb-4"><div class="card-header" style="background:var(--bg-input);"><h3 style="margin:0;color:var(--text);">Autoresponder</h3></div>
            <div class="card-body">
                <div class="form-group"><label class="form-label">Anbieter</label>
                    <select class="form-select" id="wl-ar-type">
                        <option value="" ${!ar.type?'selected':''}>Kein (nur interne Liste)</option>
                        <option value="webhook" ${ar.type==='webhook'?'selected':''}>Webhook</option>
                        <option value="mailchimp" ${ar.type==='mailchimp'?'selected':''}>Mailchimp</option>
                        <option value="klick-tipp" ${ar.type==='klick-tipp'?'selected':''}>Klick-Tipp</option>
                        <option value="activecampaign" ${ar.type==='activecampaign'?'selected':''}>ActiveCampaign</option>
                    </select></div>
                <div class="form-group"><label class="form-label">Webhook-URL</label>
                    <input class="form-input" id="wl-ar-webhook" value="${H.esc(ar.webhook_url||'')}"></div>
                <div class="form-group"><label class="form-label">Listen-ID</label>
                    <input class="form-input" id="wl-ar-list" value="${H.esc(ar.list_id||'')}"></div>
            </div>
        </div>

        <div class="flex justify-end mt-2">
            <button class="btn btn-primary btn-lg" id="wl-save-landing">Landing Page speichern</button>
        </div>`;

        // ── Benefits dynamic list ──
        const benList = document.getElementById('wl-benefits-list');
        let bens = [...benefits];
        function renderBens() {
            benList.innerHTML = bens.map((b, i) => `
                <div class="flex gap-2 mb-2 items-start">
                    <span class="text-sm font-semibold" style="color:var(--accent);min-width:28px;padding-top:10px;">${String(i+1).padStart(2,'0')}</span>
                    <input class="form-input" value="${H.esc(b.title||'')}" placeholder="Titel" data-bi="${i}" data-bf="title" style="flex:1;max-width:180px;">
                    <input class="form-input" value="${H.esc(b.text||'')}" placeholder="Beschreibung" data-bi="${i}" data-bf="text" style="flex:2;">
                    <button class="btn btn-danger btn-sm" onclick="this.closest('.flex').remove();window._wlBens.splice(${i},1);">x</button>
                </div>`).join('');
            benList.querySelectorAll('input[data-bi]').forEach(inp => {
                inp.addEventListener('input', () => { bens[inp.dataset.bi][inp.dataset.bf] = inp.value; });
            });
        }
        window._wlBens = bens;
        renderBens();
        document.getElementById('wl-add-benefit').addEventListener('click', () => { bens.push({title:'',text:''}); renderBens(); });

        // ── Stats dynamic list ──
        const statList = document.getElementById('wl-stats-list');
        let stats = [...proofStats];
        function renderStats() {
            statList.innerHTML = stats.map((s, i) => `
                <div class="flex gap-2 mb-2">
                    <input class="form-input" value="${H.esc(s.value||'')}" placeholder="z.B. 2.847" data-si="${i}" data-sf="value" style="max-width:120px;">
                    <input class="form-input" value="${H.esc(s.label||'')}" placeholder="z.B. Teilnehmer" data-si="${i}" data-sf="label" style="flex:1;">
                    <button class="btn btn-danger btn-sm" onclick="this.closest('.flex').remove();window._wlStats.splice(${i},1);">x</button>
                </div>`).join('');
            statList.querySelectorAll('input[data-si]').forEach(inp => {
                inp.addEventListener('input', () => { stats[inp.dataset.si][inp.dataset.sf] = inp.value; });
            });
        }
        window._wlStats = stats;
        renderStats();
        document.getElementById('wl-add-stat').addEventListener('click', () => { stats.push({value:'',label:''}); renderStats(); });

        // ── Testimonials dynamic list ──
        const testiList = document.getElementById('wl-testi-list');
        let testis = [...testimonials];
        function renderTestis() {
            testiList.innerHTML = testis.map((t, i) => `
                <div class="card mb-2" style="padding:10px 12px;">
                    <div class="flex gap-2 mb-2">
                        <input class="form-input" value="${H.esc(t.name||'')}" placeholder="Name" data-ti="${i}" data-tf="name" style="flex:1;">
                        <input class="form-input" value="${H.esc(t.role||'')}" placeholder="Rolle" data-ti="${i}" data-tf="role" style="flex:1;">
                        <button class="btn btn-danger btn-sm" onclick="this.closest('.card').remove();window._wlTestis.splice(${i},1);">x</button>
                    </div>
                    <textarea class="form-textarea" rows="2" placeholder="Zitat..." data-ti="${i}" data-tf="text">${H.esc(t.text||'')}</textarea>
                </div>`).join('');
            testiList.querySelectorAll('[data-ti]').forEach(inp => {
                const handler = () => { testis[inp.dataset.ti][inp.dataset.tf] = inp.value; };
                inp.addEventListener('input', handler);
            });
        }
        window._wlTestis = testis;
        renderTestis();
        document.getElementById('wl-add-testi').addEventListener('click', () => { testis.push({name:'',role:'',text:''}); renderTestis(); });

        // ── Template click ──
        tc.querySelectorAll('.wl-tpl-card').forEach(card => {
            card.addEventListener('click', () => {
                tc.querySelectorAll('.wl-tpl-card div[style]').forEach(i => { if(i.style.borderWidth) i.style.borderColor = 'var(--border)'; });
                card.querySelector('div[style]').style.borderColor = 'var(--primary)';
            });
        });

        // ── KI-Generator ──
        document.getElementById('wl-ai-gen').addEventListener('click', () => {
            if (typeof AdminAI === 'undefined') { Toast.error('KI-Generator nicht geladen.'); return; }
            _generateLandingAI(webinarId, data, (aiData) => {
                if (!aiData) return;
                // Fill fields from AI
                const g = (id, val) => { const el = document.getElementById(id); if (el && val) el.value = val; };
                g('wl-headline', aiData.headline);
                g('wl-sub', aiData.subheadline);
                g('wl-btn-text', aiData.cta_button);
                g('wl-brand', aiData.brand_name);
                g('wl-host-name', aiData.host_name);
                g('wl-host-title', aiData.host_title);
                g('wl-host-bio', aiData.host_bio);
                g('wl-ben-headline', aiData.benefits_headline);
                g('wl-trust1', aiData.trust_1);
                g('wl-trust2', aiData.trust_2);
                g('wl-trust3', aiData.trust_3);
                g('wl-ty-headline', aiData.thank_you_headline);
                g('wl-ty-text', aiData.thank_you_text);
                if (aiData.benefits) { bens.length = 0; aiData.benefits.forEach(b => bens.push(b)); renderBens(); }
                if (aiData.proof_stats) { stats.length = 0; aiData.proof_stats.forEach(s => stats.push(s)); renderStats(); }
                if (aiData.testimonials) { testis.length = 0; aiData.testimonials.forEach(t => testis.push(t)); renderTestis(); }
                Toast.success('KI-Inhalte geladen!');
            });
        });

        // ── Save ──
        document.getElementById('wl-save-landing').addEventListener('click', async () => {
            const tplVal = tc.querySelector('input[name="wl-tpl"]:checked')?.value || 'classic';
            const payload = {
                slug: document.getElementById('wl-slug').value.trim().toLowerCase().replace(/[^a-z0-9-]/g, '-') || null,
                landing_template: tplVal,
                landing_config: JSON.stringify({
                    headline: document.getElementById('wl-headline').value,
                    subheadline: document.getElementById('wl-sub').value,
                    cta_button: document.getElementById('wl-btn-text').value,
                    accent_color: document.getElementById('wl-color').value,
                    brand_name: document.getElementById('wl-brand').value,
                    show_video_on_landing: document.getElementById('wl-show-video').checked,
                    host_name: document.getElementById('wl-host-name').value,
                    host_title: document.getElementById('wl-host-title').value,
                    host_image: document.getElementById('wl-host-img').value,
                    host_bio: document.getElementById('wl-host-bio').value,
                    benefits_headline: document.getElementById('wl-ben-headline').value,
                    benefits: window._wlBens.filter(b => b.title || b.text),
                    proof_stats: window._wlStats.filter(s => s.value || s.label),
                    testimonials: window._wlTestis.filter(t => t.name || t.text),
                    trust_1: document.getElementById('wl-trust1').value,
                    trust_2: document.getElementById('wl-trust2').value,
                    trust_3: document.getElementById('wl-trust3').value,
                }),
                thank_you_config: JSON.stringify({
                    headline: document.getElementById('wl-ty-headline').value,
                    text: document.getElementById('wl-ty-text').value,
                    redirect_url: document.getElementById('wl-ty-redirect').value,
                }),
                autoresponder_config: JSON.stringify({
                    type: document.getElementById('wl-ar-type').value,
                    webhook_url: document.getElementById('wl-ar-webhook').value,
                    list_id: document.getElementById('wl-ar-list').value,
                }),
            };
            const btn = document.getElementById('wl-save-landing');
            btn.disabled = true; btn.textContent = 'Speichern...';
            const res = await API.patch(`/admin/webinars/${webinarId}`, payload);
            btn.disabled = false; btn.textContent = 'Landing Page speichern';
            if (res) { Toast.success('Landing Page gespeichert!'); if (onSave) onSave(); }
        });
    }

    // ── KI Landing Page Generator ──
    function _generateLandingAI(webinarId, data, onResult) {
        const d = data || {};
        const topic = d.title || '';
        const body = `
        <div style="display:flex;flex-direction:column;gap:14px">
            <div style="background:linear-gradient(135deg,#667eea22,#764ba222);border-radius:12px;padding:14px;border:1px solid #667eea44">
                <div style="font-size:14px;font-weight:600;color:#667eea;margin-bottom:4px">KI Landing-Page-Generator</div>
                <div style="font-size:13px;color:#94a3b8">Erstellt Texte, Benefits, Testimonials und Danke-Seite fuer dein Webinar.</div>
            </div>
            <div><label style="display:block;font-size:13px;font-weight:500;margin-bottom:4px;color:#e2e8f0">Webinar-Thema *</label>
                <input id="ai-lp-topic" type="text" value="${H.esc(topic)}" placeholder="z.B. KI-Strategien fuer Coaches" style="width:100%;padding:10px 12px;background:#1e293b;border:1px solid #334155;border-radius:8px;color:#f1f5f9;font-size:14px"></div>
            <div><label style="display:block;font-size:13px;font-weight:500;margin-bottom:4px;color:#e2e8f0">Zielgruppe</label>
                <input id="ai-lp-niche" type="text" placeholder="z.B. Coaches, Berater, Selbstaendige" style="width:100%;padding:10px 12px;background:#1e293b;border:1px solid #334155;border-radius:8px;color:#f1f5f9;font-size:14px"></div>
            <div><label style="display:block;font-size:13px;font-weight:500;margin-bottom:4px;color:#e2e8f0">Gastgeber-Name</label>
                <input id="ai-lp-host" type="text" placeholder="z.B. Max Mustermann" style="width:100%;padding:10px 12px;background:#1e293b;border:1px solid #334155;border-radius:8px;color:#f1f5f9;font-size:14px"></div>
        </div>`;

        AdminAI._showGenerateDialog('Landing Page mit KI generieren', body, async () => {
            const lpTopic = document.getElementById('ai-lp-topic').value.trim();
            if (!lpTopic) { AdminAI._toast('Bitte Thema eingeben', 'error'); return false; }
            const aiData = await AdminAI._callAPI('/api/v1/admin/generate/webinar-landing', {
                topic: lpTopic,
                niche: document.getElementById('ai-lp-niche').value.trim(),
                host_name: document.getElementById('ai-lp-host').value.trim(),
            });
            if (aiData && onResult) onResult(aiData.content);
            return !!aiData;
        });
    }
})();
