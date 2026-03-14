/**
 * member-telephony-consent.js — DSGVO Telefonie-Einwilligungen v1.0
 * Member verwaltet granulare Consent-Einstellungen unter Profil > Datenschutz
 */

window.MemberTelephonyConsent = (() => {
    const API = '/api/v1/telephony';
    const CONSENT_TYPES = [
        { key: 'inbound_calls',           label: 'KI-Coach anrufen',              desc: 'Du kannst den KI-Coach per Telefon erreichen.' },
        { key: 'outbound_reminder',       label: 'Termin-Erinnerungen',           desc: 'Automatische Anrufe vor gebuchten Terminen.' },
        { key: 'outbound_followup',       label: 'Follow-Up Anrufe',              desc: 'Nachfass-Anrufe nach Webinaren oder Kursen.' },
        { key: 'outbound_sales',          label: 'Angebots-Anrufe',               desc: 'KI informiert dich über passende Angebote.' },
        { key: 'outbound_accountability', label: 'Accountability-Anrufe',         desc: 'Tägliche Motivations-Anrufe für deine Ziele.' },
        { key: 'call_recording',          label: 'Anrufe aufzeichnen',            desc: 'Gespräche werden gespeichert für deine Übersicht.' },
        { key: 'call_transcript',         label: 'Transkripte erstellen',         desc: 'Gesprächs-Zusammenfassungen nach jedem Anruf.' },
    ];

    async function api(method, path, body) {
        const opts = { method, headers: { 'Content-Type': 'application/json' } };
        const token = localStorage.getItem('token');
        if (token) opts.headers['Authorization'] = 'Bearer ' + token;
        if (body) opts.body = JSON.stringify(body);
        const r = await fetch(API + path, opts);
        return r.json();
    }

    async function render(containerId) {
        const el = document.getElementById(containerId);
        if (!el) return;

        el.innerHTML = `<div class="tc-loading" style="text-align:center;padding:2rem;">
            <div class="spinner"></div><p>Lade Einstellungen…</p></div>`;

        const res = await api('GET', '/consents');
        const consents = res?.data?.consents || [];
        const map = {};
        consents.forEach(c => { map[c.consent_type] = !!c.granted; });

        el.innerHTML = `
        <div class="tc-container">
            <div class="tc-header">
                <h3>📞 KI-Telefonie — Datenschutz</h3>
                <p class="tc-subtitle">Verwalte hier, wofür die KI dich anrufen darf. Du kannst jede Einwilligung jederzeit widerrufen.</p>
            </div>
            <div class="tc-list">${CONSENT_TYPES.map(t => `
                <label class="tc-item ${map[t.key] ? 'tc-active' : ''}" data-type="${t.key}">
                    <div class="tc-info">
                        <span class="tc-label">${t.label}</span>
                        <span class="tc-desc">${t.desc}</span>
                    </div>
                    <div class="tc-toggle">
                        <input type="checkbox" ${map[t.key] ? 'checked' : ''} data-consent="${t.key}">
                        <span class="tc-slider"></span>
                    </div>
                </label>`).join('')}
            </div>
            <div class="tc-footer">
                <button class="tc-btn-delete" id="tcDeleteData">🗑 Alle Telefonie-Daten löschen</button>
                <p class="tc-legal">Rechtsgrundlage: Art. 6 Abs. 1 lit. a DSGVO. Widerruf jederzeit möglich.</p>
            </div>
        </div>`;

        // Toggle-Handler
        el.querySelectorAll('input[data-consent]').forEach(input => {
            input.addEventListener('change', async (e) => {
                const type = e.target.dataset.consent;
                const granted = e.target.checked;
                const item = e.target.closest('.tc-item');
                item.classList.toggle('tc-active', granted);
                const r = await api('POST', '/consents', { consent_type: type, granted });
                if (!r?.data && !r?.message?.includes('erteilt') && !r?.message?.includes('widerrufen')) {
                    e.target.checked = !granted;
                    item.classList.toggle('tc-active', !granted);
                    showToast('Fehler beim Speichern', 'error');
                } else {
                    showToast(granted ? 'Einwilligung erteilt' : 'Einwilligung widerrufen', 'success');
                }
            });
        });

        // Lösch-Button
        document.getElementById('tcDeleteData')?.addEventListener('click', async () => {
            if (!confirm('Alle Transkripte und Aufnahmen deiner KI-Anrufe werden unwiderruflich gelöscht. Fortfahren?')) return;
            const r = await api('POST', '/delete-data', { scope: 'all_data' });
            showToast(r?.message || 'Daten gelöscht', 'success');
        });
    }

    function showToast(msg, type) {
        if (window.showNotification) { window.showNotification(msg, type); return; }
        const t = document.createElement('div');
        t.className = `tc-toast tc-toast-${type}`;
        t.textContent = msg;
        document.body.appendChild(t);
        setTimeout(() => t.remove(), 3000);
    }

    function injectStyles() {
        if (document.getElementById('tc-styles')) return;
        const s = document.createElement('style');
        s.id = 'tc-styles';
        s.textContent = `
        .tc-container{max-width:600px;margin:0 auto}
        .tc-header h3{margin:0 0 .25rem;font-size:1.2rem}
        .tc-subtitle{color:var(--text-secondary,#666);font-size:.85rem;margin:0 0 1.25rem}
        .tc-list{display:flex;flex-direction:column;gap:.5rem}
        .tc-item{display:flex;align-items:center;justify-content:space-between;padding:.85rem 1rem;
            background:var(--bg-card,#fff);border:1px solid var(--border,#e2e8f0);border-radius:10px;
            cursor:pointer;transition:all .2s}
        .tc-item:hover{border-color:var(--primary,#6366f1)}
        .tc-item.tc-active{border-color:var(--primary,#6366f1);background:var(--primary-light,#eef2ff)}
        .tc-info{display:flex;flex-direction:column;gap:2px;flex:1;min-width:0}
        .tc-label{font-weight:600;font-size:.9rem;color:var(--text-primary,#1a1a2e)}
        .tc-desc{font-size:.78rem;color:var(--text-secondary,#666);white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
        .tc-toggle{position:relative;width:44px;height:24px;flex-shrink:0;margin-left:.75rem}
        .tc-toggle input{opacity:0;width:0;height:0}
        .tc-slider{position:absolute;inset:0;background:#ccc;border-radius:12px;transition:.2s}
        .tc-slider::before{content:'';position:absolute;width:18px;height:18px;left:3px;top:3px;
            background:#fff;border-radius:50%;transition:.2s}
        .tc-toggle input:checked+.tc-slider{background:var(--primary,#6366f1)}
        .tc-toggle input:checked+.tc-slider::before{transform:translateX(20px)}
        .tc-footer{margin-top:1.5rem;text-align:center}
        .tc-btn-delete{background:none;border:1px solid #ef4444;color:#ef4444;padding:.5rem 1.25rem;
            border-radius:8px;cursor:pointer;font-size:.85rem;transition:.2s}
        .tc-btn-delete:hover{background:#fef2f2}
        .tc-legal{font-size:.72rem;color:var(--text-tertiary,#999);margin-top:.75rem}
        .tc-toast{position:fixed;bottom:1.5rem;left:50%;transform:translateX(-50%);padding:.6rem 1.25rem;
            border-radius:8px;font-size:.85rem;z-index:9999;animation:tcFade .3s}
        .tc-toast-success{background:#10b981;color:#fff}
        .tc-toast-error{background:#ef4444;color:#fff}
        @keyframes tcFade{from{opacity:0;transform:translateX(-50%) translateY(10px)}to{opacity:1;transform:translateX(-50%) translateY(0)}}
        @media(max-width:480px){.tc-desc{white-space:normal}.tc-item{padding:.7rem .75rem}}
        `;
        document.head.appendChild(s);
    }

    return {
        init(containerId = 'telephony-consent-panel') {
            injectStyles();
            render(containerId);
        }
    };
})();
