/**
 * glulando — Admin Landing Pages v1.2
 * v1.2: Visual Builder Button + Quadratische Create-Cards
 */
const LP_TYPES = { salespage:'💰 Salespage', optin:'📧 Opt-in', thankyou:'🙏 Danke', vsl_page:'🎬 VSL', funnel:'🎯 Funnel', custom:'✏️ Custom' };
const LP_COLORS = { salespage:'#8B5CF6', optin:'#3B82F6', thankyou:'#10B981', vsl_page:'#EF4444', funnel:'#F59E0B', custom:'#6B7280' };

function _lpKi() { window.LandingPageWizard ? LandingPageWizard.open() : Toast.error('KI-Wizard wird geladen... Bitte Seite neu laden.'); }
function _lpManual(loadFn) { if (typeof openLandingPageEditor === 'function') openLandingPageEditor(null, null, loadFn); else Toast.error('Editor nicht geladen'); }

function _lpCard(p) {
    const c = LP_COLORS[p.page_type] || '#6B7280', cr = p.view_count > 0 ? ((p.conversion_count||0)/p.view_count*100).toFixed(1) : null;
    return `<div class="card mb-3" style="border-left:4px solid ${c}">
    <div class="card-body" style="padding:14px 16px"><div class="flex justify-between items-center" style="gap:12px">
        <div style="flex:1;min-width:0">
            <div class="font-semibold" style="font-size:15px;margin-bottom:6px">${H.esc(p.title)}</div>
            <div class="flex gap-2 flex-wrap" style="margin-bottom:6px">
                <span class="badge badge-${p.status==='published'?'success':'neutral'}">${p.status==='published'?'✅ Live':'📝 Entwurf'}</span>
                <span class="badge" style="background:${c}15;color:${c};border:1px solid ${c}30">${LP_TYPES[p.page_type]||p.page_type}</span>
                ${p.slug?`<span class="badge badge-neutral" style="font-family:monospace;font-size:11px">/p/${H.esc(p.slug)}</span>`:''}
            </div>
            <div class="flex gap-4 text-sm text-muted">
                <span>👁 ${p.view_count||0}</span><span>🎯 ${p.conversion_count||0}</span>
                ${cr?`<span style="color:var(--primary);font-weight:600">${cr}% CR</span>`:''}
                ${p.created_at?`<span>${new Date(p.created_at).toLocaleDateString('de-DE')}</span>`:''}
            </div>
        </div>
        <div class="flex gap-2" style="flex-shrink:0;flex-wrap:wrap">
            <button class="btn btn-primary btn-sm lp-builder" data-id="${p.id}" title="Visual Builder">🎨</button>
            <button class="btn btn-secondary btn-sm lp-edit" data-id="${p.id}" title="Editor">✏️</button>
            <button class="btn btn-ghost btn-sm lp-toggle" data-id="${p.id}" data-s="${p.status}">${p.status==='published'?'📴':'📡'}</button>
            ${p.slug?`<a href="/p/${H.esc(p.slug)}" target="_blank" class="btn btn-ghost btn-sm">👁</a>`:''}
            <button class="btn btn-danger btn-sm lp-del" data-id="${p.id}">✕</button>
        </div>
    </div></div></div>`;
}

function _lpKpi(pages) {
    const v = pages.reduce((s,p)=>s+(p.view_count||0),0), c = pages.reduce((s,p)=>s+(p.conversion_count||0),0), l = pages.filter(p=>p.status==='published').length;
    return `<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(110px,1fr));gap:12px;margin-bottom:20px">
        ${[['Seiten',pages.length,''],['Live',l,'var(--success)'],['👁 Views',v,''],['🎯 Conv.',c,'var(--primary)']].map(([k,n,cl])=>
        `<div class="card" style="text-align:center;padding:14px 10px"><div class="text-sm text-muted">${k}</div><div class="font-semibold" style="font-size:22px${cl?';color:'+cl:''}">${n}</div></div>`).join('')}</div>`;
}

async function PageAdminLandingPages(_, el) {
    Layout.setTitle('Landing Pages');
    el.innerHTML = `<div class="flex justify-between items-center mb-4" style="flex-wrap:wrap;gap:12px">
        <h1 class="page-title" style="margin:0">📄 Landing Pages</h1>
        <div style="display:flex;gap:12px;">
            <button id="lp-btn-ki" class="course-create-card course-create-card--green">
                <span class="course-create-card__icon">🤖</span>
                <span class="course-create-card__label">Landing Page<br><strong>mit KI</strong></span>
            </button>
            <button id="lp-btn-manual" class="course-create-card course-create-card--blue">
                <span class="course-create-card__icon">✏️</span>
                <span class="course-create-card__label">Landing Page<br><strong>ohne KI</strong></span>
            </button>
        </div>
    </div>
    <div id="admin-lp"><div class="skeleton" style="height:300px"></div></div>`;

    async function load() {
        const data = await API.get('/admin/landing-pages'), area = document.getElementById('admin-lp');
        const pages = data?.pages || data?.landing_pages || [];
        if (!pages.length) {
            area.innerHTML = `<div class="empty-state" style="padding:48px 20px">
                <div style="font-size:56px;margin-bottom:12px">🎨</div>
                <h3 style="font-size:20px;margin-bottom:8px">Erstelle deine erste Landing Page</h3>
                <p class="text-muted" style="max-width:400px;margin:0 auto 24px">Der KI-Coach fuehrt dich Schritt fuer Schritt — Zielgruppe, Design, Text. In unter 5 Minuten.</p>
                <button class="btn btn-primary btn-lg lp-start-ki" style="font-size:16px;padding:14px 32px;border-radius:14px;background:linear-gradient(135deg,#8B5CF6,#6D28D9);border:none;box-shadow:0 4px 15px rgba(139,92,246,.3)">🤖 Jetzt mit KI erstellen</button>
                <div style="margin-top:24px;display:flex;justify-content:center;gap:20px;flex-wrap:wrap">
                    ${['📧 Opt-in','💰 Salespages','🙏 Danke-Seiten','🎬 VSL-Seiten'].map(t=>`<div class="text-sm text-muted">${t}</div>`).join('')}
                </div></div>`;
            area.querySelector('.lp-start-ki')?.addEventListener('click', _lpKi);
            return;
        }
        area.innerHTML = _lpKpi(pages) + '<div id="lp-list">' + pages.map(_lpCard).join('') + '</div>';
        const list = document.getElementById('lp-list');
        list.querySelectorAll('.lp-builder').forEach(b => b.onclick = () => openPageBuilder(b.dataset.id));
        list.querySelectorAll('.lp-edit').forEach(b => b.onclick = () => { openLandingPageEditor(b.dataset.id, pages.find(p=>p.id==b.dataset.id), load); });
        list.querySelectorAll('.lp-toggle').forEach(b => b.onclick = async () => { const ns = b.dataset.s==='published'?'draft':'published'; await API.patch(`/admin/landing-pages/${b.dataset.id}`,{status:ns}); Toast.success(ns==='published'?'Seite live!':'Deaktiviert'); load(); });
        list.querySelectorAll('.lp-del').forEach(b => b.onclick = async () => { if(!confirm('Landing Page wirklich loeschen?')) return; await API.del(`/admin/landing-pages/${b.dataset.id}`); Toast.success('Geloescht!'); load(); });
    }

    document.getElementById('lp-btn-ki').addEventListener('click', _lpKi);
    document.getElementById('lp-btn-manual').addEventListener('click', () => _lpManual(load));
    load();
}

Router.add('/admin/landing-pages', PageAdminLandingPages, { auth: true, admin: true });
