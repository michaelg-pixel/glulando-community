/**
 * glulando — Admin Affiliate-Products Page v1.3 (LITE Phase 3.3)
 * v1.3: + valid_until-Feld (Aktions-Endzeitpunkt). Wenn gesetzt, erhalten
 *       KI-Empfehlungen und AutoPosts einen Live-Countdown.
 *       Card zeigt Badge "🔥 Aktion bis ...". Add- und Edit-Modal mit
 *       datetime-local-Picker.
 * v1.2: Preis/Provision als optional gekennzeichnet (DS24 zeigt Provision
 *       nur im Affiliate-Backend, Abo-Produkte haben keinen festen Preis)
 *
 * /admin/affiliate-products — Promolink-Auto-Fetch + KI-Anreicherung:
 *  1. Admin fuegt DS24-Promolink ein
 *  2. Klickt "Daten + KI laden" → Backend macht:
 *     a) Open-Graph-Fetch der Sales-Page (Name, Bild, Beschreibung, Preis)
 *     b) KI generiert passenden Pitch-Hint zur Tenant-Niche
 *     c) KI verbessert Beschreibung wenn zu werblich
 *  3. Form vorausgefuellt — Admin checkt + speichert (optional Aktions-Ende)
 *
 * Mobile-first, Dark-Mode via CSS-Variablen.
 */

async function PageAdminAffiliateProducts(_, el) {
    Layout.setTitle('Affiliate-Produkte');

    let items = [];
    try {
        const res = await API.get('/admin/affiliate-products');
        items = res?.items || res?.data?.items || [];
    } catch (e) {
        Toast.error('Konnte Produkte nicht laden');
    }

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
            1) Geh zu <a href="https://www.digistore24.com/marketplace" target="_blank" rel="noopener">Digistore24-Marketplace</a> und finde ein Produkt &rarr;
            2) Klicke <em>"Promote now"</em> &rarr;
            3) Kopiere deinen Promolink &rarr;
            4) F&uuml;ge ihn unten ein &mdash; <strong>KI f&uuml;llt automatisch alle Felder ✨</strong>
        </div>
    </div>

    <div id="ap-list">${renderList(items)}</div>`;

    el.querySelector('#ap-add-btn').addEventListener('click', () => openAddModal());
    bindRowActions(el);
}

function renderList(items) {
    if (!items.length) {
        return `<div class="card"><div class="card-body" style="text-align:center;padding:40px 20px;color:var(--text-muted);">
            <div style="font-size:42px;margin-bottom:10px">🛒</div>
            <div style="font-weight:600;margin-bottom:6px">Noch keine Affiliate-Produkte</div>
            <div style="font-size:13px">Klicke oben auf <strong>+ Produkt hinzuf&uuml;gen</strong>, um zu starten.</div>
        </div></div>`;
    }
    return `<div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(320px,1fr));gap:14px;">
        ${items.map(p => renderCard(p)).join('')}
    </div>`;
}

function renderCard(p) {
    const img = p.image_url ? `<img src="${H.esc(p.image_url)}" alt="" style="width:100%;height:120px;object-fit:cover;border-radius:8px 8px 0 0;background:var(--bg-secondary)">` : `<div style="width:100%;height:120px;background:var(--bg-secondary);border-radius:8px 8px 0 0;display:flex;align-items:center;justify-content:center;font-size:32px;">🛒</div>`;
    const price = p.price_eur > 0 ? `${(parseFloat(p.price_eur)).toFixed(2).replace('.', ',')} &euro;` : '&mdash;';
    const comm = p.commission_percent > 0 ? `${parseFloat(p.commission_percent)}%` : '&mdash;';
    const activeColor = p.active ? 'var(--success)' : 'var(--text-muted)';
    const promoBadge = formatPromoBadge(p.valid_until);
    return `<div class="card" style="overflow:hidden;border-left:3px solid ${activeColor};">
        ${img}
        <div class="card-body" style="padding:12px;">
            ${promoBadge}
            <div style="font-weight:600;font-size:14px;line-height:1.3;margin-bottom:6px;min-height:36px;">${H.esc(p.name)}</div>
            <div style="font-size:12px;color:var(--text-muted);margin-bottom:8px;">DS24 #${H.esc(p.ref_digistore_product_id)}</div>
            <div style="display:flex;gap:10px;font-size:13px;margin-bottom:10px;">
                <span><strong>${price}</strong></span>
                <span style="color:var(--success)">${comm} Provision</span>
            </div>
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
        return `<div style="display:inline-block;background:#E5E7EB;color:#6B7280;font-size:11px;padding:2px 8px;border-radius:10px;margin-bottom:6px;">⌛ Aktion abgelaufen</div>`;
    }
    const dateStr = end.toLocaleDateString('de-DE', { day: '2-digit', month: '2-digit', year: '2-digit', hour: '2-digit', minute: '2-digit' });
    return `<div style="display:inline-block;background:#FEF3C7;color:#92400e;font-size:11px;padding:2px 8px;border-radius:10px;margin-bottom:6px;font-weight:600;">🔥 Aktion bis ${dateStr}</div>`;
}

