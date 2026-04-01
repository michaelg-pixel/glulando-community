/**
 * glulando.de — VSL Viewer v1.1
 * v1.1: Bugfix — Exit-Overlay display, mouseleave cleanup, namespace scope
 * v1.0: Initial — Fullscreen VSL mit zeitgesteuertem CTA
 */

(function() {
    // Scoped helpers (kein globaler Namespace)
    function vslEsc(s) { if (!s) return ''; const d = document.createElement('div'); d.textContent = s; return d.innerHTML; }

    function vslBuildVideoEmbed(url) {
        if (!url) return '<div style="width:100%;height:100%;display:flex;align-items:center;justify-content:center;color:#555;">Kein Video hinterlegt</div>';
        if (url.includes('iframe.mediadelivery.net') || url.includes('video.bunnycdn.com')) {
            return '<iframe src="' + vslEsc(url) + '" loading="lazy" style="border:none;width:100%;height:100%;" allow="accelerometer;gyroscope;autoplay;encrypted-media;picture-in-picture" allowfullscreen></iframe>';
        }
        var ytMatch = url.match(/(?:youtube\.com\/(?:watch\?v=|embed\/)|youtu\.be\/)([\w-]+)/);
        if (ytMatch) {
            return '<iframe src="https://www.youtube.com/embed/' + ytMatch[1] + '?rel=0&modestbranding=1" style="border:none;width:100%;height:100%;" allow="autoplay;encrypted-media" allowfullscreen></iframe>';
        }
        var vmMatch = url.match(/vimeo\.com\/(\d+)/);
        if (vmMatch) {
            return '<iframe src="https://player.vimeo.com/video/' + vmMatch[1] + '" style="border:none;width:100%;height:100%;" allow="autoplay;fullscreen" allowfullscreen></iframe>';
        }
        return '<video src="' + vslEsc(url) + '" controls playsinline style="width:100%;height:100%;object-fit:contain;background:#000;"></video>';
    }

    function vslStartCountdown(minutes) {
        var el = document.getElementById('vsl-countdown');
        if (!el) return;
        var remaining = minutes * 60;
        var timer = setInterval(function() {
            if (remaining <= 0) { el.textContent = '\u26a0\ufe0f Angebot abgelaufen!'; clearInterval(timer); return; }
            var m = Math.floor(remaining / 60);
            var s = remaining % 60;
            el.textContent = '\u23f0 Angebot endet in ' + String(m).padStart(2, '0') + ':' + String(s).padStart(2, '0');
            remaining--;
        }, 1000);
        // Timer-ID speichern fuer Cleanup
        window._vslCountdownTimer = timer;
    }

    // Page Function
    async function PageVslViewer(params, el) {
        var vslId = params?.id;
        if (!vslId) { el.innerHTML = '<p style="color:#fff;text-align:center;padding:40px;">VSL nicht gefunden.</p>'; return; }

        // Sidebar + Header ausblenden
        document.body.classList.add('vsl-fullscreen');
        var sidebar = document.querySelector('.sidebar, .admin-rail, [class*="sidebar"]');
        var header = document.querySelector('.app-header, .main-header, header');
        if (sidebar) sidebar.style.display = 'none';
        if (header) header.style.display = 'none';
        var mainContent = document.querySelector('.main-content, .app-content, main');
        if (mainContent) { mainContent.style.padding = '0'; mainContent.style.margin = '0'; mainContent.style.maxWidth = '100%'; }

        el.innerHTML = '<div id="vsl-loader" style="display:flex;align-items:center;justify-content:center;min-height:100vh;background:#000;"><div style="color:#555;font-size:24px;">&#9654; Wird geladen...</div></div>';

        var data;
        try {
            var resp = await fetch('/api/v1/vsl-public/' + vslId);
            var json = await resp.json();
            if (json.success) { data = json.data; }
            else {
                var token = localStorage.getItem('gl_token');
                if (token) {
                    resp = await fetch('/api/v1/vsls/' + vslId, { headers: { 'Authorization': 'Bearer ' + token } });
                    json = await resp.json();
                    if (json.success) data = json.data;
                }
            }
        } catch (e) {}

        if (!data?.vsl) {
            el.innerHTML = '<div style="display:flex;flex-direction:column;align-items:center;justify-content:center;min-height:100vh;background:#000;color:#fff;gap:16px;padding:20px;text-align:center;"><div style="font-size:48px;">\ud83c\udfac</div><h2>VSL nicht verf\u00fcgbar</h2><p style="opacity:.6;">Dieses Video ist nicht ver\u00f6ffentlicht oder existiert nicht.</p><a href="/" style="color:#3B82F6;text-decoration:none;">Zur\u00fcck zur Startseite</a></div>';
            return;
        }

        var vsl = data.vsl;
        var cta = data.cta || {};
        var cd = data.countdown || {};
        var exit = data.exit_popup || {};
        var bg = vsl.background_color || '#000000';
        var fg = vsl.text_color || '#FFFFFF';
        var videoHtml = vslBuildVideoEmbed(vsl.video_url);

        el.innerHTML =
            '<div id="vsl-page" style="background:' + vslEsc(bg) + ';min-height:100vh;display:flex;flex-direction:column;align-items:center;justify-content:flex-start;padding:24px 16px 40px;">'
            + (vsl.headline ? '<h1 style="color:' + vslEsc(fg) + ';font-size:clamp(18px,4vw,32px);font-weight:800;text-align:center;margin:0 0 6px;max-width:800px;line-height:1.3;">' + vslEsc(vsl.headline) + '</h1>' : '')
            + (vsl.subheadline ? '<p style="color:' + vslEsc(fg) + ';opacity:.7;font-size:clamp(13px,2.5vw,16px);text-align:center;margin:0 0 20px;max-width:700px;">' + vslEsc(vsl.subheadline) + '</p>' : '')
            + '<div id="vsl-video-wrap" style="width:100%;max-width:900px;aspect-ratio:16/9;border-radius:8px;overflow:hidden;background:#111;box-shadow:0 8px 40px rgba(0,0,0,.5);">' + videoHtml + '</div>'
            + '<div id="vsl-cta-area" style="margin-top:24px;text-align:center;opacity:0;transform:translateY(12px);transition:opacity .6s ease,transform .6s ease;pointer-events:none;">'
            + (cta.enabled && cta.text ? '<a id="vsl-cta-btn" href="' + vslEsc(cta.url || '#') + '" target="_blank" rel="noopener" style="display:inline-block;background:' + vslEsc(fg) + ';color:' + vslEsc(bg) + ';font-size:clamp(15px,3vw,20px);font-weight:700;padding:14px 40px;border-radius:8px;text-decoration:none;box-shadow:0 4px 20px rgba(0,0,0,.3);transition:transform .2s;">' + vslEsc(cta.text) + '</a>' : '')
            + (cd.enabled && cd.minutes ? '<div id="vsl-countdown" style="color:' + vslEsc(fg) + ';opacity:.7;font-size:14px;margin-top:10px;"></div>' : '')
            + '</div></div>';

        // Exit-Popup (separates Element, korrekt mit display:none)
        if (exit.enabled) {
            var exitDiv = document.createElement('div');
            exitDiv.id = 'vsl-exit-overlay';
            exitDiv.style.cssText = 'display:none;position:fixed;inset:0;background:rgba(0,0,0,.85);z-index:9999;align-items:center;justify-content:center;padding:20px;';
            exitDiv.innerHTML = '<div style="background:#fff;border-radius:12px;padding:28px 24px;max-width:420px;text-align:center;"><div style="font-size:36px;margin-bottom:12px;">&#9888;&#65039;</div><p style="font-size:16px;line-height:1.5;margin:0 0 20px;">' + vslEsc(exit.text || 'Warte! Du verpasst etwas...') + '</p><div style="display:flex;gap:10px;justify-content:center;"><button id="vsl-exit-stay" style="background:#1E40AF;color:#fff;border:none;padding:10px 24px;border-radius:8px;font-weight:600;cursor:pointer;">Hier bleiben</button><button id="vsl-exit-go" style="background:transparent;color:#666;border:1px solid #ddd;padding:10px 24px;border-radius:8px;cursor:pointer;">Trotzdem gehen</button></div></div>';
            document.body.appendChild(exitDiv);
        }

        // CTA nach X Sekunden einblenden
        var ctaTimeout = null;
        if (cta.enabled && cta.text) {
            var delay = Math.max(0, (cta.timestamp || 0)) * 1000;
            ctaTimeout = setTimeout(function() {
                var area = document.getElementById('vsl-cta-area');
                if (area) { area.style.opacity = '1'; area.style.transform = 'translateY(0)'; area.style.pointerEvents = 'auto'; }
                if (cd.enabled && cd.minutes) vslStartCountdown(cd.minutes);
            }, delay);
        }

        // CTA Hover-Effekt
        var ctaBtn = document.getElementById('vsl-cta-btn');
        if (ctaBtn) {
            ctaBtn.addEventListener('mouseenter', function() { ctaBtn.style.transform = 'scale(1.04)'; });
            ctaBtn.addEventListener('mouseleave', function() { ctaBtn.style.transform = 'scale(1)'; });
        }

        // Exit-Popup Listener (benannt fuer Cleanup)
        var exitShown = false;
        var exitHandler = null;
        if (exit.enabled) {
            exitHandler = function(e) { if (e.clientY <= 0 && !exitShown) { exitShown = true; var ov = document.getElementById('vsl-exit-overlay'); if (ov) ov.style.display = 'flex'; } };
            document.addEventListener('mouseleave', exitHandler);
            document.getElementById('vsl-exit-stay')?.addEventListener('click', function() { document.getElementById('vsl-exit-overlay').style.display = 'none'; });
            document.getElementById('vsl-exit-go')?.addEventListener('click', function() { document.getElementById('vsl-exit-overlay').style.display = 'none'; });
        }

        // Cleanup bei SPA-Navigation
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

    // Expose page function globally (Router braucht es)
    window.PageVslViewer = PageVslViewer;

    // Cleanup bei SPA-Navigation patchen
    var _origNav = Router?.navigate;
    if (_origNav && !window._vslNavPatched) {
        window._vslNavPatched = true;
        Router.navigate = function() {
            if (typeof window._vslCleanup === 'function') { window._vslCleanup(); delete window._vslCleanup; }
            return _origNav.apply(this, arguments);
        };
    }

    // Route registrieren
    Router.add('/vsl/:id', PageVslViewer, { auth: false });
})();
