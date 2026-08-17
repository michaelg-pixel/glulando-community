/**
 * glulando SPA — Member Referral v2.5
 * v2.5 17.08.2026: NEUTRALE ANSPRACHE. v2.4 hatte die Seite auf "Freundin"/
 *       "Freundinnen" umgestellt — passend zur damaligen Zielgruppe, aber
 *       falsch fuer die Community "Online Geld verdienen & Online-Business":
 *       dort wird nicht nur im Freundeskreis geworben, sondern auch an
 *       Bekannte und an voellig Fremde (Social Media, Foren, Ads). Die
 *       weibliche Formulierung schloss beides sprachlich aus und wirkte auf
 *       maennliche Mitglieder wie ein fremdes Produkt. Jetzt: "Freunde &
 *       Bekannte", Schritt 2 ohne Geschlecht und ohne Naehe-Annahme.
 * v2.4: Weibliche Ansprache (ersetzt durch v2.5)
 * v2.3: + 48h-Hinweis (Punkte werden nach Aktivitaets-Pruefung des geworbenen
 *        Mitglieds gutgeschrieben, kann bis zu 48 Std. dauern)
 * v2.2: + Reward-Vorschau-Karte (zeigt Top-Rewards aus dem Shop, einlösbar mit Punkten)
 * v2.1: "Punkte" statt XP/Credits, verschärfter Hinweistext
 * v2.0: + KI-Textgenerator, QR-Code, WhatsApp/Share-Buttons
 */

