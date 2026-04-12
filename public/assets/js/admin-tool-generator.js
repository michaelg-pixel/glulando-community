/**
 * glulando — Admin Tool Generator v2.1
 * v2.1: FIX showModal maxH Parameter, FIX showEmbed Escaping
 * v2.0: Professionelles UI, Templates, Kurs-Verlinkung, Embed-Code
 */
window.AdminToolGenerator = {
    tools: [],
    courses: [],
    templates: [
        { icon: '\ud83d\udcaa', title: 'Kalorie-Rechner', prompt: 'Erstelle einen Kalorie-Rechner der BMR und TDEE berechnet. Eingaben: Alter, Geschlecht, Gewicht (kg), Groesse (cm), Aktivitaetslevel (1-5). Zeige das Ergebnis mit Farbskala und Empfehlung.', cat: 'fitness' },
        { icon: '\ud83d\udcb0', title: 'ROI-Rechner', prompt: 'Erstelle einen ROI-Rechner fuer Investitionen. Eingaben: Investitionssumme, erwarteter Gewinn, Zeitraum in Monaten. Zeige ROI in Prozent, Break-Even-Punkt und Vergleichsgrafik.', cat: 'business' },
        { icon: '\ud83c\udfa2', title: 'Persoenlichkeits-Quiz', prompt: 'Erstelle ein 8-Fragen Quiz das den Persoenlichkeitstyp bestimmt (4 Typen). Jede Frage hat 4 Antworten. Am Ende: Typ-Name, Beschreibung, Staerken, passende Empfehlung.', cat: 'coaching' },
        { icon: '\ud83d\udcca', title: 'Preiskalkulator', prompt: 'Erstelle einen Preiskalkulator fuer Dienstleistungen. Eingaben: Stundensatz, geschaetzte Stunden, Materialkosten, Marge in Prozent. Zeige Netto, MwSt, Brutto und Gewinn.', cat: 'business' },
        { icon: '\u2705', title: 'Checkliste', prompt: 'Erstelle eine interaktive Checkliste mit 10 Punkten. Der User kann Punkte abhaken, Fortschritt wird als Balken angezeigt. Bei 100% erscheint eine Gratulation mit Konfetti-Animation.', cat: 'allgemein' },
        { icon: '\ud83d\uddd3\ufe0f', title: 'Habit-Tracker', prompt: 'Erstelle einen 30-Tage Habit-Tracker. Der User gibt eine Gewohnheit ein und kann jeden Tag abhaken. Zeige Streak, Erfolgsquote in Prozent und motivierende Nachrichten.', cat: 'coaching' },
    ],

    async renderPage() {
        const app = document.getElementById('app-content') || document.getElementById('main-content');
        if (!app) return;
        app.innerHTML = '<div style="max-width:900px;margin:0 auto;padding:1rem;"><p style="color:var(--text-muted,#6b7280);">Lade Tools...</p></div>';
        await Promise.all([this.loadTools(), this.loadCourses()]);
        this.render(app);
    },

    render(app) {
        const stats = { total: this.tools.length, views: 0, leads: 0 };
        this.tools.forEach(t => { stats.views += (t.views || 0); stats.leads += (t.leads_captured || 0); });

        app.innerHTML = `
        <div style="max-width:900px;margin:0 auto;padding:1rem;">
            <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:.5rem;margin-bottom:1.25rem;">
                <div><h2 style="margin:0;font-size:1.25rem;">\ud83d\udee0\ufe0f Software-Tools</h2>
                <p style="margin:.25rem 0 0;font-size:.85rem;color:var(--text-muted,#6b7280);">KI-generierte Mini-Apps f\u00fcr deine Kurse</p></div>
                <button onclick="AdminToolGenerator.openCreate()" style="padding:.6rem 1.2rem;border-radius:10px;border:none;background:var(--primary,#6366f1);color:#fff;font-weight:600;cursor:pointer;font-size:.9rem;">\u2728 Neues Tool</button>
            </div>
            ${this.tools.length ? this.renderStats(stats) : ''}
            <div id="tg-list">${this.tools.length ? this.renderList() : this.renderEmpty()}</div>
        </div>`;
    },

    renderStats(s) {
        const box = (label, val, icon) => `<div style="flex:1;min-width:90px;background:var(--bg-card,#f9fafb);border-radius:10px;padding:.75rem;text-align:center;">
            <div style="font-size:1.3rem;">${icon}</div><div style="font-size:1.1rem;font-weight:700;">${val}</div><div style="font-size:.75rem;color:var(--text-muted,#6b7280);">${label}</div></div>`;
        return `<div style="display:flex;gap:.5rem;margin-bottom:1.25rem;flex-wrap:wrap;">${box('Tools', s.total, '\ud83d\udee0\ufe0f')}${box('Aufrufe', s.views, '\ud83d\udc41\ufe0f')}${box('Leads', s.leads, '\ud83c\udfaf')}</div>`;
    },

    renderEmpty() {
        return `<div style="text-align:center;padding:2rem 1rem;background:var(--bg-card,#f9fafb);border-radius:14px;margin-bottom:1.5rem;">
            <div style="font-size:2.5rem;margin-bottom:.75rem;">\ud83d\udee0\ufe0f</div>
            <h3 style="margin:0 0 .5rem;font-size:1.05rem;">Erstelle dein erstes Tool</h3>
            <p style="color:var(--text-muted,#6b7280);margin:0 0 1rem;font-size:.85rem;">W\u00e4hle eine Vorlage oder beschreibe dein Tool frei.</p>
        </div>
        <h3 style="font-size:.95rem;margin:0 0 .75rem;">\ud83d\udca1 Vorlagen zum Starten</h3>
        <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(160px,1fr));gap:.5rem;">
            ${this.templates.map((t, i) => `<div onclick="AdminToolGenerator.useTemplate(${i})" style="background:var(--bg-card,#fff);border:1px solid var(--border,#e5e7eb);border-radius:10px;padding:.75rem;cursor:pointer;transition:box-shadow .2s;" onmouseover="this.style.boxShadow='0 2px 8px rgba(0,0,0,.08)'" onmouseout="this.style.boxShadow='none'">
                <div style="font-size:1.5rem;margin-bottom:.35rem;">${t.icon}</div>
                <div style="font-weight:600;font-size:.85rem;">${t.title}</div>
                <div style="font-size:.75rem;color:var(--text-muted,#6b7280);margin-top:.15rem;">${t.cat}</div>
            </div>`).join('')}
        </div>`;
    },

    renderList() {
        return this.tools.map(t => {
            const badge = t.course_title ? `<span style="background:#dbeafe;color:#1d4ed8;font-size:.7rem;padding:2px 6px;border-radius:4px;">\ud83c\udf93 ${this.esc(t.course_title)}</span>` : '';
            const typeBadge = t.tool_type === 'ki_powered' ? '<span style="background:#fef3c7;color:#92400e;font-size:.7rem;padding:2px 6px;border-radius:4px;">\ud83e\udde0 KI</span>' : '';
            return `<div style="background:var(--bg-card,#fff);border:1px solid var(--border,#e5e7eb);border-radius:12px;padding:.85rem;margin-bottom:.5rem;">
                <div style="display:flex;justify-content:space-between;align-items:flex-start;gap:.5rem;">
                    <div style="flex:1;min-width:0;">
                        <h4 style="margin:0 0 .3rem;font-size:.9rem;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;">${this.esc(t.title?.substring(0, 60))}</h4>
                        <div style="display:flex;gap:.35rem;flex-wrap:wrap;align-items:center;font-size:.78rem;color:var(--text-muted,#6b7280);">
                            <span style="background:var(--bg-card,#f3f4f6);padding:2px 6px;border-radius:4px;">${this.esc(t.category)}</span>
                            ${badge}${typeBadge}
                            <span>\u00b7 ${new Date(t.created_at).toLocaleDateString('de-DE')}</span>
                        </div>
                    </div>
                    <div style="display:flex;gap:.3rem;flex-shrink:0;">
                        <button onclick="AdminToolGenerator.preview(${t.id})" title="Vorschau" style="width:34px;height:34px;border-radius:8px;border:1px solid var(--border,#d1d5db);background:var(--bg-card,#fff);cursor:pointer;font-size:.9rem;">\ud83d\udc41\ufe0f</button>
                        <button onclick="AdminToolGenerator.showEmbed(${t.id})" title="Einbetten" style="width:34px;height:34px;border-radius:8px;border:1px solid var(--border,#d1d5db);background:var(--bg-card,#fff);cursor:pointer;font-size:.9rem;">\ud83d\udd17</button>
                        <button onclick="AdminToolGenerator.deleteTool(${t.id})" title="L\u00f6schen" style="width:34px;height:34px;border-radius:8px;border:1px solid #fecaca;background:var(--bg-card,#fff);cursor:pointer;font-size:.9rem;color:#ef4444;">\ud83d\uddd1\ufe0f</button>
                    </div>
                </div>
                ${t.views || t.leads_captured ? `<div style="display:flex;gap:1rem;margin-top:.5rem;font-size:.78rem;color:var(--text-muted,#6b7280);"><span>\ud83d\udc41\ufe0f ${t.views} Aufrufe</span><span>\ud83c\udfaf ${t.leads_captured} Leads</span></div>` : ''}
            </div>`;
        }).join('');
    },

    useTemplate(i) { this.openCreate(this.templates[i].prompt, this.templates[i].cat); },

    openCreate(prefill = '', prefillCat = '') {
        const cats = ['fitness','business','coaching','marketing','bildung','allgemein'];
        const catOpts = cats.map(c => `<option value="${c}" ${c === prefillCat ? 'selected' : ''}>${c.charAt(0).toUpperCase() + c.slice(1)}</option>`).join('');
        const courseOpts = this.courses.map(c => `<option value="${c.id}">${this.esc(c.title)}</option>`).join('');

        this.showModal('\u2728 Neues Tool erstellen', `
        <div style="display:flex;flex-direction:column;gap:.85rem;">
            <div><label style="font-weight:600;font-size:.85rem;display:block;margin-bottom:.25rem;">Beschreibe dein Tool</label>
            <textarea id="tg-prompt" rows="4" placeholder="z.B. Kalorie-Rechner mit BMR und TDEE..." style="width:100%;border:1px solid var(--border,#d1d5db);border-radius:10px;padding:.65rem;font-size:.88rem;resize:vertical;box-sizing:border-box;">${this.esc(prefill)}</textarea></div>
            <div style="display:grid;grid-template-columns:1fr 1fr;gap:.5rem;">
                <div><label style="font-weight:600;font-size:.85rem;display:block;margin-bottom:.25rem;">Kategorie</label>
                <select id="tg-category" style="width:100%;border:1px solid var(--border,#d1d5db);border-radius:10px;padding:.5rem;box-sizing:border-box;">${catOpts}</select></div>
                <div><label style="font-weight:600;font-size:.85rem;display:block;margin-bottom:.25rem;">Mit Kurs</label>
                <select id="tg-course" style="width:100%;border:1px solid var(--border,#d1d5db);border-radius:10px;padding:.5rem;box-sizing:border-box;"><option value="">\u2013 Kein Kurs \u2013</option>${courseOpts}</select></div>
            </div>
            <button onclick="AdminToolGenerator.submitCreate()" id="tg-submit-btn" style="padding:.7rem;border-radius:10px;border:none;background:var(--primary,#6366f1);color:#fff;font-weight:600;cursor:pointer;font-size:.95rem;">\u2728 Tool generieren</button>
            <p style="font-size:.78rem;color:var(--text-muted,#6b7280);text-align:center;margin:0;">Dauer ca. 10-20 Sekunden</p>
        </div>`);
    },

    async submitCreate() {
        const prompt = document.getElementById('tg-prompt')?.value?.trim();
        const category = document.getElementById('tg-category')?.value;
        const courseId = document.getElementById('tg-course')?.value;
        if (!prompt || prompt.length < 10) return this.toast('Bitte beschreibe dein Tool genauer.', 'warn');
        const btn = document.getElementById('tg-submit-btn');
        btn.disabled = true; btn.textContent = '\u23f3 KI generiert...';
        try {
            const res = await API.post('/api/v1/admin/tools/generate', { prompt, category, linked_course_id: courseId || null, tool_type: 'static' });
            const data = res?.data || res;
            if (data?.success === false || data?.error) { this.toast(data?.message || 'Fehler bei der Generierung.', 'error'); btn.disabled = false; btn.textContent = '\u2728 Tool generieren'; return; }
            this.closeModal();
            this.showPreview(data?.data || data);
            this.loadTools().then(() => this.updateList());
        } catch (e) { this.toast('Netzwerkfehler.', 'error'); btn.disabled = false; btn.textContent = '\u2728 Tool generieren'; }
    },

    async preview(id) {
        try {
            const res = await API.get(`/api/v1/admin/tools/generated/${id}`);
            const d = res?.data?.data || res?.data;
            if (d?.tool) this.showPreview({ id: d.tool.id, html: d.tool.html_content, title: d.tool.title });
        } catch (e) { this.toast('Fehler beim Laden.', 'error'); }
    },

    showPreview(data) {
        this.showModal('\ud83d\udc41\ufe0f Vorschau', `
        <div style="display:flex;flex-direction:column;gap:.6rem;">
            <div style="display:flex;gap:.3rem;justify-content:flex-end;">
                <button onclick="document.getElementById('tg-pf').style.maxWidth='375px'" style="padding:.3rem .6rem;border-radius:6px;border:1px solid var(--border,#d1d5db);background:var(--bg-card,#fff);cursor:pointer;font-size:.78rem;">\ud83d\udcf1 Mobil</button>
                <button onclick="document.getElementById('tg-pf').style.maxWidth='100%'" style="padding:.3rem .6rem;border-radius:6px;border:1px solid var(--border,#d1d5db);background:var(--bg-card,#fff);cursor:pointer;font-size:.78rem;">\ud83d\udcbb Desktop</button>
            </div>
            <iframe id="tg-pf" sandbox="allow-scripts" style="width:100%;max-width:100%;height:55vh;border:1px solid var(--border,#e5e7eb);border-radius:10px;background:#fff;margin:0 auto;display:block;transition:max-width .3s;"></iframe>
            <div style="display:grid;grid-template-columns:1fr 1fr;gap:.4rem;">
                <button onclick="AdminToolGenerator.downloadTool(${data.id})" style="padding:.45rem;border-radius:8px;border:1px solid var(--border,#d1d5db);background:var(--bg-card,#fff);cursor:pointer;font-size:.85rem;">\u2b07\ufe0f Download</button>
                <button onclick="AdminToolGenerator.showEmbed(${data.id})" style="padding:.45rem;border-radius:8px;border:1px solid var(--border,#d1d5db);background:var(--bg-card,#fff);cursor:pointer;font-size:.85rem;">\ud83d\udd17 Embed-Code</button>
                <button onclick="AdminToolGenerator.openRegenerate(${data.id})" style="padding:.45rem;border-radius:8px;border:1px solid var(--border,#d1d5db);background:var(--bg-card,#fff);cursor:pointer;font-size:.85rem;">\ud83d\udd04 Anpassen</button>
                <button onclick="AdminToolGenerator.openLinkCourse(${data.id})" style="padding:.45rem;border-radius:8px;border:1px solid var(--border,#d1d5db);background:var(--bg-card,#fff);cursor:pointer;font-size:.85rem;">\ud83c\udf93 Kurs zuweisen</button>
            </div>
        </div>`, '95vw', '90vh');
        setTimeout(() => { const f = document.getElementById('tg-pf'); if (f && data.html) f.srcdoc = data.html; }, 80);
        this._currentHtml = data.html;
    },

    showEmbed(id) {
        const url = location.origin + '/tool/' + id;
        const code = '<iframe src="' + url + '" width="100%" height="600" frameborder="0" style="border-radius:12px;max-width:600px;"></iframe>';
        this._embedUrl = url;
        this._embedCode = code;
        this.showModal('\ud83d\udd17 Embed-Code', `
        <div style="display:flex;flex-direction:column;gap:.75rem;">
            <div><label style="font-weight:600;font-size:.85rem;">Tool-URL</label>
            <div style="display:flex;gap:.3rem;margin-top:.25rem;"><input id="tg-embed-url" value="${this.esc(url)}" readonly style="flex:1;border:1px solid var(--border,#d1d5db);border-radius:8px;padding:.4rem .6rem;font-size:.82rem;box-sizing:border-box;">
            <button onclick="AdminToolGenerator.copyField('tg-embed-url','URL kopiert!')" style="padding:.4rem .8rem;border-radius:8px;border:1px solid var(--border,#d1d5db);background:var(--bg-card,#fff);cursor:pointer;">\ud83d\udccb</button></div></div>
            <div><label style="font-weight:600;font-size:.85rem;">iFrame-Code</label>
            <textarea id="tg-embed-code" readonly rows="3" style="width:100%;border:1px solid var(--border,#d1d5db);border-radius:8px;padding:.5rem;font-size:.8rem;font-family:monospace;box-sizing:border-box;margin-top:.25rem;">${this.esc(code)}</textarea></div>
            <button onclick="AdminToolGenerator.copyField('tg-embed-code','Code kopiert!')" style="padding:.5rem;border-radius:8px;border:none;background:var(--primary,#6366f1);color:#fff;cursor:pointer;font-weight:600;">\ud83d\udccb Code kopieren</button>
        </div>`);
    },

    copyField(elId, msg) {
        const el = document.getElementById(elId);
        if (el) { el.select(); navigator.clipboard.writeText(el.value).then(() => this.toast(msg)); }
    },

    openRegenerate(id) {
        this.showModal('\ud83d\udd04 Tool anpassen', `
        <div style="display:flex;flex-direction:column;gap:.85rem;">
            <div><label style="font-weight:600;font-size:.85rem;">Was soll ge\u00e4ndert werden?</label>
            <textarea id="tg-regen" rows="3" placeholder="z.B. Andere Farbe, neues Feld hinzuf\u00fcgen..." style="width:100%;border:1px solid var(--border,#d1d5db);border-radius:10px;padding:.65rem;font-size:.88rem;resize:vertical;margin-top:.25rem;box-sizing:border-box;"></textarea></div>
            <button onclick="AdminToolGenerator.submitRegen(${id})" id="tg-regen-btn" style="padding:.7rem;border-radius:10px;border:none;background:var(--primary,#6366f1);color:#fff;font-weight:600;cursor:pointer;">\ud83d\udd04 Neu generieren</button>
        </div>`);
    },

    async submitRegen(id) {
        const prompt = document.getElementById('tg-regen')?.value?.trim();
        const btn = document.getElementById('tg-regen-btn');
        btn.disabled = true; btn.textContent = '\u23f3 Generiert...';
        try {
            const res = await API.post(`/api/v1/admin/tools/generated/${id}/regenerate`, { prompt });
            const data = res?.data?.data || res?.data;
            if (!data?.html) { this.toast('Fehler bei Regenerierung.', 'error'); btn.disabled = false; btn.textContent = '\ud83d\udd04 Neu generieren'; return; }
            this.closeModal();
            this.showPreview({ id, html: data.html, credits: data.credits });
            this.loadTools().then(() => this.updateList());
        } catch (e) { this.toast('Netzwerkfehler.', 'error'); btn.disabled = false; btn.textContent = '\ud83d\udd04 Neu generieren'; }
    },

    openLinkCourse(id) {
        const opts = this.courses.map(c => `<option value="${c.id}">${this.esc(c.title)}</option>`).join('');
        this.showModal('\ud83c\udf93 Kurs zuweisen', `
        <div style="display:flex;flex-direction:column;gap:.85rem;">
            <select id="tg-link-course" style="width:100%;border:1px solid var(--border,#d1d5db);border-radius:10px;padding:.5rem;box-sizing:border-box;">
                <option value="">\u2013 Kein Kurs \u2013</option>${opts}</select>
            <button onclick="AdminToolGenerator.submitLinkCourse(${id})" style="padding:.6rem;border-radius:10px;border:none;background:var(--primary,#6366f1);color:#fff;font-weight:600;cursor:pointer;">\u2705 Speichern</button>
        </div>`);
    },

    async submitLinkCourse(id) {
        const courseId = document.getElementById('tg-link-course')?.value;
        try {
            await API.request('PUT', `/api/v1/admin/tools/generated/${id}/link-course`, { course_id: courseId || null });
            this.closeModal(); this.toast('Kurs-Verlinkung aktualisiert!');
            this.loadTools().then(() => this.updateList());
        } catch (e) { this.toast('Fehler.', 'error'); }
    },

    async downloadTool(id) {
        try {
            const res = await API.get(`/api/v1/admin/tools/generated/${id}`);
            const d = res?.data?.data || res?.data;
            const html = d?.tool?.html_content;
            if (!html) return this.toast('Kein HTML vorhanden.', 'warn');
            const blob = new Blob([html], { type: 'text/html' });
            const a = document.createElement('a');
            a.href = URL.createObjectURL(blob);
            a.download = (d.tool.tool_slug || 'tool') + '.html';
            a.click(); URL.revokeObjectURL(a.href);
        } catch (e) { this.toast('Download-Fehler.', 'error'); }
    },

    async deleteTool(id) {
        if (!confirm('Tool wirklich l\u00f6schen?')) return;
        try { await API.del(`/api/v1/admin/tools/generated/${id}`); this.loadTools().then(() => this.updateList()); } catch (e) { this.toast('Fehler.', 'error'); }
    },

    async loadTools() {
        try { const r = await API.get('/api/v1/admin/tools/generated'); this.tools = r?.data?.data?.tools || r?.data?.tools || []; } catch (e) { this.tools = []; }
    },
    async loadCourses() {
        try { const r = await API.get('/api/v1/admin/tools/courses'); this.courses = r?.data?.data?.courses || r?.data?.courses || []; } catch (e) { this.courses = []; }
    },

    updateList() {
        const app = document.getElementById('app-content') || document.getElementById('main-content');
        if (app) this.render(app);
    },

    showModal(title, content, maxW = '540px', maxH = '92vh') {
        this.closeModal();
        const ov = document.createElement('div');
        ov.id = 'tg-modal';
        ov.style.cssText = 'position:fixed;inset:0;background:rgba(0,0,0,.45);z-index:9999;display:flex;align-items:flex-end;justify-content:center;padding:0;';
        ov.innerHTML = `<div style="background:var(--bg-card,#fff);border-radius:18px 18px 0 0;width:100%;max-width:${maxW};max-height:${maxH};overflow-y:auto;padding:1.25rem;animation:tgSlide .25s ease-out;">
            <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:1rem;">
                <h3 style="margin:0;font-size:1.05rem;">${title}</h3>
                <button onclick="AdminToolGenerator.closeModal()" style="background:none;border:none;font-size:1.3rem;cursor:pointer;padding:0;line-height:1;">\u2715</button>
            </div>${content}</div>`;
        if (!document.getElementById('tg-style')) {
            const s = document.createElement('style');
            s.id = 'tg-style';
            s.textContent = '@keyframes tgSlide{from{transform:translateY(100%)}to{transform:translateY(0)}}@media(min-width:640px){#tg-modal{align-items:center;padding:1rem}#tg-modal>div{border-radius:18px!important}}';
            document.head.appendChild(s);
        }
        document.body.appendChild(ov);
        ov.addEventListener('click', e => { if (e.target === ov) this.closeModal(); });
    },
    closeModal() { document.getElementById('tg-modal')?.remove(); },
    toast(msg, type = 'success') {
        if (typeof Toast !== 'undefined' && Toast.show) { Toast.show(msg, type); return; }
        const t = document.createElement('div');
        t.style.cssText = `position:fixed;bottom:80px;left:50%;transform:translateX(-50%);padding:.6rem 1.2rem;border-radius:10px;background:${type === 'error' ? '#ef4444' : type === 'warn' ? '#f59e0b' : '#10b981'};color:#fff;font-size:.85rem;z-index:10000;font-weight:500;box-shadow:0 4px 12px rgba(0,0,0,.15);`;
        t.textContent = msg; document.body.appendChild(t);
        setTimeout(() => t.remove(), 2500);
    },
    esc(s) { if (!s) return ''; const d = document.createElement('div'); d.textContent = s; return d.innerHTML; }
};

if (typeof Router !== 'undefined') {
    Router.add('/admin/tools', () => {
        if (typeof Layout !== 'undefined') Layout.setTitle('Software-Tools');
        AdminToolGenerator.renderPage();
    }, { auth: true, admin: true });
}
