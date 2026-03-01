/**
 * glulando.de — Admin AI Generator v1
 * KI-Content-Generator UI: Generierungs-Dialoge fuer Webinare, Kurse, VSLs, Landing Pages
 * 
 * Wird aus admin-editors.js aufgerufen via:
 *   AdminAI.generateWebinar(callback)
 *   AdminAI.generateCourse(callback)
 *   AdminAI.generateVsl(callback)
 *   AdminAI.generateLanding(callback)
 */

window.AdminAI = {

    // ═══════════════════════════════════════════════════════════
    // WEBINAR GENERATOR
    // ═══════════════════════════════════════════════════════════
    generateWebinar(onResult) {
        const body = `
            <div style="display:flex;flex-direction:column;gap:16px">
                <div style="background:linear-gradient(135deg,#667eea22,#764ba222);border-radius:12px;padding:16px;border:1px solid #667eea44">
                    <div style="font-size:14px;font-weight:600;color:#667eea;margin-bottom:4px">KI-Webinar-Generator</div>
                    <div style="font-size:13px;color:#94a3b8">Beschreibe dein Webinar-Thema und die KI erstellt Titel, Struktur, Chat-Nachrichten, CTA und mehr.</div>
                </div>
                <div>
                    <label style="display:block;font-size:13px;font-weight:500;margin-bottom:4px;color:#e2e8f0">Thema / Titel *</label>
                    <input id="ai-topic" type="text" placeholder="z.B. 5 Schritte zu mehr Kunden mit Social Media" style="width:100%;padding:10px 12px;background:#1e293b;border:1px solid #334155;border-radius:8px;color:#f1f5f9;font-size:14px">
                </div>
                <div style="display:grid;grid-template-columns:1fr 1fr;gap:12px">
                    <div>
                        <label style="display:block;font-size:13px;font-weight:500;margin-bottom:4px;color:#e2e8f0">Dauer (Min.)</label>
                        <select id="ai-duration" style="width:100%;padding:10px 12px;background:#1e293b;border:1px solid #334155;border-radius:8px;color:#f1f5f9;font-size:14px">
                            <option value="30">30 Minuten</option>
                            <option value="45">45 Minuten</option>
                            <option value="60" selected>60 Minuten</option>
                            <option value="90">90 Minuten</option>
                        </select>
                    </div>
                    <div>
                        <label style="display:block;font-size:13px;font-weight:500;margin-bottom:4px;color:#e2e8f0">Stil</label>
                        <select id="ai-style" style="width:100%;padding:10px 12px;background:#1e293b;border:1px solid #334155;border-radius:8px;color:#f1f5f9;font-size:14px">
                            <option value="educational">Lehrreich</option>
                            <option value="sales">Verkauf</option>
                            <option value="hybrid" selected>Hybrid (Lehre + Verkauf)</option>
                        </select>
                    </div>
                </div>
                <div>
                    <label style="display:block;font-size:13px;font-weight:500;margin-bottom:4px;color:#e2e8f0">Zielgruppe / Nische (optional)</label>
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

    // ═══════════════════════════════════════════════════════════
    // KURS GENERATOR
    // ═══════════════════════════════════════════════════════════
    generateCourse(onResult) {
        const body = `
            <div style="display:flex;flex-direction:column;gap:16px">
                <div style="background:linear-gradient(135deg,#10b98122,#059e6922);border-radius:12px;padding:16px;border:1px solid #10b98144">
                    <div style="font-size:14px;font-weight:600;color:#10b981;margin-bottom:4px">KI-Kurs-Generator</div>
                    <div style="font-size:13px;color:#94a3b8">Beschreibe dein Kurs-Thema und die KI erstellt Struktur, Kapitel-Outlines und Lernziele.</div>
                </div>
                <div>
                    <label style="display:block;font-size:13px;font-weight:500;margin-bottom:4px;color:#e2e8f0">Kurs-Thema *</label>
                    <input id="ai-topic" type="text" placeholder="z.B. Instagram Marketing Masterclass" style="width:100%;padding:10px 12px;background:#1e293b;border:1px solid #334155;border-radius:8px;color:#f1f5f9;font-size:14px">
                </div>
                <div style="display:grid;grid-template-columns:1fr 1fr;gap:12px">
                    <div>
                        <label style="display:block;font-size:13px;font-weight:500;margin-bottom:4px;color:#e2e8f0">Kapitel</label>
                        <select id="ai-chapters" style="width:100%;padding:10px 12px;background:#1e293b;border:1px solid #334155;border-radius:8px;color:#f1f5f9;font-size:14px">
                            <option value="3">3 Kapitel</option>
                            <option value="5" selected>5 Kapitel</option>
                            <option value="7">7 Kapitel</option>
                            <option value="10">10 Kapitel</option>
                        </select>
                    </div>
                    <div>
                        <label style="display:block;font-size:13px;font-weight:500;margin-bottom:4px;color:#e2e8f0">Level</label>
                        <select id="ai-level" style="width:100%;padding:10px 12px;background:#1e293b;border:1px solid #334155;border-radius:8px;color:#f1f5f9;font-size:14px">
                            <option value="beginner" selected>Anfaenger</option>
                            <option value="intermediate">Fortgeschritten</option>
                            <option value="advanced">Experte</option>
                        </select>
                    </div>
                </div>
                <div>
                    <label style="display:block;font-size:13px;font-weight:500;margin-bottom:4px;color:#e2e8f0">Zielgruppe (optional)</label>
                    <input id="ai-niche" type="text" placeholder="z.B. Online-Unternehmer" style="width:100%;padding:10px 12px;background:#1e293b;border:1px solid #334155;border-radius:8px;color:#f1f5f9;font-size:14px">
                </div>
            </div>`;

        this._showGenerateDialog('Kurs mit KI generieren', body, async () => {
            const topic = document.getElementById('ai-topic').value.trim();
            if (!topic) { this._toast('Bitte Thema eingeben', 'error'); return false; }
            const data = await this._callAPI('/api/v1/admin/generate/course', {
                topic, chapters: parseInt(document.getElementById('ai-chapters').value),
                level: document.getElementById('ai-level').value,
                niche: document.getElementById('ai-niche').value.trim()
            });
            if (data && onResult) onResult(data.content);
            return !!data;
        });
    },

    // ═══════════════════════════════════════════════════════════
    // VSL GENERATOR
    // ═══════════════════════════════════════════════════════════
    generateVsl(onResult) {
        const body = `
            <div style="display:flex;flex-direction:column;gap:16px">
                <div style="background:linear-gradient(135deg,#f59e0b22,#ef444422);border-radius:12px;padding:16px;border:1px solid #f59e0b44">
                    <div style="font-size:14px;font-weight:600;color:#f59e0b;margin-bottom:4px">KI-VSL-Generator</div>
                    <div style="font-size:13px;color:#94a3b8">Beschreibe dein Produkt und die KI erstellt Headline, Skript (AIDA), CTA und Design.</div>
                </div>
                <div>
                    <label style="display:block;font-size:13px;font-weight:500;margin-bottom:4px;color:#e2e8f0">Produkt / Thema *</label>
                    <input id="ai-topic" type="text" placeholder="z.B. Online-Coaching Programm 'Scale to 10K'" style="width:100%;padding:10px 12px;background:#1e293b;border:1px solid #334155;border-radius:8px;color:#f1f5f9;font-size:14px">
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
            if (!topic) { this._toast('Bitte Produkt/Thema eingeben', 'error'); return false; }
            const data = await this._callAPI('/api/v1/admin/generate/vsl', {
                topic, price: document.getElementById('ai-price').value.trim(),
                niche: document.getElementById('ai-niche').value.trim()
            });
            if (data && onResult) onResult(data.content);
            return !!data;
        });
    },

    // ═══════════════════════════════════════════════════════════
    // LANDING PAGE GENERATOR
    // ═══════════════════════════════════════════════════════════
    generateLanding(onResult) {
        const body = `
            <div style="display:flex;flex-direction:column;gap:16px">
                <div style="background:linear-gradient(135deg,#8b5cf622,#6366f122);border-radius:12px;padding:16px;border:1px solid #8b5cf644">
                    <div style="font-size:14px;font-weight:600;color:#8b5cf6;margin-bottom:4px">KI-Landing-Page-Generator</div>
                    <div style="font-size:13px;color:#94a3b8">Beschreibe dein Angebot und die KI erstellt Headline, Texte, CTA, SEO und Design.</div>
                </div>
                <div>
                    <label style="display:block;font-size:13px;font-weight:500;margin-bottom:4px;color:#e2e8f0">Angebot / Thema *</label>
                    <input id="ai-topic" type="text" placeholder="z.B. Gratis E-Book: 7 Schritte zur finanziellen Freiheit" style="width:100%;padding:10px 12px;background:#1e293b;border:1px solid #334155;border-radius:8px;color:#f1f5f9;font-size:14px">
                </div>
                <div style="display:grid;grid-template-columns:1fr 1fr;gap:12px">
                    <div>
                        <label style="display:block;font-size:13px;font-weight:500;margin-bottom:4px;color:#e2e8f0">Seitentyp</label>
                        <select id="ai-pagetype" style="width:100%;padding:10px 12px;background:#1e293b;border:1px solid #334155;border-radius:8px;color:#f1f5f9;font-size:14px">
                            <option value="salespage">Salespage</option>
                            <option value="optin" selected>Opt-in Seite</option>
                            <option value="thankyou">Danke-Seite</option>
                            <option value="vsl_page">VSL-Seite</option>
                            <option value="funnel">Funnel-Seite</option>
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

    // ═══════════════════════════════════════════════════════════
    // SHARED: Dialog + API Call + Toast
    // ═══════════════════════════════════════════════════════════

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
                    <button id="ai-gen-close" style="background:none;border:none;color:#64748b;font-size:20px;cursor:pointer;padding:4px">&times;</button>
                </div>
                <div style="padding:24px" id="ai-gen-body">${bodyHtml}</div>
                <div style="display:flex;justify-content:flex-end;gap:12px;padding:16px 24px;border-top:1px solid #1e293b">
                    <button id="ai-gen-cancel" style="padding:10px 20px;background:#1e293b;border:1px solid #334155;border-radius:8px;color:#94a3b8;font-size:14px;cursor:pointer">Abbrechen</button>
                    <button id="ai-gen-submit" style="padding:10px 24px;background:linear-gradient(135deg,#667eea,#764ba2);border:none;border-radius:8px;color:#fff;font-size:14px;font-weight:600;cursor:pointer;display:flex;align-items:center;gap:8px">
                        <span>&#9889;</span> Generieren
                    </button>
                </div>
            </div>`;

        document.body.appendChild(overlay);

        const close = () => { overlay.remove(); };
        overlay.querySelector('#ai-gen-close').onclick = close;
        overlay.querySelector('#ai-gen-cancel').onclick = close;
        overlay.addEventListener('click', e => { if (e.target === overlay) close(); });

        const submitBtn = overlay.querySelector('#ai-gen-submit');
        submitBtn.onclick = async () => {
            submitBtn.disabled = true;
            submitBtn.innerHTML = '<span class="ai-spinner"></span> Generiere...';
            submitBtn.style.opacity = '0.7';

            // Spinner CSS
            if (!document.getElementById('ai-spinner-css')) {
                const css = document.createElement('style');
                css.id = 'ai-spinner-css';
                css.textContent = `@keyframes ai-spin{to{transform:rotate(360deg)}}.ai-spinner{display:inline-block;width:16px;height:16px;border:2px solid rgba(255,255,255,.3);border-top-color:#fff;border-radius:50%;animation:ai-spin .6s linear infinite}`;
                document.head.appendChild(css);
            }

            try {
                const success = await onGenerate();
                if (success) {
                    this._toast('Inhalt erfolgreich generiert!', 'success');
                    close();
                } else {
                    submitBtn.disabled = false;
                    submitBtn.innerHTML = '<span>&#9889;</span> Nochmal versuchen';
                    submitBtn.style.opacity = '1';
                }
            } catch (err) {
                this._toast('Fehler: ' + err.message, 'error');
                submitBtn.disabled = false;
                submitBtn.innerHTML = '<span>&#9889;</span> Nochmal versuchen';
                submitBtn.style.opacity = '1';
            }
        };

        // Auto-focus
        setTimeout(() => { const inp = overlay.querySelector('#ai-topic'); if (inp) inp.focus(); }, 100);
    },

    async _callAPI(endpoint, body) {
        const token = localStorage.getItem('auth_token');
        try {
            const resp = await fetch(endpoint, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'Authorization': 'Bearer ' + token },
                body: JSON.stringify(body)
            });
            const json = await resp.json();
            if (!resp.ok || !json.success) {
                this._toast(json.message || json.error || 'Generierung fehlgeschlagen', 'error');
                return null;
            }
            return json.data;
        } catch (err) {
            this._toast('Netzwerkfehler: ' + err.message, 'error');
            return null;
        }
    },

    _toast(msg, type = 'info') {
        const colors = { success: '#10b981', error: '#ef4444', info: '#3b82f6' };
        const t = document.createElement('div');
        t.style.cssText = `position:fixed;top:20px;right:20px;padding:14px 20px;background:${colors[type]||colors.info};color:#fff;border-radius:10px;font-size:14px;font-weight:500;z-index:10002;box-shadow:0 4px 12px rgba(0,0,0,.3);max-width:400px;animation:fadeIn .3s`;
        t.textContent = msg;
        document.body.appendChild(t);
        setTimeout(() => { t.style.opacity = '0'; t.style.transition = 'opacity .3s'; setTimeout(() => t.remove(), 300); }, 4000);
    },

    // ═══════════════════════════════════════════════════════════
    // HELPER: "KI generieren" Button fuer Editoren
    // ═══════════════════════════════════════════════════════════

    createGenerateButton(type, label) {
        label = label || 'Mit KI generieren';
        return `<button type="button" onclick="AdminAI._triggerGenerate('${type}')" style="padding:8px 16px;background:linear-gradient(135deg,#667eea,#764ba2);border:none;border-radius:8px;color:#fff;font-size:13px;font-weight:600;cursor:pointer;display:inline-flex;align-items:center;gap:6px;transition:transform .15s,box-shadow .15s" onmouseover="this.style.transform='translateY(-1px)';this.style.boxShadow='0 4px 12px rgba(102,126,234,.4)'" onmouseout="this.style.transform='';this.style.boxShadow=''"><span style="font-size:15px">&#9889;</span> ${label}</button>`;
    },

    _triggerGenerate(type) {
        // Wird vom Editor aufgerufen — dispatcht an die richtige Generator-Funktion
        // Der Editor registriert vorher seinen Callback via AdminAI._editorCallback
        const cb = this._editorCallback || null;
        switch (type) {
            case 'webinar': this.generateWebinar(cb); break;
            case 'course': this.generateCourse(cb); break;
            case 'vsl': this.generateVsl(cb); break;
            case 'landing': this.generateLanding(cb); break;
        }
    },

    // Editor setzt seinen Callback so:
    // AdminAI._editorCallback = (content) => { fillFormFields(content); };
    _editorCallback: null
};
