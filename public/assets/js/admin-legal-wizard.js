/**
 * glulando — Admin Legal Wizard v1.4
 * v1.4: 🎨-Button öffnet Legal-Seite jetzt direkt im Page Builder
 *       (via POST /admin/legal/open-in-builder/{type} → /admin/page-builder/{id})
 * v1.3: Fix — 🎨-Button navigiert zu /admin/landing-pages (statt kaputter /builder?legal=...-URL)
 * v1.2: + AVV-Karte (readonly, dynamisches HTML-Download)
 *       + Signierungs-Historie unten
 *       + Page-Builder-Integration wenn Feature aktiv
 * v1.1: Fix — createModal() statt Modal.open()
 */

const LEGAL_TYPES = [
    { id: 'impressum',        icon: '🏢', label: 'Impressum',    desc: 'Pflichtangaben nach §5 TMG/DDG' },
    { id: 'datenschutz',      icon: '🔒', label: 'Datenschutz',  desc: 'DSGVO-konforme Datenschutzerklärung' },
    { id: 'agb',              icon: '📋', label: 'AGB',          desc: 'Allgemeine Geschäftsbedingungen' },
    { id: 'widerrufsbelehrung', icon: '↩️', label: 'Widerruf',    desc: 'Widerrufsbelehrung für Verbraucher' },
    { id: 'avv',              icon: '🛡️', label: 'AVV (Art. 28)', desc: 'Auftragsverarbeitungsvertrag mit Glulando', readonly: true },
];

const DISCLAIMER_TEXT = 'Ich verstehe, dass die KI-generierten Rechtstexte lediglich Entwuerfe darstellen und keine Rechtsberatung ersetzen. Der Plattformbetreiber (glulando.de) uebernimmt keinerlei Haftung fuer die Richtigkeit, Vollstaendigkeit oder Aktualitaet der generierten Inhalte. Ich bin selbst dafuer verantwortlich, die Texte von einem qualifizierten Rechtsanwalt pruefen und ggf. anpassen zu lassen, bevor ich sie veroeffentliche.';

function _legalHasPageBuilder() {
    try {
        const f = (State.features || State.user?.features || {});
        return !!(f.page_builder || f.landing_pages);
    } catch (_) { return false; }
}

function _legalFmtDate(iso) {
    if (!iso) return '—';
    try { return new Date(String(iso).replace(' ', 'T')).toLocaleString('de-DE'); } catch (e) { return iso; }
}

// v1.4: Öffnet Legal-Seite im Page Builder (erstellt bei Bedarf eine Landing Page)
async function _openLegalInBuilder(type, btn) {
    const original = btn.innerHTML;
    btn.disabled = true; btn.innerHTML = '⏳';
    try {
        const res = await API.post('/admin/legal/open-in-builder/' + encodeURIComponent(type));
        const id = res?.id || res?.data?.id;
        if (!id) { Toast.error('Konnte Builder nicht öffnen'); return; }
        if (res?.created || res?.data?.created) Toast.success('Builder-Seite erstellt');
        Router.navigate('/admin/page-builder/' + id);
    } catch (e) {
        Toast.error('Fehler: ' + (e?.message || 'Unbekannt'));
    } finally {
        btn.disabled = false; btn.innerHTML = original;
    }
}

