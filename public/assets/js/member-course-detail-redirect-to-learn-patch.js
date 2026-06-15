/**
 * member-course-detail-redirect-to-learn-patch.js v1.4
 *
 * v1.4: + Punkte-Freischaltung (points_unlock_cost). DIESER Patch ist der
 *       tatsaechlich aktive Sales-Renderer (registriert /courses/:id NACH
 *       member-course-detail-redesign.js und ueberschreibt ihn). Daher muss
 *       die Punkte-Logik HIER liegen:
 *       - Punkte-Kurs (points_unlock_cost>0) ist NICHT gratis -> kein gruener
 *         "kostenlos starten"-Button, Preis-Label "⭐ Mit Punkten".
 *       - Lila "Mit X Punkten freischalten"-Button (genug Punkte) bzw.
 *         "Dir fehlen noch N Punkte" (zu wenig). POST /courses/{slug}/redeem-points.
 * v1.3: Cover-Hintergrund transparent (statt #111). Back-Button-Ziel wird
 *       zentral von community-course-back-to-dashboard-patch.js gesteuert
 *       (faengt #ce-back ab → Dashboard-Kursuebersicht). Lokaler goTo(
 *       '/courses') bleibt nur als Fallback, falls der Back-Patch fehlt.
 * v1.2: BUGFIX Navigation. Router besitzt KEIN Router.go() -- nur
 *       Router.navigate().
 * v1.1: Fullscreen-Overlay Sales-View
 * v1.0: Vereinheitlichter Kurs-Eingang (Player wenn Zugang, sonst Sales)
 */
