/**
 * admin-funnels.js v2.0
 * v2.0: Umlaute korrigiert (HTML-Entities + Unicode-Escapes)
 * v1.9: Dankeseite-URL unter Startseite in Funnel-Card
 * v1.8: Entry-URL sichtbar in Funnel-Card mit Copy-Button
 * v1.7: Loeschen-Button, Inline-Formular statt prompt(), Vorlagen immer da
 */
(function () {
    let brandColor = null;

    async function loadBranding() {
        try {
            const res = await API.get('/webapp/branding');
            if (res?.primary_color) brandColor = res.primary_color;
        } catch (e) {}
    }

    function pc(f) { return brandColor || f || '#6366f1'; }

    Router.add('/admin/funnels', async () => {
        Layout.setTitle('Funnels');
        await loadBranding();
        const main = document.getElementById('page-content') || document.querySelector('.page-content');
        if (!main) return;
        main.innerHTML = '<div style="max-width:1100px;margin:0 auto;padding:20px 16px" id="fc-root"><div style="text-align:center;padding:40px 0;color:#94a3b8">Laden...</div></div>';
        await loadPage();
    });

    async function loadPage() {
        const root = document.getElementById('fc-root');
        if (!root) return;
        try {
            const res = await API.get('/admin/funnels');
            const funnels = res?.funnels || res?.data?.funnels || [];
            renderPage(root, funnels);
        } catch (e) { renderPage(root, []); }
    }

    function renderPage(root, funnels) {
        const has = funnels.length > 0;
        root.innerHTML = `
            <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:20px;flex-wrap:wrap;gap:12px">
                <div>
                    <h1 style="font-size:22px;font-weight:700;color:#1e293b;margin:0">${has ? 'Meine Funnels' : 'Erstelle deinen ersten Funnel'}</h1>
                    <p style="font-size:13px;color:#64748b;margin:4px 0 0">${has ? funnels.length + ' Funnel' + (funnels.length !== 1 ? 's' : '') : 'W&auml;hle eine Vorlage oder starte den KI-Wizard'}</p>
                </div>
                <div style="display:flex;gap:8px">
                    <button id="fc-btn-wizard" style="background:${pc()};color:#fff;border:none;padding:10px 20px;border-radius:10px;font-size:13px;font-weight:600;cursor:pointer">&#10024; KI-Wizard</button>
                    <button id="fc-btn-new" style="background:#fff;color:${pc()};border:2px solid ${pc()};padding:10px 20px;border-radius:10px;font-size:13px;font-weight:600;cursor:pointer">+ Manuell</button>
                </div>
            </div>
            <div id="fc-create-form" style="display:none;margin-bottom:20px;background:#fff;border:2px solid ${pc()};border-radius:14px;padding:20px">
                <h3 style="font-size:15px;font-weight:600;margin:0 0 12px;color:#1e293b">Neuer Funnel</h3>
                <div style="display:flex;gap:10px;flex-wrap:wrap">
                    <input id="fc-new-title" placeholder="Funnel-Name eingeben..." style="flex:1;min-width:200px;padding:10px 14px;border:1.5px solid #e2e8f0;border-radius:10px;font-size:13px;outline:none" />
                    <button id="fc-create-btn" style="background:${pc()};color:#fff;border:none;padding:10px 20px;border-radius:10px;font-size:13px;font-weight:600;cursor:pointer">Erstellen</button>
                    <button id="fc-cancel-btn" style="background:none;border:1.5px solid #e2e8f0;padding:10px 16px;border-radius:10px;font-size:13px;cursor:pointer;color:#64748b">Abbrechen</button>
                </div>
            </div>
            ${has ? '<div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(300px,1fr));gap:16px;margin-bottom:32px" id="fc-grid">' + funnels.map(f => cardHtml(f)).join('') + '</div>' : ''}
            <div style="border-top:1px solid #e2e8f0;padding-top:24px">
                <h2 style="font-size:16px;font-weight:600;color:#1e293b;margin:0 0 4px;text-align:center">${has ? 'Neuen Funnel aus Vorlage' : 'Oder w&auml;hle eine Vorlage'}</h2>
                <p style="font-size:13px;color:#94a3b8;text-align:center;margin:0 0 20px">Bew&auml;hrte Funnel-Strukturen &#8212; direkt einsatzbereit</p>
                <div id="fc-tpl-area"></div>
            </div>`;

        root.querySelector('#fc-btn-wizard').onclick = () => Router.navigate('/admin/funnels/wizard');
        root.querySelector('#fc-btn-new').onclick = () => { root.querySelector('#fc-create-form').style.display = 'block'; root.querySelector('#fc-new-title').focus(); };
        root.querySelector('#fc-cancel-btn').onclick = () => { root.querySelector('#fc-create-form').style.display = 'none'; root.querySelector('#fc-new-title').value = ''; };
        root.querySelector('#fc-create-btn').onclick = () => { const t = root.querySelector('#fc-new-title').value.trim(); if (!t) { Toast.error('Bitte Titel eingeben.'); return; } createFunnel(t, 'custom'); };
        root.querySelector('#fc-new-title').addEventListener('keydown', e => { if (e.key === 'Enter') root.querySelector('#fc-create-btn').click(); if (e.key === 'Escape') root.querySelector('#fc-cancel-btn').click(); });

        root.querySelectorAll('[data-fid]').forEach(c => {
            c.querySelector('.fc-card-open')?.addEventListener('click', e => { e.stopPropagation(); Router.navigate('/admin/funnels/' + c.dataset.fid); });
            c.querySelector('.fc-card-del')?.addEventListener('click', e => { e.stopPropagation(); deleteFunnel(c.dataset.fid, c.querySelector('.fc-card-title')?.textContent || 'Funnel'); });
            c.querySelectorAll('.fc-url-copy').forEach(btn => btn.addEventListener('click', e => { e.stopPropagation(); copyUrl(e.currentTarget); }));
            c.querySelectorAll('.fc-url-open').forEach(btn => btn.addEventListener('click', e => { e.stopPropagation(); window.open(e.currentTarget.dataset.href, '_blank'); }));
            c.addEventListener('click', () => Router.navigate('/admin/funnels/' + c.dataset.fid));
        });

        renderTemplates(root.querySelector('#fc-tpl-area'));
    }

    function urlRowHtml(label, url, cssClass) {
        const shortUrl = url.replace('https://', '');
        return '<div class="fc-url-row" style="display:flex;align-items:center;gap:6px;margin-bottom:6px;padding:7px 10px;background:#f8fafc;border-radius:8px;border:1px solid #e2e8f0">'
            + '<span style="font-size:10px;font-weight:600;color:#94a3b8;text-transform:uppercase;letter-spacing:.5px;flex-shrink:0;min-width:52px">' + label + '</span>'
            + '<svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="#64748b" stroke-width="2" style="flex-shrink:0"><path d="M10 13a5 5 0 0 0 7.54.54l3-3a5 5 0 0 0-7.07-7.07l-1.72 1.71"/><path d="M14 11a5 5 0 0 0-7.54-.54l-3 3a5 5 0 0 0 7.07 7.07l1.71-1.71"/></svg>'
            + '<span style="flex:1;font-size:11px;color:#475569;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;font-family:monospace">' + H.esc(shortUrl) + '</span>'
            + '<button class="fc-url-copy" data-url="' + H.esc(url) + '" title="URL kopieren" style="background:none;border:none;cursor:pointer;padding:2px 4px;color:#64748b;flex-shrink:0;-webkit-tap-highlight-color:transparent">'
            + '<svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="9" y="9" width="13" height="13" rx="2"/><path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"/></svg></button>'
            + '<button class="fc-url-open" data-href="' + H.esc(url) + '" title="Im neuen Tab &ouml;ffnen" style="background:none;border:none;cursor:pointer;padding:2px 4px;color:#64748b;flex-shrink:0;-webkit-tap-highlight-color:transparent">'
            + '<svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"/><polyline points="15 3 21 3 21 9"/><line x1="10" y1="14" x2="21" y2="3"/></svg></button>'
            + '</div>';
    }

    function cardHtml(f) {
        const statusMap = { draft: ['Entwurf','#94a3b8','#f1f5f9'], active: ['Aktiv','#10b981','#ecfdf5'], paused: ['Pausiert','#f59e0b','#fffbeb'], archived: ['Archiviert','#ef4444','#fef2f2'] };
        const [label, color, bg] = statusMap[f.status] || statusMap.draft;
        const conv = f.total_views > 0 ? ((f.total_conversions / f.total_views) * 100).toFixed(1) + '%' : '&#8212;';
        const score = f.health_score || 0;
        const scoreColor = score >= 70 ? '#10b981' : score >= 40 ? '#f59e0b' : '#ef4444';
        const entryUrl = f.entry_url || '';
        const tyUrl = f.thankyou_url || '';
        const hasUrls = entryUrl || tyUrl;

        return '<div data-fid="' + f.id + '" style="background:#fff;border-radius:14px;border:1px solid #e2e8f0;padding:20px;cursor:pointer;transition:all .2s;position:relative;overflow:hidden" onmouseover="this.style.boxShadow=\'0 8px 25px rgba(0,0,0,.08)\'" onmouseout="this.style.boxShadow=\'none\'">'
            + '<div style="position:absolute;top:0;left:0;right:0;height:3px;background:' + pc() + '"></div>'
            + '<div style="display:flex;align-items:start;justify-content:space-between;margin-bottom:10px">'
            + '<h3 class="fc-card-title" style="font-size:15px;font-weight:600;color:#1e293b;margin:0;flex:1;min-width:0;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;padding-right:8px">' + H.esc(f.title) + '</h3>'
            + '<span style="font-size:11px;padding:3px 10px;border-radius:20px;background:' + bg + ';color:' + color + ';font-weight:600;white-space:nowrap">' + label + '</span></div>'
            + (hasUrls ? '<div style="margin-bottom:10px">' : '')
            + (entryUrl ? urlRowHtml('Start', entryUrl) : '')
            + (tyUrl ? urlRowHtml('Danke', tyUrl) : '')
            + (hasUrls ? '</div>' : '')
            + '<div style="display:flex;align-items:center;gap:16px;padding-top:10px;border-top:1px solid #f1f5f9;font-size:12px;color:#64748b">'
            + '<span>' + (f.step_count || 0) + ' Steps</span><span>' + (f.total_views || 0) + ' Views</span><span>' + conv + '</span>'
            + '<span style="margin-left:auto;display:flex;align-items:center;gap:4px"><span style="width:8px;height:8px;border-radius:50%;background:' + scoreColor + ';display:inline-block"></span>' + score + '/100</span></div>'
            + '<div style="display:flex;gap:8px;margin-top:12px">'
            + '<button class="fc-card-open" style="flex:1;padding:7px;border-radius:8px;border:1px solid #e2e8f0;background:#fff;font-size:12px;cursor:pointer;color:#334155">&Ouml;ffnen</button>'
            + '<button class="fc-card-del" style="padding:7px 12px;border-radius:8px;border:1px solid #fecaca;background:#fff;font-size:12px;cursor:pointer;color:#ef4444" title="L&ouml;schen">&#128465;</button></div></div>';
    }

    function copyUrl(btn) {
        const url = btn.dataset.url;
        if (!url) return;
        navigator.clipboard.writeText(url).then(() => {
            Toast?.success?.('URL kopiert!');
            btn.innerHTML = '<svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="#10b981" stroke-width="2"><polyline points="20 6 9 17 4 12"/></svg>';
            setTimeout(() => {
                btn.innerHTML = '<svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="9" y="9" width="13" height="13" rx="2"/><path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"/></svg>';
            }, 2000);
        }).catch(() => {
            const ta = document.createElement('textarea');
            ta.value = url; ta.style.position = 'fixed'; ta.style.opacity = '0';
            document.body.appendChild(ta); ta.select(); document.execCommand('copy');
            document.body.removeChild(ta);
            Toast?.success?.('URL kopiert!');
        });
    }

    async function deleteFunnel(id, title) {
        const card = document.querySelector('[data-fid="' + id + '"]');
        if (!card) return;
        const delBtn = card.querySelector('.fc-card-del');
        if (delBtn.dataset.confirm === '1') {
            delBtn.disabled = true; delBtn.textContent = '...';
            try {
                await API.del('/admin/funnels/' + id);
                Toast.success('Funnel gel\u00f6scht.');
                card.style.opacity = '0'; card.style.transform = 'scale(.95)'; card.style.transition = 'all .3s';
                setTimeout(() => { card.remove(); updateCount(); }, 300);
            } catch (e) { Toast.error('Fehler beim L\u00f6schen.'); delBtn.disabled = false; delBtn.textContent = '&#128465;'; }
            return;
        }
        delBtn.dataset.confirm = '1'; delBtn.textContent = 'Wirklich?'; delBtn.style.background = '#fef2f2';
        setTimeout(() => { if (delBtn.dataset.confirm === '1') { delBtn.dataset.confirm = '0'; delBtn.textContent = '&#128465;'; delBtn.style.background = '#fff'; } }, 3000);
    }

    function updateCount() {
        const grid = document.getElementById('fc-grid');
        if (!grid) return;
        if (grid.querySelectorAll('[data-fid]').length === 0) loadPage();
    }

    function renderTemplates(area) {
        if (!area || typeof FunnelTemplateGallery === 'undefined') return;
        FunnelTemplateGallery.render(area, (key, tpl) => {
            const form = document.getElementById('fc-create-form');
            const input = document.getElementById('fc-new-title');
            if (form && input) {
                form.style.display = 'block'; input.value = tpl.label; input.focus(); input.select();
                form.dataset.tpl = key;
                document.getElementById('fc-create-btn').onclick = () => { const t = input.value.trim(); if (!t) return; createFunnel(t, key); };
            }
        });
    }

    async function createFunnel(title, template) {
        const btn = document.getElementById('fc-create-btn');
        if (btn) { btn.disabled = true; btn.textContent = 'Wird erstellt...'; }
        try {
            const res = await API.post('/admin/funnels', { title, template_type: template });
            const id = res?.id || res?.data?.id;
            if (id) { Toast.success('Funnel erstellt!'); Router.navigate('/admin/funnels/' + id); }
            else Toast.error('Fehler beim Erstellen.');
        } catch (e) { Toast.error('Fehler beim Erstellen.'); }
        if (btn) { btn.disabled = false; btn.textContent = 'Erstellen'; }
    }
})();