async function PageAdminLegalV2(_, el) {
    Layout.setTitle('Rechtliches');

    const [legalData, statusData] = await Promise.all([
        API.get('/admin/legal').catch(() => ({ webapp_pages: [], platform_pages: [] })),
        API.get('/admin/legal/status').catch(() => null),
    ]);

    const wpPages = legalData?.webapp_pages || legalData?.pages || [];
    const pfPages = legalData?.platform_pages || [];
    const hasBuilder = _legalHasPageBuilder();
    const contracts = statusData?.contracts || [];
    const avvConsent = statusData?.avv_consent;

    el.innerHTML = `
    <div class="flex justify-between items-center mb-4" style="flex-wrap:wrap;gap:12px;">
        <h1 class="page-title" style="margin:0">⚖️ Rechtliches</h1>
        <button class="btn btn-primary" id="legal-wizard-btn">🤖 KI-Assistent</button>
    </div>

    <div class="card mb-4" style="border-left:4px solid #1E40AF;">
        <div class="card-body" style="font-size:13px;line-height:1.6;color:#475569;">
            Du bist <strong>Verantwortlicher</strong> deiner Mitglieder-Daten (Art. 4 Nr. 7 DSGVO). Du benötigst eigene Versionen von Impressum, Datenschutz und AGB. Der AVV regelt unser Verhältnis als Auftragsverarbeiter.
            ${hasBuilder ? '<br><span class="badge badge-success mt-1">✓ Page Builder aktiv</span> — 🎨 öffnet die Seite direkt im Visual Builder.' : ''}
        </div>
    </div>

    <div id="legal-cards" style="display:grid;grid-template-columns:repeat(auto-fill,minmax(280px,1fr));gap:16px;margin-bottom:24px;">
        ${LEGAL_TYPES.map(t => {
            if (t.id === 'avv') {
                const signed = contracts.some(c => c.type === 'data_processing');
                return `<div class="card" style="border-left:3px solid ${signed ? 'var(--success)' : '#f59e0b'};">
                    <div class="card-body">
                        <div class="flex items-center gap-3 mb-3">
                            <span style="font-size:28px;">${t.icon}</span>
                            <div><div class="font-semibold">${t.label}</div>
                            <div class="text-sm text-muted">${t.desc}</div></div>
                        </div>
                        <div class="flex gap-2 flex-wrap mb-3">
                            ${signed ? '<span class="badge badge-success">✅ Signiert</span>' : '<span class="badge" style="background:#fef3c7;color:#92400e;">⚠️ Offen</span>'}
                            <span class="badge badge-info">Plattform-Vertrag</span>
                            <span class="badge badge-neutral">v${H.esc(avvConsent?.version || '1.0')}</span>
                        </div>
                        <div class="flex gap-2">
                            <button class="btn btn-primary btn-sm flex-1" id="avv-open">📄 AVV öffnen</button>
                        </div>
                    </div>
                </div>`;
            }
            const wp = wpPages.find(p => p.page_type === t.id);
            const pf = pfPages.find(p => p.page_type === t.id);
            const page = wp || pf;
            const isOwn = !!wp;
            return `<div class="card" style="border-left:3px solid ${page?.published ? 'var(--success)' : 'var(--border)'};">
                <div class="card-body">
                    <div class="flex items-center gap-3 mb-3">
                        <span style="font-size:28px;">${t.icon}</span>
                        <div><div class="font-semibold">${t.label}</div>
                        <div class="text-sm text-muted">${t.desc}</div></div>
                    </div>
                    <div class="flex gap-2 flex-wrap mb-3">
                        ${page ? `<span class="badge badge-${page.published ? 'success' : 'neutral'}">${page.published ? '✅ Live' : '📝 Entwurf'}</span>` : '<span class="badge badge-danger">❌ Fehlt</span>'}
                        ${isOwn ? '<span class="badge badge-info">Eigener Text</span>' : (page ? '<span class="badge badge-neutral">Plattform-Standard</span>' : '')}
                        ${page?.version ? `<span class="badge badge-neutral">v${H.esc(page.version)}</span>` : ''}
                    </div>
                    <div class="flex gap-2 flex-wrap">
                        <button class="btn btn-secondary btn-sm flex-1 edit-legal" data-type="${t.id}">✏️ Bearbeiten</button>
                        ${hasBuilder ? `<button class="btn btn-ghost btn-sm builder-legal" data-type="${t.id}" title="Im Page Builder öffnen">🎨</button>` : ''}
                        ${page && !page.published ? `<button class="btn btn-success btn-sm publish-legal" data-id="${page.id}" title="Veröffentlichen">📡</button>` : ''}
                        <a href="/legal/${t.id}" target="_blank" class="btn btn-ghost btn-sm" title="Vorschau">👁</a>
                    </div>
                </div>
            </div>`;
        }).join('')}
    </div>

    <div class="card">
        <div class="card-header"><h3>📋 Signierungs-Historie</h3></div>
        <div class="card-body" style="padding:0;">
            ${contracts.length === 0 ? `
                <div style="padding:24px;text-align:center;color:var(--text-muted);font-size:14px;">
                    Keine Verträge signiert. Bei Fragen: <a href="mailto:datenschutz@glulando.de">datenschutz@glulando.de</a>
                </div>
            ` : `
                <div class="table-wrap"><table>
                    <thead><tr><th>Typ</th><th>Version</th><th>Signiert am</th><th>IP</th></tr></thead>
                    <tbody>
                        ${contracts.map(c => `<tr>
                            <td><strong>${H.esc(({tos:'AGB',data_processing:'AVV',service_agreement:'Servicevertrag'}[c.type]||c.type))}</strong></td>
                            <td><span class="badge badge-neutral">v${H.esc(c.version || '1.0')}</span></td>
                            <td class="text-sm">${_legalFmtDate(c.signed_at || c.created_at)}</td>
                            <td class="text-sm" style="font-family:monospace;color:var(--text-muted);">${H.esc(c.ip_address || '—')}</td>
                        </tr>`).join('')}
                    </tbody>
                </table></div>
            `}
        </div>
    </div>`;

    el.querySelectorAll('.edit-legal').forEach(b => b.addEventListener('click', () => openLegalEditor(b.dataset.type, wpPages, pfPages)));
    el.querySelectorAll('.builder-legal').forEach(b => b.addEventListener('click', (e) => {
        e.preventDefault();
        _openLegalInBuilder(b.dataset.type, b);
    }));
    el.querySelectorAll('.publish-legal').forEach(b => b.addEventListener('click', async () => {
        await API.patch('/admin/legal/' + b.dataset.id + '/publish');
        Toast.success('Veroeffentlicht!'); Router.navigate('/admin/legal');
    }));

    document.getElementById('legal-wizard-btn').addEventListener('click', () => openLegalWizard());

    document.getElementById('avv-open')?.addEventListener('click', async () => {
        const btn = document.getElementById('avv-open');
        btn.disabled = true; btn.textContent = '⏳ Lade…';
        try {
            const token = (typeof State !== 'undefined' && State.token) || localStorage.getItem('gl_token') || '';
            const res = await fetch('/api/v1/admin/legal/avv-view', {
                headers: { 'Authorization': 'Bearer ' + token, 'Accept': 'text/html' },
                credentials: 'include',
            });
            if (!res.ok) throw new Error('HTTP ' + res.status);
            const html = await res.text();
            const blob = new Blob([html], { type: 'text/html;charset=utf-8' });
            const url = URL.createObjectURL(blob);
            const win = window.open(url, '_blank');
            if (!win) Toast.error('Popup blockiert — bitte erlaube Popups');
            setTimeout(() => URL.revokeObjectURL(url), 60000);
        } catch (e) {
            Toast.error('Fehler: ' + (e?.message || e));
        } finally {
            btn.disabled = false; btn.textContent = '📄 AVV öffnen';
        }
    });
}