async function PageMemberReferral(_, el) {
    Layout.setTitle('Mitglieder werben');
    el.innerHTML = '<div class="skeleton" style="height:400px"></div>';

    // Parallel: Referral-Daten + Reward-Shop (für Vorschau)
    const [data, rwData] = await Promise.all([
        API.get('/referral/my'),
        API.get('/gamification/rewards').catch(() => null),
    ]);
    if (!data) return;

    if (!data.enabled) {
        el.innerHTML = `<div class="empty-state" style="padding:60px 20px;">
            <div class="icon" style="font-size:48px;">&#x1F381;</div>
            <h3>Empfehlungsprogramm nicht verf&uuml;gbar</h3>
            <p class="text-muted">${H.esc(data.message || 'Das Empfehlungsprogramm ist aktuell nicht aktiv.')}</p>
        </div>`;
        return;
    }

    const s = data.stats;
    const link = data.referral_link;
    const pts = data.xp_per_referral || 0;
    const rewardLabel = pts > 0 ? `<strong>&#x2B50; ${pts} Punkte</strong>` : '';

    const waText = encodeURIComponent(`Hey! Schau mal rein: ${link}`);
    const qrSrc = `https://api.qrserver.com/v1/create-qr-code/?size=180x180&data=${encodeURIComponent(link)}`;

    // Top 3 aktive Rewards für Vorschau
    const topRewards = (rwData?.rewards || [])
        .filter(r => parseInt(r.points_cost) > 0)
        .sort((a, b) => parseInt(a.points_cost) - parseInt(b.points_cost))
        .slice(0, 3);

    el.innerHTML = `
    <h1 class="page-title">&#x1F381; Mitglieder werben</h1>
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
            ${rewardLabel ? `<div style="font-size:12px;opacity:0.7;margin-top:10px;">Pro erfolgreiche Einladung: ${rewardLabel}</div>` : ''}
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
        <div class="card kpi-card"><div class="kpi-label">Punkte verdient</div><div class="kpi-value" style="color:var(--success);">&#x2B50; ${s.credits_earned}</div></div>
    </div>

    ${topRewards.length ? `
    <div class="card mb-4"><div class="card-body">
        <div class="flex items-center justify-between mb-3" style="gap:8px;flex-wrap:wrap;">
            <h3 style="margin:0;">&#x1F381; Daf&uuml;r kannst du deine Punkte einl&ouml;sen</h3>
            <button id="ref-goto-shop" class="btn btn-sm btn-outline" style="white-space:nowrap;">Alle Rewards &rarr;</button>
        </div>
        <p class="text-sm text-muted mb-3">Sammle Punkte durch Einladungen und schalte exklusive Inhalte frei.</p>
        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(160px,1fr));gap:10px;">
            ${topRewards.map(r => {
                const cost = parseInt(r.points_cost) || 0;
                const have = s.credits_earned || 0;
                const can = have >= cost;
                return `<div style="background:var(--bg-secondary);border-radius:10px;padding:12px;text-align:center;">
                    <div style="font-size:28px;margin-bottom:6px;">${r.image_url ? `<img src="${H.esc(r.image_url)}" style="width:36px;height:36px;border-radius:6px;object-fit:cover;">` : '&#x1F381;'}</div>
                    <div class="font-semibold text-sm" style="margin-bottom:4px;line-height:1.3;">${H.esc(r.title)}</div>
                    <div class="badge ${can ? 'badge-success' : 'badge-warning'}" style="font-size:12px;font-weight:700;">&#x2B50; ${cost}</div>
                </div>`;
            }).join('')}
        </div>
    </div></div>` : ''}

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
            <div style="text-align:center;padding:12px;"><div style="font-size:28px;margin-bottom:6px;">1&#xFE0F;&#x20E3;</div><div class="font-semibold mb-1">Link teilen</div><div class="text-sm text-muted">Mit Freunden, Bekannten oder &ouml;ffentlich &mdash; per WhatsApp, Social Media oder QR-Code</div></div>
            <div style="text-align:center;padding:12px;"><div style="font-size:28px;margin-bottom:6px;">2&#xFE0F;&#x20E3;</div><div class="font-semibold mb-1">Jemand tritt bei</div><div class="text-sm text-muted">Wer &uuml;ber deinen Link kommt, registriert sich und wird aktives Mitglied</div></div>
            <div style="text-align:center;padding:12px;"><div style="font-size:28px;margin-bottom:6px;">3&#xFE0F;&#x20E3;</div><div class="font-semibold mb-1">Punkte einl&ouml;sen</div><div class="text-sm text-muted">Du bekommst ${pts} Punkte &mdash; einl&ouml;sbar im Rewards-Shop</div></div>
        </div>
        <div style="margin-top:14px;padding:10px 12px;background:var(--bg-secondary);border-radius:8px;font-size:13px;color:var(--text-muted);display:flex;gap:8px;align-items:flex-start;">
            <span style="font-size:16px;line-height:1.2;">&#x23F3;</span>
            <span>Zum Schutz vor Missbrauch pr&uuml;fen wir jede Einladung. Deine Punkte werden gutgeschrieben, sobald dein eingeladenes Mitglied aktiv ist &mdash; das kann <strong>bis zu 48 Stunden</strong> dauern.</span>
        </div>
    </div></div>

    ${data.recent_rewards?.length ? `
    <div class="card"><div class="card-body">
        <h3 class="mb-3">Letzte Einladungen</h3>
        <div class="table-wrap"><table>
            <thead><tr><th>Datum</th><th>Eingeladene</th><th style="text-align:right;">Punkte</th><th>Status</th></tr></thead>
            <tbody>${data.recent_rewards.map(r => `<tr>
                <td class="text-sm">${H.formatDate(r.created_at)}</td>
                <td>${H.esc(r.referred_name || 'Unbekannt')}</td>
                <td style="text-align:right;font-weight:700;">&#x2B50; ${r.credits_granted}</td>
                <td><span class="badge badge-${r.status === 'granted' ? 'success' : r.status === 'blocked' ? 'danger' : 'warning'}">${r.status === 'granted' ? '&#x2705; Gutgeschrieben' : r.status === 'blocked' ? '&#x274C; Abgelehnt' : '&#x23F3; Wird gepr&uuml;ft (bis 48 Std.)'}</span></td>
            </tr>`).join('')}</tbody>
        </table></div>
    </div></div>` : ''}`;

    document.getElementById('ref-copy').addEventListener('click', () => {
        navigator.clipboard.writeText(link).then(() => {
            Toast.success('Link kopiert!');
            const btn = document.getElementById('ref-copy');
            btn.textContent = '\u2705 Kopiert!';
            setTimeout(() => { btn.textContent = '\uD83D\uDCCB Kopieren'; }, 2000);
        }).catch(() => { document.getElementById('ref-link').select(); document.execCommand('copy'); Toast.success('Link kopiert!'); });
    });

    document.getElementById('ref-share').addEventListener('click', () => {
        if (navigator.share) { navigator.share({ title: 'Einladung', text: 'Schau mal rein!', url: link }); }
        else { navigator.clipboard.writeText(link); Toast.success('Link kopiert!'); }
    });

    document.getElementById('ref-qr-toggle').addEventListener('click', () => {
        const p = document.getElementById('ref-qr-panel');
        p.style.display = p.style.display === 'none' ? 'block' : 'none';
    });

    const gotoShopBtn = document.getElementById('ref-goto-shop');
    if (gotoShopBtn) gotoShopBtn.addEventListener('click', () => Router.navigate('/rewards'));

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
