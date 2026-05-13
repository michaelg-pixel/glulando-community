/**
 * member-course-detail-redirect-to-learn-patch.js v1.0
 *
 * Vereinheitlicht den Kurs-Eingang: Wenn Member Zugang hat,
 * leitet /courses/{slug} sofort weiter zum modernen Vollbild-Player
 * /courses/{slug}/learn. Ohne Zugang -> kompakte Sales-View
 * (identisch zum redesign-Original).
 *
 * Wird NACH member-course-detail-redesign.js geladen -> ueberschreibt dessen Route.
 *
 * Loest: Direkt-Aufrufe von /courses/{slug} zeigten bisher einen anderen
 * Player als /learn (mit Sidebar/Shell). Jetzt einheitliches Erlebnis.
 */
(function () {
    'use strict';

    function boot() {
        if (typeof Router === 'undefined' || !Router.add) return setTimeout(boot, 120);
        Router.add('/courses/:id', PageCourseEntry, { auth: true });
    }
    boot();

    var C = {
        bg: '#f9fafb', card: '#ffffff', text: '#111827', muted: '#6b7280',
        border: '#e5e7eb', primary: '#10b981', primaryBg: 'rgba(16,185,129,.10)'
    };

    function esc(s) {
        if (typeof H !== 'undefined' && H.esc) return H.esc(s || '');
        return String(s || '').replace(/[&<>"']/g, function (c) {
            return ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[c];
        });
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
            var data = {};
            try { data = await r.json(); } catch (e) { return false; }
            var body = (data && data.data) ? data.data : data;
            return !!(body && body.course);
        } catch (e) { return false; }
    }

    async function PageCourseEntry(params, el) {
        try { Layout && Layout.setTitle && Layout.setTitle('Lernen'); } catch (e) {}
        el.innerHTML = '<div style="padding:40px;text-align:center;color:' + C.muted + '">Lade Kurs…</div>';

        var slug = params.id || params.slug || '';
        var encSlug = encodeURIComponent(slug);

        // 1. Schnell-Check: Hat Member Zugang? -> direkt zum Vollbild-Player
        var access = await hasPlayerAccess(encSlug);
        if (access) {
            Router.go('/courses/' + encSlug + '/learn');
            return;
        }

        // 2. Kein Zugang -> Sales-View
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
        renderSales(data, encSlug, slug, el);
    }

    function renderSales(data, encSlug, rawSlug, el) {
        var c = data.course;
        var mods = data.modules || [];
        var lessonTotal = mods.reduce(function (s, m) { return s + (parseInt(m.lesson_count, 10) || 0); }, 0);
        var price = parseFloat(c.price) || 0;
        var hasDs24 = !!(c.digistore_product_id && String(c.digistore_product_id).trim() !== '');
        var isFree = price <= 0 && !hasDs24;
        var checkoutUrl = hasDs24 ? 'https://www.digistore24.com/product/' + encodeURIComponent(c.digistore_product_id) : null;
        var priceTxt = price > 0 ? price.toLocaleString('de-DE', { style: 'currency', currency: 'EUR' }) : 'Kostenlos';

        try { Layout.setTitle(c.title); } catch (e) {}

        var modList = mods.length ? mods.map(function (m, i) {
            return '<div style="display:flex;align-items:center;gap:12px;padding:12px 14px;border-bottom:1px solid ' + C.border + '">'
                + '<div style="width:30px;height:30px;border-radius:50%;background:' + C.primaryBg + ';color:' + C.primary + ';display:flex;align-items:center;justify-content:center;font-weight:700;font-size:13px;flex-shrink:0">' + (i + 1) + '</div>'
                + '<div style="flex:1;min-width:0"><div style="font-size:14px;font-weight:600;color:' + C.text + ';line-height:1.3">' + esc(m.title) + '</div>'
                + '<div style="font-size:12px;color:' + C.muted + ';margin-top:2px">' + (parseInt(m.lesson_count, 10) || 0) + ' Lektionen</div></div>'
                + '<div style="color:' + C.muted + ';font-size:14px;flex-shrink:0">🔒</div>'
                + '</div>';
        }).join('') : '<div style="padding:20px;text-align:center;color:' + C.muted + ';font-size:13px">Noch keine Module verfügbar</div>';

        var ctaBlock;
        if (isFree) {
            ctaBlock = '<button id="ce-enroll" style="display:block;width:100%;padding:14px;background:' + C.primary + ';color:#fff;border:0;border-radius:10px;font-weight:700;font-size:15px;cursor:pointer">🚀 Jetzt kostenlos starten</button>'
                + '<p style="font-size:11px;color:' + C.muted + ';margin:8px 0 0;text-align:center">Sofortiger Zugriff · Keine Zahlung</p>';
        } else if (checkoutUrl) {
            ctaBlock = '<a href="' + esc(checkoutUrl) + '" target="_blank" rel="noopener" style="display:block;padding:14px;background:' + C.primary + ';color:#fff;border-radius:10px;text-decoration:none;font-weight:700;font-size:15px;text-align:center">🎓 Jetzt kaufen →</a>'
                + '<p style="font-size:11px;color:' + C.muted + ';margin:8px 0 0;text-align:center">Sicheres Bezahlen über Digistore24</p>';
        } else {
            ctaBlock = '<p style="color:' + C.muted + ';margin:0;text-align:center;font-size:14px">Kurs derzeit nicht buchbar</p>';
        }

        el.innerHTML =
            '<div style="background:' + C.bg + ';min-height:100vh;padding:16px 14px 40px"><div style="max-width:780px;margin:0 auto">'
            + '<a href="/courses" data-link style="display:inline-block;margin-bottom:14px;padding:7px 12px;font-size:13px;background:' + C.card + ';color:' + C.text + ';border:1px solid ' + C.border + ';border-radius:8px;text-decoration:none;font-weight:500">← Kurse</a>'
            + '<div style="background:' + C.card + ';border:1px solid ' + C.border + ';border-radius:14px;overflow:hidden;box-shadow:0 2px 12px rgba(0,0,0,.04)">'
            + (c.thumbnail_url ? '<img src="' + esc(c.thumbnail_url) + '" style="width:100%;aspect-ratio:16/9;object-fit:cover;display:block">' : '<div style="aspect-ratio:16/9;background:linear-gradient(135deg,#6366f1,#8b5cf6);display:flex;align-items:center;justify-content:center;color:#fff;font-size:48px">🎓</div>')
            + '<div style="padding:22px 20px 20px">'
            + '<h1 style="margin:0 0 8px;font-size:22px;line-height:1.3;color:' + C.text + '">' + esc(c.title) + '</h1>'
            + (c.sales_headline ? '<p style="margin:0 0 14px;color:' + C.muted + ';font-size:15px;line-height:1.5">' + esc(c.sales_headline) + '</p>' : '')
            + '<div style="display:flex;gap:14px;flex-wrap:wrap;font-size:13px;color:' + C.muted + ';margin-bottom:16px;padding:10px 12px;background:' + C.bg + ';border-radius:8px">'
            + '<span>📚 <strong style="color:' + C.text + '">' + mods.length + '</strong> Module</span>'
            + '<span>🎬 <strong style="color:' + C.text + '">' + lessonTotal + '</strong> Lektionen</span>'
            + '</div>'
            + (c.description ? '<div style="margin-bottom:18px;line-height:1.65;white-space:pre-wrap;color:' + C.text + ';font-size:14px">' + esc(c.description) + '</div>' : '')
            + '</div></div>'
            + '<div style="margin-top:18px;background:' + C.card + ';border:1px solid ' + C.border + ';border-radius:14px;overflow:hidden">'
            + '<div style="padding:14px 16px;border-bottom:1px solid ' + C.border + ';font-weight:700;font-size:14px;color:' + C.text + '">Das erwartet dich im Kurs</div>'
            + modList
            + '</div>'
            + '<div style="margin-top:18px;background:' + C.card + ';border:1px solid ' + C.border + ';border-radius:14px;padding:18px;position:sticky;bottom:8px;box-shadow:0 -2px 12px rgba(0,0,0,.04)">'
            + '<div style="font-size:24px;font-weight:800;color:' + C.text + ';text-align:center;margin-bottom:12px">' + esc(priceTxt) + '</div>'
            + ctaBlock
            + '</div>'
            + '</div></div>';

        var enrollBtn = document.getElementById('ce-enroll');
        if (enrollBtn) enrollBtn.onclick = async function () {
            enrollBtn.disabled = true;
            enrollBtn.textContent = '⏳ Wird freigeschaltet…';
            try {
                var r = await API.post('/courses/' + encSlug + '/enroll');
                if (r) {
                    try { Toast.success('✓ Kurs freigeschaltet'); } catch (e) {}
                    setTimeout(function () { Router.go('/courses/' + encSlug + '/learn'); }, 400);
                    return;
                }
            } catch (e) {}
            enrollBtn.disabled = false;
            enrollBtn.textContent = '🚀 Jetzt kostenlos starten';
            try { Toast.error('Konnte nicht freischalten. Bitte erneut versuchen.'); } catch (e) {}
        };
    }
})();
