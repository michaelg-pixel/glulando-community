/**
 * glulando — Admin Affiliate-Products Page v2.2 (LITE Phase 3.6)
 * v2.2: + "✨ KI-Vorschlag"-Button am Pitch-Feld. Erzeugt Pitch + Beschreibung
 *       aus dem eingegebenen Produktnamen (POST /preview mit manual_name) — ohne
 *       Sales-Page-Fetch. Loest den Fall, dass Amazon-Kurzlinks (amzn.eu) gar
 *       keine Daten liefern: Admin tippt Namen, klickt KI-Vorschlag, fertig.
 * v2.1: + Bild-URL manuell editierbar + Amazon-Kurzlink-Hinweis.
 * v2.0: + Amazon-Partnerprogramm. Quelle-Umschalter (DS24 | Amazon) im Add-Modal.
 *       Bei Amazon fuegt der Admin einfach seinen fertigen Partnerlink ein
 *       (Tracking-Tag schon drin) — Backend speichert ihn 1:1 (source='amazon').
 * v1.9: + Custom-Domain-Promolinks. promolink_url im create-Payload.
 * v1.8: object-fit:contain + bg damit vollständiges Produktbild sichtbar ist.
 * v1.7: Thumbnail 180px + Badges als Overlay auf Bild.
 * v1.6: + Featured-Push-Block im Edit-Modal.
 * v1.5: BUGFIX openStatsModal
 * v1.4: + Inline-Mini-Stats + Detail-Modal mit Sparkline
 * v1.3: + valid_until + Aktions-Badge
 *
 * Mobile-first, Dark-Mode via CSS-Variablen.
 */

async function PageAdminAffiliateProducts(_, el) {
    Layout.setTitle('Affiliate-Produkte');

    let items = [];
    let statsMap = {};
    try {
        const res = await API.get('/admin/affiliate-products');
        items = res?.items || res?.data?.items || [];
    } catch (e) { Toast.error('Konnte Produkte nicht laden'); }
    try {
        const res = await API.get('/admin/affiliate-products/stats-overview');
        statsMap = res?.stats || res?.data?.stats || {};
    } catch (e) { /* silent */ }

    el.innerHTML = `
    <div class="flex justify-between items-center mb-4" style="flex-wrap:wrap;gap:12px;">
        <div>
            <h1 class="page-title" style="margin:0">🛒 Affiliate-Produkte</h1>
            <div class="text-sm text-muted" style="margin-top:4px">Produkte die deine KI-Experten in der Community empfehlen</div>
        </div>
        <button class="btn btn-primary" id="ap-add-btn">+ Produkt hinzuf&uuml;gen</button>
    </div>

    <div class="card mb-4" style="border-left:4px solid #1E40AF;">
        <div class="card-body" style="font-size:13px;line-height:1.6;color:#475569;">
            <strong>So funktioniert's:</strong>
            <strong>Digistore24:</strong> Promolink im <a href="https://www.digistore24.com/marketplace" target="_blank" rel="noopener">Marketplace</a> kopieren.
            <strong>Amazon:</strong> Partnerlink (mit deinem Tracking-Tag) kopieren.
            Hier einf&uuml;gen &mdash; <strong>KI f&uuml;llt automatisch alle Felder ✨</strong>
        </div>
    </div>

    <div id="ap-list">${renderList(items, statsMap)}</div>`;

    el.querySelector('#ap-add-btn').addEventListener('click', () => openAddModal());
    bindRowActions(el);
}

function renderList(items, statsMap) {
    if (!items.length) {
        return `<div class="card"><div class="card-body" style="text-align:center;padding:40px 20px;color:var(--text-muted);">
            <div style="font-size:42px;margin-bottom:10px">🛒</div>
            <div style="font-weight:600;margin-bottom:6px">Noch keine Affiliate-Produkte</div>
            <div style="font-size:13px">Klicke oben auf <strong>+ Produkt hinzuf&uuml;gen</strong>.</div>
        </div></div>`;
    }
    return `<div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(300px,1fr));gap:16px;">
        ${items.map(p => renderCard(p, statsMap[p.id] || null)).join('')}
    </div>`;
}

function sourceLabel(p) {
    if (p.source === 'amazon') return '🅰️ Amazon';
    return 'DS24 #' + H.esc(p.ref_digistore_product_id || '');
}

