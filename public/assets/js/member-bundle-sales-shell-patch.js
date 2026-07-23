/**
 * member-bundle-sales-shell-patch.js v1.0
 *
 * BUG: /bundles/:slug rendert im normalen Member-Shell-Layout. Die Sidebar
 *      bleibt sichtbar und ueberlappt/beschneidet den Content (Desktop).
 *      Kurse (/courses/:slug) nutzen dagegen die Sales-Shell
 *      (member-course-detail-redesign.js): Sidebar/Topbar aus, Fullscreen.
 *
 * FIX: /bundles/:slug wird neu registriert und rendert in exakt derselben
 *      Sales-Shell + Sales-Optik wie ein Kurs-Produkt. Rein additiv,
 *      ueberschreibt nur die Route (Router.add, spaeter geladen = gewinnt).
 *      Cleanup uebernimmt member-bundle-shell-fix.js (Route /bundles ist dort
 *      nicht als Course-Route erkannt -> raeumt beim Verlassen auf; deshalb
 *      wird hier ein eigener Guard genutzt, der /bundles ebenfalls schuetzt).
 *
 * Mobile-optimiert: max-width 680px, zentriert, Cards untereinander.
 */
(function () {
    'use strict';

    var STYLE_ID = 'gl-bundle-sales-style';
    var BODY_CLS = 'gl-bundle-sales';

    var C = {
        bg: '#f9fafb', card: '#ffffff', text: '#111827', muted: '#6b7280',
        border: '#e5e7eb', primary: '#10b981'
    };

    function esc(s) {
        if (typeof H !== 'undefined' && H.esc) return H.esc(s == null ? '' : s);
        return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
        });
    }

    function applyShell() {
        document.body.classList.add(BODY_CLS);
        if (document.getElementById(STYLE_ID)) return;
        var st = document.createElement('style');
        st.id = STYLE_ID;
        st.textContent =
            'body.' + BODY_CLS + ' .topbar,' +
            'body.' + BODY_CLS + ' .sidebar,' +
            'body.' + BODY_CLS + ' .sidebar-backdrop,' +
            'body.' + BODY_CLS + ' .sidebar-nav,' +
            'body.' + BODY_CLS + ' .member-sidebar,' +
            'body.' + BODY_CLS + ' .gl-sidebar-min,' +
            'body.' + BODY_CLS + ' .layout-rail,' +
            'body.' + BODY_CLS + ' .admin-layout-rail,' +
            'body.' + BODY_CLS + ' .bubble-toggle{display:none!important}' +
            'body.' + BODY_CLS + ' .main-content,' +
            'body.' + BODY_CLS + ' .page-content,' +
            'body.' + BODY_CLS + ' #page-content{margin:0!important;padding:0!important;max-width:none!important;width:100%!important}';
        document.head.appendChild(st);
    }

    function removeShell() {
        document.body.classList.remove(BODY_CLS);
        var st = document.getElementById(STYLE_ID);
        if (st && st.parentNode) st.parentNode.removeChild(st);
        try { if (window.Layout && Layout.showShell) Layout.showShell(); } catch (e) {}
    }

    // Guard: verlaesst der Nutzer /bundles/*, Shell zuruecksetzen.
    function ensureGuard() {
        if (window.__glBundleShellGuard) return;
        window.__glBundleShellGuard = true;
        var check = function () {
            if (!/^\/bundles\/[^\/]+/.test(location.pathname || '')) removeShell();
        };
        window.addEventListener('popstate', function () { setTimeout(check, 0); });
        try {
            var ps = history.pushState;
            history.pushState = function () {
                var r = ps.apply(this, arguments);
                setTimeout(check, 0);
                return r;
            };
        } catch (e) {}
    }

    function back() {
        removeShell();
        try {
            if (window.history.length > 1) { window.history.back(); return; }
        } catch (e) {}
        try { Router.go('/courses'); } catch (e) { location.href = '/courses'; }
    }

    async function PageBundleSales(params, el) {
        document.body.classList.remove('gl-immersive');
        try { Layout.setTitle('Bundle'); } catch (e) {}
        el.innerHTML = '<div style="padding:40px;text-align:center;color:' + C.muted + '">Lade Bundle…</div>';

        var res = null;
        try { res = await API.get('/courses'); } catch (e) {}

        var slug = params.slug || params.id || '';
        var bundle = ((res && res.bundles) || []).filter(function (b) { return b.slug === slug; })[0];

        if (!bundle) {
            removeShell();
            el.innerHTML = '<div style="padding:48px;text-align:center;max-width:480px;margin:40px auto;color:' + C.text + '">'
                + '<h2 style="margin:0 0 12px">Bundle nicht gefunden</h2>'
                + '<a href="/courses" data-link style="display:inline-block;padding:10px 18px;background:' + C.primary + ';color:#fff;border-radius:8px;text-decoration:none;font-weight:600">← Übersicht</a>'
                + '</div>';
            return;
        }

        applyShell();
        ensureGuard();

        try { Layout.setTitle(bundle.title); } catch (e) {}

        var courseIds = [];
        try {
            courseIds = typeof bundle.courses === 'string'
                ? (JSON.parse(bundle.courses || '[]') || [])
                : (bundle.courses || []);
        } catch (e) { courseIds = []; }

        var included = ((res && res.courses) || []).filter(function (c) {
            return courseIds.indexOf(c.id) !== -1;
        });

        var price = parseFloat(bundle.price) || 0;
        var priceTxt = price > 0
            ? price.toLocaleString('de-DE', { style: 'currency', currency: 'EUR' })
            : 'Kostenlos';

        var dsId = bundle.digistore_product_id;
        var checkoutUrl = (dsId && String(dsId).trim() !== '')
            ? 'https://www.digistore24.com/product/' + encodeURIComponent(dsId)
            : null;

        var hero = '<div style="background:linear-gradient(135deg,#f59e0b,#ef4444);color:#fff;padding:28px 22px;text-align:center">'
            + '<div style="font-size:44px;line-height:1;margin-bottom:10px">📦</div>'
            + '<h1 style="margin:0 0 8px;font-size:23px;line-height:1.25;color:#fff;font-weight:800;letter-spacing:-0.3px">' + esc(bundle.title) + '</h1>'
            + '<p style="margin:0;opacity:.92;font-size:14px">' + courseIds.length + ' Kurse in einem Paket</p>'
            + '</div>';

        var descHtml = bundle.description
            ? String(bundle.description).split(/\n\n+/).map(function (p) {
                return '<p style="margin:0 0 14px;line-height:1.7;color:' + C.text + ';font-size:15px">' + esc(p.trim()) + '</p>';
            }).join('')
            : '';

        var cards = included.map(function (c) {
            var thumb = c.thumbnail_url
                ? '<img src="' + esc(c.thumbnail_url) + '" loading="lazy" alt="" style="width:100%;height:110px;object-fit:cover;display:block">'
                : '<div style="height:110px;background:linear-gradient(135deg,#6366f1,#8b5cf6);display:flex;align-items:center;justify-content:center;font-size:30px">🎓</div>';
            return '<div style="background:' + C.card + ';border:1px solid ' + C.border + ';border-radius:12px;overflow:hidden">'
                + thumb
                + '<div style="padding:10px 12px"><strong style="font-size:13px;line-height:1.35;display:block;color:' + C.text + '">' + esc(c.title) + '</strong></div>'
                + '</div>';
        }).join('');

        var coursesBlock = included.length
            ? '<div style="padding:20px 22px;border-top:1px solid ' + C.border + '">'
                + '<strong style="display:block;margin-bottom:12px;font-size:15px;color:' + C.text + '">Enthaltene Kurse:</strong>'
                + '<div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(150px,1fr));gap:12px">' + cards + '</div>'
                + '</div>'
            : '';

        var cta = checkoutUrl
            ? '<a href="' + esc(checkoutUrl) + '" target="_blank" rel="noopener" style="display:block;padding:16px;background:' + C.primary + ';color:#fff;border-radius:12px;text-decoration:none;font-weight:700;font-size:16px;text-align:center;box-shadow:0 4px 16px rgba(16,185,129,.35)">📦 Bundle kaufen →</a>'
                + '<p style="font-size:12px;color:' + C.muted + ';margin:10px 0 0;text-align:center">Sicheres Bezahlen über Digistore24</p>'
            : '<p style="color:' + C.muted + ';margin:0;text-align:center;font-size:14px">Bundle derzeit nicht buchbar</p>';

        var ctaBox = '<div style="padding:18px 22px;background:linear-gradient(180deg,' + C.bg + ' 0%,#fff 100%);border-top:1px solid ' + C.border + '">'
            + '<div style="display:flex;justify-content:space-between;align-items:baseline;margin-bottom:12px;gap:10px;flex-wrap:wrap">'
                + '<div style="font-size:28px;font-weight:800;color:' + C.text + ';letter-spacing:-0.5px">' + esc(priceTxt) + '</div>'
                + '<div style="font-size:13px;color:' + C.muted + '">' + courseIds.length + ' Kurse</div>'
            + '</div>'
            + cta
            + '</div>';

        el.innerHTML =
            '<div style="background:' + C.bg + ';min-height:100vh;padding:18px 14px 24px">'
            + '<div style="max-width:680px;margin:0 auto">'
                + '<button id="gl-bs-back" style="background:transparent;border:0;color:' + C.muted + ';font-size:13px;cursor:pointer;padding:6px 4px;margin-bottom:10px;font-family:inherit;display:inline-flex;align-items:center;gap:4px">← Zurück</button>'
                + '<div style="background:' + C.card + ';border:1px solid ' + C.border + ';border-radius:16px;overflow:hidden;box-shadow:0 4px 24px rgba(0,0,0,.06)">'
                    + hero
                    + (descHtml ? '<div style="padding:22px 22px 8px">' + descHtml + '</div>' : '')
                    + coursesBlock
                    + ctaBox
                + '</div>'
                + '<div style="margin-top:22px;display:flex;justify-content:center;gap:18px;flex-wrap:wrap;font-size:12px;color:' + C.muted + '">'
                    + '<a href="/impressum" data-link style="color:' + C.muted + ';text-decoration:none">Impressum</a>'
                    + '<a href="/datenschutz" data-link style="color:' + C.muted + ';text-decoration:none">Datenschutz</a>'
                    + '<a href="/agb" data-link style="color:' + C.muted + ';text-decoration:none">AGB</a>'
                + '</div>'
            + '</div></div>';

        var b = document.getElementById('gl-bs-back');
        if (b) b.onclick = back;
    }

    function boot() {
        if (typeof Router === 'undefined' || !Router.add) return setTimeout(boot, 120);
        Router.add('/bundles/:slug', PageBundleSales, { auth: true });
    }
    boot();
})();
