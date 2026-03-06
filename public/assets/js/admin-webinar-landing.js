/**
 * admin-webinar-landing.js — Landing Page Tab im Webinar-Editor
 * Erweitert openWebinarEditor um Tab "🌐 Landing Page"
 * v1.0 — 2026-03-06
 */

(function() {
    // Warte bis openWebinarEditor verfügbar ist, dann patche es
    const _orig = window.openWebinarEditor;

    window.openWebinarEditor = function(webinarId, data, onSave) {
        // Tab in Modal hinzufügen — wird nach Render injiziert
        _orig(webinarId, data, function() {
            if (onSave) onSave();
        });

        // Tab nach kurzem Timeout injizieren (nach Modal-Render)
        setTimeout(() => _injectLandingTab(webinarId, data, onSave), 50);
    };

    function _injectLandingTab(webinarId, data, onSave) {
        const tabs = document.getElementById('we-tabs');
        if (!tabs || tabs.dataset.landingInjected) return;
        tabs.dataset.landingInjected = '1';

        // Tab-Button hinzufügen
        const btn = document.createElement('button');
        btn.className = 'tab';
        btn.dataset.tab = 'landing';
        btn.textContent = '🌐 Landing Page';
        tabs.appendChild(btn);

        // Tab-Click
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
        const tpl = d.landing_template || 'classic';
        const slug = d.slug || '';

        tc.innerHTML = `
        <!-- Slug & Vorschau -->
        <div class="card mb-4">
            <div class="card-header" style="background:var(--bg-input);"><h3 style="margin:0;color:var(--text);">🔗 Öffentliche URL</h3></div>
            <div class="card-body">
                <div class="flex gap-2 items-center flex-wrap mb-2">
                    <span class="text-sm" style="color:var(--text-secondary);">${location.protocol}//${location.host}/w/</span>
                    <input class="form-input" id="wl-slug" value="${H.esc(slug)}" placeholder="mein-webinar" style="max-width:200px;">
                    ${webinarId && slug ? `<a href="/w/${H.esc(slug)}" target="_blank" class="btn btn-ghost btn-sm">👁 Vorschau</a>` : ''}
                </div>
                <div class="form-hint">Wird nach dem Speichern aktiv. Groß-/Kleinschreibung egal.</div>
            </div>
        </div>

        <!-- Template -->
        <div class="card mb-4">
            <div class="card-header" style="background:var(--bg-input);"><h3 style="margin:0;color:var(--text);">🎨 Layout-Vorlage</h3></div>
            <div class="card-body">
                <div class="flex gap-3 flex-wrap" id="wl-tpl-chooser">
                    ${[
                        {id:'classic', icon:'📋', label:'Classic', desc:'Headline · Video · Formular · Host'},
                        {id:'bold',    icon:'🔥', label:'Bold',    desc:'Große Hero · Zentriert · Impact'},
                        {id:'authority',icon:'🏆',label:'Authority',desc:'Host prominent · Social Proof'},
                    ].map(t => `
                        <label class="wl-tpl-card ${tpl === t.id ? 'active' : ''}" style="cursor:pointer;flex:1;min-width:150px;">
                            <input type="radio" name="wl-tpl" value="${t.id}" ${tpl === t.id ? 'checked' : ''} style="display:none;">
                            <div class="wl-tpl-inner" style="border:2px solid ${tpl===t.id?'var(--primary)':'var(--border)'};border-radius:10px;padding:16px;text-align:center;transition:border-color .2s;">
                                <div style="font-size:28px;margin-bottom:6px;">${t.icon}</div>
                                <div style="font-weight:700;color:var(--text);">${t.label}</div>
                                <div style="font-size:12px;color:var(--text-secondary);margin-top:4px;">${t.desc}</div>
                            </div>
                        </label>`).join('')}
                </div>
            </div>
        </div>

        <!-- Texte -->
        <div class="card mb-4">
            <div class="card-header" style="background:var(--bg-input);"><h3 style="margin:0;color:var(--text);">✍️ Texte & Inhalt</h3></div>
            <div class="card-body">
                <div class="form-group"><label class="form-label">Haupt-Headline (Landing Page)</label>
                    <input class="form-input" id="wl-headline" value="${H.esc(cfg.headline||d.title||'')}" placeholder="z.B. Entdecke die 3 Geheimnisse für..."></div>
                <div class="form-group"><label class="form-label">Sub-Headline</label>
                    <input class="form-input" id="wl-sub" value="${H.esc(cfg.subheadline||'')}" placeholder="z.B. In diesem kostenlosen Webinar lernst du..."></div>
                <div class="grid-2">
                    <div class="form-group"><label class="form-label">Button-Text</label>
                        <input class="form-input" id="wl-btn-text" value="${H.esc(cfg.cta_button||'Jetzt kostenlos anmelden')}"></div>
                    <div class="form-group"><label class="form-label">Akzentfarbe</label>
                        <div class="flex gap-2 items-center">
                            <input type="color" id="wl-color" value="${H.esc(cfg.accent_color||'#1E40AF')}" style="width:48px;height:36px;border:none;cursor:pointer;border-radius:6px;">
                            <span class="text-sm" style="color:var(--text-secondary);">Button & Highlights</span>
                        </div></div>
                </div>
                <div class="form-group">
                    <label style="display:flex;align-items:center;gap:8px;cursor:pointer;">
                        <input type="checkbox" id="wl-show-video" ${cfg.show_video_on_landing ? 'checked' : ''} style="width:16px;height:16px;">
                        <span class="text-sm font-semibold" style="color:var(--text);">Einladungsvideo auf Landing Page zeigen</span>
                    </label>
                    <div class="form-hint">Aktiviert: Video-Player auf der Seite. Deaktiviert: Thumbnail als Bild.</div>
                </div>
            </div>
        </div>

        <!-- Host / Trust -->
        <div class="card mb-4">
            <div class="card-header" style="background:var(--bg-input);"><h3 style="margin:0;color:var(--text);">🧑‍💼 Gastgeber & Vertrauen</h3></div>
            <div class="card-body">
                <div class="grid-2">
                    <div class="form-group"><label class="form-label">Name des Gastgebers</label>
                        <input class="form-input" id="wl-host-name" value="${H.esc(cfg.host_name||'')}" placeholder="Max Mustermann"></div>
                    <div class="form-group"><label class="form-label">Foto-URL (quadratisch)</label>
                        <input class="form-input" id="wl-host-img" value="${H.esc(cfg.host_image||'')}" placeholder="https://..."></div>
                </div>
                <div class="form-group"><label class="form-label">Kurz-Bio</label>
                    <textarea class="form-textarea" id="wl-host-bio" rows="2" placeholder="z.B. Experte für KI-Marketing mit 10+ Jahren Erfahrung...">${H.esc(cfg.host_bio||'')}</textarea></div>
                <div class="form-group"><label class="form-label">Trust-Element 1</label>
                    <input class="form-input" id="wl-trust1" value="${H.esc(cfg.trust_1||'')}" placeholder="z.B. 100% kostenlos & unverbindlich"></div>
                <div class="form-group"><label class="form-label">Trust-Element 2</label>
                    <input class="form-input" id="wl-trust2" value="${H.esc(cfg.trust_2||'')}" placeholder="z.B. Kein Spam — jederzeit abmeldbar"></div>
                <div class="form-group"><label class="form-label">Trust-Element 3</label>
                    <input class="form-input" id="wl-trust3" value="${H.esc(cfg.trust_3||'')}" placeholder="z.B. Bereits 500+ Teilnehmer"></div>
            </div>
        </div>

        <!-- Autoresponder -->
        <div class="card mb-4">
            <div class="card-header" style="background:var(--bg-input);"><h3 style="margin:0;color:var(--text);">📧 Autoresponder / E-Mail-Liste</h3></div>
            <div class="card-body">
                <div class="card mb-3" style="background:var(--bg-input);border-left:3px solid #8B5CF6;">
                    <div class="card-body"><p class="text-sm" style="color:var(--text);">Double Opt-in ist bereits aktiviert. Neue Anmeldungen werden erst nach E-Mail-Bestätigung eingetragen. Optional kannst du einen Webhook hinterlegen um Leads direkt in deinen Autoresponder zu übertragen.</p></div>
                </div>
                <div class="form-group"><label class="form-label">Anbieter</label>
                    <select class="form-select" id="wl-ar-type">
                        <option value="" ${!ar.type?'selected':''}>Kein (nur interne Liste)</option>
                        <option value="webhook" ${ar.type==='webhook'?'selected':''}>Webhook (Universal)</option>
                        <option value="mailchimp" ${ar.type==='mailchimp'?'selected':''}>Mailchimp</option>
                        <option value="klick-tipp" ${ar.type==='klick-tipp'?'selected':''}>Klick-Tipp</option>
                        <option value="activecampaign" ${ar.type==='activecampaign'?'selected':''}>ActiveCampaign</option>
                        <option value="sendinblue" ${ar.type==='sendinblue'?'selected':''}>Brevo / Sendinblue</option>
                        <option value="getresponse" ${ar.type==='getresponse'?'selected':''}>GetResponse</option>
                    </select></div>
                <div class="form-group"><label class="form-label">Webhook-URL oder API-Endpoint</label>
                    <input class="form-input" id="wl-ar-webhook" value="${H.esc(ar.webhook_url||'')}" placeholder="https://hooks.example.com/...">
                    <div class="form-hint">POST-Request mit JSON: {email, name, list_id}</div></div>
                <div class="form-group"><label class="form-label">Listen-ID (optional)</label>
                    <input class="form-input" id="wl-ar-list" value="${H.esc(ar.list_id||'')}" placeholder="z.B. abc123"></div>
            </div>
        </div>

        <!-- Footer Links -->
        <div class="card mb-4">
            <div class="card-header" style="background:var(--bg-input);"><h3 style="margin:0;color:var(--text);">🔗 Footer-Links</h3></div>
            <div class="card-body">
                <div class="form-hint mb-3">Impressum & Datenschutz werden aus deinen Legal-Seiten gezogen. Hier kannst du zusätzliche Links hinzufügen.</div>
                <div class="grid-2">
                    <div class="form-group"><label class="form-label">Eigener Link — Text</label>
                        <input class="form-input" id="wl-link1-label" value="${H.esc(cfg.link1_label||'')}" placeholder="z.B. AGB"></div>
                    <div class="form-group"><label class="form-label">Eigener Link — URL</label>
                        <input class="form-input" id="wl-link1-url" value="${H.esc(cfg.link1_url||'')}" placeholder="https://..."></div>
                </div>
            </div>
        </div>

        <!-- Save -->
        <div class="flex justify-end mt-2">
            <button class="btn btn-primary btn-lg" id="wl-save-landing">💾 Landing Page speichern</button>
        </div>`;

        // Template-Karten-Interaktion
        tc.querySelectorAll('.wl-tpl-card').forEach(card => {
            card.addEventListener('click', () => {
                tc.querySelectorAll('.wl-tpl-card .wl-tpl-inner').forEach(i => i.style.borderColor = 'var(--border)');
                card.querySelector('.wl-tpl-inner').style.borderColor = 'var(--primary)';
            });
        });

        document.getElementById('wl-save-landing').addEventListener('click', async () => {
            const tplVal = tc.querySelector('input[name="wl-tpl"]:checked')?.value || 'classic';
            const payload = {
                slug: document.getElementById('wl-slug').value.trim().toLowerCase().replace(/[^a-z0-9-]/g, '-') || null,
                landing_template: tplVal,
                landing_config: JSON.stringify({
                    headline:         document.getElementById('wl-headline').value,
                    subheadline:      document.getElementById('wl-sub').value,
                    cta_button:       document.getElementById('wl-btn-text').value,
                    accent_color:     document.getElementById('wl-color').value,
                    show_video_on_landing: document.getElementById('wl-show-video').checked,
                    host_name:        document.getElementById('wl-host-name').value,
                    host_image:       document.getElementById('wl-host-img').value,
                    host_bio:         document.getElementById('wl-host-bio').value,
                    trust_1:          document.getElementById('wl-trust1').value,
                    trust_2:          document.getElementById('wl-trust2').value,
                    trust_3:          document.getElementById('wl-trust3').value,
                    link1_label:      document.getElementById('wl-link1-label').value,
                    link1_url:        document.getElementById('wl-link1-url').value,
                }),
                autoresponder_config: JSON.stringify({
                    type:        document.getElementById('wl-ar-type').value,
                    webhook_url: document.getElementById('wl-ar-webhook').value,
                    list_id:     document.getElementById('wl-ar-list').value,
                }),
            };

            const btn = document.getElementById('wl-save-landing');
            btn.disabled = true; btn.innerHTML = '<span class="spinner-sm"></span> Speichern...';
            const res = await API.patch(`/admin/webinars/${webinarId}`, payload);
            btn.disabled = false; btn.innerHTML = '💾 Landing Page speichern';
            if (res) {
                Toast.success('Landing Page gespeichert!');
                if (payload.slug) {
                    setTimeout(() => {
                        const slugInput = document.getElementById('wl-slug');
                        if (slugInput) {
                            slugInput.insertAdjacentHTML('afterend',
                                ` <a href="/w/${payload.slug}" target="_blank" class="btn btn-ghost btn-sm">👁 Vorschau</a>`
                            );
                        }
                    }, 300);
                }
                if (onSave) onSave();
            }
        });
    }

})();