function renderStatsRow(s) {
    if (!s || !s.clicks_total) {
        return `<div class="ap-stats-row" data-stats-empty="1" style="display:flex;align-items:center;gap:6px;font-size:12px;color:var(--text-muted);background:var(--bg-secondary);padding:6px 10px;border-radius:6px;margin-bottom:8px;cursor:default;">
            <span>📊</span><span>Noch keine Klicks</span>
        </div>`;
    }
    const conv = s.conversions > 0
        ? ` &middot; <span style="color:var(--success);font-weight:600">${s.conversions} Sales</span>`
        : '';
    return `<div class="ap-stats-row" style="display:flex;align-items:center;gap:6px;font-size:12px;background:rgba(16,185,129,.08);padding:6px 10px;border-radius:6px;margin-bottom:8px;cursor:pointer;border:1px solid rgba(16,185,129,.2);transition:.15s" title="Details ansehen">
        <span>📊</span>
        <span><strong>${s.clicks_7d}</strong> Klicks (7T)</span>
        <span style="color:var(--text-muted)">&middot; ${s.clicks_total} ges.</span>
        ${conv}
        <span style="margin-left:auto;color:var(--primary);font-weight:600">&rsaquo;</span>
    </div>`;
}

function renderCard(p, stats) {
    const featuredBadge = formatFeaturedBadge(p.featured_until);
    const promoBadge = formatPromoBadge(p.valid_until);
    const hasBadges = featuredBadge || promoBadge;

    // contain: zeigt vollständiges Produktbild ohne Cropping
    const imgEl = p.image_url
        ? `<img src="${H.esc(p.image_url)}" alt="" loading="lazy" style="width:100%;height:180px;object-fit:contain;object-position:center;display:block;background:var(--bg-secondary);padding:8px;box-sizing:border-box;">`
        : `<div style="width:100%;height:180px;background:var(--bg-secondary);display:flex;align-items:center;justify-content:center;font-size:40px;">🛒</div>`;

    const badgeOverlay = hasBadges
        ? `<div style="position:absolute;top:8px;left:8px;right:8px;display:flex;flex-wrap:wrap;gap:4px;">${featuredBadge}${promoBadge}</div>`
        : '';

    const activeColor = p.active ? 'var(--success)' : 'var(--text-muted)';
    const price = p.price_eur > 0 ? `${parseFloat(p.price_eur).toFixed(2).replace('.', ',')} &euro;` : '';
    const comm = p.commission_percent > 0 ? `<span style="color:var(--success);font-weight:600">${parseFloat(p.commission_percent)}% Provision</span>` : '<span style="color:var(--text-muted)">— Provision</span>';
    const statsRow = `<div data-stats-wrap data-id="${p.id}">${renderStatsRow(stats)}</div>`;

    return `<div class="card" style="overflow:hidden;border-left:3px solid ${activeColor};padding:0;">
        <div style="position:relative;border-radius:8px 8px 0 0;overflow:hidden;background:var(--bg-secondary);">
            ${imgEl}
            ${badgeOverlay}
        </div>
        <div style="padding:12px;">
            <div style="font-weight:600;font-size:14px;line-height:1.4;margin-bottom:4px;">${H.esc(p.name)}</div>
            <div style="font-size:12px;color:var(--text-muted);margin-bottom:8px;">${sourceLabel(p)}${price ? ' &middot; ' + price : ''}</div>
            <div style="font-size:13px;margin-bottom:10px;">${comm}</div>
            ${statsRow}
            ${p.ai_pitch_hint ? `<div style="font-size:12px;color:var(--text-muted);background:var(--bg-secondary);padding:6px 8px;border-radius:6px;margin-bottom:8px;">💡 ${H.esc(p.ai_pitch_hint).substring(0, 80)}${p.ai_pitch_hint.length > 80 ? '&hellip;' : ''}</div>` : ''}
            <div style="display:flex;gap:6px;flex-wrap:wrap;">
                <button class="btn btn-secondary btn-sm ap-edit" data-id="${p.id}" style="flex:1;">&#9998; Bearbeiten</button>
                <button class="btn btn-ghost btn-sm ap-toggle" data-id="${p.id}" data-active="${p.active}" title="${p.active ? 'Deaktivieren' : 'Aktivieren'}">${p.active ? '⏸' : '▶'}</button>
                <a href="${H.esc(p.affiliate_promo_url)}" target="_blank" rel="noopener" class="btn btn-ghost btn-sm" title="Affiliate-Link testen">🔗</a>
                <button class="btn btn-ghost btn-sm ap-delete" data-id="${p.id}" style="color:var(--danger)" title="L&ouml;schen">&times;</button>
            </div>
        </div>
    </div>`;
}