function openLegalEditor(type, wpPages, pfPages) {
    const t = LEGAL_TYPES.find(x => x.id === type);
    const page = wpPages.find(p => p.page_type === type) || pfPages.find(p => p.page_type === type);

    const { close } = createModal(t.icon + ' ' + t.label + ' bearbeiten', '700px', `
        <div class="form-group"><label class="form-label">Titel</label>
            <input class="form-input" id="le-title" value="${H.esc(page?.title || t.label)}"></div>
        <div class="form-group"><label class="form-label">Version</label>
            <input class="form-input" id="le-version" value="${H.esc(page?.version || '1.0')}" placeholder="z.B. 1.0"></div>
        <div class="form-group"><label class="form-label">Inhalt (HTML)</label>
            <textarea class="form-input" id="le-content" rows="14" style="font-family:monospace;font-size:13px;">${H.esc(page?.content || '')}</textarea></div>
        <div class="flex gap-2 mt-4">
            <button class="btn btn-primary flex-1" id="le-save">💾 Speichern</button>
            <button class="btn btn-success" id="le-publish">📡 Speichern & Veroeffentlichen</button>
        </div>
    `);

    const save = async (publish) => {
        const payload = {
            page_type: type,
            title: document.getElementById('le-title').value.trim(),
            content: document.getElementById('le-content').value,
            version: document.getElementById('le-version').value.trim() || '1.0',
        };
        if (!payload.title || !payload.content) { Toast.error('Titel und Inhalt erforderlich'); return; }
        const res = await API.post('/admin/legal', payload);
        if (res) {
            if (publish && res?.id) await API.patch('/admin/legal/' + res.id + '/publish');
            Toast.success(publish ? 'Gespeichert & veroeffentlicht!' : 'Gespeichert!');
            close(); Router.navigate('/admin/legal');
        }
    };
    document.getElementById('le-save').addEventListener('click', () => save(false));
    document.getElementById('le-publish').addEventListener('click', () => save(true));
}

