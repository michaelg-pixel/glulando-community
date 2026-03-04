/**
 * glulando.de — Admin AI Generator v2
 * KI-Content-Generator UI: Generierungs-Dialoge
 * v2: Module statt Kapitel, bis 20 Module, Lektionen pro Modul einstellbar
 */

window.AdminAI = {

    generateWebinar(onResult) {
        const body = `
            <div style="display:flex;flex-direction:column;gap:16px">
                <div style="background:linear-gradient(135deg,#667eea22,#764ba222);border-radius:12px;padding:16px;border:1px solid #667eea44">
                    <div style="font-size:14px;font-weight:600;color:#667eea;margin-bottom:4px">KI-Webinar-Generator</div>
                    <div style="font-size:13px;color:#94a3b8">Beschreibe dein Thema — KI erstellt Titel, Struktur, CTA und mehr.</div>
                </div>
                <div>
                    <label style="display:block;font-size:13px;font-weight:500;margin-bottom:4px;color:#e2e8f0">Thema / Titel *</label>
                    <input id="ai-topic" type="text" placeholder="z.B. 5 Schritte zu mehr Kunden mit Social Media" style="width:100%;padding:10px 12px;background:#1e293b;border:1px solid #334155;border-radius:8px;color:#f1f5f9;font-size:14px">
                </div>
                <div style="display:grid;grid-template-columns:1fr 1fr;gap:12px">
                    <div>
                        <label style="display:block;font-size:13px;font-weight:500;margin-bottom:4px;color:#e2e8f0">Dauer</label>
                        <select id="ai-duration" style="width:100%;padding:10px 12px;background:#1e293b;border:1px solid #334155;border-radius:8px;color:#f1f5f9;font-size:14px">
                            <option value="30">30 Min</option><option value="45">45 Min</option>
                            <option value="60" selected>60 Min</option><option value="90">90 Min</option>
                        </select>
                    </div>
                    <div>
                        <label style="display:block;font-size:13px;font-weight:500;margin-bottom:4px;color:#e2e8f0">Stil</label>
                        <select id="ai-style" style="width:100%;padding:10px 12px;background:#1e293b;border:1px solid #334155;border-radius:8px;color:#f1f5f9;font-size:14px">
                            <option value="educational">Lehrreich</option><option value="sales">Verkauf</option>
                            <option value="hybrid" selected>Hybrid</option>
                        </select>
                    </div>
                </div>
                <div>
                    <label style="display:block;font-size:13px;font-weight:500;margin-bottom:4px;color:#e2e8f0">Zielgruppe (optional)</label>
                    <input id="ai-niche" type="text" placeholder="z.B. Coaches und Berater" style="width:100%;padding:10px 12px;background:#1e293b;border:1px solid #334155;border-radius:8px;color:#f1f5f9;font-size:14px">
                </div>
            </div>`;
        this._showGenerateDialog('Webinar mit KI generieren', body, async () => {
            const topic = document.getElementById('ai-topic').value.trim();
            if (!topic) { this._toast('Bitte Thema eingeben', 'error'); return false; }
            const data = await this._callAPI('/api/v1/admin/generate/webinar', {
                topic, duration_minutes: parseInt(document.getElementById('ai-duration').value),
                style: document.getElementById('ai-style').value,
                niche: document.getElementById('ai-niche').value.trim()
            });
            if (data && onResult) onResult(data.content);
            return !!data;
        });
    },

    generateCourse(onResult) {
        const body = `
            <div style="display:flex;flex-direction:column;gap:16px">
                <div style="background:linear-gradient(135deg,#10b98122,#059e6922);border-radius:12px;padding:16px;border:1px solid #10b98144">
                    <div style="font-size:14px;font-weight:600;color:#10b981;margin-bottom:4px">KI-Kurs-Generator</div>
                    <div style="font-size:13px;color:#94a3b8">Beschreibe dein Thema — KI erstellt Module mit Lektionen, Lernzielen und Struktur.</div>
                </div>
                <div>
                    <label style="display:block;font-size:13px;font-weight:500;margin-bottom:4px;color:#e2e8f0">Kurs-Thema *</label>
                    <input id="ai-topic" type="text" placeholder="z.B. Instagram Marketing Masterclass" style="width:100%;padding:10px 12px;background:#1e293b;border:1px solid #334155;border-radius:8px;color:#f1f5f9;font-size:14px">
                </div>
                <div style="display:grid;grid-template-columns:1fr 1fr;gap:12px">
                    <div>
                        <label style="display:block;font-size:13px;font-weight:500;margin-bottom:4px;color:#e2e8f0">Module</label>
                        <select id="ai-chapters" style="width:100%;padding:10px 12px;background:#1e293b;border:1px solid #334155;border-radius:8px;color:#f1f5f9;font-size:14px">
                            <option value="3">3 Module</option>
                            <option value="5" selected>5 Module</option>
                            <option value="7">7 Module</option>
                            <option value="10">10 Module</option>
                            <option value="12">12 Module</option>
                            <option value="15">15 Module</option>
                            <option value="20">20 Module</option>
                        </select>
                    </div>
                    <div>
                        <label style="display:block;font-size:13px;font-weight:500;margin-bottom:4px;color:#e2e8f0">Lektionen pro Modul</label>
                        <select id="ai-lessons" style="width:100%;padding:10px 12px;background:#1e293b;border:1px solid #334155;border-radius:8px;color:#f1f5f9;font-size:14px">
                            <option value="2">2 Lektionen</option>
                            <option value="3" selected>3 Lektionen</option>
                            <option value="4">4 Lektionen</option>
                            <option value="5">5 Lektionen</option>
                            <option value="7">7 Lektionen</option>
                            <option value="10">10 Lektionen</option>
                        </select>
                    </div>
                </div>
                <div style="display:grid;grid-template-columns:1fr 1fr;gap:12px">
                    <div>
                        <label style="display:block;font-size:13px;font-weight:500;margin-bottom:4px;color:#e2e8f0">Level</label>
                        <select id="ai-level" style="width:100%;padding:10px 12px;background:#1e293b;border:1px solid #334155;border-radius:8px;color:#f1f5f9;font-size:14px">
                            <option value="beginner" selected>Anfaenger</option>
                            <option value="intermediate">Fortgeschritten</option>
                            <option value="advanced">Experte</option>
                        </select>
                    </div>
                    <div>
                        <label style="display:block;font-size:13px;font-weight:500;margin-bottom:4px;color:#e2e8f0">Zielgruppe</label>
                        <input id="ai-niche" type="text" placeholder="z.B. Online-Unternehmer" style="width:100%;padding:10px 12px;background:#1e293b;border:1px solid #334155;border-radius:8px;color:#f1f5f9;font-size:14px">
                    </div>
                </div>
            </div>`;
        this._showGenerateDialog('Kurs mit KI generieren', body, async () => {
            const topic = document.getElementById('ai-topic').value.trim();
            if (!topic) { this._toast('Bitte Thema eingeben', 'error'); return false; }
            const data = await this._callAPI('/api/v1/admin/generate/course', {
                topic, chapters: parseInt(document.getElementById('ai-chapters').value),
                lessons_per_module: parseInt(document.getElementById('ai-lessons').value),
                level: document.getElementById('ai-level').value,
                niche: document.getElementById('ai-niche').value.trim()
            });
            if (data && onResult) onResult(data.content);
            return !!data;
        });
    },

    generateVsl(onResult) {
        const body = `
            <div style="display:flex;flex-direction:column;gap:16px">
                <div style="background:linear-gradient(135deg,#f59e0b22,#ef444422);border-radius:12px;padding:16px;border:1px solid #f59e0b44">
                    <div style="font-size:14px;font-weight:600;color:#f59e0b;margin-bottom:4px">KI-VSL-Generator</div>
                    <div style="font-size:13px;color:#94a3b8">Beschreibe dein Produkt — KI erstellt Headline, Skript, CTA und Design.</div>
                </div>
                <div>
                    <label style="display:block;font-size:13px;font-weight:500;margin-bottom:4px;color:#e2e8f0">Produkt / Thema *</label>
                    <input id="ai-topic" type="text" placeholder="z.B. Online-Coaching 'Scale to 10K'" style="width:100%;padding:10px 12px;background:#1e293b;border:1px solid #334155;border-radius:8px;color:#f1f5f9;font-size:14px">
                </div>
                <div style="display:grid;grid-template-columns:1fr 1fr;gap:12px">
                    <div>
                        <label style="display:block;font-size:13px;font-weight:500;margin-bottom:4px;color:#e2e8f0">Preis (optional)</label>
                        <input id="ai-price" type="text" placeholder="z.B. 497" style="width:100%;padding:10px 12px;background:#1e293b;border:1px solid #334155;border-radius:8px;color:#f1f5f9;font-size:14px">
                    </div>
                    <div>
                        <label style="display:block;font-size:13px;font-weight:500;margin-bottom:4px;color:#e2e8f0">Zielgruppe</label>
                        <input id="ai-niche" type="text" placeholder="z.B. Freelancer" style="width:100%;padding:10px 12px;background:#1e293b;border:1px solid #334155;border-radius:8px;color:#f1f5f9;font-size:14px">
                    </div>
                </div>
            </div>`;
        this._showGenerateDialog('VSL mit KI generieren', body, async () => {
            const topic = document.getElementById('ai-topic').value.trim();
            if (!topic) { this._toast('Bitte Thema eingeben', 'error'); return false; }
            const data = await this._callAPI('/api/v1/admin/generate/vsl', {
                topic, price: document.getElementById('ai-price').value.trim(),
                niche: document.getElementById('ai-niche').value.trim()
            });
            if (data && onResult) onResult(data.content);
            return !!data;
        });
    },

    generateLanding(onResult) {
        const body = `
            <div style="display:flex;flex-direction:column;gap:16px">
                <div style="background:linear-gradient(135deg,#8b5cf622,#6366f122);border-radius:12px;padding:16px;border:1px solid #8b5cf644">
                    <div style="font-size:14px;font-weight:600;color:#8b5cf6;margin-bottom:4px">KI-Landing-Page-Generator</div>
                    <div style="font-size:13px;color:#94a3b8">Beschreibe dein Angebot — KI erstellt Headline, Texte, CTA und SEO.</div>
                </div>
                <div>
                    <label style="display:block;font-size:13px;font-weight:500;margin-bottom:4px;color:#e2e8f0">Angebot / Thema *</label>
                    <input id="ai-topic" type="text" placeholder="z.B. Gratis E-Book: 7 Schritte zur Freiheit" style="width:100%;padding:10px 12px;background:#1e293b;border:1px solid #334155;border-radius:8px;color:#f1f5f9;font-size:14px">
                </div>
                <div style="display:grid;grid-template-columns:1fr 1fr;gap:12px">
                    <div>
                        <label style="display:block;font-size:13px;font-weight:500;margin-bottom:4px;color:#e2e8f0">Seitentyp</label>
                        <select id="ai-pagetype" style="width:100%;padding:10px 12px;background:#1e293b;border:1px solid #334155;border-radius:8px;color:#f1f5f9;font-size:14px">
                            <option value="salespage">Salespage</option><option value="optin" selected>Opt-in</option>
                            <option value="thankyou">Danke-Seite</option><option value="vsl_page">VSL-Seite</option>
                            <option value="funnel">Funnel</option>
                        </select>
                    </div>
                    <div>
                        <label style="display:block;font-size:13px;font-weight:500;margin-bottom:4px;color:#e2e8f0">Preis (optional)</label>
                        <input id="ai-price" type="text" placeholder="z.B. Gratis / 97" style="width:100%;padding:10px 12px;background:#1e293b;border:1px solid #334155;border-radius:8px;color:#f1f5f9;font-size:14px">
                    </div>
                </div>
                <div>
                    <label style="display:block;font-size:13px;font-weight:500;margin-bottom:4px;color:#e2e8f0">Zielgruppe (optional)</label>
                    <input id="ai-niche" type="text" placeholder="z.B. Selbstaendige im DACH-Raum" style="width:100%;padding:10px 12px;background:#1e293b;border:1px solid #334155;border-radius:8px;color:#f1f5f9;font-size:14px">
                </div>
            </div>`;
        this._showGenerateDialog('Landing Page mit KI generieren', body, async () => {
            const topic = document.getElementById('ai-topic').value.trim();
            if (!topic) { this._toast('Bitte Thema eingeben', 'error'); return false; }
            const data = await this._callAPI('/api/v1/admin/generate/landing', {
                topic, page_type: document.getElementById('ai-pagetype').value,
                price: document.getElementById('ai-price').value.trim(),
                niche: document.getElementById('ai-niche').value.trim()
            });
            if (data && onResult) onResult(data.content);
            return !!data;
        });
    },

    _showGenerateDialog(title, bodyHtml, onGenerate) {
        const overlay = document.createElement('div');
        overlay.id = 'ai-gen-overlay';
        overlay.style.cssText = 'position:fixed;inset:0;background:rgba(0,0,0,.7);display:flex;align-items:center;justify-content:center;z-index:10001;backdrop-filter:blur(4px)';
        overlay.innerHTML = `
            <div style="background:#0f172a;border:1px solid #334155;border-radius:16px;width:90%;max-width:520px;box-shadow:0 25px 50px -12px rgba(0,0,0,.5)">
                <div style="display:flex;justify-content:space-between;align-items:center;padding:20px 24px;border-bottom:1px solid #1e293b">
                    <div style="display:flex;align-items:center;gap:10px">
                        <span style="font-size:20px">&#9889;</span>
                        <span style="font-size:16px;font-weight:600;color:#f1f5f9">${title}</span>
                    </div>
                    <button id="ai-gen-close" style="background:none;border:none;color:#64748b;font-size:20px;cursor:pointer">&times;</button>
                </div>
                <div style="padding:24px">${bodyHtml}</div>
                <div style="display:flex;justify-content:flex-end;gap:12px;padding:16px 24px;border-top:1px solid #1e293b">
                    <button id="ai-gen-cancel" style="padding:10px 20px;background:#1e293b;border:1px solid #334155;border-radius:8px;color:#94a3b8;font-size:14px;cursor:pointer">Abbrechen</button>
                    <button id="ai-gen-submit" style="padding:10px 24px;background:linear-gradient(135deg,#667eea,#764ba2);border:none;border-radius:8px;color:#fff;font-size:14px;font-weight:600;cursor:pointer;display:flex;align-items:center;gap:8px">
                        <span>&#9889;</span> Generieren
                    </button>
                </div>
            </div>`;
        document.body.appendChild(overlay);
        const close = () => overlay.remove();
        overlay.querySelector('#ai-gen-close').onclick = close;
        overlay.querySelector('#ai-gen-cancel').onclick = close;
        overlay.addEventListener('click', e => { if (e.target === overlay) close(); });
        if (!document.getElementById('ai-spinner-css')) {
            const css = document.createElement('style'); css.id = 'ai-spinner-css';
            css.textContent = `@keyframes ai-spin{to{transform:rotate(360deg)}}.ai-spinner{display:inline-block;width:16px;height:16px;border:2px solid rgba(255,255,255,.3);border-top-color:#fff;border-radius:50%;animation:ai-spin .6s linear infinite}`;
            document.head.appendChild(css);
        }
        const submitBtn = overlay.querySelector('#ai-gen-submit');
        submitBtn.onclick = async () => {
            submitBtn.disabled = true; submitBtn.innerHTML = '<span class="ai-spinner"></span> Generiere...'; submitBtn.style.opacity = '0.7';
            try {
                const ok = await onGenerate();
                if (ok) { this._toast('Inhalt generiert!', 'success'); close(); }
                else { submitBtn.disabled = false; submitBtn.innerHTML = '<span>&#9889;</span> Nochmal'; submitBtn.style.opacity = '1'; }
            } catch (err) {
                this._toast('Fehler: ' + err.message, 'error');
                submitBtn.disabled = false; submitBtn.innerHTML = '<span>&#9889;</span> Nochmal'; submitBtn.style.opacity = '1';
            }
        };
        setTimeout(() => { const inp = overlay.querySelector('#ai-topic'); if (inp) inp.focus(); }, 100);
    },

    async _callAPI(endpoint, body) {
        const token = localStorage.getItem('gl_token');
        try {
            const resp = await fetch(endpoint, { method: 'POST', headers: { 'Content-Type': 'application/json', 'Authorization': 'Bearer ' + token }, body: JSON.stringify(body) });
            const json = await resp.json();
            if (!resp.ok || !json.success) { this._toast(json.message || json.error || 'Fehlgeschlagen', 'error'); return null; }
            return json.data;
        } catch (err) { this._toast('Netzwerkfehler: ' + err.message, 'error'); return null; }
    },

    _toast(msg, type = 'info') {
        const colors = { success: '#10b981', error: '#ef4444', info: '#3b82f6' };
        const t = document.createElement('div');
        t.style.cssText = `position:fixed;top:20px;right:20px;padding:14px 20px;background:${colors[type]};color:#fff;border-radius:10px;font-size:14px;font-weight:500;z-index:10002;box-shadow:0 4px 12px rgba(0,0,0,.3);max-width:400px`;
        t.textContent = msg; document.body.appendChild(t);
        setTimeout(() => { t.style.opacity = '0'; t.style.transition = 'opacity .3s'; setTimeout(() => t.remove(), 300); }, 4000);
    },

    _editorCallback: null,
    _triggerGenerate(type) {
        const cb = this._editorCallback;
        switch (type) { case 'webinar': this.generateWebinar(cb); break; case 'course': this.generateCourse(cb); break; case 'vsl': this.generateVsl(cb); break; case 'landing': this.generateLanding(cb); break; }
    }
};
