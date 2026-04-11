/**
 * glulando.de — VSL Viewer v2.0
 * v2.0: ★ Slug-Route, Custom CTA-Farben, Countdown-Expiry mit localStorage-Sperre
 * v1.1: Bugfix — Exit-Overlay display, mouseleave cleanup
 * v1.0: Initial — Fullscreen VSL mit zeitgesteuertem CTA
 */

(function() {
    function vslEsc(s) { if (!s) return ''; var d = document.createElement('div'); d.textContent = s; return d.innerHTML; }

    function vslBuildVideoEmbed(url) {
        if (!url) return '<div style="width:100%;height:100%;display:flex;align-items:center;justify-content:center;color:#555;">Kein Video hinterlegt</div>';
        if (url.includes('iframe.mediadelivery.net') || url.includes('video.bunnycdn.com'))
            return '<iframe src="' + vslEsc(url) + '" loading="lazy" style="border:none;width:100%;height:100%;" allow="accelerometer;gyroscope;autoplay;encrypted-media;picture-in-picture" allowfullscreen></iframe>';
        var yt = url.match(/(?:youtube\.com\/(?:watch\?v=|embed\/)|youtu\.be\/)([\w-]+)/);
        if (yt) return '<iframe src="https://www.youtube.com/embed/' + yt[1] + '?rel=0&modestbranding=1" style="border:none;width:100%;height:100%;" allow="autoplay;encrypted-media" allowfullscreen></iframe>';
        var vm = url.match(/vimeo\.com\/(\d+)/);
        if (vm) return '<iframe src="https://player.vimeo.com/video/' + vm[1] + '" style="border:none;width:100%;height:100%;" allow="autoplay;fullscreen" allowfullscreen></iframe>';
        return '<video src="' + vslEsc(url) + '" controls playsinline style="width:100%;height:100%;object-fit:contain;background:#000;"></video>';
    }

    /** v2.0: Countdown mit Expiry-Logik + localStorage-Sperre */
    function vslStartCountdown(minutes, vslKey, fg) {
        var el = document.getElementById('vsl-countdown');
        if (!el) return;
        // Startzeit in localStorage speichern (einmalig)
        var storageKey = 'vsl_exp_' + vslKey;
        var expireAt = localStorage.getItem(storageKey);
        if (!expireAt) {
            expireAt = Date.now() + (minutes * 60 * 1000);
            localStorage.setItem(storageKey, expireAt);
        } else {
            expireAt = parseInt(expireAt, 10);
        }
        var timer = setInterval(function() {
            var remaining = Math.floor((expireAt - Date.now()) / 1000);
            if (remaining <= 0) {
                clearInterval(timer);
                vslShowExpired(fg);
                return;
            }
            var m = Math.floor(remaining / 60);
            var s = remaining % 60;
            el.textContent = '\u23f0 Angebot endet in ' + String(m).padStart(2, '0') + ':' + String(s).padStart(2, '0');
        }, 1000);
        window._vslCountdownTimer = timer;
    }

    /** v2.0: CTA ausblenden, Expired-Meldung anzeigen */
    function vslShowExpired(fg) {
        var btn = document.getElementById('vsl-cta-btn');
        if (btn) { btn.style.opacity = '0'; btn.style.pointerEvents = 'none'; btn.style.transform = 'scale(0.9)'; }
        var cd = document.getElementById('vsl-countdown');
        if (cd) cd.style.display = 'none';
        var area = document.getElementById('vsl-cta-area');
        if (!area) return;
        var msg = document.createElement('div');
        msg.id = 'vsl-expired-msg';
        msg.style.cssText = 'color:' + (fg || '#fff') + ';text-align:center;margin-top:12px;';
        msg.innerHTML = '<div style="font-size:32px;margin-bottom:8px;">\u26a0\ufe0f</div>'
            + '<p style="font-size:18px;font-weight:700;margin:0 0 4px;">Dieses Angebot ist abgelaufen</p>'
            + '<p style="font-size:14px;opacity:.6;margin:0;">Das zeitlich begrenzte Angebot ist leider nicht mehr verf\u00fcgbar.</p>';
        area.appendChild(msg);
    }

    /** v2.0: Pruefen ob VSL bereits expired ist (localStorage) */
    function vslIsExpired(vslKey) {
        var expireAt = localStorage.getItem('vsl_exp_' + vslKey);
        if (!expireAt) return false;
        return Date.now() >= parseInt(expireAt, 10);
    }

    async function PageVslViewer(params, el) {
        var vslIdOrSlug = params?.id || params?.slug;
        if (!vslIdOrSlug) { el.innerHTML = '<p style="color:#fff;text-align:center;padding:40px;">VSL nicht gefunden.</p>'; return; }

        // Sidebar + Header ausblenden
        document.body.classList.add('vsl-fullscreen');
        var sidebar = document.querySelector('.sidebar, .admin-rail, [class*="sidebar"]');
        var header = document.querySelector('.app-header, .main-header, header');
        if (sidebar) sidebar.style.display = 'none';
        if (header) header.style.display = 'none';
        var mainContent = document.querySelector('.main-content, .app-content, main');
        if (mainContent) { mainContent.style.padding = '0'; mainContent.style.margin = '0'; mainContent.style.maxWidth = '100%'; }

        el.innerHTML = '<div style="display:flex;align-items:center;justify-content:center;min-height:100vh;background:#000;"><div style="color:#555;font-size:24px;">&#9654; Wird geladen...</div></div>';

        // v2.0: ID vs Slug erkennen
        var isNumeric = /^\d+$/.test(vslIdOrSlug);
        var data;
        try {
            var apiUrl = isNumeric
                ? '/api/v1/vsl-public/' + vslIdOrSlug
                : '/api/v1/vsl-public/slug/' + encodeURIComponent(vslIdOrSlug);
            var resp = await fetch(apiUrl);
            var json = await resp.json();
            if (json.success) data = json.data;
            else {
                var token = localStorage.getItem('gl_token');
                if (token && isNumeric) {
                    resp = await fetch('/api/v1/vsls/' + vslIdOrSlug, { headers: { 'Authorization': 'Bearer ' + token } });
                    json = await resp.json();
                    if (json.success) data = json.data;
                }
            }
        } catch (e) {}

        if (!data?.vsl) {
            el.innerHTML = '<div style="display:flex;flex-direction:column;align-items:center;justify-content:center;min-height:100vh;background:#000;color:#fff;gap:16px;padding:20px;text-align:center;">'
                + '<div style="font-size:48px;">\ud83c\udfac</div><h2>VSL nicht verf\u00fcgbar</h2>'
                + '<p style="opacity:.6;">Dieses Video ist nicht ver\u00f6ffentlicht oder existiert nicht.</p>'
                + '<a href="/" style="color:#3B82F6;text-decoration:none;">Zur\u00fcck</a></div>';
            return;
        }

        var vsl = data.vsl;
        var cta = data.cta || {};
        var cd = data.countdown || {};
        var exit = data.exit_popup || {};
        var bg = vsl.background_color || '#000000';
        var fg = vsl.text_color || '#FFFFFF';
        var vslKey = vsl.id || vslIdOrSlug;

        // v2.0: Custom CTA-Farben aus Backend
        var ctaBg = cta.bg_color || '#FF6600';
        var ctaFg = cta.text_color || '#FFFFFF';
        var ctaRadius = (cta.border_radius != null ? cta.border_radius : 8) + 'px';
        var ctaFontSize = (cta.font_size || 18) + 'px';

        // v2.0: Pruefen ob Countdown bereits abgelaufen
        var alreadyExpired = cd.enabled && cd.minutes && vslIsExpired(vslKey);

        var videoHtml = vslBuildVideoEmbed(vsl.video_url);

        el.innerHTML =
            '<div id="vsl-page" style="background:' + vslEsc(bg) + ';min-height:100vh;display:flex;flex-direction:column;align-items:center;justify-content:flex-start;padding:24px 16px 40px;">'
            + (vsl.headline ? '<h1 style="color:' + vslEsc(fg) + ';font-size:clamp(18px,4vw,32px);font-weight:800;text-align:center;margin:0 0 6px;max-width:800px;line-height:1.3;">' + vslEsc(vsl.headline) + '</h1>' : '')
            + (vsl.subheadline ? '<p style="color:' + vslEsc(fg) + ';opacity:.7;font-size:clamp(13px,2.5vw,16px);text-align:center;margin:0 0 20px;max-width:700px;">' + vslEsc(vsl.subheadline) + '</p>' : '')
            + '<div id="vsl-video-wrap" style="width:100%;max-width:900px;aspect-ratio:16/9;border-radius:8px;overflow:hidden;background:#111;box-shadow:0 8px 40px rgba(0,0,0,.5);">' + videoHtml + '</div>'
            + '<div id="vsl-cta-area" style="margin-top:24px;text-align:center;opacity:0;transform:translateY(12px);transition:opacity .6s ease,transform .6s ease;pointer-events:none;">'
            + (cta.enabled && cta.text && !alreadyExpired
                ? '<a id="vsl-cta-btn" href="' + vslEsc(cta.url || '#') + '" target="_blank" rel="noopener" style="display:inline-block;background:' + vslEsc(ctaBg) + ';color:' + vslEsc(ctaFg) + ';font-size:' + ctaFontSize + ';font-weight:700;padding:14px 40px;border-radius:' + ctaRadius + ';text-decoration:none;box-shadow:0 4px 20px rgba(0,0,0,.3);transition:transform .2s,opacity .4s;">' + vslEsc(cta.text) + '</a>'
                : '')
            + (cd.enabled && cd.minutes ? '<div id="vsl-countdown" style="color:' + vslEsc(fg) + ';opacity:.7;font-size:14px;margin-top:10px;"></div>' : '')
            + '</div></div>';

        // v2.0: Sofort Expired anzeigen wenn bereits abgelaufen
        if (alreadyExpired) {
            var area = document.getElementById('vsl-cta-area');
            if (area) { area.style.opacity = '1'; area.style.transform = 'translateY(0)'; area.style.pointerEvents = 'auto'; }
            var cdEl = document.getElementById('vsl-countdown');
            if (cdEl) cdEl.style.display = 'none';
            vslShowExpired(fg);
        }

        // Exit-Popup
        if (exit.enabled) {
            var exitDiv = document.createElement('div');
            exitDiv.id = 'vsl-exit-overlay';
            exitDiv.style.cssText = 'display:none;position:fixed;inset:0;background:rgba(0,0,0,.85);z-index:9999;align-items:center;justify-content:center;padding:20px;';
            exitDiv.innerHTML = '<div style="background:#fff;border-radius:12px;padding:28px 24px;max-width:420px;text-align:center;">'
                + '<div style="font-size:36px;margin-bottom:12px;">&#9888;&#65039;</div>'
                + '<p style="font-size:16px;line-height:1.5;margin:0 0 20px;">' + vslEsc(exit.text || 'Warte! Du verpasst etwas...') + '</p>'
                + '<div style="display:flex;gap:10px;justify-content:center;flex-wrap:wrap;">'
                + '<button id="vsl-exit-stay" style="background:#1E40AF;color:#fff;border:none;padding:10px 24px;border-radius:8px;font-weight:600;cursor:pointer;">Hier bleiben</button>'
                + '<button id="vsl-exit-go" style="background:transparent;color:#666;border:1px solid #ddd;padding:10px 24px;border-radius:8px;cursor:pointer;">Trotzdem gehen</button>'
                + '</div></div>';
            document.body.appendChild(exitDiv);
        }

        // CTA nach X Sekunden einblenden
        var ctaTimeout = null;
        if (cta.enabled && cta.text && !alreadyExpired) {
            var delay = Math.max(0, (cta.timestamp || 0)) * 1000;
            ctaTimeout = setTimeout(function() {
                var area = document.getElementById('vsl-cta-area');
                if (area) { area.style.opacity = '1'; area.style.transform = 'translateY(0)'; area.style.pointerEvents = 'auto'; }
                if (cd.enabled && cd.minutes) vslStartCountdown(cd.minutes, vslKey, fg);
            }, delay);
        }

        // CTA Hover
        var ctaBtn = document.getElementById('vsl-cta-btn');
        if (ctaBtn) {
            ctaBtn.addEventListener('mouseenter', function() { ctaBtn.style.transform = 'scale(1.04)'; });
            ctaBtn.addEventListener('mouseleave', function() { ctaBtn.style.transform = 'scale(1)'; });
        }

        // Exit-Popup Listener
        var exitShown = false;
        var exitHandler = null;
        if (exit.enabled) {
            exitHandler = function(e) { if (e.clientY <= 0 && !exitShown) { exitShown = true; var ov = document.getElementById('vsl-exit-overlay'); if (ov) ov.style.display = 'flex'; } };
            document.addEventListener('mouseleave', exitHandler);
            document.getElementById('vsl-exit-stay')?.addEventListener('click', function() { document.getElementById('vsl-exit-overlay').style.display = 'none'; });
            document.getElementById('vsl-exit-go')?.addEventListener('click', function() { document.getElementById('vsl-exit-overlay').style.display = 'none'; });
        }

        // Cleanup
        window._vslCleanup = function() {
            document.body.classList.remove('vsl-fullscreen');
            if (sidebar) sidebar.style.display = '';
            if (header) header.style.display = '';
            if (mainContent) { mainContent.style.padding = ''; mainContent.style.margin = ''; mainContent.style.maxWidth = ''; }
            if (ctaTimeout) clearTimeout(ctaTimeout);
            if (window._vslCountdownTimer) clearInterval(window._vslCountdownTimer);
            if (exitHandler) document.removeEventListener('mouseleave', exitHandler);
            var exitOv = document.getElementById('vsl-exit-overlay');
            if (exitOv) exitOv.remove();
        };
    }

    window.PageVslViewer = PageVslViewer;

    var _origNav = Router?.navigate;
    if (_origNav && !window._vslNavPatched) {
        window._vslNavPatched = true;
        Router.navigate = function() {
            if (typeof window._vslCleanup === 'function') { window._vslCleanup(); delete window._vslCleanup; }
            return _origNav.apply(this, arguments);
        };
    }

    // v2.0: Beide Routen — ID und Slug
    Router.add('/vsl/:id', PageVslViewer, { auth: false });
    Router.add('/vsl/s/:slug', PageVslViewer, { auth: false });
})();