function openLegalWizard() {
    let selectedType = '';
    const wizardTypes = LEGAL_TYPES.filter(t => !t.readonly);
    const { close } = createModal('🤖 KI-Rechtstext-Assistent', '640px', `
        <div id="lw-step1">
            <div style="background:#FEF3C7;border:1px solid #F59E0B;border-radius:8px;padding:14px;margin-bottom:20px;">
                <div style="font-weight:600;margin-bottom:4px;">⚠️ Wichtiger Hinweis</div>
                <div style="font-size:13px;line-height:1.5;">Die generierten Texte sind <strong>Entwuerfe</strong> und ersetzen keine anwaltliche Beratung. Bitte lasse alle Texte vor Veroeffentlichung von einem Rechtsanwalt pruefen.</div>
            </div>
            <p class="text-muted mb-3" style="font-size:14px;">Welchen Rechtstext moechtest du generieren?</p>
            <div style="display:grid;grid-template-columns:1fr 1fr;gap:10px;" id="lw-type-grid">
                ${wizardTypes.map(t => `<button class="card lw-type-btn" data-type="${t.id}" style="cursor:pointer;padding:16px;text-align:center;border:2px solid var(--border);transition:all .2s;">
                    <div style="font-size:28px;margin-bottom:6px;">${t.icon}</div>
                    <div class="font-semibold">${t.label}</div>
                    <div class="text-sm text-muted">${t.desc}</div>
                </button>`).join('')}
            </div>
        </div>
        <div id="lw-step2" class="hidden">
            <h3 style="margin-bottom:16px;">📝 Firmendaten eingeben</h3>
            <div class="form-row"><div class="form-group"><label class="form-label">Firmenname *</label>
                <input class="form-input" id="lw-company" placeholder="Meine Firma GmbH"></div>
            <div class="form-group"><label class="form-label">Inhaber *</label>
                <input class="form-input" id="lw-owner" placeholder="Max Mustermann"></div></div>
            <div class="form-group"><label class="form-label">Adresse *</label>
                <input class="form-input" id="lw-address" placeholder="Musterstr. 1, 12345 Berlin"></div>
            <div class="form-row"><div class="form-group"><label class="form-label">E-Mail *</label>
                <input class="form-input" type="email" id="lw-email" placeholder="info@firma.de"></div>
            <div class="form-group"><label class="form-label">Telefon</label>
                <input class="form-input" id="lw-phone" placeholder="+49 30 123456"></div></div>
            <div class="form-row"><div class="form-group"><label class="form-label">USt-IdNr.</label>
                <input class="form-input" id="lw-ustid" placeholder="DE123456789"></div>
            <div class="form-group"><label class="form-label">Registereintrag</label>
                <input class="form-input" id="lw-register" placeholder="HRB 12345, AG Berlin"></div></div>
            <div class="form-group"><label class="form-label">Webseite</label>
                <input class="form-input" id="lw-website" placeholder="https://www.deinedomain.de"></div>
            <div id="lw-extra-fields"></div>
            <div style="background:#FEF2F2;border:1px solid #EF4444;border-radius:8px;padding:14px;margin:16px 0;">
                <label style="display:flex;align-items:flex-start;gap:10px;cursor:pointer;">
                    <input type="checkbox" id="lw-disclaimer" style="width:20px;height:20px;margin-top:2px;accent-color:#EF4444;flex-shrink:0;">
                    <span style="font-size:13px;line-height:1.5;">${DISCLAIMER_TEXT}</span>
                </label>
            </div>
            <div class="flex gap-2">
                <button class="btn btn-secondary" id="lw-back">← Zurueck</button>
                <button class="btn btn-primary flex-1" id="lw-generate" disabled style="opacity:0.5;">🤖 Text generieren</button>
            </div>
        </div>
        <div id="lw-step3" class="hidden">
            <div class="flex justify-between items-center mb-3">
                <h3 style="margin:0;">📄 Generierter Entwurf</h3>
                <span class="badge badge-warning">⚠️ Anwalt pruefen lassen!</span>
            </div>
            <div id="lw-preview" style="border:1px solid var(--border);border-radius:8px;padding:16px;max-height:400px;overflow-y:auto;background:var(--bg-secondary);font-size:14px;line-height:1.6;"></div>
            <div class="flex gap-2 mt-4">
                <button class="btn btn-secondary" id="lw-regenerate">🔄 Neu</button>
                <button class="btn btn-primary flex-1" id="lw-save-draft">💾 Als Entwurf speichern</button>
            </div>
        </div>
    `);

    document.getElementById('lw-type-grid').addEventListener('click', (e) => {
        const btn = e.target.closest('.lw-type-btn');
        if (!btn) return;
        selectedType = btn.dataset.type;
        document.getElementById('lw-step1').classList.add('hidden');
        document.getElementById('lw-step2').classList.remove('hidden');
        const extra = document.getElementById('lw-extra-fields');
        if (selectedType === 'datenschutz') {
            extra.innerHTML = '<div class="form-group"><label class="form-label">Genutzte Dienste</label><input class="form-input" id="lw-services" value="Kontaktformular, Newsletter, KI-Chat, Cookies, Stripe"></div>';
        } else if (selectedType === 'agb') {
            extra.innerHTML = '<div class="form-group"><label class="form-label">Produkte</label><input class="form-input" id="lw-products" value="Digitale Produkte, Online-Kurse, Community, KI-Coaching"></div>';
        } else extra.innerHTML = '';
    });

    document.getElementById('lw-disclaimer').addEventListener('change', function() {
        const btn = document.getElementById('lw-generate');
        if (btn) { btn.disabled = !this.checked; btn.style.opacity = this.checked ? '1' : '0.5'; }
    });

    document.getElementById('lw-back').addEventListener('click', () => {
        document.getElementById('lw-step2').classList.add('hidden');
        document.getElementById('lw-step1').classList.remove('hidden');
    });

    document.getElementById('lw-generate').addEventListener('click', async () => {
        if (!document.getElementById('lw-disclaimer').checked) { Toast.error('Bitte Disclaimer akzeptieren'); return; }
        const company = document.getElementById('lw-company').value.trim();
        const owner = document.getElementById('lw-owner').value.trim();
        const address = document.getElementById('lw-address').value.trim();
        const email = document.getElementById('lw-email').value.trim();
        if (!company || !owner || !address || !email) { Toast.error('Bitte alle Pflichtfelder ausfuellen'); return; }

        await API.post('/admin/legal/disclaimer', { page_type: selectedType, disclaimer_text: DISCLAIMER_TEXT });

        const btn = document.getElementById('lw-generate');
        btn.disabled = true; btn.innerHTML = '<span class="spinner-sm"></span> KI generiert...';

        const res = await API.post('/admin/legal/generate', {
            page_type: selectedType, company_name: company, owner_name: owner, address, email,
            phone: document.getElementById('lw-phone').value.trim(),
            ust_id: document.getElementById('lw-ustid').value.trim(),
            register_entry: document.getElementById('lw-register').value.trim(),
            website: document.getElementById('lw-website').value.trim(),
            services: document.getElementById('lw-services')?.value || '',
            product_type: document.getElementById('lw-products')?.value || '',
        });
        btn.disabled = false; btn.innerHTML = '🤖 Text generieren';
        if (!res?.content) { Toast.error('Generierung fehlgeschlagen'); return; }

        document.getElementById('lw-step2').classList.add('hidden');
        document.getElementById('lw-step3').classList.remove('hidden');
        document.getElementById('lw-preview').innerHTML = res.content;

        document.getElementById('lw-save-draft').onclick = async () => {
            const t = LEGAL_TYPES.find(x => x.id === selectedType);
            const saveRes = await API.post('/admin/legal', {
                page_type: selectedType, title: t.label, content: res.content, version: '1.0-ki-entwurf',
            });
            if (saveRes) { Toast.success('Als Entwurf gespeichert!'); close(); Router.navigate('/admin/legal'); }
        };
    });

    document.getElementById('lw-regenerate').addEventListener('click', () => {
        document.getElementById('lw-step3').classList.add('hidden');
        document.getElementById('lw-step2').classList.remove('hidden');
    });
}

// Route — wird NACH admin-pages.js geladen, ueberschreibt ggf. Default
Router.add('/admin/legal', PageAdminLegalV2, { auth: true, admin: true });
