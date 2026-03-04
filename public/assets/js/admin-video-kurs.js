/**
 * glulando.de — Admin Video-Kurs-Generator v1.0
 * Erweitert den KI-Kurs-Generator um:
 * - TTS-Provider-Auswahl (ElevenLabs / OpenAI / Google)
 * - Credit-Vorschau
 * - Echtzeit-Fortschrittsanzeige
 * - Automatischer Kurs-Erstellung im Hintergrund
 */

window.AdminVideoKurs = {

    /** Kompletten Videokurs generieren — ersetzt AdminAI.generateCourse */
    async generate(onResult) {
        // 1) TTS-Provider laden
        const token = localStorage.getItem('gl_token');
        let providers = [];
        try {
            const r = await fetch('/api/v1/admin/generate/tts-providers', {
                headers: { 'Authorization': 'Bearer ' + token }
            });
            const j = await r.json();
            providers = j.data?.providers || [];
        } catch(e) { /* fallback */ }

        if (!providers.length) {
            this._toast('Kein TTS-Provider konfiguriert. Bitte API-Key unter Einstellungen eintragen.', 'error');
            return;
        }

        // 2) Dialog bauen
        const providerHtml = providers.map((p, i) => `
            <label style="display:flex;align-items:center;gap:12px;padding:12px 16px;background:${i===0?'rgba(59,130,246,.15)':'var(--bg-input)'};border:1px solid ${i===0?'var(--primary)':'var(--border)'};border-radius:10px;cursor:pointer;transition:all .2s" data-provider="${p.key}">
                <input type="radio" name="voice_provider" value="${p.key}" ${i===0?'checked':''} style="accent-color:var(--primary)">
                <span style="font-size:20px">${p.icon}</span>
                <div style="flex:1">
                    <div style="font-weight:600;font-size:14px;color:var(--text)">${p.label}</div>
                    <div style="font-size:12px;color:var(--text-secondary)">${p.quality} — ${p.credits_10min} Credits / 10 Min</div>
                </div>
            </label>`).join('');

        const body = `
            <div style="display:flex;flex-direction:column;gap:16px">
                <div style="background:linear-gradient(135deg,rgba(16,185,129,.1),rgba(59,130,246,.1));border-radius:12px;padding:16px;border:1px solid rgba(16,185,129,.3)">
                    <div style="font-size:14px;font-weight:600;color:var(--success)">🎬 Kompletter Videokurs mit KI</div>
                    <div style="font-size:13px;color:var(--text-secondary);margin-top:4px">KI erstellt Skripte, Voice-Over, Videos und laedt alles automatisch hoch.</div>
                </div>
                <div>
                    <label class="form-label">Kurs-Thema *</label>
                    <input id="vk-topic" type="text" class="form-input" placeholder="z.B. Instagram Marketing Masterclass">
                </div>
                <div style="display:grid;grid-template-columns:1fr 1fr;gap:12px">
                    <div>
                        <label class="form-label">Kapitel</label>
                        <select id="vk-chapters" class="form-select">
                            <option value="3">3 Kapitel</option>
                            <option value="5" selected>5 Kapitel</option>
                            <option value="7">7 Kapitel</option>
                            <option value="10">10 Kapitel</option>
                        </select>
                    </div>
                    <div>
                        <label class="form-label">Level</label>
                        <select id="vk-level" class="form-select">
                            <option value="beginner" selected>Anfaenger</option>
                            <option value="intermediate">Fortgeschritten</option>
                            <option value="advanced">Experte</option>
                        </select>
                    </div>
                </div>
                <div>
                    <label class="form-label">Zielgruppe (optional)</label>
                    <input id="vk-niche" type="text" class="form-input" placeholder="z.B. Online-Unternehmer">
                </div>
                <div>
                    <label class="form-label">Voice-Over Provider</label>
                    <div style="display:flex;flex-direction:column;gap:8px" id="vk-providers">${providerHtml}</div>
                </div>
                <div id="vk-credit-info" style="background:var(--bg-input);border-radius:8px;padding:12px 16px;font-size:13px;color:var(--text-secondary)"></div>
            </div>`;

        this._showDialog('Videokurs mit KI generieren', body, async () => {
            const topic = document.getElementById('vk-topic').value.trim();
            if (!topic) { this._toast('Bitte Thema eingeben', 'error'); return false; }

            const provider = document.querySelector('input[name="voice_provider"]:checked')?.value || 'google';
            const chapters = parseInt(document.getElementById('vk-chapters').value);

            // Pipeline starten
            const payload = {
                topic, chapters,
                level: document.getElementById('vk-level').value,
                niche: document.getElementById('vk-niche').value.trim(),
                voice_provider: provider
            };

            return await this._startPipeline(payload, onResult);
        });

        // Credit-Kalkulation updaten
        this._updateCredits(providers);
        document.getElementById('vk-chapters')?.addEventListener('change', () => this._updateCredits(providers));
        document.querySelectorAll('input[name="voice_provider"]').forEach(r => {
            r.addEventListener('change', () => {
                this._updateCredits(providers);
                // Visual highlight
                document.querySelectorAll('#vk-providers label').forEach(l => {
                    l.style.background = 'var(--bg-input)';
                    l.style.borderColor = 'var(--border)';
                });
                r.closest('label').style.background = 'rgba(59,130,246,.15)';
                r.closest('label').style.borderColor = 'var(--primary)';
            });
        });

        setTimeout(() => document.getElementById('vk-topic')?.focus(), 100);
    },

    _updateCredits(providers) {
        const chapters = parseInt(document.getElementById('vk-chapters')?.value || 5);
        const provider = document.querySelector('input[name="voice_provider"]:checked')?.value || 'google';
        const meta = providers.find(p => p.key === provider);
        const perChapter = provider === 'elevenlabs' ? 12 : provider === 'openai' ? 9 : 7;
        const total = 1 + (chapters * perChapter);
        const el = document.getElementById('vk-credit-info');
        if (el) el.innerHTML = `💎 <strong>${total} Credits</strong> fuer ${chapters} Kapitel mit ${meta?.label || provider} (${perChapter}/Kapitel) — ca. ${chapters * 8} Min Gesamtlaenge`;
    },

    async _startPipeline(payload, onResult) {
        const token = localStorage.getItem('gl_token');
        const overlay = document.getElementById('vk-gen-overlay');
        const submitBtn = overlay?.querySelector('#vk-gen-submit');
        if (submitBtn) {
            submitBtn.disabled = true;
            submitBtn.innerHTML = '<span class="ai-spinner"></span> Pipeline laeuft...';
            submitBtn.style.opacity = '0.7';
        }

        // Progress-Overlay einblenden
        const body = overlay?.querySelector('.vk-dialog-body');
        if (body) {
            body.innerHTML = `
                <div style="text-align:center;padding:20px">
                    <div style="font-size:40px;margin-bottom:16px">🎬</div>
                    <h3 style="margin-bottom:8px;color:var(--text)">Videokurs wird erstellt...</h3>
                    <p style="font-size:13px;color:var(--text-secondary);margin-bottom:20px">Dies kann einige Minuten dauern. Bitte Fenster nicht schliessen.</p>
                    <div id="vk-progress-bar" style="width:100%;background:var(--bg-input);border-radius:8px;height:24px;overflow:hidden;margin-bottom:12px">
                        <div id="vk-progress-fill" style="height:100%;background:linear-gradient(90deg,var(--primary),var(--success));border-radius:8px;width:0%;transition:width .5s ease;display:flex;align-items:center;justify-content:center;font-size:11px;color:#fff;font-weight:600"></div>
                    </div>
                    <div id="vk-progress-step" style="font-size:13px;color:var(--text-secondary)">Starte Pipeline...</div>
                </div>`;
        }

        try {
            const resp = await fetch('/api/v1/admin/generate/course-complete', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'Authorization': 'Bearer ' + token },
                body: JSON.stringify(payload)
            });
            const json = await resp.json();

            if (json.success) {
                this._toast(`Videokurs mit ${json.data.chapters_created} Kapiteln erstellt!`, 'success');
                if (onResult) onResult(json.data);
                return true;
            } else {
                this._toast(json.message || 'Fehler bei der Generierung', 'error');
                return false;
            }
        } catch(e) {
            this._toast('Netzwerkfehler: ' + e.message, 'error');
            return false;
        }
    },

    _showDialog(title, bodyHtml, onSubmit) {
        const overlay = document.createElement('div');
        overlay.id = 'vk-gen-overlay';
        overlay.className = 'modal-overlay';
        overlay.innerHTML = `
            <div class="modal" style="max-width:560px">
                <div class="modal-header">
                    <h3>🎬 ${title}</h3>
                    <button id="vk-gen-close" style="background:none;border:none;color:var(--text-secondary);font-size:20px;cursor:pointer">&times;</button>
                </div>
                <div class="modal-body vk-dialog-body">${bodyHtml}</div>
                <div class="modal-footer">
                    <button id="vk-gen-cancel" class="btn btn-secondary">Abbrechen</button>
                    <button id="vk-gen-submit" class="btn btn-primary" style="background:linear-gradient(135deg,#10b981,#3b82f6)">
                        🎬 Videokurs generieren
                    </button>
                </div>
            </div>`;
        document.body.appendChild(overlay);

        const close = () => overlay.remove();
        overlay.querySelector('#vk-gen-close').onclick = close;
        overlay.querySelector('#vk-gen-cancel').onclick = close;
        overlay.addEventListener('click', e => { if (e.target === overlay) close(); });

        overlay.querySelector('#vk-gen-submit').onclick = async () => {
            const ok = await onSubmit();
            if (ok) close();
            else {
                const btn = overlay.querySelector('#vk-gen-submit');
                if (btn) { btn.disabled = false; btn.innerHTML = '🎬 Nochmal versuchen'; btn.style.opacity = '1'; }
            }
        };
    },

    _toast(msg, type = 'info') {
        const colors = { success: 'var(--success)', error: 'var(--danger)', info: 'var(--primary)' };
        const t = document.createElement('div');
        t.className = 'toast toast-' + type;
        t.textContent = msg;
        let c = document.querySelector('.toast-container');
        if (!c) { c = document.createElement('div'); c.className = 'toast-container'; document.body.appendChild(c); }
        c.appendChild(t);
        setTimeout(() => { t.style.opacity = '0'; t.style.transition = 'opacity .3s'; setTimeout(() => t.remove(), 300); }, 5000);
    }
};