function formatPromoBadge(validUntil) {
    if (!validUntil) return '';
    const end = new Date(validUntil.replace(' ', 'T'));
    if (isNaN(end.getTime())) return '';
    const now = new Date();
    if (end <= now) {
        return `<span style="display:inline-block;background:rgba(0,0,0,.55);color:#ccc;font-size:11px;padding:2px 8px;border-radius:10px;backdrop-filter:blur(4px);">⌛ Abgelaufen</span>`;
    }
    const dateStr = end.toLocaleDateString('de-DE', { day: '2-digit', month: '2-digit', year: '2-digit', hour: '2-digit', minute: '2-digit' });
    return `<span style="display:inline-block;background:rgba(146,64,14,.85);color:#FEF3C7;font-size:11px;padding:2px 8px;border-radius:10px;font-weight:600;backdrop-filter:blur(4px);">🔥 Aktion bis ${dateStr}</span>`;
}

function formatFeaturedBadge(featuredUntil) {
    if (!featuredUntil) return '';
    const end = new Date(featuredUntil.replace(' ', 'T'));
    if (isNaN(end.getTime()) || end <= new Date()) return '';
    const dateStr = end.toLocaleDateString('de-DE', { day: '2-digit', month: '2-digit' });
    return `<span style="display:inline-block;background:linear-gradient(135deg,#FBBF24,#F59E0B);color:#fff;font-size:11px;padding:2px 8px;border-radius:10px;font-weight:600;box-shadow:0 1px 4px rgba(0,0,0,.3);">⭐ Gepusht bis ${dateStr}</span>`;
}

function toLocalInput(dbDateTime) {
    if (!dbDateTime) return '';
    const d = new Date(dbDateTime.replace(' ', 'T'));
    if (isNaN(d.getTime())) return '';
    const pad = n => String(n).padStart(2, '0');
    return `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}T${pad(d.getHours())}:${pad(d.getMinutes())}`;
}

function daysFromNow(days) {
    const d = new Date();
    d.setDate(d.getDate() + days);
    d.setHours(23, 59, 0, 0);
    const pad = n => String(n).padStart(2, '0');
    return `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}T${pad(d.getHours())}:${pad(d.getMinutes())}`;
}

function bindRowActions(root) {
    root.querySelectorAll('.ap-edit').forEach(b => b.addEventListener('click', () => openEditModal(parseInt(b.dataset.id, 10))));
    root.querySelectorAll('.ap-toggle').forEach(b => b.addEventListener('click', async () => {
        const id = parseInt(b.dataset.id, 10);
        const next = b.dataset.active == '1' ? 0 : 1;
        await API.patch('/admin/affiliate-products/' + id, { active: next });
        Toast.success(next ? 'Aktiviert' : 'Deaktiviert');
        Router.navigate('/admin/affiliate-products');
    }));
    root.querySelectorAll('.ap-delete').forEach(b => b.addEventListener('click', async () => {
        if (!confirm('Wirklich l&ouml;schen?')) return;
        await API.del('/admin/affiliate-products/' + b.dataset.id);
        Toast.success('Gel&ouml;scht');
        Router.navigate('/admin/affiliate-products');
    }));
    root.querySelectorAll('[data-stats-wrap] .ap-stats-row:not([data-stats-empty])').forEach(row => {
        row.addEventListener('click', () => {
            const wrap = row.closest('[data-stats-wrap]');
            const id = parseInt(wrap?.dataset?.id, 10);
            if (id) openStatsModal(id);
        });
    });
}

function buildSparklineSvg(daily) {
    if (!daily || !daily.length) return '<div style="color:var(--text-muted);font-size:12px">Keine Daten</div>';
    const max = Math.max(1, ...daily.map(d => d.clicks));
    const w = 280, h = 60, gap = 1;
    const bw = (w - gap * (daily.length - 1)) / daily.length;
    const bars = daily.map((d, i) => {
        const bh = max > 0 ? (d.clicks / max) * (h - 4) : 0;
        const x = i * (bw + gap);
        const y = h - bh;
        const fill = d.clicks > 0 ? '#10b981' : '#e5e7eb';
        return `<rect x="${x.toFixed(1)}" y="${y.toFixed(1)}" width="${bw.toFixed(1)}" height="${bh.toFixed(1)}" fill="${fill}" rx="1"><title>${d.date}: ${d.clicks} Klicks</title></rect>`;
    }).join('');
    return `<svg viewBox="0 0 ${w} ${h}" style="width:100%;height:60px" preserveAspectRatio="none">${bars}</svg>`;
}

