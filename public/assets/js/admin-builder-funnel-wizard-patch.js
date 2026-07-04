/**
 * glulando — Builder Funnel-Wizard Patch v1.2 (04.07.2026)
 *
 * Ersetzt den "＋ Neue Seite"-Flow auf /admin/builder durch einen
 * 2-Schritt-Wizard: 1) Funnel-Typ waehlen (Lead/Sales/VSL/Webinar/
 * Einzelseite/Screenshot/Leer)  2) Angebot beschreiben -> KI generiert
 * kompletten Funnel (POST /admin/builder/ai/generate-funnel) oder
 * Einzelseite (POST /admin/builder/ai/generate).
 * v1.2: FIX "wird nicht generiert" — bei Fehler wurde still auf
 *       "Erneut versuchen" zurueckgesetzt, die echte Backend-Meldung
 *       (z.B. "Kein eigener KI-Key", "KI-Antwort ungueltig", Timeout)
 *       war weg. Jetzt: Fehlerhinweis bleibt sichtbar im Sheet stehen.
 *       API.post gibt bei jedem Fehler null zurueck (+ eigener Toast) —
 *       darauf reagieren wir jetzt gezielt statt mit throw 0.
 * v1.1: 📷 Screenshot-Typ integriert (generate-from-image).
 * Additiv — admin-builder-pages.js bleibt unveraendert. Mobil-first.
 */

