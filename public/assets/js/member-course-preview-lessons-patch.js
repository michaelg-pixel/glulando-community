/**
 * member-course-preview-lessons-patch.js v2.1 (24.07.2026)
 *
 * v2.1 BUGFIX Modal hinter der Seite:
 *   Das Video-Popup wurde an document.body gehaengt. Der Sales-Renderer setzt
 *   aber diese Regel:
 *     body.gl-course-sales > *:not(#cr-sales-overlay):not(script)...
 *       { display:none !important }
 *   -> Das Modal war ein direktes Body-Kind und wurde damit auf display:none
 *   gesetzt. Es war erst sichtbar, nachdem man die Angebotsseite geschlossen
 *   hat. Der z-index war NICHT das Problem (das Overlay hat mit position:fixed
 *   + z-index:99999 ohnehin einen eigenen Stacking-Context, gegen den ein
 *   Geschwister-Element mit hoeherem z-index nicht sicher gewinnt).
 *   Fix: Modal wird INS Overlay (#cr-sales-overlay) gehaengt, nicht in den Body.
 *   Zusaetzlich: Overlay-Scroll wird waehrend des Modals gesperrt und danach
 *   sauber zurueckgesetzt; Fallback auf body nur, wenn kein Overlay existiert.
 *
 * v2.0 BUGFIX + FEATURE:
 *  1) Der Patch lief NIE. Er suchte als Anker `#cr-back`, der aktive
 *     Sales-Renderer (member-course-detail-redirect-to-learn-patch.js v1.4)
 *     erzeugt aber `#ce-back` innerhalb des Overlays `#cr-sales-overlay`.
 *     -> injectPreviews() brach jedes Mal still ab, das Editor-Haekchen
 *     "Kostenlose Vorschau" blieb wirkungslos.
 *  2) Die Sales-View listete nur Modulnamen mit 🔒. Jetzt wird das komplette
 *     Curriculum gerendert: Module + ihre Lektionen. Gratis-Lektionen sind
 *     gruen mit ▶ markiert und per Klick abspielbar (Modal), bezahlte
 *     Lektionen bleiben mit 🔒 gesperrt.
 *     Datenquelle: MemberCourseController v2.7 (modules[].lessons).
 *
 * Ersetzt den bisherigen Modul-Block im Overlay (statt zusaetzlich anzuhaengen),
 * damit keine doppelte Liste entsteht. Mobile-optimiert (Touch-Targets 44px+).
 */