async function openStatsModal(productId) {
    Toast.info('Lade Statistik\u2026');
    let stats;
    try {
        const res = await API.get('/admin/affiliate-products/' + productId + '/stats');
        stats = res?.stats || res?.data?.stats;
    } catch (e) { Toast.error('Statistik konnte nicht geladen werden'); return; }
    if (!stats) { Toast.error('Keine Daten gefunden'); return; }

    const fmtEur = v => v > 0 ? v.toFixed(2).replace('.', ',') + ' €' : '—';
    const topPostsHtml = (stats.top_posts || []).length
        ? stats.top_posts.map(t => `<div style="padding:8px 10px;background:var(--bg-secondary);border-radius:6px;margin-bottom:6px;font-size:12px"><div style="display:flex;justify-content:space-between;gap:8px;margin-bottom:2px"><strong>Post #${t.post_id}</strong><span style="color:var(--success);font-weight:600">${t.clicks} Klicks</span></div><div style="color:var(--text-muted);overflow:hidden;text-overflow:ellipsis;white-space:nowrap">${H.esc(t.preview || '')}</div></div>`).join('')
        : '<div style="color:var(--text-muted);font-size:12px">Noch keine Klicks aus Posts</div>';
    const topCmtsHtml = (stats.top_comments || []).length
        ? stats.top_comments.map(t => `<div style="padding:8px 10px;background:var(--bg-secondary);border-radius:6px;margin-bottom:6px;font-size:12px"><div style="display:flex;justify-content:space-between;gap:8px;margin-bottom:2px"><strong>Kommentar #${t.comment_id}</strong><span style="color:var(--success);font-weight:600">${t.clicks} Klicks</span></div><div style="color:var(--text-muted);overflow:hidden;text-overflow:ellipsis;white-space:nowrap">${H.esc(t.preview || '')}</div></div>`).join('')
        : '<div style="color:var(--text-muted);font-size:12px">Noch keine Klicks aus KI-Empfehlungen</div>';

    const html = `
        <div style="font-weight:600;font-size:14px;margin-bottom:14px;color:var(--text-muted)">${H.esc(stats.product_name)}</div>
        <div style="display:grid;grid-template-columns:repeat(2,1fr);gap:8px;margin-bottom:18px">
            <div style="background:rgba(16,185,129,.08);padding:10px;border-radius:8px"><div style="font-size:22px;font-weight:700;color:#059669">${stats.clicks_total}</div><div class="text-xs text-muted">Klicks gesamt</div></div>
            <div style="background:rgba(59,130,246,.08);padding:10px;border-radius:8px"><div style="font-size:22px;font-weight:700;color:#2563eb">${stats.clicks_7d}</div><div class="text-xs text-muted">Letzte 7 Tage</div></div>
            <div style="background:rgba(245,158,11,.08);padding:10px;border-radius:8px"><div style="font-size:22px;font-weight:700;color:#d97706">${stats.conversions}</div><div class="text-xs text-muted">Sales (${stats.conversion_rate}%)</div></div>
            <div style="background:rgba(139,92,246,.08);padding:10px;border-radius:8px"><div style="font-size:22px;font-weight:700;color:#7c3aed">${fmtEur(stats.commission_eur)}</div><div class="text-xs text-muted">Provision</div></div>
        </div>
        <div style="margin-bottom:18px">
            <div style="font-size:13px;font-weight:600;margin-bottom:8px">📈 Klicks letzte 30 Tage</div>
            <div style="background:var(--bg-secondary);padding:10px;border-radius:8px">${buildSparklineSvg(stats.sparkline)}</div>
        </div>
        <div style="margin-bottom:14px"><div style="font-size:13px;font-weight:600;margin-bottom:8px">🏆 Top-Posts</div>${topPostsHtml}</div>
        <div style="margin-bottom:14px"><div style="font-size:13px;font-weight:600;margin-bottom:8px">💬 Top KI-Empfehlungen</div>${topCmtsHtml}</div>
        <div class="flex" style="margin-top:14px">
            <button class="btn btn-secondary" id="ap-stats-close" style="width:100%">Schließen</button>
        </div>
    `;
    const { close } = createModal('📊 Statistik', '560px', html);
    document.getElementById('ap-stats-close')?.addEventListener('click', () => close());
}