function toLocalInput(dbDateTime) {
    if (!dbDateTime) return '';
    const d = new Date(dbDateTime.replace(' ', 'T'));
    if (isNaN(d.getTime())) return '';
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
}

function openAddModal() {
    const optLbl = '<span style="color:var(--text-muted);font-weight:400;font-size:11px;"> &mdash; optional</span>';
    const { close } = createModal('🛒 Affiliate-Produkt hinzuf&uuml;gen', '600px', `
        <div id="ap-step-paste">
            <label class="form-label">DS24-Promolink einf&uuml;gen</label>
            <input class="form-input" id="ap-promolink" placeholder="https://www.digistore24.com/redir/38219/fmd2039/" autocomplete="off" autocapitalize="none" spellcheck="false">
            <div class="text-xs text-muted" style="margin-top:6px">KI l&auml;dt automatisch Produkt-Daten + erstellt einen passenden Empfehlungs-Hinweis ✨</div>
            <div class="flex gap-2" style="margin-top:14px">
                <button class="btn btn-secondary" id="ap-cancel-1" style="flex:1">Abbrechen</button>
                <button class="btn btn-primary" id="ap-fetch" style="flex:2">⚡ Daten + KI laden</button>
            </div>
        </div>

        <div id="ap-step-form" class="hidden">
            <div id="ap-warning" class="hidden" style="background:#FEF3C7;border:1px solid #F59E0B;border-radius:8px;padding:10px 12px;margin-bottom:14px;font-size:13px;color:#92400e;"></div>
            <div id="ap-already" class="hidden" style="background:#FEE2E2;border:1px solid #EF4444;border-radius:8px;padding:10px 12px;margin-bottom:14px;font-size:13px;color:#991b1b;"></div>
            <div id="ap-ai-badge" class="hidden" style="background:linear-gradient(135deg,#EEF2FF,#F5F3FF);border:1px solid #A78BFA;border-radius:8px;padding:8px 12px;margin-bottom:14px;font-size:12px;color:#5B21B6;display:flex;align-items:center;gap:6px;">
                <span>✨</span><span>KI hat die Felder ausgef&uuml;llt &mdash; bitte pr&uuml;fen und ggf. anpassen</span>
            </div>
            <div id="ap-preview-box" style="display:flex;gap:12px;background:var(--bg-secondary);padding:10px;border-radius:8px;margin-bottom:14px;align-items:center;">
                <img id="ap-preview-img" src="" alt="" style="width:80px;height:80px;object-fit:cover;border-radius:6px;background:var(--border)">
                <div style="flex:1;min-width:0">
                    <div id="ap-preview-name" style="font-weight:600;font-size:14px;line-height:1.3;margin-bottom:4px;"></div>
                    <div id="ap-preview-id" style="font-size:12px;color:var(--text-muted)"></div>
                </div>
            </div>

            <div class="form-row">
                <div class="form-group"><label class="form-label">Name</label>
                    <input class="form-input" id="ap-name"></div>
                <div class="form-group"><label class="form-label">Preis (&euro;)${optLbl}</label>
                    <input class="form-input" id="ap-price" type="number" step="0.01" min="0" placeholder="leer bei Abos"></div>
            </div>
            <div class="form-row">
                <div class="form-group"><label class="form-label">Provision (%)${optLbl}</label>
                    <input class="form-input" id="ap-commission" type="number" step="0.1" min="0" max="100" placeholder="z.B. 50"></div>
                <div class="form-group"><label class="form-label">Priorit&auml;t (0&ndash;10)</label>
                    <input class="form-input" id="ap-priority" type="number" min="0" max="10" value="5"></div>
            </div>
            <div class="text-xs text-muted" style="margin-top:-8px;margin-bottom:14px;">💡 Preis/Provision findest du in deinem DS24-Affiliate-Backend &mdash; nur f&uuml;r deine eigene &Uuml;bersicht, hat keinen Einfluss auf Empfehlungen.</div>
            <div class="form-group">
                <label class="form-label">💡 Wann soll KI das empfehlen? <span style="color:var(--danger)">*</span></label>
                <textarea class="form-input" id="ap-pitch" rows="3" placeholder="z.B. Wenn jemand nach Fettverbrennung, Workout-Plan oder Abnehmen fragt"></textarea>
                <div class="text-xs text-muted" style="margin-top:4px">Wichtigstes Feld &mdash; je pr&auml;ziser, desto besser empfiehlt die KI.</div>
            </div>
            <div class="form-group">
                <label class="form-label">Beschreibung${optLbl}</label>
                <textarea class="form-input" id="ap-description" rows="2"></textarea>
            </div>
            <div class="form-group">
                <label class="form-label">🔥 Aktion endet am${optLbl}</label>
                <input class="form-input" id="ap-valid-until" type="datetime-local">
                <div class="text-xs text-muted" style="margin-top:4px">Wenn gesetzt: KI-Empfehlungen erhalten einen Live-Countdown bis zum Ablauf. Nach Ablauf erscheint &quot;Angebot nicht mehr verf&uuml;gbar&quot;.</div>
            </div>

            <div class="flex gap-2" style="margin-top:14px">
                <button class="btn btn-secondary" id="ap-back" style="flex:1">&larr; Zur&uuml;ck</button>
                <button class="btn btn-primary" id="ap-save" style="flex:2">&#9989; Aktivieren</button>
            </div>
        </div>
    `);

    let preview = null;

    document.getElementById('ap-cancel-1').addEventListener('click', () => close());
    document.getElementById('ap-back').addEventListener('click', () => {
        document.getElementById('ap-step-form').classList.add('hidden');
        document.getElementById('ap-step-paste').classList.remove('hidden');
    });

    document.getElementById('ap-fetch').addEventListener('click', async () => {
        const link = document.getElementById('ap-promolink').value.trim();
        if (!link) { Toast.error('Promolink einf&uuml;gen'); return; }
        const btn = document.getElementById('ap-fetch');
        btn.disabled = true; btn.innerHTML = '⏳ KI denkt nach&hellip;';
        try {
            const res = await API.post('/admin/affiliate-products/preview', { promolink: link });
            const data = res?.preview || res?.data?.preview;
            if (!data) throw new Error('Keine Daten erhalten');
            preview = data;

            document.getElementById('ap-preview-img').src = data.image_url || '';
            document.getElementById('ap-preview-name').textContent = data.name || 'Unbenanntes Produkt';
            document.getElementById('ap-preview-id').textContent = 'DS24 #' + data.product_id + ' \u00B7 Affiliate: ' + data.affiliate_id;
            document.getElementById('ap-name').value = data.name || '';
            document.getElementById('ap-price').value = data.price_eur || '';
            document.getElementById('ap-description').value = data.description || '';
            document.getElementById('ap-pitch').value = data.ai_pitch_hint || '';

            // KI-Badge anzeigen wenn Enrichment erfolgreich
            const aiBadge = document.getElementById('ap-ai-badge');
            if (data.ai_enriched && data.ai_pitch_hint) {
                aiBadge.classList.remove('hidden');
            } else {
                aiBadge.classList.add('hidden');
            }

            const warning = res?.warning || res?.data?.warning;
            const already = res?.already_in_list || res?.data?.already_in_list;
            const wEl = document.getElementById('ap-warning');
            const aEl = document.getElementById('ap-already');
            if (warning) { wEl.textContent = '⚠️ ' + warning; wEl.classList.remove('hidden'); } else wEl.classList.add('hidden');
            if (already) { aEl.innerHTML = '⚠️ Dieses Produkt ist bereits in deiner Liste: <strong>' + H.esc(already.name) + '</strong>'; aEl.classList.remove('hidden'); } else aEl.classList.add('hidden');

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
            product_id:         preview.product_id,
            name:               name,
            description:        document.getElementById('ap-description').value.trim(),
            image_url:          preview.image_url || '',
            price_eur:          parseFloat(document.getElementById('ap-price').value) || 0,
            commission_percent: parseFloat(document.getElementById('ap-commission').value) || 0,
            priority:           parseInt(document.getElementById('ap-priority').value, 10) || 5,
            ai_pitch_hint:      pitch,
            valid_until:        document.getElementById('ap-valid-until').value || null,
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
            <div class="text-xs text-muted" style="margin-top:4px">Leer lassen = kein Countdown. Bei gesetztem Datum erhalten KI-Empfehlungen einen Live-Timer.</div>
        </div>
        <div class="flex gap-2" style="margin-top:14px">
            <button class="btn btn-secondary" id="ape-cancel" style="flex:1">Abbrechen</button>
            <button class="btn btn-primary" id="ape-save" style="flex:2">💾 Speichern</button>
        </div>
    `);
    document.getElementById('ape-cancel').addEventListener('click', () => close());
    document.getElementById('ape-save').addEventListener('click', async () => {
        const pitch = document.getElementById('ape-pitch').value.trim();
        if (!pitch) { Toast.error('Pitch erforderlich'); return; }
        await API.patch('/admin/affiliate-products/' + id, {
            ai_pitch_hint: pitch,
            commission_percent: parseFloat(document.getElementById('ape-commission').value) || 0,
            priority: parseInt(document.getElementById('ape-priority').value, 10) || 5,
            valid_until: document.getElementById('ape-valid-until').value || null,
        });
        Toast.success('Gespeichert');
        close();
        Router.navigate('/admin/affiliate-products');
    });
}

Router.add('/admin/affiliate-products', PageAdminAffiliateProducts, { auth: true, admin: true });
