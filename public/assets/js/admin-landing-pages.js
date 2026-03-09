/**
 * glulando — Admin Landing Pages v2.1
 * FIX: "Ohne KI" erstellt erst beim Speichern, Vorschau-Link
 */
var LP_TYPES = { salespage:'Salespage', optin:'Opt-in', thankyou:'Danke', vsl_page:'VSL', funnel:'Funnel', custom:'Custom' };
var LP_COLORS = { salespage:'#8B5CF6', optin:'#3B82F6', thankyou:'#10B981', vsl_page:'#EF4444', funnel:'#F59E0B', custom:'#6B7280' };

function _lpKi() { window.LandingPageWizard ? LandingPageWizard.open() : Toast.error('KI-Wizard wird geladen...'); }

function _lpCard(p) {
    var c = LP_COLORS[p.page_type] || '#6B7280';
    var cr = p.view_count > 0 ? ((p.conversion_count||0)/p.view_count*100).toFixed(1) : null;
    return '<div class="card mb-3" style="border-left:4px solid ' + c + '">'
    + '<div class="card-body" style="padding:14px 16px"><div class="flex justify-between items-center" style="gap:12px">'
    + '<div style="flex:1;min-width:0">'
    + '<div class="font-semibold" style="font-size:15px;margin-bottom:6px">' + H.esc(p.title) + '</div>'
    + '<div class="flex gap-2 flex-wrap" style="margin-bottom:6px">'
    + '<span class="badge badge-' + (p.status==='published'?'success':'neutral') + '">' + (p.status==='published'?'Live':'Entwurf') + '</span>'
    + '<span class="badge" style="background:' + c + '15;color:' + c + ';border:1px solid ' + c + '30">' + (LP_TYPES[p.page_type]||p.page_type) + '</span>'
    + (p.slug ? '<span class="badge badge-neutral" style="font-family:monospace;font-size:11px">/p/' + H.esc(p.slug) + '</span>' : '')
    + '</div>'
    + '<div class="flex gap-4 text-sm text-muted">'
    + '<span>Views: ' + (p.view_count||0) + '</span><span>Conv: ' + (p.conversion_count||0) + '</span>'
    + (cr ? '<span style="color:var(--primary);font-weight:600">' + cr + '% CR</span>' : '')
    + '</div>'
    + '</div>'
    + '<div class="flex gap-2" style="flex-shrink:0;flex-wrap:wrap">'
    + '<button class="btn btn-primary btn-sm lp-builder" data-id="' + p.id + '" title="Im Builder bearbeiten">Bearbeiten</button>'
    + (p.slug && p.status==='published' ? '<a href="/p/' + H.esc(p.slug) + '" target="_blank" class="btn btn-ghost btn-sm" title="Vorschau">Ansehen</a>' : '')
    + '<button class="btn btn-ghost btn-sm lp-toggle" data-id="' + p.id + '" data-s="' + p.status + '">' + (p.status==='published'?'Deaktivieren':'Aktivieren') + '</button>'
    + '<button class="btn btn-danger btn-sm lp-del" data-id="' + p.id + '">Loeschen</button>'
    + '</div>'
    + '</div></div></div>';
}

function _lpKpi(pages) {
    var v = pages.reduce(function(s,p){return s+(p.view_count||0);},0);
    var c = pages.reduce(function(s,p){return s+(p.conversion_count||0);},0);
    var l = pages.filter(function(p){return p.status==='published';}).length;
    return '<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(110px,1fr));gap:12px;margin-bottom:20px">'
        + [['Seiten',pages.length,''],['Live',l,'var(--success)'],['Views',v,''],['Conv.',c,'var(--primary)']].map(function(x) {
            return '<div class="card" style="text-align:center;padding:14px 10px"><div class="text-sm text-muted">' + x[0] + '</div><div class="font-semibold" style="font-size:22px' + (x[2]?';color:'+x[2]:'') + '">' + x[1] + '</div></div>';
        }).join('') + '</div>';
}

async function PageAdminLandingPages(_, el) {
    Layout.setTitle('Landing Pages');
    el.innerHTML = '<div class="flex justify-between items-center mb-4" style="flex-wrap:wrap;gap:12px">'
        + '<h1 class="page-title" style="margin:0">Landing Pages</h1>'
        + '<div style="display:flex;gap:12px;">'
        + '<button id="lp-btn-ki" class="course-create-card course-create-card--green">'
        + '<span class="course-create-card__icon">🤖</span>'
        + '<span class="course-create-card__label">Landing Page<br><strong>mit KI</strong></span>'
        + '</button>'
        + '<button id="lp-btn-manual" class="course-create-card course-create-card--blue">'
        + '<span class="course-create-card__icon">🎨</span>'
        + '<span class="course-create-card__label">Landing Page<br><strong>ohne KI</strong></span>'
        + '</button>'
        + '</div></div>'
        + '<div id="admin-lp"><div class="skeleton" style="height:300px"></div></div>';

    async function load() {
        var data = await API.get('/admin/landing-pages');
        var area = document.getElementById('admin-lp');
        var allPages = data && (data.pages || data.landing_pages) || [];
        // Nur Seiten mit Inhalt oder gespeichertem Status anzeigen
        var pages = allPages.filter(function(p) {
            return p.body_html || p.page_data || p.headline || p.status === 'published';
        });
        if (!pages.length) {
            area.innerHTML = '<div class="empty-state" style="padding:48px 20px">'
                + '<div style="font-size:56px;margin-bottom:12px">🎨</div>'
                + '<h3 style="font-size:20px;margin-bottom:8px">Erstelle deine erste Landing Page</h3>'
                + '<p class="text-muted" style="max-width:400px;margin:0 auto 24px">Der KI-Coach fuehrt dich Schritt fuer Schritt.</p>'
                + '<button class="btn btn-primary btn-lg lp-start-ki" style="font-size:16px;padding:14px 32px;border-radius:14px;background:linear-gradient(135deg,#8B5CF6,#6D28D9);border:none">🤖 Jetzt mit KI erstellen</button>'
                + '</div>';
            var btn = area.querySelector('.lp-start-ki');
            if (btn) btn.addEventListener('click', _lpKi);
            return;
        }
        area.innerHTML = _lpKpi(pages) + '<div id="lp-list">' + pages.map(_lpCard).join('') + '</div>';
        var list = document.getElementById('lp-list');
        list.querySelectorAll('.lp-builder').forEach(function(b) { b.onclick = function() { openPageBuilder(b.dataset.id); }; });
        list.querySelectorAll('.lp-toggle').forEach(function(b) {
            b.onclick = async function() {
                var ns = b.dataset.s==='published'?'draft':'published';
                await API.patch('/admin/landing-pages/' + b.dataset.id, {status:ns});
                Toast.success(ns==='published'?'Seite live!':'Deaktiviert');
                load();
            };
        });
        list.querySelectorAll('.lp-del').forEach(function(b) {
            b.onclick = async function() {
                if(!confirm('Landing Page wirklich loeschen?')) return;
                await API.del('/admin/landing-pages/' + b.dataset.id);
                Toast.success('Geloescht!');
                load();
            };
        });
    }

    document.getElementById('lp-btn-ki').addEventListener('click', _lpKi);
    document.getElementById('lp-btn-manual').addEventListener('click', function() {
        openPageBuilder('new');
    });
    load();
}

Router.add('/admin/landing-pages', PageAdminLandingPages, { auth: true, admin: true });
