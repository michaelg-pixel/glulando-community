/**
 * glulando — Admin Legal Page v1.1
 * v1.1: AVV-Button öffnet dynamisches HTML (statt statisches PDF)
 *       → User kann via Browser-Print als PDF speichern (Ctrl+P)
 * Route: /admin/legal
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
                        Der AVV regelt die Rechte und Pflichten beider Seiten und ist gesetzlich verpflichtend, sobald du Mitgliederdaten über die Plattform verwaltest (Push, E-Mail, KI-Coach, Kurse, Community).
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

        // JWT aus State holen für authentifiziertes Öffnen
        const token = (typeof State !== 'undefined' && State.token) || localStorage.getItem('gl_token') || '';
        const viewUrl = '/api/v1/admin/legal/avv-view';

        body.innerHTML = `
            <div class="grid-2">
                <div class="card">
                    <div class="card-header"><h3>📥 Dein AVV anzeigen &amp; speichern</h3></div>
                    <div class="card-body">
                        <p class="text-sm text-muted" style="margin-bottom:16px;">Der AVV wird dynamisch mit deinen Daten generiert. Zum Speichern als PDF einfach im geöffneten Tab <strong>Strg+P</strong> (bzw. ⌘+P) drücken und „Als PDF speichern" wählen.</p>
                        <div style="display:flex;gap:8px;flex-wrap:wrap;">
                            <button class="btn btn-primary" id="leg-open-avv">📄 AVV öffnen (HTML/PDF)</button>
                            <a href="/api/v1/legal/avv" target="_blank" rel="noopener" class="btn btn-secondary">🌐 Öffentliche AVV-Seite</a>
                        </div>
                        <div class="text-xs text-muted mt-3">Version 1.0 · Bei Änderungen informieren wir dich 14 Tage im Voraus.</div>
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
                            <span class="text-xs">Bei Fragen: <a href="mailto:datenschutz@glulando.de">datenschutz@glulando.de</a></span>
                        </div>
                    ` : `
                        <div class="table-wrap"><table>
                            <thead><tr><th>Typ</th><th>Version</th><th>Signiert am</th><th>IP-Adresse</th></tr></thead>
                            <tbody>
                                ${contracts.map(c => `<tr>
                                    <td><strong>${esc(typeLabel(c.type))}</strong></td>
                                    <td><span class="badge badge-neutral">v${esc(c.version || '1.0')}</span></td>
                                    <td class="text-sm">${fmt(c.signed_at || c.created_at)}</td>
                                    <td class="text-sm" style="font-family:monospace;color:var(--text-muted);">${esc(c.ip_address || '—')}</td>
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
                        Du bist <strong>datenschutzrechtlich Verantwortlicher</strong> deiner Mitglieder (Art. 4 Nr. 7 DSGVO). Das heißt: Du brauchst zusätzlich eine eigene <strong>Datenschutzerklärung</strong> auf deiner Community (${esc(data?.tenant?.name || '')}). Der AVV regelt nur das Verhältnis Glulando ↔ dich.<br><br>
                        Bei Fragen: <a href="mailto:datenschutz@glulando.de">datenschutz@glulando.de</a>
                    </div>
                </div>
            </div>
        `;

        // AVV in neuem Tab öffnen — via Fetch mit Auth-Header, dann Blob öffnen
        document.getElementById('leg-open-avv')?.addEventListener('click', async () => {
            const btn = document.getElementById('leg-open-avv');
            btn.disabled = true; btn.textContent = '⏳ Lade AVV…';
            try {
                const res = await fetch(viewUrl, {
                    headers: { 'Authorization': 'Bearer ' + token, 'Accept': 'text/html' },
                    credentials: 'include'
                });
                if (!res.ok) throw new Error('HTTP ' + res.status);
                const html = await res.text();
                const blob = new Blob([html], { type: 'text/html;charset=utf-8' });
                const url = URL.createObjectURL(blob);
                const win = window.open(url, '_blank');
                if (!win) { Toast.error('Popup blockiert — bitte erlaube Popups für diese Seite.'); return; }
                setTimeout(() => URL.revokeObjectURL(url), 60000);
            } catch (e) {
                console.error('[admin-legal]', e);
                Toast.error('Fehler beim Laden: ' + (e?.message || e));
            } finally {
                btn.disabled = false; btn.textContent = '📄 AVV öffnen (HTML/PDF)';
            }
        });
    }

    if (typeof Router !== 'undefined') {
        Router.add('/admin/legal', PageAdminLegal, { auth: true, admin: true });
        console.log('[admin-legal v1.1] Route /admin/legal registered');
    }
})();