(function () {
    const TYPES = [
        { k: 'lead',    i: '🧲', l: 'Lead-Funnel',    d: 'E-Mails sammeln · Opt-in → Danke' },
        { k: 'sales',   i: '💰', l: 'Sales-Funnel',   d: 'Produkt verkaufen · Verkaufsseite → Danke' },
        { k: 'vsl',     i: '🎬', l: 'VSL-Funnel',     d: 'Video-Verkaufsseite · VSL → Danke' },
        { k: 'webinar', i: '📅', l: 'Webinar-Funnel', d: 'Anmeldungen · Anmeldung → Danke' },
        { k: 'single',  i: '📄', l: 'Einzelseite',    d: 'Eine Landingpage per KI' },
        { k: 'shot',    i: '📷', l: 'Screenshot',     d: 'Seite von Screenshot 1:1 nachbauen' },
        { k: 'blank',   i: '⬜', l: 'Leer starten',   d: 'Ohne KI, Blöcke selbst bauen' },
    ];
    const STEPS = ['🧠 Analysiere dein Angebot…', '✍️ Schreibe Conversion-Texte…', '🎨 Baue deine Seiten…', '🔗 Verknüpfe die Funnel-Schritte…'];

    setInterval(() => {
        if (!location.pathname.startsWith('/admin/builder')
            || location.pathname.startsWith('/admin/builder-editor')) return;

        const hook = (btn) => {
            if (!btn || btn.dataset.fwHooked) return;
            btn.dataset.fwHooked = '1';
            btn.onclick = openWizard;
        };
        hook(document.getElementById('bld-add'));
        hook(document.getElementById('bld-add-empty'));

        // Untertitel aktualisieren ("bald per KI" -> jetzt live)
        const sub = document.querySelector('.gl-bld-list h1.page-title + p');
        if (sub && sub.textContent.includes('bald')) {
            sub.textContent = 'Komplette Funnels & Landingpages — von der KI gebaut';
        }
    }, 500);

    function openWizard() {
        const m = document.createElement('div');
        m.style.cssText = 'position:fixed;inset:0;background:rgba(0,0,0,.5);z-index:9999;display:flex;align-items:flex-end;justify-content:center;';
        m.innerHTML = '<div id="fw-sheet" style="background:var(--bg);border-radius:16px 16px 0 0;max-width:560px;width:100%;max-height:88vh;overflow-y:auto;padding:20px 20px 28px"></div>';
        document.body.appendChild(m);
        m.onclick = e => { if (e.target === m) m.remove(); };
        const s = m.querySelector('#fw-sheet');
        stepType(s, m);
    }

    // ---------- Schritt 1: Typ waehlen ----------
    function stepType(s, m) {
        s.innerHTML = `
            <h3 style="margin:0 0 4px">✨ Was möchtest du erstellen?</h3>
            <p class="text-sm text-muted" style="margin:0 0 14px">Wähle den Typ — die KI baut alle Seiten fertig verknüpft.</p>
            <div style="display:grid;grid-template-columns:1fr 1fr;gap:10px">
            ${TYPES.map(t => `
                <button class="fw-type" data-k="${t.k}" style="border:1px solid var(--border,#e2e8f0);background:var(--bg);border-radius:14px;padding:14px 10px;text-align:center;cursor:pointer">
                    <div style="font-size:28px;margin-bottom:6px">${t.i}</div>
                    <div style="font-weight:700;font-size:14px">${t.l}</div>
                    <div class="text-xs text-muted" style="margin-top:3px;line-height:1.35">${t.d}</div>
                </button>`).join('')}
            </div>`;
        s.querySelectorAll('.fw-type').forEach(b => b.onclick = () => {
            const k = b.dataset.k;
            if (k === 'blank') return createBlank(m);
            if (k === 'shot') return stepShot(s, m);
            stepPrompt(s, m, TYPES.find(t => t.k === k));
        });
    }

    // ---------- Schritt 2: Beschreibung ----------
    function stepPrompt(s, m, type) {
        const isFunnel = type.k !== 'single';
        s.innerHTML = `
            <button id="fw-back" style="background:none;border:0;color:var(--text-muted,#64748b);padding:0 0 8px;cursor:pointer">← Typ ändern</button>
            <h3 style="margin:0 0 4px">${type.i} ${type.l}</h3>
            <p class="text-sm text-muted" style="margin:0 0 12px">Beschreibe dein Angebot: Was, für wen, Preis, Kauf-/Video-Link falls vorhanden.</p>
            <textarea class="form-textarea" id="fw-prompt" rows="4" maxlength="2000"
                placeholder="z.B. 5€ WordPress-Plugin 'MemberPilot' für Coaching-Anfänger. Dunkler Hintergrund. Kauf-Link: https://…"></textarea>
            <div id="fw-err" style="display:none;background:#fef2f2;border:1px solid #fecaca;color:#b91c1c;border-radius:10px;padding:10px 12px;margin-top:10px;font-size:13px;line-height:1.4"></div>
            <button class="btn btn-primary" id="fw-go" style="width:100%;margin-top:12px;padding:14px">✨ ${isFunnel ? 'Funnel' : 'Seite'} generieren</button>
            <div id="fw-progress" style="display:none;text-align:center;padding:8px 0 0">
                <div class="text-sm" id="fw-step" style="min-height:20px"></div>
                <div style="height:5px;background:var(--bg-secondary,#e2e8f0);border-radius:3px;margin-top:10px;overflow:hidden">
                    <div id="fw-bar" style="height:100%;width:5%;background:var(--primary,#10B981);border-radius:3px;transition:width .8s ease"></div>
                </div>
            </div>`;
        s.querySelector('#fw-back').onclick = () => stepType(s, m);

        const errBox = s.querySelector('#fw-err');
        const showErr = (msg) => {
            errBox.textContent = '⚠️ ' + msg;
            errBox.style.display = 'block';
        };

        s.querySelector('#fw-go').onclick = async () => {
            const prompt = s.querySelector('#fw-prompt').value.trim();
            if (!prompt) { Toast.error('Bitte Angebot beschreiben'); return; }
            errBox.style.display = 'none';
            const btn = s.querySelector('#fw-go');
            btn.disabled = true; btn.textContent = '🧠 KI arbeitet… (bis 90 Sek.)';
            const prog = s.querySelector('#fw-progress');
            prog.style.display = 'block';
            let si = 0, pct = 5;
            const tick = setInterval(() => {
                s.querySelector('#fw-step').textContent = STEPS[si % STEPS.length]; si++;
                pct = Math.min(pct + 12, 92);
                s.querySelector('#fw-bar').style.width = pct + '%';
            }, 2500);
            s.querySelector('#fw-step').textContent = STEPS[0];

            const resetBtn = (label) => {
                btn.disabled = false; btn.textContent = label;
                prog.style.display = 'none';
            };

            try {
                if (type.k === 'single') {
                    const gen = await API.post('/admin/builder/ai/generate', { prompt });
                    if (!gen) { resetBtn('✨ Erneut versuchen'); showErr('Die KI-Generierung ist fehlgeschlagen. Prüfe deinen KI-Schlüssel unter Integrationen und versuche es erneut.'); return; }
                    if (!gen.blocks) { resetBtn('✨ Erneut versuchen'); showErr('Die KI hat keine gültige Seite geliefert. Formuliere dein Angebot etwas ausführlicher und versuche es erneut.'); return; }
                    const res = await API.post('/admin/builder/pages', { title: gen.title || 'Neue Seite', blocks: gen.blocks });
                    if (!res?.id) { resetBtn('✨ Erneut versuchen'); showErr('Die Seite konnte nicht gespeichert werden. Bitte erneut versuchen.'); return; }
                    Toast.success('Seite von KI erstellt ✨');
                    location.href = '/admin/builder-editor?id=' + res.id;
                } else {
                    const res = await API.post('/admin/builder/ai/generate-funnel', { funnel_type: type.k, prompt });
                    if (!res) { resetBtn('✨ Erneut versuchen'); showErr('Die Funnel-Generierung ist fehlgeschlagen. Häufigste Ursache: kein eigener KI-Schlüssel hinterlegt (Integrationen) oder die KI hat zu lange gebraucht. Bitte erneut versuchen.'); return; }
                    if (!res.first_page_id) { resetBtn('✨ Erneut versuchen'); showErr('Die KI-Antwort war unvollständig. Beschreibe dein Angebot etwas kürzer/klarer und versuche es erneut.'); return; }
                    clearInterval(tick);
                    s.querySelector('#fw-bar').style.width = '100%';
                    showSuccess(s, m, res);
                }
            } catch (e) {
                resetBtn('✨ Erneut versuchen');
                showErr('Unerwarteter Fehler: ' + (e?.message || 'Bitte erneut versuchen.'));
            } finally {
                clearInterval(tick);
            }
        };
    }

    // ---------- Schritt 2b: Screenshot nachbauen (v1.1) ----------
    function stepShot(s, m) {
        s.innerHTML = `
            <button id="fw-back" style="background:none;border:0;color:var(--text-muted,#64748b);padding:0 0 8px;cursor:pointer">← Typ ändern</button>
            <h3 style="margin:0 0 4px">📷 Screenshot nachbauen</h3>
            <p class="text-sm text-muted" style="margin:0 0 12px">Lade einen Screenshot hoch — die KI baut die Seite 1:1 nach. Optional: Hinweis (z.B. Kauf-Link, Textänderungen).</p>
            <textarea class="form-textarea" id="fw-hint" rows="2" maxlength="1000" placeholder="Optionaler Hinweis, z.B. Kauf-Link: https://…"></textarea>
            <div id="fw-shot-err" style="display:none;background:#fef2f2;border:1px solid #fecaca;color:#b91c1c;border-radius:10px;padding:10px 12px;margin-top:10px;font-size:13px;line-height:1.4"></div>
            <button class="btn btn-primary" id="fw-shot" style="width:100%;margin-top:12px;padding:14px;border:2px dashed transparent">📷 Screenshot auswählen & nachbauen</button>
            <input type="file" id="fw-file" accept="image/png,image/jpeg,image/webp" style="display:none">`;
        s.querySelector('#fw-back').onclick = () => stepType(s, m);

        const btn = s.querySelector('#fw-shot');
        const inp = s.querySelector('#fw-file');
        const errBox = s.querySelector('#fw-shot-err');
        const showErr = (msg) => { errBox.textContent = '⚠️ ' + msg; errBox.style.display = 'block'; };
        btn.onclick = () => inp.click();
        inp.onchange = async () => {
            const file = inp.files && inp.files[0];
            if (!file) return;
            errBox.style.display = 'none';
            btn.disabled = true;
            btn.textContent = '🧠 KI analysiert Screenshot… (bis 90 Sek.)';
            try {
                const dataUrl = await fileToDataUrl(file);
                const hint = s.querySelector('#fw-hint').value.trim();
                const gen = await API.post('/admin/builder/ai/generate-from-image', { image: dataUrl, hint });
                if (!gen?.blocks) { showErr('Der Screenshot konnte nicht verarbeitet werden. Prüfe deinen KI-Schlüssel (Integrationen) und versuche es erneut.'); }
                else {
                    const res = await API.post('/admin/builder/pages', { title: gen.title || 'Neue Seite', blocks: gen.blocks });
                    if (!res?.id) { showErr('Die Seite konnte nicht gespeichert werden. Bitte erneut versuchen.'); }
                    else {
                        Toast.success('Seite von KI erstellt ✨');
                        location.href = '/admin/builder-editor?id=' + res.id;
                        return;
                    }
                }
            } catch (e) {
                showErr('Bild konnte nicht gelesen werden: ' + (e?.message || 'Bitte erneut versuchen.'));
            }
            btn.disabled = false;
            btn.textContent = '📷 Screenshot auswählen & nachbauen';
            inp.value = '';
        };
    }

    // Datei -> herunterskalierte JPEG-DataURL (max 1400px, spart Upload + KI-Kosten)
    function fileToDataUrl(file) {
        return new Promise((resolve, reject) => {
            const img = new Image();
            const url = URL.createObjectURL(file);
            img.onload = () => {
                URL.revokeObjectURL(url);
                const MAX = 1400;
                let { width: w, height: h } = img;
                if (w > MAX || h > MAX) {
                    const f = MAX / Math.max(w, h);
                    w = Math.round(w * f); h = Math.round(h * f);
                }
                const c = document.createElement('canvas');
                c.width = w; c.height = h;
                c.getContext('2d').drawImage(img, 0, 0, w, h);
                resolve(c.toDataURL('image/jpeg', 0.85));
            };
            img.onerror = () => { URL.revokeObjectURL(url); reject(new Error('Bild konnte nicht gelesen werden')); };
            img.src = url;
        });
    }

    // ---------- Erfolg: Funnel-Uebersicht ----------
    function showSuccess(s, m, res) {
        s.innerHTML = `
            <div style="text-align:center;padding:8px 0 4px;font-size:42px">🎉</div>
            <h3 style="margin:0 0 4px;text-align:center">${H.esc(res.funnel_name || 'Dein Funnel')} ist fertig!</h3>
            <p class="text-sm text-muted" style="margin:0 0 14px;text-align:center">${(res.pages || []).length} Seiten erstellt und verknüpft — noch als Entwurf.</p>
            ${(res.pages || []).map((p, i) => `
                <div class="card mb-2"><div class="card-body" style="padding:12px 14px;display:flex;align-items:center;gap:10px">
                    <div style="width:26px;height:26px;border-radius:50%;background:var(--primary,#10B981);color:#fff;display:flex;align-items:center;justify-content:center;font-size:13px;font-weight:700;flex-shrink:0">${i + 1}</div>
                    <div style="flex:1;min-width:0">
                        <div style="font-weight:700;font-size:14px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap">${H.esc(p.title)}</div>
                        <div class="text-xs text-muted" style="word-break:break-all">${H.esc(p.url)}</div>
                    </div>
                    <button class="btn btn-ghost fw-edit" data-id="${p.id}" style="padding:8px 10px;flex-shrink:0">✏️</button>
                </div></div>`).join('')}
            <button class="btn btn-primary" id="fw-open-first" style="width:100%;margin-top:8px;padding:14px">✏️ Seite 1 bearbeiten & Vorschau</button>
            <button class="btn btn-ghost" id="fw-close" style="width:100%;margin-top:8px">Zur Übersicht</button>`;
        s.querySelectorAll('.fw-edit').forEach(b => b.onclick = () => {
            location.href = '/admin/builder-editor?id=' + b.dataset.id;
        });
        s.querySelector('#fw-open-first').onclick = () => {
            location.href = '/admin/builder-editor?id=' + res.first_page_id;
        };
        s.querySelector('#fw-close').onclick = () => { m.remove(); location.href = '/admin/builder'; };
    }

    // ---------- Leer starten ----------
    async function createBlank(m) {
        const title = prompt('Wie soll die Seite heißen?');
        if (!title || !title.trim()) return;
        const res = await API.post('/admin/builder/pages', {
            title: title.trim(),
            blocks: [{ type: 'hero', props: { headline: title.trim(), cta_text: 'Jetzt starten', cta_url: '#' } }],
        });
        if (res?.id) { m.remove(); location.href = '/admin/builder-editor?id=' + res.id; }
    }
})();
