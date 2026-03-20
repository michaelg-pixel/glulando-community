/**
 * admin-funnels.js v1.6
 * v1.6: FIX Umlaute, Vorlagen immer sichtbar, besseres Layout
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
        const root = document.getElementById('fc-root');

        try {
            const res = await API.get('/admin/funnels');
            const funnels = res?.funnels || res?.data?.funnels || [];
            render(root, funnels);
        } catch (e) {
            render(root, []);
        }
    });

    function render(root, funnels) {
        const hasFunnels = funnels.length > 0;
        root.innerHTML = `
            <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:24px;flex-wrap:wrap;gap:12px">
                <div>
                    <h1 style="font-size:22px;font-weight:700;color:#1e293b;margin:0">${hasFunnels ? 'Meine Funnels' : 'Erstelle deinen ersten Funnel'}</h1>
                    <p style="font-size:13px;color:#64748b;margin:4px 0 0">${hasFunnels ? funnels.length + ' Funnel' + (funnels.length !== 1 ? 's' : '') : 'W\u00e4hle eine Vorlage oder starte den KI-Wizard'}</p>
                </div>
                <div style="display:flex;gap:8px">
                    <button id="fc-btn-wizard" style="background:${pc()};color:#fff;border:none;padding:10px 20px;border-radius:10px;font-size:13px;font-weight:600;cursor:pointer;display:flex;align-items:center;gap:6px">\u2728 KI-Wizard</button>
                    <button id="fc-btn-new" style="background:#fff;color:${pc()};border:2px solid ${pc()};padding:10px 20px;border-radius:10px;font-size:13px;font-weight:600;cursor:pointer">+ Manuell</button>
                </div>
            </div>
            ${hasFunnels ? `<div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(300px,1fr));gap:16px;margin-bottom:32px" id="fc-grid">${funnels.map(f => cardHtml(f)).join('')}</div>` : ''}
            <div style="border-top:1px solid #e2e8f0;padding-top:24px">
                <h2 style="font-size:16px;font-weight:600;color:#1e293b;margin:0 0 4px;text-align:center">${hasFunnels ? 'Neuen Funnel aus Vorlage' : 'Oder w\u00e4hle eine Vorlage'}</h2>
                <p style="font-size:13px;color:#94a3b8;text-align:center;margin:0 0 20px">Bew\u00e4hrte Funnel-Strukturen \u2014 direkt einsatzbereit</p>
                <div id="fc-tpl-area"></div>
            </div>`;

        root.querySelector('#fc-btn-wizard').onclick = () => Router.navigate('/admin/funnels/wizard');
        root.querySelector('#fc-btn-new').onclick = () => { const t = prompt('Funnel-Name:', 'Mein Funnel'); if (t) createFunnel(t, 'custom'); };
        root.querySelectorAll('[data-fid]').forEach(c => { c.onclick = () => Router.navigate('/admin/funnels/' + c.dataset.fid); });
        renderTemplates(root.querySelector('#fc-tpl-area'));
    }

    function cardHtml(f) {
        const statusMap = { draft: ['Entwurf','#94a3b8','#f1f5f9'], active: ['Aktiv','#10b981','#ecfdf5'], paused: ['Pausiert','#f59e0b','#fffbeb'], archived: ['Archiviert','#ef4444','#fef2f2'] };
        const [label, color, bg] = statusMap[f.status] || statusMap.draft;
        const conv = f.total_views > 0 ? ((f.total_conversions / f.total_views) * 100).toFixed(1) + '%' : '\u2014';
        const score = f.health_score || 0;
        const scoreColor = score >= 70 ? '#10b981' : score >= 40 ? '#f59e0b' : '#ef4444';

        return `<div data-fid="${f.id}" style="background:#fff;border-radius:14px;border:1px solid #e2e8f0;padding:20px;cursor:pointer;transition:all .2s;position:relative;overflow:hidden" onmouseover="this.style.boxShadow='0 8px 25px rgba(0,0,0,.08)';this.style.transform='translateY(-2px)'" onmouseout="this.style.boxShadow='none';this.style.transform=''">
            <div style="position:absolute;top:0;left:0;right:0;height:3px;background:${pc()}"></div>
            <div style="display:flex;align-items:start;justify-content:space-between;margin-bottom:12px">
                <h3 style="font-size:15px;font-weight:600;color:#1e293b;margin:0;flex:1;min-width:0;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;padding-right:8px">${H.esc(f.title)}</h3>
                <span style="font-size:11px;padding:3px 10px;border-radius:20px;background:${bg};color:${color};font-weight:600;white-space:nowrap">${label}</span>
            </div>
            <div style="display:flex;align-items:center;gap:16px;padding-top:12px;border-top:1px solid #f1f5f9;font-size:12px;color:#64748b">
                <span>${f.step_count || 0} Steps</span>
                <span>${f.total_views || 0} Views</span>
                <span>${conv}</span>
                <span style="margin-left:auto;display:flex;align-items:center;gap:4px">
                    <span style="width:8px;height:8px;border-radius:50%;background:${scoreColor};display:inline-block"></span>${score}/100
                </span>
            </div>
        </div>`;
    }

    function renderTemplates(area) {
        if (!area) return;
        if (typeof FunnelTemplateGallery !== 'undefined') {
            FunnelTemplateGallery.render(area, (key, tpl) => {
                const title = prompt('Funnel-Name:', tpl.label);
                if (title) createFunnel(title, key);
            });
        } else {
            const tpls = [
                { id: 'webinar', icon: '\uD83D\uDCFA', label: 'Webinar-Funnel', desc: 'Registrierung \u2192 Webinar \u2192 Salespage \u2192 Checkout', color: '#8B5CF6' },
                { id: 'vsl', icon: '\uD83C\uDFAC', label: 'VSL-Funnel', desc: 'VSL \u2192 Opt-in \u2192 Telefon \u2192 Checkout', color: '#EC4899' },
                { id: 'course', icon: '\uD83C\uDF93', label: 'Videokurs-Funnel', desc: 'Freebie \u2192 Salespage \u2192 Checkout \u2192 Kurs', color: '#F97316' },
                { id: 'optin', icon: '\uD83D\uDCE7', label: 'Opt-in Funnel', desc: 'Lead-Magnet \u2192 Danke \u2192 Follow-up', color: '#10B981' },
            ];
            area.innerHTML = `<div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(240px,1fr));gap:12px">
                ${tpls.map(t => `<div data-tpl="${t.id}" style="background:#fff;border:2px solid #e2e8f0;border-radius:14px;padding:20px;cursor:pointer;transition:all .2s" onmouseover="this.style.borderColor='${t.color}'" onmouseout="this.style.borderColor='#e2e8f0'">
                    <div style="font-size:28px;margin-bottom:8px">${t.icon}</div>
                    <div style="font-size:14px;font-weight:600;color:#1e293b;margin-bottom:4px">${t.label}</div>
                    <div style="font-size:12px;color:#64748b;line-height:1.4">${t.desc}</div>
                </div>`).join('')}
            </div>`;
            area.querySelectorAll('[data-tpl]').forEach(c => {
                c.onclick = () => { const t = tpls.find(x => x.id === c.dataset.tpl); const title = prompt('Funnel-Name:', t?.label || 'Mein Funnel'); if (title) createFunnel(title, c.dataset.tpl); };
            });
        }
    }

    async function createFunnel(title, template) {
        try {
            const res = await API.post('/admin/funnels', { title, template_type: template });
            const id = res?.id || res?.data?.id;
            if (id) { Toast.success('Funnel erstellt!'); Router.navigate('/admin/funnels/' + id); }
            else Toast.error('Fehler beim Erstellen.');
        } catch (e) { Toast.error('Fehler beim Erstellen.'); }
    }
})();
