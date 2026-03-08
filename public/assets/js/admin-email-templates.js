/**
 * glulando — Admin Email Templates v1.0
 * CRUD für E-Mail-Vorlagen (welcome, nurture, credit_warning, etc.)
 * Route: /admin/email-templates
 */

const EMAIL_TYPES = {
    welcome:        { label: 'Willkommen',      icon: '👋', desc: 'Neue Mitglieder begrüßen' },
    nurture_day1:   { label: 'Nurture Tag 1',   icon: '📧', desc: 'Erster Onboarding-Tipp' },
    nurture_day3:   { label: 'Nurture Tag 3',   icon: '📧', desc: 'Motivations-Mail' },
    nurture_day7:   { label: 'Nurture Tag 7',   icon: '📧', desc: 'Feature-Highlight' },
    credit_warning: { label: 'Credit-Warnung',  icon: '⚠️', desc: 'Credits fast leer' },
    re_engagement:  { label: 'Re-Engagement',   icon: '💤', desc: 'Inaktive User zurückholen' },
    password_reset: { label: 'Passwort-Reset',  icon: '🔑', desc: 'Link zum Zurücksetzen' },
    booking_confirm:{ label: 'Termin-Bestätigung', icon: '📅', desc: 'Buchungsbestätigung' },
};

async function PageAdminEmailTemplates(_, el) {
    Layout.setTitle('E-Mail-Vorlagen');
    el.innerHTML = `
    <div class="flex justify-between items-center mb-4">
        <h1 class="page-title" style="margin:0">✉️ E-Mail-Vorlagen</h1>
        <button class="btn btn-primary btn-sm" id="et-add">+ Vorlage</button>
    </div>
    <p class="text-sm text-muted mb-4">Passe die automatischen E-Mails an deine Marke an. Verfügbare Variablen: <code>{{name}}</code>, <code>{{credits}}</code>, <code>{{link}}</code></p>
    <div id="et-list"><div class="skeleton" style="height:300px"></div></div>`;

    async function load() {
        const data = await API.get('/admin/email-templates');
        const list = document.getElementById('et-list');
        const templates = data?.templates || [];

        // Zeige alle Typen — existierende + fehlende
        const existing = {};
        templates.forEach(t => { existing[t.type] = t; });

        list.innerHTML = Object.entries(EMAIL_TYPES).map(([type, meta]) => {
            const t = existing[type];
            return `<div class="card mb-3" style="border-left:3px solid ${t ? 'var(--success)' : 'var(--border)'};">
                <div class="card-body">
                    <div class="flex justify-between items-center">
                        <div style="flex:1;min-width:0;">
                            <div class="flex items-center gap-2">
                                <span style="font-size:20px;">${meta.icon}</span>
                                <div>
                                    <div class="font-semibold">${meta.label}</div>
                                    <div class="text-sm text-muted">${meta.desc}</div>
                                </div>
                            </div>
                            ${t ? `<div class="text-sm text-muted mt-1">Betreff: ${H.esc(t.subject || '—')}</div>` : ''}
                        </div>
                        <div class="flex gap-2 items-center">
                            <span class="badge badge-${t ? 'success' : 'neutral'}">${t ? 'Angepasst' : 'Standard'}</span>
                            <button class="btn btn-secondary btn-sm et-edit" data-type="${type}" data-id="${t?.id || ''}">${t ? '✏️' : '+ Erstellen'}</button>
                        </div>
                    </div>
                </div>
            </div>`;
        }).join('');

        list.querySelectorAll('.et-edit').forEach(b => {
            b.addEventListener('click', () => openTemplateEditor(b.dataset.type, b.dataset.id || null, load));
        });
    }

    document.getElementById('et-add')?.addEventListener('click', () => {
        const type = prompt('Typ (z.B. custom_1):');
        if (!type) return;
        openTemplateEditor(type, null, load);
    });

    load();
}

function openTemplateEditor(type, id, onSave) {
    const meta = EMAIL_TYPES[type] || { label: type, icon: '✉️', desc: '' };

    const modal = document.createElement('div');
    modal.className = 'modal-overlay';
    modal.innerHTML = `<div class="modal" style="max-width:640px;">
        <div class="modal-header">
            <h3>${meta.icon} ${meta.label} bearbeiten</h3>
            <button class="btn btn-ghost btn-sm" id="et-close">✕</button>
        </div>
        <div class="modal-body" id="et-editor-body">
            <div class="skeleton" style="height:200px"></div>
        </div>
        <div class="modal-footer">
            <button class="btn btn-secondary" id="et-cancel">Abbrechen</button>
            <button class="btn btn-primary" id="et-save">💾 Speichern</button>
        </div>
    </div>`;
    document.body.appendChild(modal);

    const close = () => document.body.removeChild(modal);
    document.getElementById('et-close').addEventListener('click', close);
    document.getElementById('et-cancel').addEventListener('click', close);
    modal.addEventListener('click', e => { if (e.target === modal) close(); });

    (async () => {
        let t = {};
        if (id) {
            const data = await API.get(`/admin/email-templates/${id}`);
            t = data?.template || {};
        }

        document.getElementById('et-editor-body').innerHTML = `
            <div class="form-group">
                <label class="form-label">Betreff</label>
                <input class="form-input" id="et-subject" value="${H.esc(t.subject || '')}" placeholder="z.B. Willkommen bei {{community}}!">
            </div>
            <div class="form-group">
                <label class="form-label">HTML-Inhalt</label>
                <textarea class="form-textarea" id="et-body" rows="12" style="font-family:monospace;font-size:13px;">${H.esc(t.body_html || '')}</textarea>
            </div>
            <div class="text-sm text-muted">Variablen: <code>{{name}}</code> <code>{{credits}}</code> <code>{{link}}</code> <code>{{community}}</code></div>`;

        document.getElementById('et-save').addEventListener('click', async () => {
            const subject = document.getElementById('et-subject').value.trim();
            const body_html = document.getElementById('et-body').value.trim();
            if (!subject) { Toast.error('Betreff erforderlich'); return; }

            const btn = document.getElementById('et-save');
            btn.disabled = true;

            if (id) {
                await API.patch(`/admin/email-templates/${id}`, { subject, body_html });
            } else {
                await API.post('/admin/email-templates', { type, subject, body_html });
            }
            Toast.success('Vorlage gespeichert!');
            close();
            if (onSave) onSave();
        });
    })();
}

Router.add('/admin/email-templates', PageAdminEmailTemplates, { auth: true, admin: true });
