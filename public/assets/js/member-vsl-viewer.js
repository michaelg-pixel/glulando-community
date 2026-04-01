/**
 * glulando.de — VSL Viewer v1.0
 * Fullscreen Video Sales Letter Viewer
 * - Zeitgesteuerter CTA-Button mit Animation
 * - Optionaler Countdown + Exit-Popup
 * - Bunny.net / YouTube / MP4 Erkennung
 * - 100% mobil-optimiert, kein Header/Sidebar
 */

async function PageVslViewer(params, el) {
    const vslId = params?.id;
    if (!vslId) { el.innerHTML = '<p style="color:#fff;text-align:center;padding:40px;">VSL nicht gefunden.</p>'; return; }

    // Sidebar + Header ausblenden
    document.body.classList.add('vsl-fullscreen');
    const sidebar = document.querySelector('.sidebar, .admin-rail, [class*="sidebar"]');
    const header = document.querySelector('.app-header, .main-header, header');
    if (sidebar) sidebar.style.display = 'none';
    if (header) header.style.display = 'none';
    const mainContent = document.querySelector('.main-content, .app-content, main');
    if (mainContent) { mainContent.style.padding = '0'; mainContent.style.margin = '0'; mainContent.style.maxWidth = '100%'; }

    el.innerHTML = '<div id="vsl-loader" style="display:flex;align-items:center;justify-content:center;min-height:100vh;background:#000;"><div style="color:#555;font-size:24px;">&#9654; Wird geladen...</div></div>';

    let data;
    try {
        // Erst public versuchen, dann auth-Endpoint
        let resp = await fetch('/api/v1/vsl-public/' + vslId);
        let json = await resp.json();
        if (json.success) { data = json.data; }
        else {
            const token = localStorage.getItem('gl_token');
            if (token) {
                resp = await fetch('/api/v1/vsls/' + vslId, { headers: { 'Authorization': 'Bearer ' + token } });
                json = await resp.json();
                if (json.success) data = json.data;
            }
        }
    } catch (e) {}

    if (!data?.vsl) {
        el.innerHTML = '<div style="display:flex;flex-direction:column;align-items:center;justify-content:center;min-height:100vh;background:#000;color:#fff;gap:16px;padding:20px;text-align:center;"><div style="font-size:48px;">🎬</div><h2>VSL nicht verf\u00fcgbar</h2><p style="opacity:.6;">Dieses Video ist nicht ver\u00f6ffentlicht oder existiert nicht.</p><a href="/" style="color:#3B82F6;text-decoration:none;">Zur\u00fcck zur Startseite</a></div>';
        return;
    }

    const vsl = data.vsl;
    const cta = data.cta || {};
    const cd = data.countdown || {};
    const exit = data.exit_popup || {};
    const bg = vsl.background_color || '#000000';
    const fg = vsl.text_color || '#FFFFFF';

    // Video-Embed erzeugen
    const videoHtml = buildVideoEmbed(vsl.video_url);

    el.innerHTML = `
    <div id="vsl-page" style="background:${esc(bg)};min-height:100vh;display:flex;flex-direction:column;align-items:center;justify-content:flex-start;padding:24px 16px 40px;">
        ${vsl.headline ? `<h1 id="vsl-headline" style="color:${esc(fg)};font-size:clamp(18px,4vw,32px);font-weight:800;text-align:center;margin:0 0 6px;max-width:800px;line-height:1.3;">${esc(vsl.headline)}</h1>` : ''}
        ${vsl.subheadline ? `<p id="vsl-sub" style="color:${esc(fg)};opacity:.7;font-size:clamp(13px,2.5vw,16px);text-align:center;margin:0 0 20px;max-width:700px;">${esc(vsl.subheadline)}</p>` : ''}
        <div id="vsl-video-wrap" style="width:100%;max-width:900px;aspect-ratio:16/9;border-radius:8px;overflow:hidden;background:#111;box-shadow:0 8px 40px rgba(0,0,0,.5);">
            ${videoHtml}
        </div>
        <div id="vsl-cta-area" style="margin-top:24px;text-align:center;opacity:0;transform:translateY(12px);transition:opacity .6s ease,transform .6s ease;pointer-events:none;">
            ${cta.enabled && cta.text ? `<a id="vsl-cta-btn" href="${esc(cta.url || '#')}" target="_blank" rel="noopener" style="display:inline-block;background:${esc(fg)};color:${esc(bg)};font-size:clamp(15px,3vw,20px);font-weight:700;padding:14px 40px;border-radius:8px;text-decoration:none;box-shadow:0 4px 20px rgba(0,0,0,.3);transition:transform .2s;">${esc(cta.text)}</a>` : ''}
            ${cd.enabled && cd.minutes ? `<div id="vsl-countdown" style="color:${esc(fg)};opacity:.7;font-size:14px;margin-top:10px;"></div>` : ''}
        </div>
    </div>
    ${exit.enabled ? `<div id="vsl-exit-overlay" style="display:none;position:fixed;inset:0;background:rgba(0,0,0,.85);z-index:9999;display:none;align-items:center;justify-content:center;padding:20px;"><div style="background:#fff;border-radius:12px;padding:28px 24px;max-width:420px;text-align:center;"><div style="font-size:36px;margin-bottom:12px;">&#9888;&#65039;</div><p style="font-size:16px;line-height:1.5;margin:0 0 20px;">${esc(exit.text || 'Warte! Du verpasst etwas...')}</p><div style="display:flex;gap:10px;justify-content:center;"><button id="vsl-exit-stay" style="background:#1E40AF;color:#fff;border:none;padding:10px 24px;border-radius:8px;font-weight:600;cursor:pointer;">Hier bleiben</button><button id="vsl-exit-go" style="background:transparent;color:#666;border:1px solid #ddd;padding:10px 24px;border-radius:8px;cursor:pointer;">Trotzdem gehen</button></div></div></div>` : ''}`;

    // CTA nach X Sekunden einblenden
    if (cta.enabled && cta.text) {
        const delay = Math.max(0, (cta.timestamp || 0)) * 1000;
        setTimeout(() => {
            const area = document.getElementById('vsl-cta-area');
            if (area) { area.style.opacity = '1'; area.style.transform = 'translateY(0)'; area.style.pointerEvents = 'auto'; }
            // Countdown starten
            if (cd.enabled && cd.minutes) startCountdown(cd.minutes);
        }, delay);
    }

    // CTA Hover-Effekt
    const ctaBtn = document.getElementById('vsl-cta-btn');
    if (ctaBtn) {
        ctaBtn.addEventListener('mouseenter', () => { ctaBtn.style.transform = 'scale(1.04)'; });
        ctaBtn.addEventListener('mouseleave', () => { ctaBtn.style.transform = 'scale(1)'; });
    }

    // Exit-Popup
    if (exit.enabled) {
        let exitShown = false;
        const showExit = () => {
            if (exitShown) return;
            exitShown = true;
            const ov = document.getElementById('vsl-exit-overlay');
            if (ov) ov.style.display = 'flex';
        };
        document.addEventListener('mouseleave', (e) => { if (e.clientY <= 0) showExit(); });
        document.getElementById('vsl-exit-stay')?.addEventListener('click', () => {
            document.getElementById('vsl-exit-overlay').style.display = 'none';
        });
        document.getElementById('vsl-exit-go')?.addEventListener('click', () => {
            document.getElementById('vsl-exit-overlay').style.display = 'none';
        });
    }

    // Cleanup bei Navigation
    window._vslCleanup = () => {
        document.body.classList.remove('vsl-fullscreen');
        if (sidebar) sidebar.style.display = '';
        if (header) header.style.display = '';
        if (mainContent) { mainContent.style.padding = ''; mainContent.style.margin = ''; mainContent.style.maxWidth = ''; }
    };
}

