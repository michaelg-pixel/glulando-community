/**
 * glulando SPA — Member Referral v2.0
 * v2.0: + KI-Textgenerator, QR-Code, WhatsApp/Share-Buttons
 */

async function PageMemberReferral(_, el) {
    Layout.setTitle('Weiterempfehlen');
    el.innerHTML = '<div class="skeleton" style="height:400px"></div>';

    const data = await API.get('/referral/my');
    if (!data) return;

    if (!data.enabled) {
        el.innerHTML = `<div class="empty-state" style="padding:60px 20px;">
            <div class="icon" style="font-size:48px;">&#x1F517;</div>
            <h3>Referral-Programm nicht verf&uuml;gbar</h3>
            <p class="text-muted">${H.esc(data.message || 'Das Referral-Programm ist aktuell nicht aktiv.')}</p>
        </div>`;
        return;
    }

    const s = data.stats;
    const link = data.referral_link;
    const hasCredits = data.reward_per_referral > 0;
    const hasXp = data.xp_per_referral > 0;
    let rewardLabel = '';
    if (hasCredits && hasXp) rewardLabel = `<strong>&#x1F48E; ${data.reward_per_referral} Credits</strong> + <strong>&#x1FA99; ${data.xp_per_referral} XP</strong>`;
    else if (hasCredits) rewardLabel = `<strong>&#x1F48E; ${data.reward_per_referral} Credits</strong>`;
    else if (hasXp) rewardLabel = `<strong>&#x1FA99; ${data.xp_per_referral} XP</strong>`;

    const waText = encodeURIComponent(`Hey! Schau mal rein: ${link}`);
    const qrSrc = `https://api.qrserver.com/v1/create-qr-code/?size=180x180&data=${encodeURIComponent(link)}`;

    el.innerHTML = `
    <h1 class="page-title">&#x1F517; Freunde einladen</h1>
    ${data.welcome_text ? `<p class="text-muted mb-4" style="max-width:600px;">${H.esc(data.welcome_text)}</p>` : ''}

    <div class="card mb-4" style="background:linear-gradient(135deg,var(--primary),var(--primary-dark,#5b21b6));color:#fff;border:none;">
        <div class="card-body" style="padding:24px 20px;">
            <div style="font-size:13px;opacity:0.85;margin-bottom:8px;">Dein pers&ouml;nlicher Einladungslink</div>
            <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;">
                <input id="ref-link" readonly value="${H.esc(link)}" style="background:rgba(255,255,255,0.15);border:1px solid rgba(255,255,255,0.3);color:#fff;padding:10px 14px;border-radius:8px;font-size:13px;min-width:0;flex:1;">
                <button id="ref-copy" class="btn" style="background:rgba(255,255,255,0.2);color:#fff;border:1px solid rgba(255,255,255,0.3);white-space:nowrap;">&#x1F4CB; Kopieren</button>
            </div>
            <div style="display:flex;gap:8px;margin-top:10px;flex-wrap:wrap;">
                <a href="https://wa.me/?text=${waText}" target="_blank" class="btn btn-sm" style="background:#25D366;color:#fff;border:none;text-decoration:none;">&#x1F4F1; WhatsApp</a>
                <button id="ref-share" class="btn btn-sm" style="background:rgba(255,255,255,0.15);color:#fff;border:1px solid rgba(255,255,255,0.3);">&#x1F4E4; Teilen</button>
                <button id="ref-qr-toggle" class="btn btn-sm" style="background:rgba(255,255,255,0.15);color:#fff;border:1px solid rgba(255,255,255,0.3);">&#x1F4F7; QR-Code</button>
            </div>
            ${rewardLabel ? `<div style="font-size:12px;opacity:0.7;margin-top:10px;">Pro Einladung: ${rewardLabel}</div>` : ''}
        </div>
    </div>

    <div id="ref-qr-panel" style="display:none;margin-bottom:16px;">
        <div class="card"><div class="card-body" style="text-align:center;padding:20px;">
            <p class="text-sm text-muted mb-3">QR-Code zum Teilen</p>
            <img src="${qrSrc}" alt="QR-Code" style="border-radius:8px;border:4px solid var(--bg-secondary);">
            <div class="mt-3"><a href="${qrSrc}" download="referral-qr.png" class="btn btn-sm btn-outline">&#x2B07;&#xFE0F; Als PNG herunterladen</a></div>
        </div></div>
    </div>

    <div class="kpi-grid mb-4">
        <div class="card kpi-card"><div class="kpi-label">Klicks</div><div class="kpi-value">${s.total_clicks}</div></div>
        <div class="card kpi-card"><div class="kpi-label">Einladungen</div><div class="kpi-value">${s.total_referrals}</div></div>
        <div class="card kpi-card"><div class="kpi-label">XP verdient</div><div class="kpi-value" style="color:var(--success);">&#x1FA99; ${s.credits_earned}</div></div>
    </div>

    <div class="card mb-4"><div class="card-body">
        <div class="flex items-center justify-between mb-3">
            <h3 style="margin:0;">&#x1F916; KI-Einladungstexte</h3>
            <button id="ref-ki-btn" class="btn btn-sm btn-primary">Texte generieren</button>
        </div>
        <p class="text-sm text-muted mb-0" id="ref-ki-hint">Die KI erstellt 3 pers&ouml;nliche Einladungstexte f&uuml;r WhatsApp, Instagram &amp; mehr &mdash; inkl. deinem Link.</p>
        <div id="ref-ki-result" style="display:none;margin-top:12px;"></div>
    </div></div>

    <div class="card mb-4"><div class="card-body">
        <h3 class="mb-3">So funktioniert&#x2019;s</h3>
        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(160px,1fr));gap:12px;">
            <div style="text-align:center;padding:12px;"><div style="font-size:28px;margin-bottom:6px;">1&#xFE0F;&#x20E3;</div><div class="font-semibold mb-1">Link teilen</div><div class="text-sm text-muted">Kopiere deinen Link oder nutze WhatsApp/QR-Code</div></div>
            <div style="text-align:center;padding:12px;"><div style="font-size:28px;margin-bottom:6px;">2&#xFE0F;&#x20E3;</div><div class="font-semibold mb-1">Freund registriert sich</div><div class="text-sm text-muted">Dein Freund meldet sich &uuml;ber deinen Link an</div></div>
            <div style="text-align:center;padding:12px;"><div style="font-size:28px;margin-bottom:6px;">3&#xFE0F;&#x20E3;</div><div class="font-semibold mb-1">Belohnung kassieren</div><div class="text-sm text-muted">Sobald dein Freund beitritt, bekommst du deine Belohnung</div></div>
        </div>
    </div></div>

    ${data.recent_rewards?.length ? `
    <div class="card"><div class="card-body">
        <h3 class="mb-3">Letzte Einladungen</h3>
        <div class="table-wrap"><table>
            <thead><tr><th>Datum</th><th>Eingeladener</th><th style="text-align:right;">Belohnung</th><th>Status</th></tr></thead>
            <tbody>${data.recent_rewards.map(r => `<tr>
                <td class="text-sm">${H.formatDate(r.created_at)}</td>
                <td>${H.esc(r.referred_name || 'Unbekannt')}</td>
                <td style="text-align:right;font-weight:700;">&#x1FA99; ${r.credits_granted}</td>
                <td><span class="badge badge-${r.status === 'granted' ? 'success' : r.status === 'blocked' ? 'danger' : 'warning'}">${r.status === 'granted' ? '&#x2705; Gutgeschrieben' : r.status === 'blocked' ? '&#x274C; Blockiert' : '&#x23F3; Pr&uuml;fung'}</span></td>
            </tr>`).join('')}</tbody>
        </table></div>
    </div></div>` : ''}`;

    // Copy
    document.getElementById('ref-copy').addEventListener('click', () => {
        navigator.clipboard.writeText(link).then(() => {
            Toast.success('Link kopiert!');
            const btn = document.getElementById('ref-copy');
            btn.textContent = '\u2705 Kopiert!';
            setTimeout(() => { btn.textContent = '\uD83D\uDCCB Kopieren'; }, 2000);
        }).catch(() => { document.getElementById('ref-link').select(); document.execCommand('copy'); Toast.success('Link kopiert!'); });
    });

    // Native Share
    document.getElementById('ref-share').addEventListener('click', () => {
        if (navigator.share) { navigator.share({ title: 'Einladung', text: 'Schau mal rein!', url: link }); }
        else { navigator.clipboard.writeText(link); Toast.success('Link kopiert!'); }
    });

    // QR Toggle
    document.getElementById('ref-qr-toggle').addEventListener('click', () => {
        const p = document.getElementById('ref-qr-panel');
        p.style.display = p.style.display === 'none' ? 'block' : 'none';
    });

    // KI-Text Generator
    document.getElementById('ref-ki-btn').addEventListener('click', async () => {
        const btn = document.getElementById('ref-ki-btn');
        const result = document.getElementById('ref-ki-result');
        const hint = document.getElementById('ref-ki-hint');
        btn.disabled = true; btn.innerHTML = '<span class="spinner-sm"></span> KI denkt...';
        hint.style.display = 'none';
        result.style.display = 'none';

        const d = await API.post('/referral/ai-text', {});
        btn.disabled = false; btn.textContent = 'Neu generieren';

        if (!d?.texts?.length) { Toast.error('KI konnte nicht generieren.'); hint.style.display = ''; return; }

        result.style.display = 'block';
        result.innerHTML = d.texts.map(t => {
            const id = 'ki-txt-' + Math.random().toString(36).slice(2);
            return `<div style="background:var(--bg-secondary);border-radius:8px;padding:12px 14px;margin-bottom:8px;">
                <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:6px;">
                    <span class="badge badge-neutral" style="font-size:11px;">${H.esc(t.kanal)}</span>
                    <button class="btn btn-xs btn-outline" onclick="navigator.clipboard.writeText(document.getElementById('${id}').value);Toast.success('Kopiert!');">&#x1F4CB; Kopieren</button>
                </div>
                <textarea id="${id}" class="form-textarea" rows="3" style="font-size:13px;resize:vertical;">${H.esc(t.text)}</textarea>
            </div>`;
        }).join('');
    });
}

Router.add('/referral', PageMemberReferral, { auth: true });