(function () {
    'use strict';

    var FLAG = 'data-gl-curriculum';
    var OVERLAY_ID = 'cr-sales-overlay';
    var MODAL_ID = 'gl-pv-modal';

    function esc(s) {
        if (typeof H !== 'undefined' && H.esc) return H.esc(s || '');
        return String(s || '').replace(/[&<>"']/g, function (c) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
        });
    }

    function isSalesPage() {
        return document.body.classList.contains('gl-course-sales');
    }

    function curSlug() {
        var m = (location.pathname || '').match(/^\/courses\/([^\/]+)\/?$/);
        return m ? decodeURIComponent(m[1]) : '';
    }

    function fmtDur(s) {
        s = parseInt(s, 10) || 0;
        if (!s) return '';
        var mm = Math.floor(s / 60), sec = s % 60;
        return mm + ':' + (sec < 10 ? '0' : '') + sec;
    }

    // ── Video-Embed (identische Logik wie Player, kompakt) ──────────────
    function videoEmbed(url) {
        var wrap = 'position:relative;width:100%;aspect-ratio:16/9;background:#000;border-radius:10px;overflow:hidden';
        if (!url) return '<div style="' + wrap + ';display:flex;align-items:center;justify-content:center;color:#9ca3af">Kein Video</div>';
        function iframe(src) {
            return '<div style="' + wrap + '"><iframe src="' + src + '" style="position:absolute;inset:0;width:100%;height:100%;border:0" allow="autoplay;encrypted-media;fullscreen;picture-in-picture" allowfullscreen></iframe></div>';
        }
        var m;
        if (/iframe\.mediadelivery\.net/.test(url)) {
            return iframe(url + (url.indexOf('?') >= 0 ? '&' : '?') + 'autoplay=1');
        }
        if (/player\.mediadelivery\.net\/play\//.test(url)) {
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

    /**
     * v2.1: Modal wird ins Overlay gehaengt (NICHT in den Body), weil der
     * Sales-Renderer alle direkten Body-Kinder ausser dem Overlay per
     * display:none ausblendet. Innerhalb des Overlays greift diese Regel nicht.
     */
    function openModal(title, url) {
        // Doppeltes Modal verhindern (Doppelklick / mehrfaches Antippen).
        var existing = document.getElementById(MODAL_ID);
        if (existing) existing.remove();

        var host = document.getElementById(OVERLAY_ID) || document.body;

        var ov = document.createElement('div');
        ov.id = MODAL_ID;
        ov.style.cssText = 'position:fixed;inset:0;background:rgba(0,0,0,.78);z-index:2147483000;'
            + 'display:flex;align-items:center;justify-content:center;padding:14px;overflow-y:auto;'
            + '-webkit-overflow-scrolling:touch';
        ov.innerHTML =
            '<div style="background:#fff;border-radius:14px;max-width:760px;width:100%;overflow:hidden;box-shadow:0 12px 48px rgba(0,0,0,.45)">'
            + '<div style="display:flex;align-items:center;justify-content:space-between;gap:8px;padding:12px 16px;border-bottom:1px solid #e5e7eb">'
            + '<strong style="font-size:14px;color:#111827;min-width:0;overflow:hidden;text-overflow:ellipsis;white-space:nowrap">' + esc(title) + '</strong>'
            + '<button id="gl-pv-close" aria-label="Schliessen" style="border:0;background:transparent;font-size:26px;line-height:1;cursor:pointer;color:#6b7280;padding:2px 10px;flex-shrink:0;min-height:44px;min-width:44px;font-family:inherit">×</button>'
            + '</div>'
            + '<div style="padding:14px">' + videoEmbed(url) + '</div>'
            + '</div>';

        host.appendChild(ov);

        // Scroll der Sales-Seite waehrend des Modals sperren, damit sich
        // nicht der Hintergrund unter dem Video mitbewegt.
        var prevOverflow = '';
        if (host !== document.body) {
            prevOverflow = host.style.overflowY || '';
            host.style.overflowY = 'hidden';
        }

        function close() {
            ov.remove();
            if (host !== document.body) host.style.overflowY = prevOverflow;
            document.removeEventListener('keydown', onKey);
        }
        function onKey(e) { if (e.key === 'Escape') close(); }

        ov.addEventListener('click', function (e) { if (e.target === ov) close(); });
        var x = ov.querySelector('#gl-pv-close');
        if (x) x.onclick = close;
        document.addEventListener('keydown', onKey);
    }

    // ── Rendering ───────────────────────────────────────────────────────
    function lessonRow(l) {
        var free = parseInt(l.is_free_preview, 10) === 1 && l.video_url;
        var dur = fmtDur(l.duration_seconds);
        var durTxt = dur ? '<span style="font-size:11px;color:#9ca3af;flex-shrink:0;margin-left:6px">' + dur + '</span>' : '';

        var icon = free
            ? '<span style="display:flex;align-items:center;justify-content:center;width:26px;height:26px;border-radius:50%;background:#ecfdf5;color:#10b981;font-size:11px;flex-shrink:0">▶</span>'
            : '<span style="display:flex;align-items:center;justify-content:center;width:26px;height:26px;color:#d1d5db;font-size:13px;flex-shrink:0">🔒</span>';

        var badge = free
            ? '<span style="background:#10b981;color:#fff;font-size:9px;font-weight:700;padding:2px 6px;border-radius:5px;text-transform:uppercase;letter-spacing:.3px;flex-shrink:0;margin-left:6px">Gratis</span>'
            : '';

        var titleStyle = 'font-size:13px;line-height:1.35;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;'
            + (free ? 'color:#111827;font-weight:600' : 'color:#6b7280');

        var base = 'display:flex;align-items:center;gap:9px;width:100%;text-align:left;padding:10px 16px 10px 46px;'
            + 'background:transparent;border:0;border-top:1px solid #f3f4f6;font-family:inherit;min-height:44px;';

        if (free) {
            return '<button class="gl-cur-free" data-url="' + esc(l.video_url) + '" data-title="' + esc(l.title) + '" '
                + 'style="' + base + 'cursor:pointer">'
                + icon
                + '<span style="flex:1;min-width:0;' + titleStyle + '">' + esc(l.title) + '</span>'
                + badge + durTxt
                + '</button>';
        }
        return '<div style="' + base + '">'
            + icon
            + '<span style="flex:1;min-width:0;' + titleStyle + '">' + esc(l.title) + '</span>'
            + durTxt
            + '</div>';
    }

    function moduleBlock(m, i) {
        var lessons = m.lessons || [];
        var count = lessons.length || parseInt(m.lesson_count, 10) || 0;
        var head = '<div style="display:flex;align-items:center;gap:12px;padding:13px 16px;background:#fff">'
            + '<div style="width:28px;height:28px;border-radius:50%;background:rgba(16,185,129,.10);color:#10b981;display:flex;align-items:center;justify-content:center;font-weight:700;font-size:12px;flex-shrink:0">' + (i + 1) + '</div>'
            + '<div style="flex:1;min-width:0">'
            + '<div style="font-size:14px;font-weight:600;color:#111827;line-height:1.3">' + esc(m.title) + '</div>'
            + '<div style="font-size:12px;color:#6b7280;margin-top:2px">' + count + ' ' + (count === 1 ? 'Lektion' : 'Lektionen') + '</div>'
            + '</div></div>';
        return '<div style="border-bottom:1px solid #e5e7eb">' + head + lessons.map(lessonRow).join('') + '</div>';
    }

    function buildCurriculum(modules, freeCount) {
        var box = document.createElement('div');
        box.setAttribute(FLAG, '1');
        box.style.cssText = 'border-top:1px solid #e5e7eb';

        var sub = freeCount
            ? '<span style="background:#10b981;color:#fff;font-size:10px;font-weight:700;padding:3px 8px;border-radius:6px;text-transform:uppercase;letter-spacing:.4px">'
                + freeCount + ' ' + (freeCount === 1 ? 'Lektion' : 'Lektionen') + ' gratis</span>'
            : '';

        box.innerHTML =
            '<div style="display:flex;align-items:center;justify-content:space-between;gap:10px;padding:16px 22px 10px;flex-wrap:wrap">'
            + '<div style="font-weight:700;font-size:14px;color:#111827">Das erwartet dich</div>'
            + sub
            + '</div>'
            + modules.map(moduleBlock).join('');

        box.querySelectorAll('.gl-cur-free').forEach(function (b) {
            b.addEventListener('click', function () {
                openModal(b.getAttribute('data-title') || 'Vorschau', b.getAttribute('data-url') || '');
            });
        });
        return box;
    }

    // ── Injection ───────────────────────────────────────────────────────
    // Der alte Modul-Block des Renderers wird ersetzt (nicht ergaenzt),
    // damit keine doppelte Liste entsteht. Er ist der Container, dessen
    // erstes Kind den Text "Das erwartet dich" traegt.
    function findOldModuleBlock(ov) {
        var cands = ov.querySelectorAll('div[style*="border-top"]');
        for (var i = 0; i < cands.length; i++) {
            var first = cands[i].firstElementChild;
            if (first && /Das erwartet dich/.test(first.textContent || '')) return cands[i];
        }
        return null;
    }

    var busy = false;

    async function inject() {
        if (busy || !isSalesPage()) return;
        var ov = document.getElementById(OVERLAY_ID);
        if (!ov) return;
        if (ov.querySelector('[' + FLAG + ']')) return;

        var slug = curSlug();
        if (!slug || typeof API === 'undefined' || !API.get) return;

        busy = true;
        var data = null;
        try {
            data = await API.get('/courses/' + encodeURIComponent(slug));
        } catch (e) {
            busy = false;
            return;
        }
        busy = false;

        var modules = (data && data.modules) || [];
        if (!modules.length) return;

        // Race-Guard: Seite koennte inzwischen gewechselt haben.
        ov = document.getElementById(OVERLAY_ID);
        if (!ov || !isSalesPage() || ov.querySelector('[' + FLAG + ']')) return;

        var freeCount = 0;
        modules.forEach(function (m) {
            (m.lessons || []).forEach(function (l) {
                if (parseInt(l.is_free_preview, 10) === 1 && l.video_url) freeCount++;
            });
        });

        var block = buildCurriculum(modules, freeCount);
        var old = findOldModuleBlock(ov);
        if (old && old.parentNode) {
            old.parentNode.replaceChild(block, old);
        } else {
            // Fallback: an die Haupt-Card anhaengen.
            var card = ov.querySelector('div[style*="border-radius:16px"]');
            if (card) card.appendChild(block); else return;
        }
    }

    // Kein MutationObserver auf document.body mit subtree (projektweit
    // verboten -> CPU-Freeze). Stattdessen Events + begrenztes Interval.
    function boot() {
        var t = null;
        function schedule() {
            clearTimeout(t);
            t = setTimeout(inject, 220);
        }
        // Router-Wechsel + initiale Renders abdecken.
        window.addEventListener('popstate', schedule);
        document.addEventListener('click', function (e) {
            if (e.target && e.target.closest && e.target.closest('a[data-link]')) schedule();
        }, true);
        // Kurze, begrenzte Polls nach dem Render des Overlays.
        [500, 1100, 2000].forEach(function (ms) { setTimeout(inject, ms); });
        setInterval(function () {
            if (isSalesPage()) {
                var ov = document.getElementById(OVERLAY_ID);
                if (ov && !ov.querySelector('[' + FLAG + ']')) inject();
            }
        }, 1500);
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', boot);
    } else {
        boot();
    }
})();
