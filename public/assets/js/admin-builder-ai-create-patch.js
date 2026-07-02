/**
 * glulando — Builder KI-Create Patch v1.0 (02.07.2026)
 *
 * Ersetzt den "＋ Neue Seite"-Flow auf /admin/builder durch ein
 * Bottom-Sheet: Beschreibung eingeben -> KI generiert komplette Seite
 * (POST /admin/builder/ai/generate) -> Seite angelegt -> Editor.
 * Fallback "Leer starten" bleibt erhalten. Additiver Patch,
 * admin-builder-pages.js bleibt unveraendert.
 */

const _bldAiCreateInterval = setInterval(() => {
    if (!location.pathname.startsWith('/admin/builder')
        || location.pathname.startsWith('/admin/builder-editor')) return;

    const hook = (btn) => {
        if (!btn || btn.dataset.aiHooked) return;
        btn.dataset.aiHooked = '1';
        btn.onclick = openAiSheet;
    };
    hook(document.getElementById('bld-add'));
    hook(document.getElementById('bld-add-empty'));

    function openAiSheet() {
        const m = document.createElement('div');
        m.style.cssText = 'position:fixed;inset:0;background:rgba(0,0,0,.5);z-index:9999;display:flex;align-items:flex-end;justify-content:center;';
        m.innerHTML = `
        <div style="background:var(--bg);border-radius:16px 16px 0 0;max-width:560px;width:100%;max-height:85vh;overflow-y:auto;padding:20px 20px 28px">
            <h3 style="margin:0 0 6px">✨ Seite mit KI erstellen</h3>
            <p class="text-sm text-muted" style="margin:0 0 12px">Beschreibe dein Angebot — die KI baut die komplette Landingpage.</p>
            <textarea class="form-textarea" id="bldai-prompt" rows="4" maxlength="2000"
                placeholder="z.B. Landingpage für mein 5€ WordPress-Plugin 'MemberPilot'. Zielgruppe: Anfänger. Kauf-Link: https://..."></textarea>
            <button class="btn btn-primary" id="bldai-go" style="width:100%;margin-top:12px;padding:14px">✨ Seite generieren</button>
            <button class="btn btn-ghost" id="bldai-blank" style="width:100%;margin-top:8px">Leer starten</button>
        </div>`;
        document.body.appendChild(m);
        m.onclick = e => { if (e.target === m) m.remove(); };

        m.querySelector('#bldai-blank').onclick = async () => {
            const title = prompt('Wie soll die Seite heißen?');
            if (!title || !title.trim()) return;
            const res = await API.post('/admin/builder/pages', {
                title: title.trim(),
                blocks: [{ type: 'hero', props: { headline: title.trim(), cta_text: 'Jetzt starten', cta_url: '#' } }],
            });
            if (res?.id) location.href = '/admin/builder-editor?id=' + res.id;
        };

        m.querySelector('#bldai-go').onclick = async () => {
            const p = m.querySelector('#bldai-prompt').value.trim();
            if (!p) { Toast.error('Bitte Angebot beschreiben'); return; }
            const btn = m.querySelector('#bldai-go');
            btn.disabled = true;
            btn.textContent = '🧠 KI erstellt deine Seite… (bis 60 Sek.)';
            const gen = await API.post('/admin/builder/ai/generate', { prompt: p });
            if (!gen?.blocks) {
                btn.disabled = false;
                btn.textContent = '✨ Seite generieren';
                return; // API-Helper zeigt Fehler-Toast
            }
            const res = await API.post('/admin/builder/pages', {
                title: gen.title || 'Neue Seite',
                blocks: gen.blocks,
            });
            if (res?.id) {
                Toast.success('Seite von KI erstellt ✨');
                location.href = '/admin/builder-editor?id=' + res.id;
            } else {
                btn.disabled = false;
                btn.textContent = '✨ Seite generieren';
            }
        };
    }
}, 500);