function openAddModal() {
    const optLbl = '<span style="color:var(--text-muted);font-weight:400;font-size:11px;"> &mdash; optional</span>';
    const { close } = createModal('🛒 Affiliate-Produkt hinzuf&uuml;gen', '600px', `
        <div id="ap-step-paste">
            <label class="form-label">Quelle</label>
            <div style="display:flex;gap:8px;margin-bottom:14px;">
                <button type="button" class="btn ap-src-tab" data-src="digistore24" style="flex:1;border:2px solid var(--primary);background:var(--primary);color:#fff;">Digistore24</button>
                <button type="button" class="btn ap-src-tab" data-src="amazon" style="flex:1;border:2px solid var(--border);background:transparent;color:var(--text);">🅰️ Amazon</button>
            </div>
            <label class="form-label" id="ap-link-label">DS24-Promolink einf&uuml;gen</label>
            <input class="form-input" id="ap-promolink" placeholder="https://www.digistore24.com/redir/38219/fmd2039/" autocomplete="off" autocapitalize="none" spellcheck="false">
            <div class="text-xs text-muted" id="ap-link-hint" style="margin-top:6px">KI l&auml;dt automatisch Produkt-Daten + erstellt einen passenden Empfehlungs-Hinweis ✨</div>
            <div class="flex gap-2" style="margin-top:14px">
                <button class="btn btn-secondary" id="ap-cancel-1" style="flex:1">Abbrechen</button>
                <button class="btn btn-primary" id="ap-fetch" style="flex:2">⚡ Daten + KI laden</button>
            </div>
        </div>
        <div id="ap-step-form" class="hidden">
            <div id="ap-warning" class="hidden" style="background:#FEF3C7;border:1px solid #F59E0B;border-radius:8px;padding:10px 12px;margin-bottom:14px;font-size:13px;color:#92400e;"></div>
            <div id="ap-manual-hint" class="hidden" style="background:#DBEAFE;border:1px solid #3B82F6;border-radius:8px;padding:10px 12px;margin-bottom:14px;font-size:12.5px;color:#1E40AF;line-height:1.5;"></div>
            <div id="ap-already" class="hidden" style="background:#FEE2E2;border:1px solid #EF4444;border-radius:8px;padding:10px 12px;margin-bottom:14px;font-size:13px;color:#991b1b;"></div>
            <div id="ap-ai-badge" class="hidden" style="background:linear-gradient(135deg,#EEF2FF,#F5F3FF);border:1px solid #A78BFA;border-radius:8px;padding:8px 12px;margin-bottom:14px;font-size:12px;color:#5B21B6;display:flex;align-items:center;gap:6px;">
                <span>✨</span><span>KI hat die Felder ausgef&uuml;llt &mdash; bitte pr&uuml;fen</span>
            </div>
            <div id="ap-preview-box" style="display:flex;gap:12px;background:var(--bg-secondary);padding:10px;border-radius:8px;margin-bottom:14px;align-items:center;">
                <img id="ap-preview-img" src="" alt="" style="width:80px;height:80px;object-fit:contain;border-radius:6px;background:var(--border)">
                <div style="flex:1;min-width:0">
                    <div id="ap-preview-name" style="font-weight:600;font-size:14px;line-height:1.3;margin-bottom:4px;"></div>
                    <div id="ap-preview-id" style="font-size:12px;color:var(--text-muted)"></div>
                </div>
            </div>
            <div class="form-row">
                <div class="form-group"><label class="form-label">Name <span style="color:var(--danger)">*</span></label><input class="form-input" id="ap-name"></div>
                <div class="form-group"><label class="form-label">Preis (&euro;)${optLbl}</label><input class="form-input" id="ap-price" type="number" step="0.01" min="0"></div>
            </div>
            <div class="form-group">
                <label class="form-label">Produktbild-URL${optLbl}</label>
                <input class="form-input" id="ap-image-url" placeholder="https://..." autocomplete="off" autocapitalize="none" spellcheck="false">
                <div class="text-xs text-muted" style="margin-top:4px">Wird automatisch erkannt. Du kannst die Bild-URL hier auch &auml;ndern.</div>
            </div>
            <div class="form-row">
                <div class="form-group"><label class="form-label">Provision (%)${optLbl}</label><input class="form-input" id="ap-commission" type="number" step="0.1" min="0" max="100"></div>
                <div class="form-group"><label class="form-label">Priorit&auml;t (0&ndash;10)</label><input class="form-input" id="ap-priority" type="number" min="0" max="10" value="5"></div>
            </div>
            <div class="form-group">
                <label class="form-label">💡 Wann soll KI das empfehlen? <span style="color:var(--danger)">*</span></label>
                <textarea class="form-input" id="ap-pitch" rows="3" placeholder="z.B. Wenn jemand nach Fettverbrennung oder Workout-Plan fragt"></textarea>
                <div style="display:flex;justify-content:space-between;align-items:center;gap:8px;margin-top:4px;flex-wrap:wrap;">
                    <span class="text-xs text-muted">Wichtigstes Feld &mdash; je pr&auml;ziser, desto besser empfiehlt die KI.</span>
                    <button type="button" class="btn btn-secondary btn-sm" id="ap-ai-suggest" style="white-space:nowrap;">✨ KI-Vorschlag</button>
                </div>
            </div>
            <div class="form-group"><label class="form-label">Beschreibung${optLbl}</label><textarea class="form-input" id="ap-description" rows="2"></textarea></div>
            <div class="form-group">
                <label class="form-label">🔥 Aktion endet am${optLbl}</label>
                <input class="form-input" id="ap-valid-until" type="datetime-local">
                <div class="text-xs text-muted" style="margin-top:4px">Wenn gesetzt: KI-Empfehlungen erhalten einen Live-Countdown.</div>
            </div>
            <div class="flex gap-2" style="margin-top:14px">
                <button class="btn btn-secondary" id="ap-back" style="flex:1">&larr; Zur&uuml;ck</button>
                <button class="btn btn-primary" id="ap-save" style="flex:2">&#9989; Aktivieren</button>
            </div>
        </div>
    `);

    let preview = null;
    let activeSrc = 'digistore24';

    // Live-Vorschau des Bildes wenn Admin die URL aendert
    const imgUrlInput = document.getElementById('ap-image-url');
    imgUrlInput.addEventListener('input', () => {
        const u = imgUrlInput.value.trim();
        if (u) document.getElementById('ap-preview-img').src = u;
    });

    // v2.2: KI-Vorschlag aus dem eingegebenen Namen (ohne Sales-Page-Fetch).
    // Hilft bei Amazon-Kurzlinks, die serverseitig keine Daten liefern.
    document.getElementById('ap-ai-suggest').addEventListener('click', async () => {
        const nm = document.getElementById('ap-name').value.trim();
        if (!nm) { Toast.error('Bitte zuerst den Produktnamen eingeben'); return; }
        const sb = document.getElementById('ap-ai-suggest');
        const prev = sb.innerHTML;
        sb.disabled = true; sb.innerHTML = '⏳ KI denkt&hellip;';
        try {
            const res = await API.post('/admin/affiliate-products/preview', {
                manual_name: nm,
                manual_description: document.getElementById('ap-description').value.trim()
            });
            const d = res?.data || res || {};
            const pitch = d.ai_pitch_hint || '';
            const desc = d.description || '';
            if (pitch) document.getElementById('ap-pitch').value = pitch;
            if (desc && !document.getElementById('ap-description').value.trim()) {
                document.getElementById('ap-description').value = desc;
            }
            if (pitch) {
                document.getElementById('ap-ai-badge').classList.remove('hidden');
                Toast.success('KI-Vorschlag eingef\u00FCgt');
            } else {
                Toast.error('Keine KI-Antwort \u2014 bitte Pitch manuell eingeben');
            }
        } catch (e) {
            Toast.error('KI-Vorschlag fehlgeschlagen: ' + (e?.message || 'Unbekannt'));
        } finally {
            sb.disabled = false; sb.innerHTML = prev;
        }
    });

    // Quelle-Umschalter: Placeholder + Hinweis + Tab-Styling
    document.querySelectorAll('.ap-src-tab').forEach(tab => tab.addEventListener('click', () => {
        activeSrc = tab.dataset.src;
        document.querySelectorAll('.ap-src-tab').forEach(t => {
            const on = t.dataset.src === activeSrc;
            t.style.background = on ? 'var(--primary)' : 'transparent';
            t.style.color = on ? '#fff' : 'var(--text)';
            t.style.borderColor = on ? 'var(--primary)' : 'var(--border)';
        });
        const inp = document.getElementById('ap-promolink');
        if (activeSrc === 'amazon') {
            document.getElementById('ap-link-label').textContent = 'Amazon-Partnerlink einf\u00FCgen';
            inp.placeholder = 'https://www.amazon.de/.../dp/B0...?tag=deintag-21';
            document.getElementById('ap-link-hint').innerHTML = 'Tipp: Nutze den <strong>vollst\u00E4ndigen Produktlink</strong> (amazon.de/\u2026/dp/\u2026) statt eines Kurzlinks (amzn.eu) \u2014 dann werden Name &amp; Bild automatisch erkannt ✨';
        } else {
            document.getElementById('ap-link-label').textContent = 'DS24-Promolink einf\u00FCgen';
            inp.placeholder = 'https://www.digistore24.com/redir/38219/fmd2039/';
            document.getElementById('ap-link-hint').innerHTML = 'KI l\u00E4dt automatisch Produkt-Daten + erstellt einen passenden Empfehlungs-Hinweis ✨';
        }
    }));

    document.getElementById('ap-cancel-1').addEventListener('click', () => close());
    document.getElementById('ap-back').addEventListener('click', () => {
        document.getElementById('ap-step-form').classList.add('hidden');
        document.getElementById('ap-step-paste').classList.remove('hidden');
    });
    document.getElementById('ap-fetch').addEventListener('click', async () => {
        const link = document.getElementById('ap-promolink').value.trim();
        if (!link) { Toast.error('Link einf&uuml;gen'); return; }
        const btn = document.getElementById('ap-fetch');
        btn.disabled = true; btn.innerHTML = '⏳ KI denkt nach&hellip;';
        try {
            const res = await API.post('/admin/affiliate-products/preview', { promolink: link });
            const data = res?.preview || res?.data?.preview;
            if (!data) throw new Error('Keine Daten erhalten');
            preview = data;
            const isAmazon = (data.source === 'amazon');
            document.getElementById('ap-preview-img').src = data.image_url || '';
            document.getElementById('ap-preview-name').textContent = data.name || 'Unbenanntes Produkt';
            document.getElementById('ap-preview-id').textContent = isAmazon
                ? '🅰️ Amazon-Partnerprodukt'
                : 'DS24 #' + data.product_id + ' \u00B7 Affiliate: ' + data.affiliate_id;
            document.getElementById('ap-name').value = data.name || '';
            document.getElementById('ap-price').value = data.price_eur || '';
            document.getElementById('ap-image-url').value = data.image_url || '';
            document.getElementById('ap-description').value = data.description || '';
            document.getElementById('ap-pitch').value = data.ai_pitch_hint || '';
            const aiBadge = document.getElementById('ap-ai-badge');
            if (data.ai_enriched && data.ai_pitch_hint) aiBadge.classList.remove('hidden'); else aiBadge.classList.add('hidden');

            // v2.1: Hinweis wenn Amazon weder Name noch Bild liefern konnte (Kurzlink)
            const mhEl = document.getElementById('ap-manual-hint');
            const noName = !data.name;
            const noImg = !data.image_url;
            if (isAmazon && (noName || noImg)) {
                mhEl.innerHTML = '\u2139\uFE0F Bei diesem Amazon-Link (z.B. Kurzlink amzn.eu) konnten ' +
                    (noName && noImg ? 'Name und Bild' : noName ? 'der Name' : 'das Bild') +
                    ' nicht automatisch geladen werden. Bitte manuell erg\u00E4nzen \u2014 oder den <strong>vollst\u00E4ndigen Produktlink</strong> (amazon.de/\u2026/dp/\u2026) verwenden.';
                mhEl.classList.remove('hidden');
            } else {
                mhEl.classList.add('hidden');
            }

            const warning = res?.warning || res?.data?.warning;
            const already = res?.already_in_list || res?.data?.already_in_list;
            const wEl = document.getElementById('ap-warning');
            const aEl = document.getElementById('ap-already');
            if (warning) { wEl.textContent = '⚠️ ' + warning; wEl.classList.remove('hidden'); } else wEl.classList.add('hidden');
            if (already) { aEl.innerHTML = '⚠️ Bereits in deiner Liste: <strong>' + H.esc(already.name) + '</strong>'; aEl.classList.remove('hidden'); } else aEl.classList.add('hidden');
            document.getElementById('ap-step-paste').classList.add('hidden');
            document.getElementById('ap-step-form').classList.remove('hidden');
        } catch (e) {
            Toast.error('Fehler: ' + (e?.message || 'Unbekannt'));
        } finally {
            btn.disabled = false; btn.innerHTML = '⚡ Daten + KI laden';
        }
    });
    document.getElementById('ap-save').addEventListener('click', async () => {
        const pitch = document.getElementById('ap-pitch').value.trim();
        const name = document.getElementById('ap-name').value.trim();
        if (!name) { Toast.error('Name erforderlich'); return; }
        if (!pitch) { Toast.error('KI-Pitch-Hinweis erforderlich'); return; }
        const payload = {
            product_id: preview.product_id, name,
            promolink_url: preview.promolink_url || '',
            description: document.getElementById('ap-description').value.trim(),
            image_url: document.getElementById('ap-image-url').value.trim() || preview.image_url || '',
            price_eur: parseFloat(document.getElementById('ap-price').value) || 0,
            commission_percent: parseFloat(document.getElementById('ap-commission').value) || 0,
            priority: parseInt(document.getElementById('ap-priority').value, 10) || 5,
            ai_pitch_hint: pitch,
            valid_until: document.getElementById('ap-valid-until').value || null,
        };
        const btn = document.getElementById('ap-save');
        btn.disabled = true; btn.innerHTML = '⏳ Speichere&hellip;';
        try {
            await API.post('/admin/affiliate-products', payload);
            Toast.success('Produkt aktiviert!');
            close();
            Router.navigate('/admin/affiliate-products');
        } catch (e) {
            Toast.error(e?.message || 'Fehler beim Speichern');
            btn.disabled = false; btn.innerHTML = '✓ Aktivieren';
        }
    });
}

