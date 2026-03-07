/**
 * glulando — Admin Tool Generator UI
 * KI-generierte HTML/CSS/JS Tools (Lead-Magnets, Rechner, Quizzes)
 */

window.AdminToolGenerator = {
    tools: [],

    renderPage() {
        const app = document.getElementById('app-content') || document.getElementById('main-content');
        if (!app) return;

        app.innerHTML = `
        <div class="tool-gen-page" style="max-width:900px;margin:0 auto;padding:1rem;">
            <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:1.5rem;flex-wrap:wrap;gap:.5rem;">
                <h2 style="margin:0;">🛠️ Tool Generator</h2>
                <button onclick="AdminToolGenerator.openCreate()" class="btn btn-primary" style="padding:.6rem 1.2rem;border-radius:8px;border:none;cursor:pointer;font-weight:600;">
                    ✨ Neues Tool erstellen
                </button>
            </div>
            <div id="tool-gen-list" style="display:grid;gap:1rem;"></div>
        </div>`;

        this.loadTools();
    },

    async loadTools() {
        try {
            const res = await fetch('/api/v1/admin/tools/generated', {
                headers: { 'Authorization': 'Bearer ' + localStorage.getItem('token') }
            });
            const json = await res.json();
            this.tools = json.data?.tools || [];
            this.renderList();
        } catch (e) {
            document.getElementById('tool-gen-list').innerHTML = '<p style="color:#ef4444;">Fehler beim Laden.</p>';
        }
    },

    renderList() {
        const container = document.getElementById('tool-gen-list');
        if (!this.tools.length) {
            container.innerHTML = `
            <div style="text-align:center;padding:3rem 1rem;background:var(--bg-card,#f9fafb);border-radius:12px;">
                <div style="font-size:3rem;margin-bottom:1rem;">🛠️</div>
                <h3 style="margin:0 0 .5rem;">Noch keine Tools erstellt</h3>
                <p style="color:#6b7280;margin:0 0 1rem;">Beschreibe ein Tool und die KI baut es für dich.</p>
                <button onclick="AdminToolGenerator.openCreate()" class="btn btn-primary" style="padding:.5rem 1rem;border-radius:8px;border:none;cursor:pointer;">
                    ✨ Erstes Tool erstellen
                </button>
            </div>`;
            return;
        }

        container.innerHTML = this.tools.map(t => `
        <div style="background:var(--bg-card,#fff);border:1px solid var(--border,#e5e7eb);border-radius:12px;padding:1rem;display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:.5rem;">
            <div style="flex:1;min-width:200px;">
                <h4 style="margin:0 0 .25rem;font-size:.95rem;">${this.esc(t.title?.substring(0,60))}</h4>
                <div style="font-size:.8rem;color:#6b7280;">
                    <span style="background:#f3f4f6;padding:2px 6px;border-radius:4px;">${this.esc(t.category)}</span>
                    · ${t.credits_used} Credits · ${new Date(t.created_at).toLocaleDateString('de-DE')}
                </div>
            </div>
            <div style="display:flex;gap:.5rem;flex-wrap:wrap;">
                <button onclick="AdminToolGenerator.preview(${t.id})" style="padding:.4rem .8rem;border-radius:6px;border:1px solid #d1d5db;background:#fff;cursor:pointer;font-size:.85rem;">👁️ Vorschau</button>
                <button onclick="AdminToolGenerator.download(${t.id})" style="padding:.4rem .8rem;border-radius:6px;border:1px solid #d1d5db;background:#fff;cursor:pointer;font-size:.85rem;">⬇️ Download</button>
                <button onclick="AdminToolGenerator.deleteTool(${t.id})" style="padding:.4rem .8rem;border-radius:6px;border:1px solid #fecaca;background:#fff;cursor:pointer;font-size:.85rem;color:#ef4444;">🗑️</button>
            </div>
        </div>`).join('');
    },

    openCreate() {
        const categories = ['fitness','business','coaching','marketing','bildung','allgemein'];
        const catOptions = categories.map(c => `<option value="${c}">${c.charAt(0).toUpperCase()+c.slice(1)}</option>`).join('');

        this.showModal('✨ Neues Tool erstellen', `
        <div style="display:flex;flex-direction:column;gap:1rem;">
            <div>
                <label style="font-weight:600;font-size:.9rem;">Beschreibe dein Tool:</label>
                <textarea id="tg-prompt" rows="4" placeholder="z.B. Kalorie-Rechner der BMR und TDEE berechnet, mit Eingaben für Alter, Gewicht, Größe und Aktivitätslevel..." style="width:100%;border:1px solid #d1d5db;border-radius:8px;padding:.75rem;font-size:.9rem;resize:vertical;margin-top:.25rem;"></textarea>
            </div>
            <div>
                <label style="font-weight:600;font-size:.9rem;">Kategorie:</label>
                <select id="tg-category" style="width:100%;border:1px solid #d1d5db;border-radius:8px;padding:.5rem;margin-top:.25rem;">${catOptions}</select>
            </div>
            <button onclick="AdminToolGenerator.submitCreate()" id="tg-submit-btn" class="btn btn-primary" style="padding:.7rem;border-radius:8px;border:none;cursor:pointer;font-weight:600;font-size:1rem;">
                ✨ Tool generieren
            </button>
            <p style="font-size:.8rem;color:#6b7280;text-align:center;margin:0;">Kostet ca. 5 Credits · Dauer: ~10 Sekunden</p>
        </div>`);
    },

    async submitCreate() {
        const prompt = document.getElementById('tg-prompt')?.value?.trim();
        const category = document.getElementById('tg-category')?.value;
        if (!prompt || prompt.length < 10) return alert('Bitte beschreibe dein Tool genauer (min. 10 Zeichen).');

        const btn = document.getElementById('tg-submit-btn');
        btn.disabled = true;
        btn.textContent = '⏳ KI generiert...';

        try {
            const res = await fetch('/api/v1/admin/tools/generate', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'Authorization': 'Bearer ' + localStorage.getItem('token') },
                body: JSON.stringify({ prompt, category })
            });
            const json = await res.json();

            if (!res.ok) {
                alert(json.message || 'Fehler bei der Generierung.');
                btn.disabled = false;
                btn.textContent = '✨ Tool generieren';
                return;
            }

            this.closeModal();
            this.showPreview(json.data);
            this.loadTools();
        } catch (e) {
            alert('Netzwerkfehler.');
            btn.disabled = false;
            btn.textContent = '✨ Tool generieren';
        }
    },

    async preview(id) {
        try {
            const res = await fetch(`/api/v1/admin/tools/generated/${id}`, {
                headers: { 'Authorization': 'Bearer ' + localStorage.getItem('token') }
            });
            const json = await res.json();
            if (json.data?.tool) this.showPreview({ id: json.data.tool.id, html: json.data.tool.html_content, title: json.data.tool.title });
        } catch (e) { alert('Fehler beim Laden.'); }
    },

    showPreview(data) {
        this.showModal('👁️ Vorschau', `
        <div style="display:flex;flex-direction:column;gap:.75rem;">
            <iframe id="tg-preview-frame" sandbox="allow-scripts" style="width:100%;height:50vh;border:1px solid #e5e7eb;border-radius:8px;background:#fff;"></iframe>
            <div style="display:flex;gap:.5rem;flex-wrap:wrap;">
                <button onclick="AdminToolGenerator.download(${data.id})" style="flex:1;padding:.5rem;border-radius:8px;border:1px solid #d1d5db;background:#fff;cursor:pointer;">⬇️ Download HTML</button>
                <button onclick="AdminToolGenerator.copyCode(${data.id})" style="flex:1;padding:.5rem;border-radius:8px;border:1px solid #d1d5db;background:#fff;cursor:pointer;">📋 Code kopieren</button>
                <button onclick="AdminToolGenerator.openRegenerate(${data.id})" style="flex:1;padding:.5rem;border-radius:8px;border:1px solid #d1d5db;background:#fff;cursor:pointer;">🔄 Anpassen</button>
            </div>
            ${data.credits ? `<p style="font-size:.8rem;color:#6b7280;text-align:center;margin:0;">Credits: ${data.credits.used} verbraucht · ${data.credits.balance} übrig</p>` : ''}
        </div>`, '95vw', '85vh');

        setTimeout(() => {
            const frame = document.getElementById('tg-preview-frame');
            if (frame && data.html) {
                frame.srcdoc = data.html;
            }
        }, 100);

        this._currentHtml = data.html;
    },

    openRegenerate(id) {
        this.showModal('🔄 Tool anpassen', `
        <div style="display:flex;flex-direction:column;gap:1rem;">
            <div>
                <label style="font-weight:600;font-size:.9rem;">Was soll geändert werden?</label>
                <textarea id="tg-regen-prompt" rows="3" placeholder="z.B. Ändere die Farbe zu Blau, füge ein Feld für Körperfett hinzu..." style="width:100%;border:1px solid #d1d5db;border-radius:8px;padding:.75rem;font-size:.9rem;resize:vertical;margin-top:.25rem;"></textarea>
            </div>
            <button onclick="AdminToolGenerator.submitRegenerate(${id})" id="tg-regen-btn" class="btn btn-primary" style="padding:.7rem;border-radius:8px;border:none;cursor:pointer;font-weight:600;">
                🔄 Neu generieren
            </button>
            <p style="font-size:.8rem;color:#6b7280;text-align:center;margin:0;">Kostet erneut Credits</p>
        </div>`);
    },

    async submitRegenerate(id) {
        const prompt = document.getElementById('tg-regen-prompt')?.value?.trim();
        const btn = document.getElementById('tg-regen-btn');
        btn.disabled = true;
        btn.textContent = '⏳ KI generiert...';

        try {
            const res = await fetch(`/api/v1/admin/tools/generated/${id}/regenerate`, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'Authorization': 'Bearer ' + localStorage.getItem('token') },
                body: JSON.stringify({ prompt })
            });
            const json = await res.json();
            if (!res.ok) { alert(json.message || 'Fehler.'); btn.disabled = false; btn.textContent = '🔄 Neu generieren'; return; }
            this.closeModal();
            this.showPreview({ id, html: json.data.html, credits: json.data.credits });
            this.loadTools();
        } catch (e) {
            alert('Netzwerkfehler.');
            btn.disabled = false;
            btn.textContent = '🔄 Neu generieren';
        }
    },

    async download(id) {
        try {
            const res = await fetch(`/api/v1/admin/tools/generated/${id}`, {
                headers: { 'Authorization': 'Bearer ' + localStorage.getItem('token') }
            });
            const json = await res.json();
            const html = json.data?.tool?.html_content;
            if (!html) return alert('Kein HTML vorhanden.');

            const blob = new Blob([html], { type: 'text/html' });
            const url = URL.createObjectURL(blob);
            const a = document.createElement('a');
            a.href = url;
            a.download = (json.data.tool.tool_slug || 'tool') + '.html';
            a.click();
            URL.revokeObjectURL(url);
        } catch (e) { alert('Download-Fehler.'); }
    },

    async copyCode(id) {
        if (this._currentHtml) {
            await navigator.clipboard.writeText(this._currentHtml);
            alert('✅ HTML-Code kopiert!');
        }
    },

    async deleteTool(id) {
        if (!confirm('Tool wirklich löschen?')) return;
        try {
            await fetch(`/api/v1/admin/tools/generated/${id}`, {
                method: 'DELETE',
                headers: { 'Authorization': 'Bearer ' + localStorage.getItem('token') }
            });
            this.loadTools();
        } catch (e) { alert('Fehler.'); }
    },

    showModal(title, content, maxW = '600px', maxH = 'auto') {
        this.closeModal();
        const overlay = document.createElement('div');
        overlay.id = 'tg-modal-overlay';
        overlay.style.cssText = 'position:fixed;inset:0;background:rgba(0,0,0,.5);z-index:9999;display:flex;align-items:center;justify-content:center;padding:1rem;';
        overlay.innerHTML = `
        <div style="background:#fff;border-radius:16px;width:100%;max-width:${maxW};max-height:${maxH === 'auto' ? '90vh' : maxH};overflow-y:auto;padding:1.5rem;">
            <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:1rem;">
                <h3 style="margin:0;font-size:1.1rem;">${title}</h3>
                <button onclick="AdminToolGenerator.closeModal()" style="background:none;border:none;font-size:1.3rem;cursor:pointer;padding:0;">✕</button>
            </div>
            ${content}
        </div>`;
        document.body.appendChild(overlay);
        overlay.addEventListener('click', e => { if (e.target === overlay) this.closeModal(); });
    },

    closeModal() {
        document.getElementById('tg-modal-overlay')?.remove();
    },

    esc(str) {
        if (!str) return '';
        const d = document.createElement('div');
        d.textContent = str;
        return d.innerHTML;
    }
};

// ─── Route Registration ─────────────────────────────
if (typeof Router !== 'undefined') {
    Router.add('/admin/tools', (p, el) => {
        Layout.setTitle('Tool Generator');
        AdminToolGenerator.renderPage();
    }, { auth: true, admin: true });
}
