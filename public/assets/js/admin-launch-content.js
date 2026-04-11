/**
 * glulando — Admin Launch Content Manager v1.0
 * Route: /admin/launch-content
 * Generate, preview, edit launch posts + AI images
 * 20260412-v001
 */

async function PageAdminLaunchContent(_, el) {
    Layout.setTitle('Launch-Content');
    el.innerHTML = '<h1 class="page-title">Launch-Content Manager</h1><div class="skeleton" style="height:200px"></div>';

    let drafts = [];
    const res = await API.get('/admin/launch/drafts');
    drafts = res?.data?.drafts || [];

    const hasDrafts = drafts.length > 0;

    el.innerHTML = `
    <style>
    .lc-header{display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:8px;margin-bottom:16px;}
    .lc-draft{border:1px solid var(--border);border-radius:12px;padding:16px;margin-bottom:12px;background:var(--bg-secondary);transition:all .2s;}
    .lc-draft.published{border-color:#22c55e;opacity:.7;}
    .lc-draft.skipped{border-color:#94a3b8;opacity:.5;}
    .lc-meta{display:flex;gap:8px;flex-wrap:wrap;margin-bottom:10px;font-size:12px;}
    .lc-badge{padding:3px 8px;border-radius:6px;font-weight:600;font-size:11px;}
    .lc-badge-day{background:var(--primary);color:#fff;}
    .lc-badge-status{background:#f1f5f9;color:#475569;}
    .lc-badge-published{background:#dcfce7;color:#166534;}
    .lc-push-preview{background:var(--bg);border:1px solid var(--border);border-radius:8px;padding:10px 12px;margin-bottom:10px;}
    .lc-push-title{font-weight:700;font-size:14px;margin-bottom:2px;}
    .lc-push-body{font-size:13px;color:var(--text-muted);}
    .lc-post-preview{font-size:13px;line-height:1.5;color:var(--text-secondary);white-space:pre-wrap;
        max-height:120px;overflow:hidden;transition:max-height .3s;margin-bottom:10px;}
    .lc-post-preview.expanded{max-height:none;}
    .lc-img{width:100%;max-height:160px;object-fit:cover;border-radius:8px;margin-bottom:10px;}
    .lc-actions{display:flex;gap:6px;flex-wrap:wrap;}
    .lc-actions .btn{font-size:12px;padding:6px 12px;}
    .lc-edit-area{margin-top:10px;display:none;}
    .lc-edit-area textarea{width:100%;min-height:120px;font-size:13px;font-family:inherit;border-radius:8px;
        border:1px solid var(--border);padding:10px;resize:vertical;background:var(--bg);}
    .lc-edit-area input{width:100%;font-size:13px;border-radius:8px;border:1px solid var(--border);
        padding:8px 10px;margin-bottom:6px;background:var(--bg);}
    .lc-progress{margin:16px 0;text-align:center;}
    .lc-progress-bar{height:6px;background:var(--border);border-radius:3px;overflow:hidden;margin-top:8px;}
    .lc-progress-fill{height:100%;background:var(--primary);transition:width .5s;border-radius:3px;}
    @media(max-width:600px){.lc-actions{flex-direction:column;}.lc-actions .btn{width:100%;}}
    </style>
    <div class="lc-header">
        <h1 class="page-title" style="margin:0">Launch-Content</h1>
        <div style="display:flex;gap:8px;flex-wrap:wrap;">
            ${hasDrafts ? '<button class="btn btn-secondary btn-sm" id="lc-gen-images">🎨 Alle Bilder generieren</button>' : ''}
            <button class="btn btn-primary btn-sm" id="lc-generate">${hasDrafts ? '🔄 Neu generieren' : '🚀 Launch-Posts generieren'}</button>
        </div>
    </div>
    ${hasDrafts ? '' : '<div class="card"><div class="card-body text-center" style="padding:40px;"><p style="font-size:15px;margin-bottom:12px;">Noch keine Launch-Drafts vorhanden.</p><p class="text-muted text-sm">Klicke "Launch-Posts generieren" um 9 Posts + Push-Nachrichten als Drafts zu erstellen.</p></div></div>'}
    <div id="lc-progress-wrap"></div>
    <div id="lc-drafts">${hasDrafts ? drafts.map((d, i) => renderDraft(d, i)).join('') : ''}</div>`;

    // Generate drafts
    el.querySelector('#lc-generate')?.addEventListener('click', async function() {
        if (hasDrafts && !confirm('Bestehende Drafts ueberschreiben?')) return;
        this.disabled = true; this.textContent = '⏳ Generiere...';
        const r = await API.post('/admin/launch/generate-drafts');
        if (r) { Toast.success('Drafts erstellt!'); Router.navigate('/admin/launch-content', true); }
        else { this.disabled = false; this.textContent = '🚀 Generieren'; }
    });

    // Generate ALL images sequentially
    el.querySelector('#lc-gen-images')?.addEventListener('click', async function() {
        this.disabled = true;
        const wrap = el.querySelector('#lc-progress-wrap');
        const total = drafts.filter(d => !d.image_url && d.post).length;
        if (!total) { Toast.info('Alle Bilder schon vorhanden'); this.disabled = false; return; }
        let done = 0;
        wrap.innerHTML = `<div class="lc-progress"><span id="lc-prog-text">0 / ${total} Bilder...</span>
            <div class="lc-progress-bar"><div class="lc-progress-fill" id="lc-prog-bar" style="width:0%"></div></div></div>`;

        for (let i = 0; i < drafts.length; i++) {
            if (drafts[i].image_url || !drafts[i].post) continue;
            try {
                const r = await API.post('/admin/launch/drafts/' + i + '/image');
                if (r?.data?.url) {
                    drafts[i].image_url = r.data.url;
                    const card = el.querySelector('#lc-draft-' + i);
                    if (card) {
                        const imgSlot = card.querySelector('.lc-img-slot');
                        if (imgSlot) imgSlot.innerHTML = '<img class="lc-img" src="' + H.esc(r.data.url) + '">';
                    }
                }
            } catch (e) { console.warn('Image gen failed for', i, e); }
            done++;
            el.querySelector('#lc-prog-text').textContent = done + ' / ' + total + ' Bilder...';
            el.querySelector('#lc-prog-bar').style.width = Math.round((done / total) * 100) + '%';
        }
        wrap.innerHTML = '<div class="lc-progress"><span style="color:var(--success)">✅ Alle Bilder generiert!</span></div>';
        this.disabled = false;
        setTimeout(() => wrap.innerHTML = '', 3000);
    });

    // Delegate events
    el.querySelector('#lc-drafts')?.addEventListener('click', async function(e) {
        const idx = +e.target.closest('[data-idx]')?.dataset.idx;
        if (isNaN(idx)) return;

        // Toggle expand
        if (e.target.closest('.lc-expand')) {
            el.querySelector('#lc-post-' + idx)?.classList.toggle('expanded');
            return;
        }

        // Toggle edit
        if (e.target.closest('.lc-edit-btn')) {
            const area = el.querySelector('#lc-edit-' + idx);
            if (area) area.style.display = area.style.display === 'none' ? 'block' : 'none';
            return;
        }

        // Save edit
        if (e.target.closest('.lc-save-btn')) {
            const card = el.querySelector('#lc-draft-' + idx);
            const push_title = card.querySelector('.lc-edit-push-title')?.value || '';
            const push_body = card.querySelector('.lc-edit-push-body')?.value || '';
            const post = card.querySelector('.lc-edit-post')?.value || '';
            const btn = e.target.closest('.lc-save-btn');
            btn.disabled = true; btn.textContent = '...';
            await API.patch('/admin/launch/drafts/' + idx, { push_title, push_body, post });
            btn.disabled = false; btn.textContent = '💾 Speichern';
            Toast.success('Gespeichert!');
            Router.navigate('/admin/launch-content', true);
            return;
        }

        // Generate single image
        if (e.target.closest('.lc-img-btn')) {
            const btn = e.target.closest('.lc-img-btn');
            btn.disabled = true; btn.textContent = '⏳...';
            const r = await API.post('/admin/launch/drafts/' + idx + '/image');
            btn.disabled = false; btn.textContent = '🎨 Bild';
            if (r?.data?.url) {
                const card = el.querySelector('#lc-draft-' + idx);
                const imgSlot = card?.querySelector('.lc-img-slot');
                if (imgSlot) imgSlot.innerHTML = '<img class="lc-img" src="' + H.esc(r.data.url) + '">';
                Toast.success('Bild generiert!');
            }
            return;
        }

        // Skip/unskip
        if (e.target.closest('.lc-skip-btn')) {
            const d = drafts[idx];
            const newStatus = d.status === 'skipped' ? 'draft' : 'skipped';
            await API.patch('/admin/launch/drafts/' + idx, { status: newStatus });
            Toast.success(newStatus === 'skipped' ? 'Uebersprungen' : 'Wieder aktiv');
            Router.navigate('/admin/launch-content', true);
        }
    });
}

