/**
 * glulando — Course Sales Tenant Fix Patch v1.0
 *
 * Erweitert die Sales-View von member-course-detail-redesign.js:
 *   1) Footer-Legal-Links: hardcoded /impressum,/datenschutz,/agb werden ersetzt
 *      durch dynamisch geladene Tenant-Pages aus /api/v1/legal (Admin-Wizard).
 *      Re-uses sessionStorage-Cache von legal-footer-tenant-patch.js.
 *   2) Gratis-Vorschau-Button: Wenn der Kurs eine Lektion mit
 *      is_free_preview=1 hat (preview-Objekt aus /api/v1/courses/{slug}),
 *      wird unter dem CTA ein "Gratis-Vorschau ansehen" Button eingefuegt,
 *      der die Lektion in einem Lightbox-Modal abspielt.
 *
 * Triggert nur auf /courses/{slug} Sales-View (erkannt an #cr-back +
 * fehlendem #cr-side).
 */
(function () {
    'use strict';

    var LEGAL_CACHE_KEY = 'gl_legal_pages_v1';
    var CACHE_TTL = 5 * 60 * 1000;
    var processedFor = null;

    function esc(s) { var d = document.createElement('span'); d.textContent = s || ''; return d.innerHTML; }
    function isSalesView() {
        return !!document.getElementById('cr-back') && !document.getElementById('cr-side');
    }
    function currentSlug() {
        var m = (location.pathname || '').match(/^\/courses\/([^\/]+)\/?$/);
        return m ? decodeURIComponent(m[1]) : null;
    }

    function loadLegalPages() {
        try {
            var c = sessionStorage.getItem(LEGAL_CACHE_KEY);
            if (c) {
                var p = JSON.parse(c);
                if (p && p.t && (Date.now() - p.t) < CACHE_TTL) return Promise.resolve(p.d || []);
            }
        } catch (e) {}
        return fetch('/api/v1/legal', { credentials: 'same-origin' })
            .then(function (r) { return r.ok ? r.json() : { data: { pages: [] } }; })
            .then(function (j) {
                var pages = (j && j.data && j.data.pages) ? j.data.pages : [];
                try { sessionStorage.setItem(LEGAL_CACHE_KEY, JSON.stringify({ t: Date.now(), d: pages })); } catch (e) {}
                return pages;
            })
            .catch(function () { return []; });
    }

    function replaceLegalLinks(pages) {
        // Original-Footer-Block: parent von <a href="/impressum">
        var imp = document.querySelector('a[href="/impressum"][data-link]');
        if (!imp) return;
        var footer = imp.parentElement;
        if (!footer || footer.dataset.tenantPatched === '1') return;

        if (!pages || !pages.length) {
            footer.style.display = 'none';
            footer.dataset.tenantPatched = '1';
            return;
        }
        var html = '';
        pages.forEach(function (p) {
            var url = p.url || ('/legal/' + p.type);
            var label = p.title || p.type;
            html += '<a href="' + esc(url) + '" data-link style="color:#6b7280;text-decoration:none">' + esc(label) + '</a>';
        });
        footer.innerHTML = html;
        footer.dataset.tenantPatched = '1';
    }

    function openPreviewModal(preview) {
        if (document.getElementById('cspf-modal')) return;
        var url = preview.video_url || '';
        var iframeSrc = '';
        var m;
        if (/iframe\.mediadelivery\.net/.test(url)) iframeSrc = url + (url.indexOf('?') >= 0 ? '&' : '?') + 'autoplay=1';
        else if ((m = url.match(/(?:youtube\.com\/(?:watch\?v=|embed\/)|youtu\.be\/)([\w-]+)/))) iframeSrc = 'https://www.youtube.com/embed/' + m[1] + '?autoplay=1&rel=0';
        else if ((m = url.match(/vimeo\.com\/(\d+)/))) iframeSrc = 'https://player.vimeo.com/video/' + m[1] + '?autoplay=1';
        else if ((m = url.match(/loom\.com\/share\/([\w-]+)/))) iframeSrc = 'https://www.loom.com/embed/' + m[1] + '?autoplay=1';

        var inner = iframeSrc
            ? '<iframe src="' + esc(iframeSrc) + '" style="position:absolute;inset:0;width:100%;height:100%;border:0" allow="autoplay;encrypted-media;fullscreen;picture-in-picture" allowfullscreen></iframe>'
            : '<video controls autoplay playsinline style="position:absolute;inset:0;width:100%;height:100%;background:#000"><source src="' + esc(url) + '"></video>';

        var ov = document.createElement('div');
        ov.id = 'cspf-modal';
        ov.style.cssText = 'position:fixed;inset:0;background:rgba(0,0,0,.85);z-index:10001;display:flex;align-items:center;justify-content:center;padding:16px';
        ov.innerHTML =
            '<div style="position:relative;width:100%;max-width:900px">'
            + '<button id="cspf-x" style="position:absolute;top:-44px;right:0;background:transparent;border:0;color:#fff;font-size:28px;cursor:pointer;line-height:1;padding:6px 10px">×</button>'
            + '<div style="position:relative;width:100%;aspect-ratio:16/9;background:#000;border-radius:12px;overflow:hidden;box-shadow:0 8px 40px rgba(0,0,0,.4)">' + inner + '</div>'
            + '<div style="text-align:center;color:#fff;margin-top:10px;font-size:13px;opacity:.85">' + esc(preview.title || 'Gratis-Vorschau') + '</div>'
            + '</div>';
        document.body.appendChild(ov);

        var close = function () { var el = document.getElementById('cspf-modal'); if (el) el.remove(); };
        document.getElementById('cspf-x').onclick = close;
        ov.addEventListener('click', function (e) { if (e.target === ov) close(); });
    }

    function injectPreviewButton(preview) {
        if (!preview || !preview.video_url) return;
        if (document.getElementById('cspf-btn')) return;
        // Anker: das ctaBox-Innere (enthaelt Preis + #cr-enroll oder den Kauf-Link).
        // Wir suchen das Element, das #cr-enroll ODER den DS24-Link enthaelt.
        var ctaParent = null;
        var enrollBtn = document.getElementById('cr-enroll');
        if (enrollBtn) ctaParent = enrollBtn.parentElement;
        if (!ctaParent) {
            var ds = document.querySelector('a[href*="digistore24.com/product"]');
            if (ds) ctaParent = ds.parentElement;
        }
        if (!ctaParent) return;

        var btn = document.createElement('button');
        btn.id = 'cspf-btn';
        btn.type = 'button';
        btn.style.cssText = 'display:block;width:100%;margin-top:10px;padding:14px;background:#fff;color:#10b981;border:2px solid #10b981;border-radius:12px;font-weight:700;font-size:15px;cursor:pointer;font-family:inherit';
        btn.innerHTML = '🎬 Gratis-Vorschau ansehen';
        btn.onclick = function () { openPreviewModal(preview); };

        // Nach dem Hinweistext einfuegen (letzter <p> innerhalb ctaParent)
        var hint = ctaParent.querySelector('p');
        if (hint && hint.nextSibling) ctaParent.insertBefore(btn, hint.nextSibling);
        else ctaParent.appendChild(btn);
    }

    function loadPreview(slug) {
        return fetch('/api/v1/courses/' + encodeURIComponent(slug), { credentials: 'same-origin' })
            .then(function (r) { return r.ok ? r.json() : null; })
            .then(function (j) {
                var d = j && j.data ? j.data : j;
                return (d && d.preview) ? d.preview : null;
            })
            .catch(function () { return null; });
    }

    function process() {
        if (!isSalesView()) { processedFor = null; return; }
        var slug = currentSlug();
        if (!slug || processedFor === slug) return;
        processedFor = slug;

        loadLegalPages().then(replaceLegalLinks);
        loadPreview(slug).then(injectPreviewButton);
    }

    // Trigger: route changes + DOM mutations (renderSales rendert spaet nach API-Call)
    var lastPath = location.pathname;
    var obs = new MutationObserver(function () {
        if (location.pathname !== lastPath) { lastPath = location.pathname; processedFor = null; }
        process();
    });
    obs.observe(document.body, { childList: true, subtree: true });

    if (window.Router && Router.afterEach) Router.afterEach(function () { processedFor = null; setTimeout(process, 200); });
    window.addEventListener('popstate', function () { processedFor = null; setTimeout(process, 200); });
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', function () { setTimeout(process, 400); });
    else setTimeout(process, 400);
})();