// ─── Video Embed Builder ────────────────────────────────
function buildVideoEmbed(url) {
    if (!url) return '<div style="width:100%;height:100%;display:flex;align-items:center;justify-content:center;color:#555;">Kein Video hinterlegt</div>';
    // Bunny.net
    if (url.includes('iframe.mediadelivery.net') || url.includes('video.bunnycdn.com')) {
        return `<iframe src="${esc(url)}" loading="lazy" style="border:none;width:100%;height:100%;" allow="accelerometer;gyroscope;autoplay;encrypted-media;picture-in-picture" allowfullscreen></iframe>`;
    }
    // YouTube
    const ytMatch = url.match(/(?:youtube\.com\/(?:watch\?v=|embed\/)|youtu\.be\/)([\w-]+)/);
    if (ytMatch) {
        return `<iframe src="https://www.youtube.com/embed/${ytMatch[1]}?rel=0&modestbranding=1" style="border:none;width:100%;height:100%;" allow="autoplay;encrypted-media" allowfullscreen></iframe>`;
    }
    // Vimeo
    const vmMatch = url.match(/vimeo\.com\/(\d+)/);
    if (vmMatch) {
        return `<iframe src="https://player.vimeo.com/video/${vmMatch[1]}" style="border:none;width:100%;height:100%;" allow="autoplay;fullscreen" allowfullscreen></iframe>`;
    }
    // Direktes Video (MP4 etc.)
    return `<video src="${esc(url)}" controls playsinline style="width:100%;height:100%;object-fit:contain;background:#000;"></video>`;
}

// ─── Countdown ──────────────────────────────────────────
function startCountdown(minutes) {
    const el = document.getElementById('vsl-countdown');
    if (!el) return;
    let remaining = minutes * 60;
    const tick = () => {
        if (remaining <= 0) { el.textContent = '\u26a0\ufe0f Angebot abgelaufen!'; return; }
        const m = Math.floor(remaining / 60);
        const s = remaining % 60;
        el.textContent = `\u23f0 Angebot endet in ${String(m).padStart(2, '0')}:${String(s).padStart(2, '0')}`;
        remaining--;
        setTimeout(tick, 1000);
    };
    tick();
}

// ─── Helper ─────────────────────────────────────────────
function esc(s) { if (!s) return ''; const d = document.createElement('div'); d.textContent = s; return d.innerHTML; }

// ─── Cleanup bei SPA-Navigation ─────────────────────────
const _origNavigate = Router?.navigate;
if (_origNavigate && !window._vslNavPatched) {
    window._vslNavPatched = true;
    Router.navigate = function () {
        if (typeof window._vslCleanup === 'function') { window._vslCleanup(); delete window._vslCleanup; }
        return _origNavigate.apply(this, arguments);
    };
}

// ─── Route ──────────────────────────────────────────────
Router.add('/vsl/:id', PageVslViewer, { auth: false });