async function openEditModal(id) {
    const optLbl = '<span style="color:var(--text-muted);font-weight:400;font-size:11px;"> &mdash; optional</span>';
    const res = await API.get('/admin/affiliate-products');
    const items = res?.items || res?.data?.items || [];
    const p = items.find(x => parseInt(x.id, 10) === id);
    if (!p) { Toast.error('Produkt nicht gefunden'); return; }
    const isFeatured = p.featured_until && new Date(p.featured_until.replace(' ', 'T')) > new Date();

    const { close } = createModal('🛒 ' + (p.name || 'Produkt bearbeiten'), '500px', `
        <div class="form-group"><label class="form-label">💡 Pitch f&uuml;r KI</label>
            <textarea class="form-input" id="ape-pitch" rows="3">${H.esc(p.ai_pitch_hint || '')}</textarea></div>
        <div class="form-row">
            <div class="form-group"><label class="form-label">Provision (%)${optLbl}</label>
                <input class="form-input" id="ape-commission" type="number" step="0.1" min="0" max="100" value="${p.commission_percent || ''}"></div>
            <div class="form-group"><label class="form-label">Priorit&auml;t</label>
                <input class="form-input" id="ape-priority" type="number" min="0" max="10" value="${p.priority || 5}"></div>
        </div>
        <div class="form-group">
            <label class="form-label">🔥 Aktion endet am${optLbl}</label>
            <input class="form-input" id="ape-valid-until" type="datetime-local" value="${toLocalInput(p.valid_until)}">
            <div class="text-xs text-muted" style="margin-top:4px">Mit Aktion → Live-Countdown im Post.</div>
        </div>
        <div class="form-group" style="background:linear-gradient(135deg,#FEF3C7,#FDE68A);padding:14px;border-radius:10px;border:1px solid #F59E0B;">
            <label class="form-label" style="font-weight:700;color:#92400e;">⭐ Featured-Push${optLbl}</label>
            <div class="text-xs" style="color:#92400e;margin-bottom:10px;">Bei aktivem Push landet dieses Produkt <strong>immer</strong> in der KI-Auswahl &mdash; und wird stark bevorzugt.</div>
            <div style="display:flex;gap:6px;flex-wrap:wrap;margin-bottom:8px;">
                <button type="button" class="btn btn-sm ape-feat-quick" data-days="7" style="background:#fff;border:1px solid #F59E0B;color:#92400e;">1 Woche</button>
                <button type="button" class="btn btn-sm ape-feat-quick" data-days="14" style="background:#fff;border:1px solid #F59E0B;color:#92400e;">2 Wochen</button>
                <button type="button" class="btn btn-sm ape-feat-quick" data-days="30" style="background:#fff;border:1px solid #F59E0B;color:#92400e;">30 Tage</button>
                <button type="button" class="btn btn-sm ape-feat-clear" style="background:#fff;border:1px solid #6B7280;color:#374151;">Aus</button>
            </div>
            <input class="form-input" id="ape-featured-until" type="datetime-local" value="${toLocalInput(p.featured_until)}" style="background:#fff;">
            <div class="text-xs" style="color:#92400e;margin-top:6px;">${isFeatured ? '✓ Aktiv bis ' + new Date(p.featured_until.replace(' ', 'T')).toLocaleDateString('de-DE') : 'Nicht aktiv &mdash; Quick-Button klicken oder Datum w&auml;hlen.'}</div>
        </div>
        <div class="flex gap-2" style="margin-top:14px">
            <button class="btn btn-secondary" id="ape-cancel" style="flex:1">Abbrechen</button>
            <button class="btn btn-primary" id="ape-save" style="flex:2">💾 Speichern</button>
        </div>
    `);

    document.querySelectorAll('.ape-feat-quick').forEach(b => b.addEventListener('click', () => {
        document.getElementById('ape-featured-until').value = daysFromNow(parseInt(b.dataset.days, 10));
    }));
    document.querySelector('.ape-feat-clear')?.addEventListener('click', () => { document.getElementById('ape-featured-until').value = ''; });
    document.getElementById('ape-cancel').addEventListener('click', () => close());
    document.getElementById('ape-save').addEventListener('click', async () => {
        const pitch = document.getElementById('ape-pitch').value.trim();
        if (!pitch) { Toast.error('Pitch erforderlich'); return; }
        await API.patch('/admin/affiliate-products/' + id, {
            ai_pitch_hint: pitch,
            commission_percent: parseFloat(document.getElementById('ape-commission').value) || 0,
            priority: parseInt(document.getElementById('ape-priority').value, 10) || 5,
            valid_until: document.getElementById('ape-valid-until').value || null,
            featured_until: document.getElementById('ape-featured-until').value || null,
        });
        Toast.success('Gespeichert');
        close();
        Router.navigate('/admin/affiliate-products');
    });
}

Router.add('/admin/affiliate-products', PageAdminAffiliateProducts, { auth: true, admin: true });