(function () {
    'use strict';

    var OVERLAY_ID = 'cr-sales-overlay';
    var STYLE_ID = 'cr-sales-overlay-style';
    var BODY_CLS = 'gl-course-sales';

    function boot() {
        if (typeof Router === 'undefined' || !Router.add) return setTimeout(boot, 120);
        Router.add('/courses/:id', PageCourseEntry, { auth: true });
        // Cleanup beim Verlassen der Route
        window.addEventListener('popstate', function () {
            var p = location.pathname || '';
            if (!/^\/courses\/[^\/]+/.test(p) || /^\/courses\/?$/.test(p)) {
                removeOverlay();
            }
        });
    }
    boot();

    var C = {
        bg: '#f9fafb', card: '#ffffff', text: '#111827', muted: '#6b7280',
        border: '#e5e7eb', primary: '#10b981', primaryBg: 'rgba(16,185,129,.10)',
        points: '#7c3aed'
    };

    function esc(s) {
        if (typeof H !== 'undefined' && H.esc) return H.esc(s || '');
        return String(s || '').replace(/[&<>"']/g, function (c) {
            return ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[c];
        });
    }

    // Einheitliche SPA-Navigation. Router kennt nur navigate(); go() existiert nicht.
    function goTo(path) {
        if (typeof Router !== 'undefined' && typeof Router.navigate === 'function') {
            Router.navigate(path);
            return;
        }
        if (window.history.length > 1) { window.history.back(); return; }
        window.location.href = path;
    }

    function applyOverlay() {
        document.body.classList.add(BODY_CLS);
        if (document.getElementById(STYLE_ID)) return;
        var st = document.createElement('style');
        st.id = STYLE_ID;
        st.textContent =
            'body.' + BODY_CLS + '{overflow:hidden!important;margin:0!important;padding:0!important}' +
            'body.' + BODY_CLS + ' > *:not(#' + OVERLAY_ID + '):not(script):not(style):not(link):not(noscript){display:none!important}' +
            '#' + OVERLAY_ID + '{position:fixed!important;inset:0!important;z-index:99999!important;background:' + C.bg + '!important;overflow-y:auto!important;-webkit-overflow-scrolling:touch!important;font-family:-apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,Oxygen,Ubuntu,sans-serif}';
        document.head.appendChild(st);
    }

    function removeOverlay() {
        document.body.classList.remove(BODY_CLS);
        var st = document.getElementById(STYLE_ID); if (st) st.remove();
        var ov = document.getElementById(OVERLAY_ID); if (ov) ov.remove();
        try { Layout && Layout.showShell && Layout.showShell(); } catch (e) {}
    }

    function ensureOverlay() {
        var ov = document.getElementById(OVERLAY_ID);
        if (!ov) {
            ov = document.createElement('div');
            ov.id = OVERLAY_ID;
            document.body.appendChild(ov);
        }
        return ov;
    }

    async function hasPlayerAccess(encSlug) {
        try {
            var apiBase = (typeof API !== 'undefined' && API.base) ? API.base : '/api/v1';
            var headers = { 'Accept': 'application/json' };
            if (typeof State !== 'undefined' && State.token) {
                headers['Authorization'] = 'Bearer ' + State.token;
            }
            var r = await fetch(apiBase + '/courses/' + encSlug + '/player', {
                method: 'GET', headers: headers, credentials: 'include'
            });
            if (!r.ok) return false;
            var data = {}; try { data = await r.json(); } catch (e) { return false; }
            var body = (data && data.data) ? data.data : data;
            return !!(body && body.course);
        } catch (e) { return false; }
    }

    async function PageCourseEntry(params, el) {
        try { Layout && Layout.setTitle && Layout.setTitle('Lernen'); } catch (e) {}
        removeOverlay();
        el.innerHTML = '<div style="padding:40px;text-align:center;color:' + C.muted + '">Lade Kurs…</div>';

        var slug = params.id || params.slug || '';
        var encSlug = encodeURIComponent(slug);

        var access = await hasPlayerAccess(encSlug);
        if (access) {
            goTo('/courses/' + encSlug + '/learn');
            return;
        }

        var data = null;
        try { data = await API.get('/courses/' + encSlug); } catch (e) {}
        if (!data || !data.course) {
            el.innerHTML =
                '<div style="padding:48px;text-align:center;max-width:480px;margin:40px auto;color:' + C.text + '">'
                + '<h2 style="margin:0 0 12px">Kurs nicht gefunden</h2>'
                + '<a href="/courses" data-link style="display:inline-block;padding:10px 18px;background:' + C.primary + ';color:#fff;border-radius:8px;text-decoration:none;font-weight:600">← Übersicht</a>'
                + '</div>';
            return;
        }
        el.innerHTML = '';
        renderSales(data, encSlug);
    }

    function renderSales(data, encSlug) {
        var c = data.course;
        var mods = data.modules || [];
        var lessonTotal = mods.reduce(function (s, m) { return s + (parseInt(m.lesson_count, 10) || 0); }, 0);
        var price = parseFloat(c.price) || 0;
        var hasDs24 = !!(c.digistore_product_id && String(c.digistore_product_id).trim() !== '');

        // v1.4: Punkte-Freischaltung (vor isFree, da isFree davon abhaengt)
        var pointsCost = parseInt(c.points_unlock_cost, 10) || 0;
        var userPoints = parseInt(c.user_points, 10) || 0;
        var pointsEnabled = pointsCost > 0;
        var canAfford = pointsEnabled && userPoints >= pointsCost;

        // Punkte-Kurs ist NICHT gratis.
        var isFree = price <= 0 && !hasDs24 && !pointsEnabled;
        var checkoutUrl = hasDs24 ? 'https://www.digistore24.com/product/' + encodeURIComponent(c.digistore_product_id) : null;
        var priceTxt = price > 0
            ? price.toLocaleString('de-DE', { style: 'currency', currency: 'EUR' })
            : (pointsEnabled ? '⭐ Mit Punkten' : 'Kostenlos');

        try { Layout.setTitle(c.title); } catch (e) {}

        // Cover: transparenter Hintergrund, object-fit:contain (kein Crop)
        var cover = c.thumbnail_url
            ? '<div style="background:transparent;display:flex;align-items:center;justify-content:center;width:100%;max-height:380px;overflow:hidden">'
                + '<img src="' + esc(c.thumbnail_url) + '" style="max-width:100%;max-height:380px;width:auto;height:auto;object-fit:contain;display:block">'
              + '</div>'
            : '<div style="aspect-ratio:16/9;background:linear-gradient(135deg,#6366f1,#8b5cf6);display:flex;align-items:center;justify-content:center;color:#fff;font-size:56px">🎓</div>';

        var stats = (mods.length || lessonTotal)
            ? '<div style="display:flex;gap:16px;justify-content:center;flex-wrap:wrap;margin:14px 0 4px">'
                + (mods.length ? '<div style="display:flex;align-items:center;gap:6px;font-size:13px;color:' + C.muted + '">📚 <strong style="color:' + C.text + '">' + mods.length + '</strong> Module</div>' : '')
                + (lessonTotal ? '<div style="display:flex;align-items:center;gap:6px;font-size:13px;color:' + C.muted + '">🎬 <strong style="color:' + C.text + '">' + lessonTotal + '</strong> Lektionen</div>' : '')
              + '</div>'
            : '';

        var modList = mods.length ? mods.map(function (m, i) {
            return '<div style="display:flex;align-items:center;gap:12px;padding:12px 16px;border-bottom:1px solid ' + C.border + '">'
                + '<div style="width:28px;height:28px;border-radius:50%;background:' + C.primaryBg + ';color:' + C.primary + ';display:flex;align-items:center;justify-content:center;font-weight:700;font-size:12px;flex-shrink:0">' + (i + 1) + '</div>'
                + '<div style="flex:1;min-width:0"><div style="font-size:14px;font-weight:600;color:' + C.text + ';line-height:1.3">' + esc(m.title) + '</div>'
                + '<div style="font-size:12px;color:' + C.muted + ';margin-top:2px">' + (parseInt(m.lesson_count, 10) || 0) + ' Lektionen</div></div>'
                + '<div style="color:' + C.muted + ';font-size:14px;flex-shrink:0">🔒</div>'
                + '</div>';
        }).join('') : '';

        // v1.4: Haupt-CTA. Bei reinem Punkte-Kurs leer -> Punkte-Block ist CTA.
        var ctaBlock = '';
        if (isFree) {
            ctaBlock = '<button id="ce-enroll" style="display:block;width:100%;padding:16px;background:' + C.primary + ';color:#fff;border:0;border-radius:12px;font-weight:700;font-size:16px;cursor:pointer;box-shadow:0 4px 16px rgba(16,185,129,.35);font-family:inherit">🚀 Jetzt kostenlos starten</button>'
                + '<p style="font-size:12px;color:' + C.muted + ';margin:10px 0 0;text-align:center">Sofortiger Zugriff · Keine Zahlung</p>';
        } else if (checkoutUrl) {
            ctaBlock = '<a href="' + esc(checkoutUrl) + '" target="_blank" rel="noopener" style="display:block;padding:16px;background:' + C.primary + ';color:#fff;border-radius:12px;text-decoration:none;font-weight:700;font-size:16px;text-align:center;box-shadow:0 4px 16px rgba(16,185,129,.35)">🎓 Jetzt kaufen →</a>'
                + '<p style="font-size:12px;color:' + C.muted + ';margin:10px 0 0;text-align:center">Sicheres Bezahlen über Digistore24</p>';
        } else if (!pointsEnabled) {
            ctaBlock = '<p style="color:' + C.muted + ';margin:0;text-align:center;font-size:14px">Kurs derzeit nicht buchbar</p>';
        }

        // v1.4: Punkte-Block. Kauf-Kurs = Alternative ("oder mit Punkten"),
        // reiner Punkte-Kurs = primaerer CTA (ohne Trennlinie/Vorspann).
        var pointsBlock = '';
        if (pointsEnabled) {
            var hasMainCta = !!ctaBlock;
            var pBtnStyle = 'display:block;width:100%;padding:15px;border-radius:12px;font-weight:700;font-size:15px;font-family:inherit;text-align:center;border:2px solid ' + C.points + ';';
            var pBtn, pHint;
            if (canAfford) {
                pBtn = '<button id="ce-redeem" style="' + pBtnStyle + 'background:' + C.points + ';color:#fff;cursor:pointer;box-shadow:0 4px 16px rgba(124,58,237,.3)">⭐ Mit ' + pointsCost + ' Punkten freischalten</button>';
                pHint = 'Dein Punktestand: <strong style="color:' + C.text + '">' + userPoints + '</strong> Punkte · Zugang dauerhaft';
            } else {
                var miss = pointsCost - userPoints;
                pBtn = '<button disabled style="' + pBtnStyle + 'background:#f3f0ff;color:' + C.points + ';opacity:.7;cursor:not-allowed">⭐ Dir fehlen noch ' + miss + ' Punkte</button>';
                pHint = 'Dein Punktestand: <strong style="color:' + C.text + '">' + userPoints + '</strong> / ' + pointsCost + ' Punkte';
            }
            var lead = hasMainCta
                ? '<div style="margin-top:14px;padding-top:14px;border-top:1px dashed ' + C.border + '"><div style="text-align:center;font-size:11px;color:' + C.muted + ';text-transform:uppercase;letter-spacing:.5px;font-weight:600;margin-bottom:10px">oder mit Punkten</div>'
                : '<div>';
            pointsBlock = lead
                + pBtn
                + '<p style="font-size:12px;color:' + C.muted + ';margin:10px 0 0;text-align:center">' + pHint + '</p>'
                + '</div>';
        }

        var descHtml = c.description
            ? c.description.split(/\n\n+/).map(function (p) { return '<p style="margin:0 0 14px;line-height:1.7;color:' + C.text + ';font-size:15px">' + esc(p.trim()) + '</p>'; }).join('')
            : '';

        applyOverlay();
        var ov = ensureOverlay();
        ov.innerHTML =
            '<div style="max-width:720px;margin:0 auto;padding:18px 14px 32px">'
            + '<button id="ce-back" style="background:transparent;border:0;color:' + C.muted + ';font-size:13px;cursor:pointer;padding:6px 4px;margin-bottom:10px;font-family:inherit;display:inline-flex;align-items:center;gap:4px">← Zurück</button>'
            + '<div style="background:' + C.card + ';border:1px solid ' + C.border + ';border-radius:16px;overflow:hidden;box-shadow:0 4px 24px rgba(0,0,0,.06)">'
                + cover
                + '<div style="padding:24px 22px 18px">'
                    + '<h1 style="margin:0 0 8px;font-size:24px;line-height:1.25;color:' + C.text + ';text-align:center;font-weight:800;letter-spacing:-0.3px">' + esc(c.title) + '</h1>'
                    + (c.sales_headline ? '<p style="margin:0;color:' + C.muted + ';font-size:15px;line-height:1.5;text-align:center">' + esc(c.sales_headline) + '</p>' : '')
                    + stats
                + '</div>'
                + '<div style="padding:18px 22px;background:linear-gradient(180deg,' + C.bg + ' 0%,#fff 100%);border-top:1px solid ' + C.border + '">'
                    + '<div style="font-size:28px;font-weight:800;color:' + C.text + ';text-align:center;margin-bottom:12px;letter-spacing:-0.5px">' + esc(priceTxt) + '</div>'
                    + ctaBlock
                    + pointsBlock
                + '</div>'
                + (descHtml ? '<div style="padding:22px 22px 24px;border-top:1px solid ' + C.border + '">' + descHtml + '</div>' : '')
                + (modList ? '<div style="border-top:1px solid ' + C.border + '"><div style="padding:16px 22px 8px;font-weight:700;font-size:14px;color:' + C.text + '">Das erwartet dich</div>' + modList + '</div>' : '')
            + '</div>'
            + '<div style="margin-top:22px;display:flex;justify-content:center;gap:18px;flex-wrap:wrap;font-size:12px;color:' + C.muted + '">'
                + '<a href="/impressum" data-link style="color:' + C.muted + ';text-decoration:none">Impressum</a>'
                + '<a href="/datenschutz" data-link style="color:' + C.muted + ';text-decoration:none">Datenschutz</a>'
                + '<a href="/agb" data-link style="color:' + C.muted + ';text-decoration:none">AGB</a>'
            + '</div>'
            + '</div>';

        var back = document.getElementById('ce-back');
        if (back) back.onclick = function () {
            // Fallback: Back-Patch faengt den Klick normalerweise vorher ab.
            removeOverlay();
            goTo('/courses');
        };

        // Legal-Links: nutze Router.navigate statt voller Reload, falls verfuegbar
        ov.querySelectorAll('a[data-link]').forEach(function (a) {
            a.addEventListener('click', function (ev) {
                if (typeof Router !== 'undefined' && typeof Router.navigate === 'function') {
                    ev.preventDefault();
                    removeOverlay();
                    Router.navigate(a.getAttribute('href'));
                }
            });
        });

        var enrollBtn = document.getElementById('ce-enroll');
        if (enrollBtn) enrollBtn.onclick = async function () {
            enrollBtn.disabled = true;
            enrollBtn.textContent = '⏳ Wird freigeschaltet…';
            try {
                var r = await API.post('/courses/' + encSlug + '/enroll');
                if (r) {
                    try { Toast.success('✓ Kurs freigeschaltet'); } catch (e) {}
                    setTimeout(function () { removeOverlay(); goTo('/courses/' + encSlug + '/learn'); }, 400);
                    return;
                }
            } catch (e) {}
            enrollBtn.disabled = false;
            enrollBtn.textContent = '🚀 Jetzt kostenlos starten';
            try { Toast.error('Konnte nicht freischalten. Bitte erneut versuchen.'); } catch (e) {}
        };

        // v1.4: Punkte-Freischaltung
        var redeemBtn = document.getElementById('ce-redeem');
        if (redeemBtn) redeemBtn.onclick = async function () {
            if (!confirm('Kurs für ' + pointsCost + ' Punkte dauerhaft freischalten?')) return;
            redeemBtn.disabled = true;
            var orig = redeemBtn.textContent;
            redeemBtn.textContent = '⏳ Wird freigeschaltet…';
            try {
                var r = await API.post('/courses/' + encSlug + '/redeem-points');
                if (r) {
                    try { Toast.success('⭐ Kurs freigeschaltet!'); } catch (e) {}
                    try { window.dispatchEvent(new Event('gulu:points-changed')); } catch (e) {}
                    setTimeout(function () { removeOverlay(); goTo('/courses/' + encSlug + '/learn'); }, 400);
                    return;
                }
            } catch (e) {}
            redeemBtn.disabled = false;
            redeemBtn.textContent = orig;
            try { Toast.error('Freischalten nicht möglich. Bitte erneut versuchen.'); } catch (e) {}
        };
    }
})();
