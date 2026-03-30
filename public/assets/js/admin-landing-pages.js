/**
 * glulando — Admin Landing Pages v2.2
 * Mobile-optimierte Übersicht
 */
var LP_TYPES = { salespage:'Salespage', optin:'Opt-in', thankyou:'Danke', vsl_page:'VSL', funnel:'Funnel', custom:'Custom' };
var LP_COLORS = { salespage:'#8B5CF6', optin:'#3B82F6', thankyou:'#10B981', vsl_page:'#EF4444', funnel:'#F59E0B', custom:'#6B7280' };

function _lpKi() { window.LandingPageWizard ? LandingPageWizard.open() : Toast.error('KI-Wizard wird geladen...'); }

function _lpCard(p) {
    var c = LP_COLORS[p.page_type] || '#6B7280';
    var cr = p.view_count > 0 ? ((p.conversion_count||0)/p.view_count*100).toFixed(1) : null;
    var slug = p.slug || '';
    var shortSlug = slug.length > 22 ? slug.substring(0,22) + '\u2026' : slug;
    return '<div class="lp-card" style="border-left:4px solid ' + c + ';background:#fff;border-radius:12px;margin-bottom:12px;box-shadow:0 1px 3px rgba(0,0,0,.08)">'
    + '<div style="padding:14px 16px">'
    + '<div class="font-semibold" style="font-size:15px;margin-bottom:8px;line-height:1.3">' + H.esc(p.title) + '</div>'
    + '<div style="display:flex;gap:6px;flex-wrap:wrap;margin-bottom:8px">'
    + '<span class="badge badge-' + (p.status==='published'?'success':'neutral') + '">' + (p.status==='published'?'Live':'Entwurf') + '</span>'
    + '<span class="badge" style="background:' + c + '15;color:' + c + ';border:1px solid ' + c + '30">' + (LP_TYPES[p.page_type]||p.page_type) + '</span>'
    + '</div>'
    + (slug ? '<div style="font-family:monospace;font-size:11px;color:#888;margin-bottom:8px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap">/p/' + H.esc(shortSlug) + '</div>' : '')
    + '<div style="display:flex;gap:16px;font-size:13px;color:#888;margin-bottom:12px">'
    + '<span>Views: <strong style="color:#333">' + (p.view_count||0) + '</strong></span>'
    + '<span>Conv: <strong style="color:#333">' + (p.conversion_count||0) + '</strong></span>'
    + (cr ? '<span style="color:var(--primary);font-weight:600">' + cr + '% CR</span>' : '')
    + '</div>'
    + '<div style="display:grid;grid-template-columns:1fr 1fr;gap:8px">'
    + '<button class="btn btn-primary btn-sm lp-builder" data-id="' + p.id + '" style="font-size:13px;padding:8px 0;border-radius:8px;width:100%">\u270F\uFE0F Bearbeiten</button>'
    + (p.slug && p.status==='published'
        ? '<a href="/p/' + H.esc(p.slug) + '" target="_blank" class="btn btn-ghost btn-sm" style="font-size:13px;padding:8px 0;border-radius:8px;width:100%;text-align:center;border:1px solid #e5e7eb">\uD83D\uDC41 Ansehen</a>'
        : '<span></span>')
    + '<button class="btn btn-ghost btn-sm lp-toggle" data-id="' + p.id + '" data-s="' + p.status + '" style="font-size:13px;padding:8px 0;border-radius:8px;width:100%;border:1px solid #e5e7eb">' + (p.status==='published'?'\u23F8 Deaktivieren':'\u25B6 Aktivieren') + '</button>'
    + '<button class="btn btn-sm lp-del" data-id="' + p.id + '" style="font-size:13px;padding:8px 0;border-radius:8px;width:100%;background:#FEE2E2;color:#DC2626;border:1px solid #FECACA">\uD83D\uDDD1 L\u00f6schen</button>'
    + '</div>'
    + '</div></div>';
}

function _lpKpi(pages) {
    var v = pages.reduce(function(s,p){return s+(p.view_count||0);},0);
    var c = pages.reduce(function(s,p){return s+(p.conversion_count||0);},0);
    var l = pages.filter(function(p){return p.status==='published';}).length;
    return '<div style="display:grid;grid-template-columns:repeat(4,1fr);gap:8px;margin-bottom:16px">'
        + [['Seiten',pages.length,''],['Live',l,'var(--success)'],['Views',v,''],['Conv.',c,'var(--primary)']].map(function(x) {
            return '<div style="text-align:center;padding:10px 4px;background:#fff;border-radius:10px;box-shadow:0 1px 3px rgba(0,0,0,.06)"><div style="font-size:11px;color:#888">' + x[0] + '</div><div class="font-semibold" style="font-size:18px' + (x[2]?';color:'+x[2]:'') + '">' + x[1] + '</div></div>';
        }).join('') + '</div>';
}

async function PageAdminLandingPages(_, el) {
    Layout.setTitle('Landing Pages');
    el.innerHTML = '<div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:12px;margin-bottom:16px">'
        + '<h1 class="page-title" style="margin:0;font-size:20px">Landing Pages</h1>'
        + '<div style="display:flex;gap:8px">'
        + '<button id="lp-btn-ki" style="display:flex;align-items:center;gap:6px;padding:10px 16px;background:linear-gradient(135deg,#8B5CF6,#6D28D9);color:#fff;border:none;border-radius:10px;font-size:14px;font-weight:600;cursor:pointer">'
        + '\uD83E\uDD16 Mit KI</button>'
        + '<button id="lp-btn-manual" style="display:flex;align-items:center;gap:6px;padding:10px 16px;background:#EFF6FF;color:#3B82F6;border:1px solid #BFDBFE;border-radius:10px;font-size:14px;font-weight:600;cursor:pointer">'
        + '\uD83C\uDFA8 Manuell</button>'
        + '</div></div>'
        + '<div id="admin-lp"><div class="skeleton" style="height:300px;border-radius:12px"></div></div>';

    async function load() {
        var data = await API.get('/admin/landing-pages');
        var area = document.getElementById('admin-lp');
        var allPages = data && (data.pages || data.landing_pages) || [];
        var pages = allPages.filter(function(p) {
            return p.body_html || p.page_data || p.headline || p.status === 'published';
        });
        if (!pages.length) {
            area.innerHTML = '<div style="text-align:center;padding:48px 20px">'
                + '<div style="font-size:56px;margin-bottom:12px">\uD83C\uDFA8</div>'
                + '<h3 style="font-size:20px;margin-bottom:8px">Erstelle deine erste Landing Page</h3>'
                + '<p style="color:#888;max-width:400px;margin:0 auto 24px">Der KI-Coach f\u00fchrt dich Schritt f\u00fcr Schritt.</p>'
                + '<button class="btn btn-primary btn-lg lp-start-ki" style="font-size:16px;padding:14px 32px;border-radius:14px;background:linear-gradient(135deg,#8B5CF6,#6D28D9);border:none">\uD83E\uDD16 Jetzt mit KI erstellen</button>'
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
                if(!confirm('Landing Page wirklich l\u00f6schen?')) return;
                await API.del('/admin/landing-pages/' + b.dataset.id);
                Toast.success('Gel\u00f6scht!');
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
