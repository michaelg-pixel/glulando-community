/**
 * member-course-preview-lessons-patch.js v1.0 (27.06.2026)
 *
 * Zeigt auf der Kurs-Sales-Seite (/courses/{slug}, Nicht-Kaeufer-Ansicht) alle
 * als "Kostenlose Vorschau" markierten Lektionen als anklickbare Liste an.
 * Klick oeffnet das Video in einem Pop-up (Modal).
 *
 * Hintergrund: Das Editor-Haekchen "Kostenlose Vorschau" (course_videos.
 * is_free_preview) war bisher wirkungslos — die Sales-View rendert die
 * Vorschau nicht. Backend MemberCourse v2.3 liefert getCourse() jetzt ein
 * previews-Array; dieser Patch rendert es.
 *
 * Additiv: haengt sich nach dem Render von member-course-detail-redesign.js
 * (renderSales) ein und injiziert den Block, ohne die bestehende Datei zu
 * aendern. Mobile-optimiert.
 */
(function () {
    'use strict';

    var INJECTED_FLAG = 'data-gl-preview-injected';

    function esc(s) {
        if (typeof H !== 'undefined' && H.esc) return H.esc(s || '');
        return String(s || '').replace(/[&<>"']/g, function (c) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
        });
    }

    function isSalesPage() {
        // Sales-View setzt body.gl-course-sales (member-course-detail-redesign v1.3+)
        return document.body.classList.contains('gl-course-sales');
    }

    function curSlug() {
        var m = (location.pathname || '').match(/^\/courses\/([^\/]+)\/?$/);
        return m ? decodeURIComponent(m[1]) : '';
    }

    // Video-URL -> Embed-Markup (gleiche Logik wie Player, kompakt)
    function videoEmbed(url) {
        var wrap = 'position:relative;width:100%;aspect-ratio:16/9;background:#000;border-radius:10px;overflow:hidden';
        if (!url) return '<div style="' + wrap + ';display:flex;align-items:center;justify-content:center;color:#9ca3af">Kein Video</div>';
        function iframe(src) {
            return '<div style="' + wrap + '"><iframe src="' + src + '" style="position:absolute;inset:0;width:100%;height:100%;border:0" allow="autoplay;encrypted-media;fullscreen;picture-in-picture" allowfullscreen></iframe></div>';
        }
        var m;
        if (/iframe\.mediadelivery\.net/.test(url)) {
            var sep = url.indexOf('?') >= 0 ? '&' : '?';
            return iframe(url + sep + 'autoplay=1');
        }
        if (/player\.mediadelivery\.net\/play\//.test(url)) {
            // Bunny Play-Link -> Embed-Form
            m = url.match(/play\/(\d+)\/([a-f0-9-]+)/i);
            if (m) return iframe('https://iframe.mediadelivery.net/embed/' + m[1] + '/' + m[2] + '?autoplay=1');
        }
        if ((m = url.match(/(?:youtube\.com\/(?:watch\?v=|embed\/)|youtu\.be\/)([\w-]+)/))) {
            return iframe('https://www.youtube.com/embed/' + m[1] + '?autoplay=1&rel=0&modestbranding=1');
        }
        if ((m = url.match(/vimeo\.com\/(\d+)/))) return iframe('https://player.vimeo.com/video/' + m[1] + '?autoplay=1');
        if ((m = url.match(/loom\.com\/share\/([\w-]+)/))) return iframe('https://www.loom.com/embed/' + m[1] + '?autoplay=1');
        return '<div style="' + wrap + '"><video controls playsinline autoplay style="position:absolute;inset:0;width:100%;height:100%;object-fit:contain"><source src="' + esc(url) + '"></video></div>';
    }

    function fmtDur(s) {
        s = parseInt(s, 10) || 0;
        if (!s) return '';
        var mm = Math.floor(s / 60), sec = s % 60;
        return mm + ':' + (sec < 10 ? '0' : '') + sec;
    }

    function openModal(title, url) {
        var ov = document.createElement('div');
        ov.style.cssText = 'position:fixed;inset:0;background:rgba(0,0,0,.7);z-index:100000;display:flex;align-items:center;justify-content:center;padding:16px;overflow-y:auto';
        ov.innerHTML =
            '<div style="background:#fff;border-radius:14px;max-width:760px;width:100%;overflow:hidden;box-shadow:0 12px 48px rgba(0,0,0,.4)">'
            + '<div style="display:flex;align-items:center;justify-content:space-between;gap:8px;padding:12px 16px;border-bottom:1px solid #e5e7eb">'
            + '<strong style="font-size:14px;color:#111827;min-width:0;overflow:hidden;text-overflow:ellipsis;white-space:nowrap">' + esc(title) + '</strong>'
            + '<button id="gl-pv-close" style="border:0;background:transparent;font-size:24px;line-height:1;cursor:pointer;color:#6b7280;padding:0 4px;flex-shrink:0">×</button>'
            + '</div>'
            + '<div style="padding:14px">' + videoEmbed(url) + '</div>'
            + '</div>';
        document.body.appendChild(ov);
        function close() { ov.remove(); }
        ov.addEventListener('click', function (e) { if (e.target === ov) close(); });
        var x = ov.querySelector('#gl-pv-close');
        if (x) x.onclick = close;
        document.addEventListener('keydown', function esc2(e) {
            if (e.key === 'Escape') { close(); document.removeEventListener('keydown', esc2); }
        });
    }

    function previewRow(p, n) {
        var dur = fmtDur(p.duration_seconds);
        var durTxt = dur ? '<span style="font-size:11px;color:#6b7280;flex-shrink:0">' + dur + '</span>' : '';
        return '<button class="gl-pv-item" data-url="' + esc(p.video_url) + '" data-title="' + esc(p.title) + '" '
            + 'style="display:flex;align-items:center;gap:10px;width:100%;text-align:left;padding:11px 13px;background:#fff;border:1px solid #e5e7eb;border-radius:10px;cursor:pointer;font-family:inherit;margin-bottom:8px">'
            + '<span style="display:flex;align-items:center;justify-content:center;width:34px;height:34px;border-radius:50%;background:#ecfdf5;color:#10b981;font-size:14px;flex-shrink:0">▶</span>'
            + '<div style="flex:1;min-width:0">'
            + '<div style="font-size:14px;font-weight:600;color:#111827;line-height:1.3;overflow:hidden;text-overflow:ellipsis;white-space:nowrap">' + esc(p.title) + '</div>'
            + (p.module_title ? '<div style="font-size:11px;color:#9ca3af;overflow:hidden;text-overflow:ellipsis;white-space:nowrap">' + esc(p.module_title) + '</div>' : '')
            + '</div>'
            + durTxt
            + '</button>';
    }

    function buildBlock(previews) {
        var rows = previews.map(previewRow).join('');
        var head = '<div style="display:flex;align-items:center;gap:8px;margin-bottom:12px">'
            + '<span style="background:#10b981;color:#fff;font-size:11px;font-weight:700;padding:3px 9px;border-radius:8px;text-transform:uppercase;letter-spacing:.4px">Gratis-Vorschau</span>'
            + '<span style="font-size:13px;color:#6b7280">' + previews.length + ' ' + (previews.length === 1 ? 'Lektion' : 'Lektionen') + ' kostenlos ansehen</span>'
            + '</div>';
        var box = document.createElement('div');
        box.setAttribute(INJECTED_FLAG, '1');
        box.style.cssText = 'padding:20px 22px;border-top:1px solid #e5e7eb;background:#f9fafb';
        box.innerHTML = head + rows;
        box.querySelectorAll('.gl-pv-item').forEach(function (b) {
            b.addEventListener('click', function () {
                openModal(b.dataset.title || 'Vorschau', b.dataset.url || '');
            });
        });
        return box;
    }

    async function injectPreviews() {
        if (!isSalesPage()) return;
        // Schon injiziert auf dieser Karte?
        if (document.querySelector('[' + INJECTED_FLAG + ']')) return;

        var slug = curSlug();
        if (!slug || typeof API === 'undefined' || !API.get) return;

        // Beschreibungs-Card ueber den Zurueck-Button-Container finden
        var anchor = document.getElementById('cr-back');
        if (!anchor) return;
        // Card ist das naechste Element nach dem Back-Button (das weisse Card)
        var cardEl = anchor.nextElementSibling;
        if (!cardEl) return;

        var data = null;
        try { data = await API.get('/courses/' + encodeURIComponent(slug)); } catch (e) { return; }
        var previews = (data && data.previews) || [];
        if (!previews.length) return;

        // Nochmal pruefen (Race: Seite koennte inzwischen gewechselt haben)
        if (!isSalesPage() || document.querySelector('[' + INJECTED_FLAG + ']')) return;

        var block = buildBlock(previews);
        // Ans Ende der Card anhaengen (nach Beschreibung)
        cardEl.appendChild(block);
    }

    function observe() {
        if (!('MutationObserver' in window) || !document.body) return;
        var t = null;
        var obs = new MutationObserver(function () {
            clearTimeout(t);
            t = setTimeout(function () {
                if (isSalesPage()) injectPreviews();
            }, 250);
        });
        obs.observe(document.body, { childList: true, subtree: true });
    }

    function boot() {
        observe();
        if (isSalesPage()) {
            setTimeout(injectPreviews, 600);
            setTimeout(injectPreviews, 1600);
        }
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', boot);
    } else {
        boot();
    }
})();