function renderDraft(d, i) {
    const dayLabel = d.offset === 0 ? 'Launch' : d.offset <= 6 ? 'Welle 1 · Tag ' + (d.offset + 1) : 'Welle 2 · Tag ' + (d.offset - 8);
    const statusCls = d.status === 'published' ? 'published' : d.status === 'skipped' ? 'skipped' : '';
    const statusBadge = d.status === 'published' ? '<span class="lc-badge lc-badge-published">✅ Veroeffentlicht</span>'
        : d.status === 'skipped' ? '<span class="lc-badge lc-badge-status">⏭ Uebersprungen</span>'
        : '<span class="lc-badge lc-badge-status">📝 Draft</span>';

    return `<div class="lc-draft ${statusCls}" id="lc-draft-${i}" data-idx="${i}">
        <div class="lc-meta">
            <span class="lc-badge lc-badge-day">Tag ${d.offset} · ${d.hour}:00</span>
            ${statusBadge}
            <span class="lc-badge lc-badge-status">${dayLabel}</span>
        </div>
        <div class="lc-push-preview">
            <div class="lc-push-title">${H.esc(d.push_title || '')}</div>
            <div class="lc-push-body">${H.esc(d.push_body || '')}</div>
        </div>
        <div class="lc-img-slot">${d.image_url ? '<img class="lc-img" src="' + H.esc(d.image_url) + '">' : ''}</div>
        ${d.post ? '<div class="lc-post-preview" id="lc-post-' + i + '">' + H.esc(d.post) + '</div>' : '<div class="text-sm text-muted" style="margin-bottom:10px;">Nur Push, kein Community-Post</div>'}
        <div class="lc-actions">
            ${d.post ? '<button class="btn btn-ghost btn-sm lc-expand" data-idx="' + i + '">👁 Mehr/Weniger</button>' : ''}
            <button class="btn btn-secondary btn-sm lc-edit-btn" data-idx="${i}">✏️ Bearbeiten</button>
            <button class="btn btn-secondary btn-sm lc-img-btn" data-idx="${i}">🎨 Bild</button>
            <button class="btn btn-ghost btn-sm lc-skip-btn" data-idx="${i}">${d.status === 'skipped' ? '↩ Aktivieren' : '⏭ Skip'}</button>
        </div>
        <div class="lc-edit-area" id="lc-edit-${i}">
            <input class="lc-edit-push-title" value="${H.esc(d.push_title || '')}" placeholder="Push-Titel">
            <input class="lc-edit-push-body" value="${H.esc(d.push_body || '')}" placeholder="Push-Body">
            <textarea class="lc-edit-post" placeholder="Community-Post Text">${H.esc(d.post || '')}</textarea>
            <button class="btn btn-primary btn-sm lc-save-btn" data-idx="${i}" style="margin-top:6px;width:100%;">💾 Speichern</button>
        </div>
    </div>`;
}

Router.add('/admin/launch-content', PageAdminLaunchContent, { auth: true, admin: true });
