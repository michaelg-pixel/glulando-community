/**
 * glulando — Admin Legal Page v1.0
 * Route: /admin/legal
 * Zeigt:
 * - AVV-Download (PDF)
 * - Signierungs-Historie (contracts + consent_log)
 * - Aktueller Vertragsstatus
 */
(function () {
    async function PageAdminLegal(_, el) {
        if (typeof Layout !== 'undefined' && Layout.setTitle) Layout.setTitle('Rechtliches & Verträge');

        el.innerHTML = `
            <h1 class="page-title">📄 Rechtliches &amp; Verträge</h1>
            <div class="card mb-4" style="border-left:4px solid #1E40AF;">
                <div class="card-body">
                    <div style="font-size:14px;color:#1e293b;line-height:1.6;">
                        <strong>Auftragsverarbeitungsvertrag (AVV) nach Art. 28 DSGVO</strong><br>
                        Als Betreiber einer Community auf Glulando verarbeiten wir personenbezogene Daten deiner Mitglieder in deinem Auftrag. 
                        Der AVV regelt die Rechte und Pflichten beider Seiten und ist gesetzlich verpflichtend, sobald du Mitgliederdaten über unsere Plattform verwaltest (Push, E-Mail, KI-Coach, Kurse, Community).
                    </div>
                </div>
            </div>
            <div id="leg-body"><div class="skeleton" style="height:300px"></div></div>
        `;

        const body = document.getElementById('leg-body');
        const esc = (s) => String(s ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'})[c]);
        const fmt = (iso) => {
            if (!iso) return '—';
            try { return new Date(String(iso).replace(' ','T')).toLocaleString('de-DE'); } catch(e) { return iso; }
        };
        const typeLabel = (t) => ({ tos: 'AGB / Nutzungsbedingungen', data_processing: 'AVV (Art. 28 DSGVO)', service_agreement: 'Servicevertrag' }[t] || t);

        let data;
        try { data = await API.get('/admin/legal/status'); }
        catch (e) {
            body.innerHTML = `<div class="empty-state"><div class="icon">⚠️</div><h3>Fehler beim Laden</h3><div class="text-sm text-muted">${esc(e?.message || e)}</div></div>`;
            return;
        }

        const contracts = data?.contracts || [];
        const hasAVV = contracts.some(c => c.type === 'data_processing');
        const avvConsent = data?.avv_consent;

        const statusBadge = hasAVV
            ? '<span class="badge badge-success">✓ AVV signiert</span>'
            : '<span class="badge" style="background:#fef3c7;color:#92400e;">⚠️ AVV offen</span>';

        body.innerHTML = `
            <div class="grid-2">
                <div class="card">
                    <div class="card-header"><h3>📥 AVV herunterladen</h3></div>
                    <div class="card-body">
                        <p class="text-sm text-muted" style="margin-bottom:16px;">Lade den aktuellen AVV als PDF herunter. Du kannst ihn in deinen Unterlagen archivieren. Die Signierung ist bereits mit deinem Signup erfolgt.</p>
                        <div style="display:flex;gap:8px;flex-wrap:wrap;">
                            <a href="/assets/legal/avv-v1.0.pdf" target="_blank" rel="noopener" class="btn btn-primary">📄 AVV als PDF (v1.0)</a>
                            <a href="/api/v1/legal/avv" target="_blank" rel="noopener" class="btn btn-secondary">🌐 AVV als Webseite</a>
                        </div>
                        <div class="text-xs text-muted mt-3">Stand: Version 1.0 · Bei Änderungen informieren wir dich 14 Tage im Voraus.</div>
                    </div>
                </div>
                <div class="card">
                    <div class="card-header"><h3>Dein Vertragsstatus</h3></div>
                    <div class="card-body">
                        <div style="display:grid;gap:10px;font-size:14px;">
                            <div class="flex justify-between"><span class="text-muted">Status</span>${statusBadge}</div>
                            <div class="flex justify-between"><span class="text-muted">Kunde</span><strong>${esc(data?.tenant?.name || '—')}</strong></div>
                            <div class="flex justify-between"><span class="text-muted">Akzeptiert am</span><span>${fmt(data?.tenant?.tos_accepted_at || avvConsent?.created_at)}</span></div>
                            <div class="flex justify-between"><span class="text-muted">AVV-Version</span><span>${esc(avvConsent?.version || data?.tenant?.tos_version || '1.0')}</span></div>
                            ${avvConsent ? `<div class="flex justify-between"><span class="text-muted">IP-Adresse</span><span style="font-family:monospace;font-size:12px;">${esc(avvConsent.ip_address || '—')}</span></div>` : ''}
                        </div>
                    </div>
                </div>
            </div>

            <div class="card mt-4">
                <div class="card-header"><h3>📋 Signierungs-Historie</h3></div>
                <div class="card-body" style="padding:0;">
                    ${contracts.length === 0 ? `
                        <div style="padding:24px;text-align:center;color:var(--text-muted);">
                            Keine Verträge bisher signiert.<br>
                            <span class="text-xs">Falls du bereits registriert bist und diesen Status siehst, kontaktiere bitte <a href="mailto:datenschutz@glulando.de">datenschutz@glulando.de</a>.</span>
                        </div>
                    ` : `
                        <div class="table-wrap"><table>
                            <thead><tr><th>Typ</th><th>Version</th><th>Signiert am</th><th>IP-Adresse</th><th></th></tr></thead>
                            <tbody>
                                ${contracts.map(c => `<tr>
                                    <td><strong>${esc(typeLabel(c.type))}</strong></td>
                                    <td><span class="badge badge-neutral">v${esc(c.version || '1.0')}</span></td>
                                    <td class="text-sm">${fmt(c.signed_at || c.created_at)}</td>
                                    <td class="text-sm" style="font-family:monospace;color:var(--text-muted);">${esc(c.ip_address || '—')}</td>
                                    <td>${c.pdf_url ? `<a href="${esc(c.pdf_url)}" target="_blank" class="btn btn-ghost btn-sm">📥</a>` : ''}</td>
                                </tr>`).join('')}
                            </tbody>
                        </table></div>
                    `}
                </div>
            </div>

            <div class="card mt-4" style="border-left:4px solid #8B5CF6;">
                <div class="card-body">
                    <div style="font-size:13px;color:#475569;line-height:1.6;">
                        <strong>💡 Wichtig für dich als Coach/Admin:</strong><br>
                        Du bist <strong>datenschutzrechtlich Verantwortlicher</strong> deiner Mitglieder (Art. 4 Nr. 7 DSGVO). 
                        Das heißt: Du brauchst zusätzlich eine eigene <strong>Datenschutzerklärung</strong> auf deiner Community 
                        (${esc((data?.tenant?.name || '').toLowerCase().replace(/\s+/g,'-') || 'deine')}.glulando.de) und musst deine Mitglieder über 
                        die Verarbeitung aufklären. Der AVV regelt nur unser Verhältnis zu dir — nicht deines zu deinen Mitgliedern.<br><br>
                        Bei Fragen: <a href="mailto:datenschutz@glulando.de">datenschutz@glulando.de</a>
                    </div>
                </div>
            </div>
        `;
    }

    if (typeof Router !== 'undefined') {
        Router.add('/admin/legal', PageAdminLegal, { auth: true, admin: true });
        console.log('[admin-legal v1.0] Route /admin/legal registered');
    }
})();
