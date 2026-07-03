/**
 * glulando — Admin Builder Pages v1.3 (03.07.2026)
 *
 * Liste der Builder-Pages (KI Page/Funnel Builder Phase 2).
 * Route: /admin/builder — Editor: /admin/builder-editor?id=X
 * Mobil-optimiert. API: /admin/builder/pages (BuilderPageController).
 * v1.3: 🔗 Link-kopieren-Button fuer ALLE Seiten (vorher nur Live).
 * v1.2: Gruppierung nach Funnel (funnel_name + Schritt-Badge). Einzelseiten
 *       (ohne Funnel) separat gebuendelt -> bessere Uebersicht.
 * v1.1: Navigation via location.href (Router.navigate nicht garantiert).
 */

Router.add('/admin/builder', async function PageAdminBuilder(_, el) {
    Layout.setTitle('Funnels & Seiten');

    const go = (url) => { location.href = url; };

    // Seiten nach Funnel gruppieren (Reihenfolge kommt schon sortiert vom Backend)
    const groupByFunnel = (pages) => {
        const funnels = new Map(); // funnel_id -> {name, pages:[]}
        const singles = [];
        pages.forEach(p => {
            if (p.funnel_id) {
                if (!funnels.has(p.funnel_id)) {
                    funnels.set(p.funnel_id, { name: p.funnel_name || 'Funnel', pages: [] });
                }
                funnels.get(p.funnel_id).pages.push(p);
            } else singles.push(p);
        });
        return { funnels, singles };
    };

    const render = async () => {
        el.innerHTML = '<div class="skeleton" style="height:400px"></div>';
        const res = await API.get('/admin/builder/pages');
        const pages = res?.pages || [];
        const { funnels, singles } = groupByFunnel(pages);

        let listHtml;
        if (pages.length === 0) {
            listHtml = `
                <div class="card"><div class="card-body" style="text-align:center;padding:40px 20px">
                    <div style="font-size:42px;margin-bottom:8px">🧩</div>
                    <h3 style="margin:0 0 6px">Noch keine Seiten</h3>
                    <p class="text-sm text-muted" style="margin:0 0 16px">Erstelle deine erste Landingpage — sie läuft direkt auf deiner Subdomain.</p>
                    <button class="btn btn-primary" id="bld-add-empty">＋ Erste Seite erstellen</button>
                </div></div>`;
        } else {
            let html = '';
            funnels.forEach((f, fid) => {
                const live = f.pages.filter(p => p.status === 'published').length;
                html += `
                <div class="bld-funnel" style="margin-bottom:18px">
                    <div style="display:flex;align-items:center;gap:8px;margin:0 2px 8px">
                        <span style="font-size:18px">🎯</span>
                        <strong style="font-size:16px;flex:1;min-width:0">${H.esc(f.name)}</strong>
                        <span class="text-xs text-muted">${f.pages.length} Seite${f.pages.length === 1 ? '' : 'n'} · ${live} live</span>
                    </div>
                    <div style="border-left:2px solid var(--border,#e2e8f0);padding-left:10px;margin-left:8px">
                        ${f.pages.map(p => card(p, true)).join('')}
                    </div>
                </div>`;
            });
            if (singles.length) {
                html += `
                <div class="bld-funnel" style="margin-bottom:18px">
                    <div style="display:flex;align-items:center;gap:8px;margin:0 2px 8px">
                        <span style="font-size:18px">📄</span>
                        <strong style="font-size:16px">Einzelne Seiten</strong>
                        <span class="text-xs text-muted">${singles.length}</span>
                    </div>
                    ${singles.map(p => card(p, false)).join('')}
                </div>`;
            }
            listHtml = html;
        }

        el.innerHTML = `
        <div class="gl-bld-list" style="max-width:880px;margin:0 auto;padding:0 16px;">
            <div class="flex justify-between items-center mb-3" style="flex-wrap:wrap;gap:8px;">
                <div>
                    <h1 class="page-title" style="margin:0">🧩 Funnels &amp; Seiten</h1>
                    <p class="text-sm text-muted" style="margin:4px 0 0">Landingpages für deine Angebote — nach Funnel gruppiert</p>
                </div>
                <button class="btn btn-primary" id="bld-add" style="padding:10px 16px">＋ Neue Seite</button>
            </div>
            <div id="bld-list">${listHtml}</div>
        </div>`;

        const add = () => createPage();
        const b1 = document.getElementById('bld-add');
        const b2 = document.getElementById('bld-add-empty');
        if (b1) b1.onclick = add;
        if (b2) b2.onclick = add;

        el.querySelectorAll('.bld-open').forEach(b => b.onclick = e => {
            go('/admin/builder-editor?id=' + e.currentTarget.dataset.id);
        });
        el.querySelectorAll('.bld-del').forEach(b => b.onclick = async e => {
            e.stopPropagation();
            if (!confirm('Seite wirklich löschen?')) return;
            await API.delete(`/admin/builder/pages/${e.currentTarget.dataset.id}`);
            Toast.success('Gelöscht');
            render();
        });
        el.querySelectorAll('.bld-pub').forEach(t => t.onchange = async e => {
            const id = e.currentTarget.dataset.id;
            await API.patch(`/admin/builder/pages/${id}`, { status: e.currentTarget.checked ? 'published' : 'draft' });
            Toast.success(e.currentTarget.checked ? 'Veröffentlicht' : 'Auf Entwurf gesetzt');
            render();
        });
        el.querySelectorAll('.bld-copy').forEach(b => b.onclick = e => {
            e.stopPropagation();
            const url = location.origin + e.currentTarget.dataset.url;
            navigator.clipboard?.writeText(url).then(() => Toast.success('Link kopiert'));
        });
    };

    function card(p, inFunnel) {
        const pub = p.status === 'published';
        const conv = p.views > 0 ? ((p.cta_clicks / p.views) * 100).toFixed(1) + '%' : '–';
        const step = (inFunnel && p.funnel_step)
            ? `<span class="text-xs" style="padding:2px 7px;border-radius:10px;background:var(--bg-secondary);flex-shrink:0">Schritt ${p.funnel_step}</span>`
            : '';
        return `
        <div class="card mb-2"><div class="card-body" style="padding:14px 16px">
            <div style="display:flex;justify-content:space-between;align-items:flex-start;gap:12px;flex-wrap:wrap">
                <div style="flex:1;min-width:200px;cursor:pointer" class="bld-open" data-id="${p.id}">
                    <div style="display:flex;align-items:center;gap:8px;margin-bottom:4px;flex-wrap:wrap">
                        ${step}
                        <strong style="font-size:15px">${H.esc(p.title)}</strong>
                        <span class="text-xs" style="padding:2px 8px;border-radius:10px;background:${pub ? 'var(--success)' : 'var(--bg-secondary)'};color:${pub ? '#fff' : 'inherit'}">${pub ? 'Live' : 'Entwurf'}</span>
                    </div>
                    <div class="text-xs text-muted" style="word-break:break-all">${H.esc(p.url)}</div>
                    <div class="text-xs text-muted" style="margin-top:6px">👁 ${p.views} Aufrufe · 🖱 ${p.cta_clicks} Klicks · 📈 ${conv}</div>
                </div>
                <div style="display:flex;gap:6px;align-items:center;flex-shrink:0;flex-wrap:wrap">
                    <label class="switch" title="Live schalten"><input type="checkbox" class="bld-pub" data-id="${p.id}" ${pub ? 'checked' : ''}><span class="slider round"></span></label>
                    <button class="btn btn-ghost bld-copy" data-url="${H.esc(p.url)}" style="padding:6px 10px" title="${pub ? 'Link kopieren' : 'Link kopieren (Seite noch Entwurf)'}">🔗</button>
                    <button class="btn btn-ghost bld-open" data-id="${p.id}" style="padding:6px 10px" title="Bearbeiten">✏️</button>
                    <button class="btn btn-ghost bld-del" data-id="${p.id}" style="padding:6px 10px" title="Löschen">🗑️</button>
                </div>
            </div>
        </div></div>`;
    }

    async function createPage() {
        const title = prompt('Wie soll die Seite heißen?');
        if (!title || !title.trim()) return;
        const res = await API.post('/admin/builder/pages', {
            title: title.trim(),
            blocks: [{ type: 'hero', props: { headline: title.trim(), subheadline: '', cta_text: 'Jetzt starten', cta_url: '#' } }],
        });
        if (res?.id) {
            Toast.success('Seite erstellt');
            go('/admin/builder-editor?id=' + res.id);
        }
    }

    render();
}, { auth: true, admin: true });
